<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use LaVolta\Http\SecurityHeaders;
use LaVolta\Site\UnavailablePage;
use LaVolta\Wp\Plugin;

defined('ABSPATH') || exit;

/** Headers of the public site (never of the admin, the login form or the REST API). */
final class Headers
{
    public const CSP = SecurityHeaders::CSP;

    /** Seconds after which a visitor is invited to come back (503). */
    public const RETRY_AFTER = UnavailablePage::RETRY_AFTER;

    public static function register(): void
    {
        add_action('send_headers', [self::class, 'send']);
    }

    public static function send(): void
    {
        // The list screens of the admin also run the WordPress query, which fires this hook.
        if (is_admin()) {
            return;
        }
        header_remove('X-Powered-By');
        foreach (SecurityHeaders::all(Plugin::app()->config, is_ssl()) as $name => $value) {
            header($name . ': ' . $value);
        }
    }

    /** A page that must be neither indexed nor kept. */
    public static function private(): void
    {
        nocache_headers();
        header('X-Robots-Tag: noindex');
    }

    /** Every answer of the request flow: not indexed, not kept by browsers, proxies or page-cache plugins. */
    public static function flow(): void
    {
        self::private();
        // Proxies and server caches that do not obey "no-store" have their own words for it (nginx, LiteSpeed).
        header('X-Accel-Expires: 0');
        header('X-LiteSpeed-Cache-Control: no-cache');
        if (!defined('DONOTCACHEPAGE')) {
            define('DONOTCACHEPAGE', true);
        }
    }

    public static function unavailable(): void
    {
        status_header(503);
        header('Retry-After: ' . self::RETRY_AFTER);
        self::private();
    }
}
