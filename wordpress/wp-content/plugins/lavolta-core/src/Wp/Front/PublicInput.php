<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use InvalidArgumentException;
use LaVolta\Http\InvisibleChars;

defined('ABSPATH') || exit;

/**
 * The fields a visitor may send to the request flow, read as plain text: WordPress slashes removed, invisible and
 * direction-control characters removed, outer spaces trimmed; missing, not a string (an array) or not valid
 * UTF-8 (which no browser sends and the database refuses) gives ''.
 *
 * No sanitize_text_field: it would drop "<...>" and the line breaks of what the guest writes. The values are
 * validated by the domain and escaped on output. The language is never read from the visitor.
 */
final class PublicInput
{
    /** Dates and guests: the only values that may appear in an address. */
    public const SEARCH = ['check_in', 'check_out', 'adults', 'children', 'pets'];

    public const CUSTOMER = ['first_name', 'last_name', 'email', 'phone', 'city', 'country', 'children_ages', 'message'];

    /** The chosen apartment, the form token, the trap field for bots, the consent, the reference of a sent request. */
    private const OTHER = ['apartment', '_form', 'contact_website', 'privacy_accepted', 'rif', 'as_message'];

    /** A field of the address. */
    public static function query(string $field): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- public pages: they only read.
        return self::clean($_GET, $field);
    }

    /** A field of a submitted form. */
    public static function post(string $field): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- anonymous visitors: the flow checks its own token.
        return self::clean($_POST, $field);
    }

    /**
     * The search fields of this request (form of a POST, else address) that may be written back into an address:
     * a date or a small number. Anything else is dropped.
     *
     * @return array<string, string>
     */
    public static function search(): array
    {
        $values = [];
        foreach (self::SEARCH as $field) {
            $value = Request::method() === 'POST' ? self::post($field) : self::query($field);
            if (preg_match('/^[0-9-]{1,10}\z/', $value) === 1) {
                $values[$field] = $value;
            }
        }
        return $values;
    }

    /** @param array<mixed> $source $_GET or $_POST, as slashed by WordPress */
    private static function clean(array $source, string $field): string
    {
        if (!in_array($field, [...self::SEARCH, ...self::CUSTOMER, ...self::OTHER], true)) {
            throw new InvalidArgumentException('Not a field of the public forms: ' . $field);
        }
        $value = $source[$field] ?? '';
        if (!is_string($value)) {
            return '';
        }
        $value = (string) wp_unslash($value);
        return preg_match('//u', $value) === 1 ? trim(InvisibleChars::strip($value)) : '';
    }
}
