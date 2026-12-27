<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

defined('ABSPATH') || exit;

/** Method and path of the public request, read once from the server variables. */
final class Request
{
    public static function method(): string
    {
        return isset($_SERVER['REQUEST_METHOD']) ? strtoupper(sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD']))) : 'GET';
    }

    public static function isRead(): bool
    {
        return in_array(self::method(), ['GET', 'HEAD'], true);
    }

    /** Path and query as sent by the browser. Only compared and re-sent: sanitizing would change the address. */
    public static function uri(): string
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        return isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '/';
    }

    /** The path without the query and without the folder WordPress is installed in; "/" for the home page. */
    public static function path(): string
    {
        $path = explode('?', self::uri(), 2)[0];
        $base = rtrim((string) wp_parse_url(home_url(), PHP_URL_PATH), '/');
        if ($base !== '' && ($path === $base || str_starts_with($path, $base . '/'))) {
            $path = substr($path, strlen($base));
        }
        return $path === '' ? '/' : $path;
    }
}
