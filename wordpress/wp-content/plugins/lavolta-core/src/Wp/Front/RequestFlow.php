<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use LaVolta\Domain\BusyException;
use LaVolta\Domain\ConflictException;
use LaVolta\Domain\GuestCounts;
use LaVolta\Domain\GuestRules;
use LaVolta\Domain\PriceQuote;
use LaVolta\Domain\StateException;
use LaVolta\Domain\StayDates;
use LaVolta\Domain\ValidationException;
use LaVolta\Repository\ApartmentRepository;
use LaVolta\Repository\AvailabilityRepository;
use LaVolta\Repository\BookingRepository;
use LaVolta\Http\ClientAddress;
use LaVolta\Security\OriginCheck;
use LaVolta\Security\RateLimiter;
use LaVolta\Service\AlternativeDates;
use LaVolta\Site\ApartmentContent;
use LaVolta\Site\Contacts;
use LaVolta\Site\Format;
use LaVolta\Site\FormToken;
use LaVolta\Site\Locale;
use LaVolta\Site\Routes;
use LaVolta\Site\SiteSettings;
use LaVolta\Site\Text;
use LaVolta\Support\BusinessDay;
use LaVolta\Support\WhatsApp;
use LaVolta\Wp\Plugin;

defined('ABSPATH') || exit;

/**
 * The public availability request (routes "request" and "request.*"). It is called by the Resolver before any
 * output and returns an outcome: it never prints, so that an outage can still answer 503. What the theme shows
 * (template-parts/request/<view>.php) is prepared here and kept until the output: plain values, not escaped.
 *
 * No session, cookie or option. The dates and guests travel in the address; what the guest types travels only in
 * posted forms. Nothing is stored before the final sending, and the price is always computed by the server
 * (BookingService): no amount sent by the browser is read. A request starts as "pending".
 */
final class RequestFlow
{
    private const TOKEN_PURPOSE = 'public-request';
    private const RATE_BUCKET = 'public_request';
    private const RATE_MAX = 6;
    private const RATE_WINDOW_SECONDS = 3600;
    /** How long after sending a request its reference is still shown on the "received" page. */
    private const RECEIVED_MINUTES = 15;

    /** The trap field: hidden from people, filled by naive bots. */
    private const HONEYPOT = 'contact_website';

    /** view => text key of its heading */
    private const TITLES = [
        'search' => 'request.title',
        'apartments' => 'flow.apartments.title',
        'details' => 'flow.details.title',
        'summary' => 'flow.summary.title',
        'received' => 'flow.received.title',
        'problem' => 'flow.error.title',
        'forbidden' => 'error.forbidden_title',
    ];

    private static ?string $view = null;

    /** @var array<string, mixed> */
    private static array $data = [];

    /** True for the pages of the request: never cached, never indexed. */
    public static function handles(?string $route): bool
    {
        return $route === 'request' || str_starts_with((string) $route, 'request.');
    }

    /** What the theme shows, null when the page has only its heading. */
    public static function view(): ?string
    {
        return self::$view;
    }

    /** @return array<string, mixed> */
    public static function data(): array
    {
        return self::$data;
    }

    /** The heading of the view shown, which is not always the one of the address (errors of step 2 show step 1). */
    public static function titleKey(): ?string
    {
        return self::$view === null ? null : self::TITLES[self::$view];
    }

    /** @return array{status: int, redirect?: string} the status of the page, or where to send the visitor (303) */
    public static function handle(string $route): array
    {
        return match ($route) {
            'request' => self::search(),
            'request.apartments' => self::apartments(),
            'request.details' => Request::method() === 'POST' ? self::edit() : self::details(),
            'request.summary' => self::summary(),
            'request.submit' => self::submit(),
            default => self::received(), // request.received
        };
    }

    // === Step 1: dates and guests ===========================================

    /** @return array{status: int} */
    private static function search(): array
    {
        $values = self::values();
        if ($values['adults'] === '') {
            $values['adults'] = '2'; // form default only; the server validates whatever is sent
        }
        return self::searchPage($values, [], 200);
    }

    // === Step 2: available apartments =======================================

    /** @return array{status: int, redirect?: string} */
    private static function apartments(): array
    {
        $values = self::values();
        $locale = Locale::current();
        if ($values['check_in'] === '' && $values['check_out'] === '') {
            return self::redirect('request');
        }
        ['stay' => $stay, 'guests' => $guests, 'errors' => $errors] = self::checkSearch($values);
        if ($stay === null || $guests === null || $errors !== []) {
            return self::searchPage($values, self::messages($errors), 422);
        }

        $db = Plugin::app()->db();
        $apartments = new ApartmentRepository($db);
        $quoter = Plugin::app()->services()->priceQuoter();
        $contacts = Contacts::current();
        $whatsapp = static fn (?string $apartment): ?string => $contacts->whatsappLink(WhatsApp::businessMessage(
            $locale, $apartment, $stay->checkIn, $stay->checkOut, $guests->adults, $guests->children,
        ));

        $options = [];
        $free = false;
        foreach ((new AvailabilityRepository($db))->availableApartments($stay, $guests) as $row) {
            $apartment = $apartments->find((int) $row['id']);
            if ($apartment === null) {
                continue;
            }
            $quote = $quoter->quote((int) $row['id'], $stay, $guests);
            $summary = $quote->summary($locale);
            $problem = self::problemText($apartment, $guests, $quote);
            $free = $free || $problem === null;
            $options[] = [
                'id' => (int) $row['id'],
                'slug' => (string) $apartment['slug'],
                'name' => (string) $apartment['name'],
                'problem' => $problem,
                'total' => $summary['total'],
                'note' => (string) $summary['note'],
                'whatsapp' => $whatsapp((string) $apartment['name']),
            ];
        }

        $options = (new ApartmentContent($db))->attach($options, $locale); // the cover of each one
        $query = PublicInput::search();
        // Nothing can be chosen: other dates with the same number of nights (D8), and a word for groups no apartment holds (D13).
        $alternatives = [];
        if (!$free) {
            foreach ((new AlternativeDates($db, $quoter))->find($stay, $guests, BusinessDay::today(), SiteSettings::current()->minNoticeDays()) as $alt) {
                $alternatives[] = [
                    'url' => Routes::url('request.apartments', $locale, [], ['check_in' => $alt['check_in'], 'check_out' => $alt['check_out']] + $query),
                    'dates' => t('alt.dates', ['in' => Format::date($alt['check_in'], $locale), 'out' => Format::date($alt['check_out'], $locale)]),
                    'shift' => t($alt['shift'] < 0 ? 'alt.earlier' : 'alt.later', ['n' => (string) abs($alt['shift'])]),
                ];
            }
        }
        $capacity = $options === [] ? $apartments->onlineCapacity() : null;

        return self::show('apartments', [
            'stayLine' => t('flow.stay_line', [
                'in' => Format::date($stay->checkIn, $locale),
                'out' => Format::date($stay->checkOut, $locale),
                'nights' => Format::nights($stay, $locale),
                'guests' => Format::guests($guests, $locale),
            ]),
            'query' => $query,
            'changeUrl' => Routes::url('request', $locale, [], $query),
            'options' => $options,
            'alternatives' => $alternatives,
            'bigGroupText' => $capacity !== null && $guests->people() > $capacity ? t('group.text', ['guests' => Format::guests($guests, $locale)]) : null,
            'whatsapp' => $options === [] ? $whatsapp(null) : null,
        ], 200);
    }

    // === Step 3: customer data ===============================================

    /** @return array{status: int, redirect?: string} */
    private static function details(): array
    {
        $values = self::values();
        $apartment = self::bookableApartment($values);
        if ($apartment === null) {
            return self::redirect('request.apartments', PublicInput::search());
        }
        return self::detailsPage($values, $apartment, [], 200);
    }

    /**
     * "Edit my details" from the summary: shows the form again with what was typed. It writes nothing, so it only
     * asks that the form comes from this site.
     *
     * @return array{status: int, redirect?: string}
     */
    private static function edit(): array
    {
        return self::fromThisSite() ? self::details() : self::forbidden();
    }

    // === Step 4: summary and consent =========================================

    /** @return array{status: int, redirect?: string} */
    private static function summary(): array
    {
        $minSeconds = Plugin::app()->config->int('PUBLIC_FORM_MIN_SECONDS', 3);
        if (($blocked = self::guardPost($minSeconds)) !== null) {
            return $blocked;
        }
        $values = self::values();
        $apartment = self::bookableApartment($values);
        if ($apartment === null) {
            return self::redirect('request.apartments', PublicInput::search());
        }
        return self::summaryPage($values, $apartment, [], 200);
    }

    // === Sending ==============================================================

    /** @return array{status: int, redirect?: string} */
    private static function submit(): array
    {
        if (($blocked = self::guardPost(0)) !== null) {
            return $blocked;
        }
        $values = self::values();

        // Recorded first, then counted: parallel submissions cannot all slip under the limit.
        $limiter = new RateLimiter(Plugin::app()->db());
        if (!$limiter->attempt(self::RATE_BUCKET, ClientAddress::of($_SERVER), self::RATE_MAX, self::RATE_WINDOW_SECONDS)) {
            Plugin::app()->logger->warning('Public request rate limited');
            return self::problemPage('flow.error.too_many', 429);
        }

        $apartment = self::bookableApartment($values);
        if ($apartment === null) {
            return self::redirect('request.apartments', PublicInput::search());
        }

        $input = self::serviceInput($values, $apartment, PublicInput::post('privacy_accepted') === '1');
        // The same form (same token) sent twice with the same data is one request: double click, slow phone.
        // A page loaded again carries a new token, so a genuinely new request with the same data still works.
        $input['submission_key'] = self::submissionKey(PublicInput::post('_form'), $input);

        try {
            $result = Plugin::app()->services()->bookingService()->createRequest($input);
        } catch (ValidationException $e) {
            $errors = self::messages($e->errors(), $e->context());
            if (array_keys($errors) === ['privacy_accepted']) {
                return self::summaryPage($values, $apartment, $errors, 422);
            }
            return self::detailsPage($values, $apartment, $errors, 422);
        } catch (ConflictException) {
            return self::problemPage('flow.error.conflict', 409);
        } catch (BusyException) {
            return self::problemPage('flow.error.busy', 409);
        } catch (StateException) {
            return self::problemPage('flow.error.unavailable', 422);
        }

        return self::redirect('request.received', ['rif' => $result['reference']]);
    }

    // === Received =============================================================

    /** @return array{status: int} */
    private static function received(): array
    {
        // The reference is shown only when it belongs to a request that really exists and was made a few minutes
        // ago. Anything else in the address gets the generic text: the page cannot display text of choice.
        $reference = PublicInput::query('rif');
        $known = preg_match('/^[A-Z0-9][A-Z0-9-]{3,19}\z/', $reference) === 1
            ? (new BookingRepository(Plugin::app()->db()))->recentRequestReference($reference, self::RECEIVED_MINUTES)
            : null;
        return self::show('received', ['reference' => $known], 200);
    }

    // === Pages ================================================================

    /** @param array<string, string> $values @param array<string, string> $errors messages, by field @return array{status: int} */
    private static function searchPage(array $values, array $errors, int $status): array
    {
        return self::show('search', ['values' => $values, 'errors' => $errors, 'today' => BusinessDay::today()], $status);
    }

    /**
     * @param array<string, string> $values
     * @param array<string, mixed> $apartment
     * @param array<string, string> $errors messages, by field
     * @return array{status: int}
     */
    private static function detailsPage(array $values, array $apartment, array $errors, int $status): array
    {
        $locale = Locale::current();
        $stay = StayDates::fromStrings($values['check_in'], $values['check_out']);
        $query = PublicInput::search();

        return self::show('details', [
            'values' => $values,
            'errors' => $errors,
            'name' => (string) $apartment['name'],
            'from' => Format::date($stay->checkIn, $locale),
            'to' => Format::date($stay->checkOut, $locale),
            'nights' => Format::nights($stay, $locale),
            'backUrl' => Routes::url('request.apartments', $locale, [], $query),
            'hidden' => $query + ['apartment' => (string) $apartment['slug']],
            'token' => FormToken::issue(self::TOKEN_PURPOSE),
            'honeypot' => self::HONEYPOT,
        ], $status);
    }

    /**
     * @param array<string, string> $values
     * @param array<string, mixed> $apartment
     * @param array<string, string> $errors messages, by field
     * @return array{status: int}
     */
    private static function summaryPage(array $values, array $apartment, array $errors, int $status): array
    {
        try {
            // The consent is asked on this page, so it is not checked yet when previewing.
            $preview = Plugin::app()->services()->bookingService()->previewRequest(self::serviceInput($values, $apartment, true));
        } catch (ValidationException $e) {
            return self::detailsPage($values, $apartment, self::messages($e->errors(), $e->context()), 422);
        } catch (ConflictException) {
            return self::problemPage('flow.error.conflict', 409);
        } catch (StateException) {
            return self::problemPage('flow.error.unavailable', 422);
        }

        $locale = Locale::current();
        $settings = SiteSettings::current();
        $hidden = [];
        foreach ([...PublicInput::SEARCH, 'apartment', ...PublicInput::CUSTOMER] as $field) {
            $hidden[$field] = $values[$field];
        }

        return self::show('summary', [
            'errors' => $errors,
            'name' => (string) $apartment['name'],
            'from' => Format::date($preview['stay']->checkIn, $locale),
            'to' => Format::date($preview['stay']->checkOut, $locale),
            'nights' => Format::nights($preview['stay'], $locale),
            'guests' => Format::guests($preview['guests'], $locale),
            'values' => $values,
            'quote' => $preview['quote']->summary($locale),
            'conditions' => $settings->conditions($locale),
            'taxNote' => $settings->touristTaxNote($locale),
            'hidden' => $hidden,
            'token' => FormToken::issue(self::TOKEN_PURPOSE),
            'honeypot' => self::HONEYPOT,
        ], $status);
    }

    /** @return array{status: int} */
    private static function problemPage(string $messageKey, int $status): array
    {
        return self::show('problem', ['message' => t($messageKey)], $status);
    }

    /** @param array<string, mixed> $data @return array{status: int} */
    private static function show(string $view, array $data, int $status): array
    {
        self::$view = $view;
        self::$data = $data;
        return ['status' => $status];
    }

    /** @return array{status: int} */
    private static function forbidden(): array
    {
        return self::show('forbidden', [], 403);
    }

    /** @param array<string, string> $query @return array{status: int, redirect: string} */
    private static function redirect(string $route, array $query = []): array
    {
        return ['status' => 303, 'redirect' => Routes::url($route, Locale::current(), [], $query)];
    }

    // === Checks ===============================================================

    /** The Origin (or Referer) of a posted form, when the browser sends one, must be this site. */
    private static function fromThisSite(): bool
    {
        $server = static fn (string $key): string => isset($_SERVER[$key]) && is_string($_SERVER[$key]) ? (string) wp_unslash($_SERVER[$key]) : '';
        if (OriginCheck::allowed($server('HTTP_ORIGIN'), $server('HTTP_REFERER'), home_url('/'))) {
            return true;
        }
        Plugin::app()->logger->warning('Public form refused: foreign origin', ['path' => Request::path()]);
        return false;
    }

    /**
     * Checks shared by the summary and the sending: Origin, token, trap field, age of the form. Returns the answer
     * when the request must not go on, null when it may continue.
     *
     * @return array{status: int, redirect?: string}|null
     */
    private static function guardPost(int $minAgeSeconds): ?array
    {
        if (!self::fromThisSite()) {
            return self::forbidden();
        }
        $state = FormToken::check(PublicInput::post('_form'), self::TOKEN_PURPOSE, $minAgeSeconds);
        if ($state === 'invalid') {
            Plugin::app()->logger->warning('Public form refused: invalid token', ['path' => Request::path()]);
            return self::forbidden();
        }
        if (PublicInput::post(self::HONEYPOT) !== '') {
            // A bot filled the hidden field: pretend everything went well and store nothing.
            Plugin::app()->logger->info('Public form dropped: honeypot');
            return self::redirect('request.received');
        }
        if ($state !== 'expired' && $state !== 'too_fast') {
            return null;
        }
        // The data is shown again, with a new token: step 3 when the choice still holds, else step 1.
        $values = self::values();
        $errors = ['form' => t($state === 'expired' ? 'flow.error.expired' : 'flow.error.too_fast')];
        $apartment = self::bookableApartment($values);
        return $apartment === null
            ? self::searchPage($values, $errors, 422)
            : self::detailsPage($values, $apartment, $errors, 422);
    }

    /**
     * @param array<string, string> $values
     * @return array{stay: ?StayDates, guests: ?GuestCounts, errors: array<string, string>} error CODES by field
     */
    private static function checkSearch(array $values): array
    {
        $errors = [];
        $stay = $guests = null;
        try {
            $candidate = StayDates::fromStrings($values['check_in'], $values['check_out']);
            $candidate->assertBookableFromPublic(BusinessDay::today(), SiteSettings::current()->minNoticeDays());
            $stay = $candidate;
        } catch (ValidationException $e) {
            $errors += $e->errors();
        }
        try {
            $guests = GuestCounts::from($values['adults'], $values['children'] === '' ? 0 : $values['children'], $values['pets'] === '' ? 0 : $values['pets']);
        } catch (ValidationException $e) {
            $errors += $e->errors();
        }
        return ['stay' => $stay, 'guests' => $guests, 'errors' => $errors];
    }

    /**
     * The apartment chosen in step 2, only when it is still a valid choice for these dates and guests.
     *
     * @param array<string, string> $values
     * @return array<string, mixed>|null
     */
    private static function bookableApartment(array $values): ?array
    {
        ['stay' => $stay, 'guests' => $guests, 'errors' => $errors] = self::checkSearch($values);
        if ($stay === null || $guests === null || $errors !== [] || preg_match('/^[a-z0-9-]{1,100}\z/', $values['apartment']) !== 1) {
            return null;
        }
        $db = Plugin::app()->db();
        $apartment = (new ApartmentRepository($db))->findPublicBySlug($values['apartment'], Locale::current());
        if ($apartment === null || !(int) $apartment['accepts_online_requests']) {
            return null;
        }
        if ((new AvailabilityRepository($db))->conflicts((int) $apartment['id'], $stay) !== []) {
            return null;
        }
        $quote = Plugin::app()->services()->priceQuoter()->quote((int) $apartment['id'], $stay, $guests);
        return self::problemText($apartment, $guests, $quote) === null ? $apartment : null;
    }

    /** Why this apartment cannot take this request (guest limits, minimum stay), or null when it can. @param array<string, mixed> $apartment */
    private static function problemText(array $apartment, GuestCounts $guests, PriceQuote $quote): ?string
    {
        if (($violation = GuestRules::violation($apartment, $guests)) !== null) {
            return t('err.' . $violation['code'], array_map('strval', $violation['context']));
        }
        foreach ($quote->blockingIssues() as $issue) {
            if ($issue['code'] === 'below_min_nights') {
                return t('err.below_minimum_stay', ['min' => (string) (int) $issue['min_nights']]);
            }
        }
        return null;
    }

    // === Data =================================================================

    /**
     * The fields of this step, from the posted form or from the address. What the guest writes about themselves is
     * read from a posted form only: it is never taken from (nor written into) an address.
     *
     * @return array<string, string>
     */
    private static function values(): array
    {
        $post = Request::method() === 'POST';
        $values = [];
        foreach ([...PublicInput::SEARCH, 'apartment'] as $field) {
            $values[$field] = $post ? PublicInput::post($field) : PublicInput::query($field);
        }
        foreach (PublicInput::CUSTOMER as $field) {
            $values[$field] = $post ? PublicInput::post($field) : '';
        }
        return $values;
    }

    /**
     * What BookingService reads. The language is the one of the address, never a field of the form.
     *
     * @param array<string, string> $values
     * @param array<string, mixed> $apartment
     * @return array<string, mixed>
     */
    private static function serviceInput(array $values, array $apartment, bool $privacyAccepted): array
    {
        return [
            'apartment_id' => (int) $apartment['id'],
            'check_in' => $values['check_in'],
            'check_out' => $values['check_out'],
            'adults' => $values['adults'],
            'children' => $values['children'] === '' ? '0' : $values['children'],
            'pets' => $values['pets'] === '' ? '0' : $values['pets'],
            'first_name' => $values['first_name'],
            'last_name' => $values['last_name'],
            'email' => $values['email'],
            'phone' => $values['phone'],
            'notes' => $values['notes'],
            'locale' => Locale::current(),
            'privacy_accepted' => $privacyAccepted,
        ];
    }

    /**
     * Hash of the form token and of everything the guest sent (never the consent flag, which is part of the same
     * form). The key is stored with the request and cleared when it is anonymised.
     *
     * @param array<string, mixed> $input
     */
    private static function submissionKey(string $token, array $input): string
    {
        unset($input['privacy_accepted']);
        ksort($input);
        return hash('sha256', $token . '|' . json_encode($input, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * Error codes -> messages in the visitor's language.
     *
     * @param array<string, string> $errors
     * @param array<string, mixed> $context values the messages name ({min}, {max_children}...)
     * @return array<string, string>
     */
    private static function messages(array $errors, array $context = []): array
    {
        $replace = [];
        foreach ($context as $name => $value) {
            if (is_scalar($value)) {
                $replace[(string) $name] = (string) $value;
            }
        }
        if (in_array('check_in_too_soon', $errors, true) && !isset($replace['earliest'])) {
            // The first day the notice allows, written as the guest reads dates.
            $days = SiteSettings::current()->minNoticeDays();
            $replace['earliest'] = (new \DateTimeImmutable(BusinessDay::today(), new \DateTimeZone('UTC')))->modify('+' . $days . ' days')->format('d/m/Y');
        }
        $messages = [];
        foreach ($errors as $field => $code) {
            $messages[$field] = Text::has('err.' . $code, Locale::current()) ? t('err.' . $code, $replace) : $code;
        }
        return $messages;
    }
}
