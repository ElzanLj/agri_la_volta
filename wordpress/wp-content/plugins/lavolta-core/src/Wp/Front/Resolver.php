<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use LaVolta\Database\Connection;
use LaVolta\Site\Locale;
use LaVolta\Site\Routes;
use LaVolta\Wp\Plugin;
use Throwable;
use WP_Query;

defined('ABSPATH') || exit;

/**
 * Decides what a public address answers. Only the addresses of Routes::PATHS, robots.txt and the sitemap pass:
 * everything else WordPress could show (feeds, search, archives, articles, other pages, attachments, "?p=") is 404.
 */
final class Resolver
{
    /** Route of this request, null when it is not found. */
    private static ?string $route = null;

    private static int $status = 200;

    public static function register(): void
    {
        add_filter('posts_pre_query', [self::class, 'noPosts'], 10, 2);
        add_action('template_redirect', [self::class, 'run'], 2);
        add_filter('template_include', [self::class, 'template'], 99);
    }

    public static function route(): ?string
    {
        return self::$route;
    }

    public static function status(): int
    {
        return self::$status;
    }

    /**
     * The routes of the plugin have no posts of their own: WordPress must not read the latest ones.
     *
     * @param mixed $posts
     * @return mixed
     */
    public static function noPosts($posts, WP_Query $query)
    {
        return $query->is_main_query() && (string) $query->get('lavolta_route') !== '' ? [] : $posts;
    }

    public static function run(): void
    {
        if (is_robots()) {
            if (!Request::isRead()) {
                self::methodNotAllowed(Locale::fromPath(Request::path()), null);
                return;
            }
            SeoEndpoints::robotsHeaders();
            return;
        }
        $path = Request::path();
        $virtual = (string) get_query_var('lavolta_route');
        $key = null;
        $locale = Locale::fromPath($path);
        $slug = '';

        if ($virtual === 'sitemap' && $path === '/sitemap.xml') {
            if (!Request::isRead()) {
                self::methodNotAllowed('it', null);
                return;
            }
            SeoEndpoints::sitemap();
        } elseif ($virtual !== '' && $virtual !== 'sitemap') {
            $key = isset(Routes::PATHS[$virtual]) ? $virtual : null;
            $locale = (string) get_query_var('lavolta_locale') === 'en' ? 'en' : 'it';
            $slug = (string) get_query_var('lavolta_slug');
        } elseif (is_page()) {
            $page = Pages::definitionFor((int) get_queried_object_id());
            if ($page !== null) {
                [$key, $locale] = [$page['key'], $page['locale']];
            }
        }

        // The address must be exactly the one of the table: "/?page_id=", "/contatti/2" and the like are not.
        // The request steps after the first one have no handler yet.
        if ($key === null || rawurldecode($path) !== rawurldecode(Routes::path($key, $locale, $slug === '' ? [] : ['slug' => $slug]))
            || str_starts_with($key, 'request.')) {
            self::setLocale(Locale::fromPath($path));
            self::notFound();
            return;
        }
        self::setLocale($locale);

        if (!Request::isRead()) {
            self::methodNotAllowed($locale, $key);
            return;
        }

        // Everything the page shows is read now: an outage of the database must be known before the output.
        try {
            $found = ViewData::load($key, $locale, $slug);
        } catch (Throwable $e) {
            if (!Connection::isUnavailable($e)) {
                throw $e;
            }
            Plugin::app()->logger->warning('Database unavailable', ['exception' => $e]);
            if ($virtual !== '') {
                self::virtualPage();
            }
            self::$route = $key;
            self::$status = 503;
            Headers::unavailable();
            return;
        }
        if (!$found) {
            self::notFound();
            return;
        }

        self::$route = $key;
        if ($virtual !== '') {
            self::virtualPage();
            status_header(200);
        }
        if ($key === 'request') {
            Headers::private();
        }
    }

    public static function template(string $template): string
    {
        $name = match (true) {
            self::$status === 405, self::$status === 503 => 'index.php',
            self::$route === 'apartment' => 'apartment.php',
            self::$route === 'request' => 'request.php',
            default => null,
        };
        if ($name === null) {
            return $template;
        }
        $found = locate_template([$name, 'index.php']);
        return $found !== '' ? $found : $template;
    }

    private static function setLocale(string $locale): void
    {
        Locale::set($locale);
        if ($locale === 'en') {
            switch_to_locale('en_US'); // strings of WordPress itself; the public texts come from content/en.php
        }
    }

    private static function methodNotAllowed(string $locale, ?string $route): void
    {
        global $wp_query;
        self::setLocale($locale);
        $wp_query->is_robots = false; // else WordPress prints robots.txt whatever the status
        self::$route = $route;
        self::$status = 405;
        status_header(405);
        header('Allow: GET, HEAD');
        Headers::private();
    }

    private static function virtualPage(): void
    {
        global $wp_query;
        $wp_query->is_home = false;
        $wp_query->is_404 = false;
    }

    private static function notFound(): void
    {
        global $wp_query;
        self::$route = null;
        self::$status = 404;
        $wp_query->set_404();
        $wp_query->is_feed = false; // set_404() keeps it, and the feed would be printed anyway
        status_header(404);
        header_remove('Last-Modified');
        header_remove('ETag');
        header('Content-Type: text/html; charset=UTF-8');
        Headers::private();
    }
}
