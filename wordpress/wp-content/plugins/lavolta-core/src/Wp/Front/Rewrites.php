<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use LaVolta\Site\Locale;
use LaVolta\Site\Routes;

defined('ABSPATH') || exit;

/**
 * The addresses that are not WordPress pages (apartment, request steps, sitemap), generated from Routes::PATHS.
 * The rules are written again only on activation or when VERSION changes, never on every request.
 */
final class Rewrites
{
    /** Change it when the rules change. */
    public const VERSION = '2';

    public const OPTION = 'lavolta_rewrite_version';

    public static function register(): void
    {
        add_filter('query_vars', static fn (array $vars): array => array_merge($vars, ['lavolta_route', 'lavolta_locale', 'lavolta_slug']));
        add_action('init', [self::class, 'rules']);
        add_action('init', [self::class, 'flushWhenChanged'], 99);
    }

    public static function rules(): void
    {
        foreach (Routes::PATHS as $key => $paths) {
            if ($key !== 'apartment' && $key !== 'request' && !str_starts_with($key, 'request.') && !str_starts_with($key, 'contact.')) {
                continue;
            }
            foreach ($paths as $locale => $path) {
                if (!in_array($locale, Locale::SUPPORTED, true)) {
                    continue;
                }
                $regex = str_replace('\{slug\}', '([^/]+)', preg_quote(ltrim($path, '/'), '#'));
                $query = 'index.php?lavolta_route=' . $key . '&lavolta_locale=' . $locale
                    . (str_contains($path, '{slug}') ? '&lavolta_slug=$matches[1]' : '');
                add_rewrite_rule('^' . $regex . '/?$', $query, 'top');
            }
        }
        add_rewrite_rule('^sitemap\.xml$', 'index.php?lavolta_route=sitemap', 'top');
    }

    public static function flushWhenChanged(): void
    {
        if (get_option(self::OPTION) === self::VERSION) {
            return;
        }
        flush_rewrite_rules(false);
        update_option(self::OPTION, self::VERSION);
    }

    /** On activation "init" has already run: the next request writes the rules. */
    public static function forget(): void
    {
        delete_option(self::OPTION);
    }
}
