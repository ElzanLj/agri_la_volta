<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use LaVolta\Domain\GuestCounts;
use LaVolta\Domain\GuestRules;
use LaVolta\Domain\PriceQuote;
use LaVolta\Domain\StayDates;
use LaVolta\Domain\ValidationException;
use LaVolta\Repository\ApartmentRepository;
use LaVolta\Repository\AvailabilityRepository;
use LaVolta\Repository\BookingRepository;
use LaVolta\Service\AlternativeDates;
use LaVolta\Site\ApartmentContent;
use LaVolta\Site\Contacts;
use LaVolta\Site\Format;
use LaVolta\Site\Locale;
use LaVolta\Site\Routes;
use LaVolta\Site\SiteSettings;
use LaVolta\Site\Text;
use LaVolta\Support\BusinessDay;
use LaVolta\Support\WhatsApp;
use LaVolta\Wp\Plugin;

defined('ABSPATH') || exit;

/**
 * The availability check and what follows a sent form (routes "request", "request.*", "contact.submit" and
 * "contact.received"). It is called by the Resolver before any output and returns an outcome: it never prints, so
 * that an outage can still answer 503. What the theme shows (template-parts/request/<view>.php) is prepared here
 * and kept until the output: plain values, not escaped.
 *
 * Everything is one page: dates and guests travel in the address, the free apartments and the price of the chosen
 * one are computed by the server, and "Scriveteci" (Enquiry) sends. No session, cookie or option.
 */
final class RequestFlow
{
    /** How long after sending a request its reference is still shown on the "received" page. */
    private const RECEIVED_MINUTES = 15;

    /** view => text key of its heading */
    private const TITLES = [
        'page' => 'request.title',
        'received' => 'flow.received.title',
        'sent' => 'enquiry.sent.title',
        'enquiry' => 'contact.write',
        'problem' => 'flow.error.title',
        'forbidden' => 'error.forbidden_title',
    ];

    private static ?string $view = null;

    /** @var array<string, mixed> */
    private static array $data = [];

    /** True for the pages of the request: never cached, never indexed. */
    public static function handles(?string $route): bool
    {
        return $route === 'request' || str_starts_with((string) $route, 'request.') || str_starts_with((string) $route, 'contact.');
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

    /** The heading of the view shown. */
    public static function titleKey(): ?string
    {
        return self::$view === null ? null : self::TITLES[self::$view];
    }

    /** @return array{status: int, redirect?: string} the status of the page, or where to send the visitor (303) */
    public static function handle(string $route): array
    {
        return match ($route) {
            'request' => self::page(self::values(), [], 200),
            // The addresses of the old steps: to the one page, with the search only, never with personal data.
            'request.apartments', 'request.details', 'request.summary' => self::old(),
            'request.submit', 'contact.submit' => Enquiry::submit($route),
            'contact.received' => self::show('sent', [], 200),
            default => self::received(), // request.received
        };
    }

    /**
     * The page of the availability check.
     *
     * @param array<string, string> $values dates, guests, apartment and, after a failed sending, what was written
     * @param array<string, string> $errors messages of the form "Scriveteci", by field
     * @return array{status: int}
     */
    public static function page(array $values, array $errors, int $status, bool $offerMessage = false): array
    {
        $values += Enquiry::blank();
        foreach (['adults' => '2', 'children' => '0', 'pets' => '0'] as $field => $default) {
            $values[$field] = $values[$field] === '' ? $default : $values[$field];
        }
        $searchErrors = [];
        $results = $chosen = null;
        if ($values['check_in'] !== '' || $values['check_out'] !== '') {
            ['stay' => $stay, 'guests' => $guests, 'errors' => $codes] = self::checkSearch($values);
            if ($stay !== null && $guests !== null && $codes === []) {
                $results = self::results($stay, $guests);
                $chosen = self::chosen($values, $stay, $guests);
            } elseif ($status === 200) {
                // After a sending the form below says what is wrong.
                $searchErrors = self::messages($codes);
                $status = 422;
            }
        }

        return self::show('page', [
            'values' => $values,
            'errors' => $searchErrors,
            'today' => BusinessDay::today(),
            'results' => $results,
            'chosen' => $chosen,
            'enquiry' => ViewData::enquiry($values, $errors, 'request.submit', $offerMessage),
        ], $status);
    }

    /**
     * Where a sent form with an apartment goes: null when there is no apartment or the dates are not valid (it is a
     * message); "free" false when the dates are taken; "apartment" null when it cannot take these guests or nights.
     *
     * @param array<string, string> $values
     * @return array{apartment: ?array<string, mixed>, free: bool}|null
     */
    public static function choice(array $values): ?array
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
            return ['apartment' => null, 'free' => false];
        }
        $quote = Plugin::app()->services()->priceQuoter()->quote((int) $apartment['id'], $stay, $guests);
        return ['apartment' => self::problemText($apartment, $guests, $quote) === null ? $apartment : null, 'free' => true];
    }

    /** The free apartments for these dates, each with its price or why it cannot be chosen. @return array<string, mixed> */
    private static function results(StayDates $stay, GuestCounts $guests): array
    {
        $locale = Locale::current();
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
                    'url' => Routes::url('request', $locale, [], ['check_in' => $alt['check_in'], 'check_out' => $alt['check_out']] + $query) . '#risultati',
                    'dates' => t('alt.dates', ['in' => Format::date($alt['check_in'], $locale), 'out' => Format::date($alt['check_out'], $locale)]),
                    'shift' => t($alt['shift'] < 0 ? 'alt.earlier' : 'alt.later', ['n' => (string) abs($alt['shift'])]),
                ];
            }
        }
        $capacity = $options === [] ? $apartments->onlineCapacity() : null;

        return [
            'stayLine' => t('flow.stay_line', [
                'in' => Format::date($stay->checkIn, $locale),
                'out' => Format::date($stay->checkOut, $locale),
                'nights' => Format::nights($stay, $locale),
                'guests' => Format::guests($guests, $locale),
            ]),
            'query' => $query,
            'options' => $options,
            'alternatives' => $alternatives,
            'bigGroupText' => $capacity !== null && $guests->people() > $capacity ? t('group.text', ['guests' => Format::guests($guests, $locale)]) : null,
            'whatsapp' => $options === [] ? $whatsapp(null) : null,
        ];
    }

    /**
     * The detail of the apartment chosen, when it can take this stay. The price is computed here.
     *
     * @param array<string, string> $values
     * @return array<string, mixed>|null
     */
    private static function chosen(array $values, StayDates $stay, GuestCounts $guests): ?array
    {
        $choice = self::choice($values);
        if ($choice === null || $choice['apartment'] === null) {
            return null;
        }
        $apartment = $choice['apartment'];
        $locale = Locale::current();
        $settings = SiteSettings::current();
        return [
            'name' => (string) $apartment['name'],
            'from' => Format::date($stay->checkIn, $locale),
            'to' => Format::date($stay->checkOut, $locale),
            'nights' => Format::nights($stay, $locale),
            'guests' => Format::guests($guests, $locale),
            'quote' => Plugin::app()->services()->priceQuoter()->quote((int) $apartment['id'], $stay, $guests)->summary($locale),
            'conditions' => $settings->conditions($locale),
            'taxNote' => $settings->touristTaxNote($locale),
        ];
    }

    /** @return array{status: int, redirect: string} */
    private static function old(): array
    {
        $query = PublicInput::search();
        $apartment = Request::method() === 'POST' ? PublicInput::post('apartment') : PublicInput::query('apartment');
        if (preg_match('/^[a-z0-9-]{1,100}\z/', $apartment) === 1) {
            $query['apartment'] = $apartment;
        }
        return ['status' => 303, 'redirect' => Routes::url('request', Locale::current(), [], $query)];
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

    /** @param array<string, mixed> $data @return array{status: int} */
    public static function show(string $view, array $data, int $status): array
    {
        self::$view = $view;
        self::$data = $data;
        return ['status' => $status];
    }

    // === Checks ===============================================================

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

    /** The search of the address: dates, guests, apartment. Never anything personal. @return array<string, string> */
    private static function values(): array
    {
        $values = [];
        foreach ([...PublicInput::SEARCH, 'apartment'] as $field) {
            $values[$field] = PublicInput::query($field);
        }
        return $values;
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
