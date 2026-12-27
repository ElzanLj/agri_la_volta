<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use LaVolta\Http\CanonicalHost;
use LaVolta\Site\LegacyRedirects;
use LaVolta\Site\Routes;

defined('ABSPATH') || exit;

/** One permanent redirect at most: old address, host of the site and trailing slash are answered together. */
final class Redirects
{
    public static function register(): void
    {
        add_action('template_redirect', [self::class, 'run'], 0);
    }

    public static function run(): void
    {
        if (!Request::isRead()) {
            return;
        }
        $location = self::target();
        if ($location !== null) {
            wp_redirect($location, 301, false);
            exit;
        }
    }

    private static function target(): ?string
    {
        $path = Request::path();

        $new = LegacyRedirects::target($path);
        if ($new === null && rtrim($path, '/') === '/home') {
            $new = Routes::path('home', 'it');
        }
        if ($new === null && $path !== '/' && str_ends_with($path, '/')) {
            $new = '/' . trim($path, '/');
        }
        if ($new !== null) {
            return home_url($new); // already on the host of the site
        }

        return CanonicalHost::redirectTarget(
            home_url(),
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared
            isset($_SERVER['HTTP_HOST']) ? (string) wp_unslash($_SERVER['HTTP_HOST']) : '',
            Request::method(),
            Request::uri(),
            !empty($_SERVER['HTTP_X_FORWARDED_HOST']),
        );
    }
}
