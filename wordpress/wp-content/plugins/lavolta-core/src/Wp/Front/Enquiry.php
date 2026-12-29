<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use LaVolta\Domain\BusyException;
use LaVolta\Domain\ConflictException;
use LaVolta\Domain\StateException;
use LaVolta\Domain\ValidationException;
use LaVolta\Http\ClientAddress;
use LaVolta\Repository\ApartmentRepository;
use LaVolta\Security\OriginCheck;
use LaVolta\Security\RateLimiter;
use LaVolta\Site\FormToken;
use LaVolta\Site\Locale;
use LaVolta\Site\Routes;
use LaVolta\Site\Text;
use LaVolta\Wp\Plugin;
use PDO;

defined('ABSPATH') || exit;

/**
 * The form "Scriveteci" (home, contact page and request page) and its sending. Two roads: dates that are valid and
 * an apartment that can take them give a request (BookingService, price computed again under lock); everything
 * else is a message for the owner (ContactMessageService), which books nothing.
 *
 * No session or cookie; what the guest writes travels in the posted form only, never in an address.
 */
final class Enquiry
{
    private const TOKEN_PURPOSE = 'public-enquiry';
    private const RATE_BUCKET = 'public_request';
    private const RATE_MAX = 6;
    private const RATE_WINDOW_SECONDS = 3600;
    /** The trap field: hidden from people, filled by naive bots. */
    public const HONEYPOT = 'contact_website';

    private const FIELDS = [
        'first_name', 'last_name', 'email', 'phone', 'city', 'country', 'check_in', 'check_out',
        'adults', 'children', 'pets', 'children_ages', 'apartment', 'message',
    ];

    /** error code of the domain => field of this form */
    private const FIELD_OF = ['apartment_id' => 'apartment', 'guests' => 'adults', 'notes' => 'message'];

    /** @return array<string, string> the empty form */
    public static function blank(): array
    {
        return ['adults' => '2', 'children' => '0', 'pets' => '0'] + array_fill_keys(self::FIELDS, '');
    }

    /**
     * What the template of the form shows. The apartments that cannot hold the people chosen are listed but cannot
     * be picked.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors messages by field
     * @param string $action route the form is sent to
     * @param bool $offerMessage the dates are taken: the same data may be sent as a message
     * @return array<string, mixed>
     */
    public static function form(PDO $db, array $values, array $errors, string $action, bool $offerMessage = false): array
    {
        $values += self::blank();
        $people = (int) $values['adults'] + (int) $values['children'];
        $apartments = [];
        // The largest capacity is said only when every apartment has one: an unknown one could hold more.
        $capacity = 0;
        $known = true;
        foreach ((new ApartmentRepository($db))->listPublic(Locale::current()) as $row) {
            $max = $row['max_guests'] === null ? null : (int) $row['max_guests'];
            $known = $known && $max !== null;
            $capacity = max($capacity, (int) $max);
            $apartments[] = ['slug' => (string) $row['slug'], 'name' => (string) $row['name'], 'disabled' => $max !== null && $people > $max];
        }
        return [
            'values' => $values,
            'errors' => $errors,
            'action' => Routes::url($action, Locale::current()),
            'token' => FormToken::issue(self::TOKEN_PURPOSE),
            'honeypot' => self::HONEYPOT,
            'apartments' => $apartments,
            'capacity' => $known && $capacity > 0 ? $capacity : null,
            'offerMessage' => $offerMessage,
        ];
    }

    /** @return array{status: int, redirect?: string} */
    public static function submit(string $route): array
    {
        $received = $route === 'request.submit' ? 'request.received' : 'contact.received';
        if (!self::fromThisSite()) {
            return RequestFlow::show('forbidden', [], 403);
        }
        $state = FormToken::check(PublicInput::post('_form'), self::TOKEN_PURPOSE, Plugin::app()->config->int('PUBLIC_FORM_MIN_SECONDS', 3));
        if ($state === 'invalid') {
            Plugin::app()->logger->warning('Public form refused: invalid token', ['path' => Request::path()]);
            return RequestFlow::show('forbidden', [], 403);
        }
        if (PublicInput::post(self::HONEYPOT) !== '') {
            // A bot filled the hidden field: pretend everything went well and store nothing.
            Plugin::app()->logger->info('Public form dropped: honeypot');
            return self::redirect($received);
        }
        $values = [];
        foreach (self::FIELDS as $field) {
            $values[$field] = PublicInput::post($field);
        }
        if ($state !== 'ok') {
            return self::again($values, ['form' => t($state === 'expired' ? 'flow.error.expired' : 'flow.error.too_fast')], 422);
        }

        // Recorded first, then counted: parallel submissions cannot all slip under the limit.
        if (!(new RateLimiter(Plugin::app()->db()))->attempt(self::RATE_BUCKET, ClientAddress::of($_SERVER), self::RATE_MAX, self::RATE_WINDOW_SECONDS)) {
            Plugin::app()->logger->warning('Public request rate limited');
            return RequestFlow::show('problem', ['message' => t('flow.error.too_many')], 429);
        }

        $privacy = PublicInput::post('privacy_accepted') === '1';
        $choice = PublicInput::post('as_message') === '1' ? null : RequestFlow::choice($values);
        if ($choice !== null && !$choice['free']) {
            return self::again($values, ['form' => t('enquiry.error.taken')], 409, true);
        }
        try {
            if ($choice !== null && $choice['apartment'] !== null) {
                $input = [
                    'apartment_id' => (int) $choice['apartment']['id'],
                    'check_in' => $values['check_in'],
                    'check_out' => $values['check_out'],
                    'adults' => $values['adults'],
                    'children' => $values['children'] === '' ? '0' : $values['children'],
                    'pets' => $values['pets'] === '' ? '0' : $values['pets'],
                    'children_ages' => $values['children_ages'],
                    'first_name' => $values['first_name'],
                    'last_name' => $values['last_name'],
                    'email' => $values['email'],
                    'phone' => $values['phone'],
                    'city' => $values['city'],
                    'country' => $values['country'],
                    'notes' => $values['message'],
                    'locale' => Locale::current(),
                    'privacy_accepted' => $privacy,
                ];
                $input['submission_key'] = self::submissionKey($input);
                try {
                    $result = Plugin::app()->services()->bookingService()->createRequest($input);
                    return self::redirect('request.received', ['rif' => $result['reference']]);
                } catch (StateException) {
                    // It stopped taking requests meanwhile: the owner gets the message instead.
                }
            }
            $input = $values + ['locale' => Locale::current(), 'privacy_accepted' => $privacy];
            $input['submission_key'] = self::submissionKey($input);
            Plugin::app()->services()->contactMessages()->create($input);
            return self::redirect('contact.received');
        } catch (ValidationException $e) {
            return self::again($values, self::messages($e->errors(), $e->context()), 422);
        } catch (ConflictException) {
            return self::again($values, ['form' => t('enquiry.error.taken')], 409, true);
        } catch (BusyException) {
            return RequestFlow::show('problem', ['message' => t('flow.error.busy')], 409);
        }
    }

    /**
     * The form again, with what was written and a new token: on the request page when there are dates, else alone.
     *
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @return array{status: int}
     */
    private static function again(array $values, array $errors, int $status, bool $offerMessage = false): array
    {
        return $values['check_in'] !== '' || $values['check_out'] !== ''
            ? RequestFlow::page($values, $errors, $status, $offerMessage)
            : RequestFlow::show('enquiry', ['form' => self::form(Plugin::app()->db(), $values, $errors, 'contact.submit')], $status);
    }

    /**
     * Error codes -> messages in the visitor's language, by field of this form.
     *
     * @param array<string, string> $errors
     * @param array<string, mixed> $context
     * @return array<string, string>
     */
    private static function messages(array $errors, array $context): array
    {
        $replace = [];
        foreach ($context as $name => $value) {
            if (is_scalar($value)) {
                $replace[(string) $name] = (string) $value;
            }
        }
        $messages = [];
        foreach ($errors as $field => $code) {
            $messages[self::FIELD_OF[$field] ?? $field] = Text::has('err.' . $code, Locale::current()) ? t('err.' . $code, $replace) : $code;
        }
        return $messages;
    }

    /**
     * Hash of the form token and of everything sent: the same form sent twice (double click, slow phone) is stored
     * once. A page loaded again carries a new token.
     *
     * @param array<string, mixed> $input
     */
    private static function submissionKey(array $input): string
    {
        unset($input['privacy_accepted']);
        ksort($input);
        return hash('sha256', PublicInput::post('_form') . '|' . json_encode($input, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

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

    /** @param array<string, string> $query @return array{status: int, redirect: string} */
    private static function redirect(string $route, array $query = []): array
    {
        return ['status' => 303, 'redirect' => Routes::url($route, Locale::current(), [], $query)];
    }
}
