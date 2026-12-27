<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin;

use LaVolta\Http\InvisibleChars;

/**
 * What the request carries, without the slashes WordPress adds. Free text is not passed through
 * sanitize_text_field (it would alter what was written): it is validated by the services and escaped on output.
 */
final class Input
{
    public static function query(string $name): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput
        return isset($_GET[$name]) && is_string($_GET[$name]) ? InvisibleChars::strip(trim((string) wp_unslash($_GET[$name]))) : '';
    }

    /**
     * Every parameter of the query string, for the list filters: unslashed, strings without invisible characters.
     * Arrays stay arrays, so that the filters can refuse them.
     *
     * @return array<array-key, mixed>
     */
    public static function queryAll(): array
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput
        return array_map(static fn (mixed $v): mixed => is_string($v) ? InvisibleChars::strip(trim($v)) : $v, (array) wp_unslash($_GET));
    }

    /**
     * The same for the body of a form, for the filters of the exports.
     *
     * @return array<array-key, mixed>
     */
    public static function postAll(): array
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
        return array_map(static fn (mixed $v): mixed => is_string($v) ? InvisibleChars::strip(trim($v)) : $v, (array) wp_unslash($_POST));
    }

    public static function post(string $name): string
    {
        return InvisibleChars::strip(trim(self::secret($name)));
    }

    /**
     * A list sent as name[]=a&name[]=b (checkboxes), as Request::inputList of the old site: only the strings, at
     * most 200, without invisible characters. Anything that is not an array gives an empty list.
     *
     * @return list<string>
     */
    public static function postList(string $name): array
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
        $value = isset($_POST[$name]) && is_array($_POST[$name]) ? (array) wp_unslash($_POST[$name]) : [];
        $list = [];
        foreach (array_slice($value, 0, 200) as $item) {
            if (is_string($item)) {
                $list[] = InvisibleChars::strip($item);
            }
        }
        return $list;
    }

    /** A password: exactly as typed. */
    public static function secret(string $name): string
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
        return isset($_POST[$name]) && is_string($_POST[$name]) ? (string) wp_unslash($_POST[$name]) : '';
    }

    public static function server(string $name): string
    {
        return isset($_SERVER[$name]) && is_string($_SERVER[$name]) ? sanitize_text_field(wp_unslash($_SERVER[$name])) : '';
    }
}
