<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use LaVolta\Database\Connection;
use LaVolta\Site\Seo;
use LaVolta\Wp\Plugin;
use Throwable;

defined('ABSPATH') || exit;

/** robots.txt and /sitemap.xml, from the URL table and the active apartments. */
final class SeoEndpoints
{
    private const CACHE = 'Cache-Control: public, max-age=3600';

    public static function register(): void
    {
        add_filter('robots_txt', [self::class, 'robots'], 99, 2);
    }

    /** Set before WordPress answers: a HEAD request ends before the text, and its filter, are reached. */
    public static function robotsHeaders(): void
    {
        header('Content-Type: text/plain; charset=utf-8');
        header(self::CACHE);
    }

    /** Replaces the text of WordPress. A site hidden from search engines ("blog_public" off) is closed altogether. */
    public static function robots(string $output, $public): string
    {
        if (!$public) {
            return "User-agent: *\nDisallow: /\n";
        }
        $home = untrailingslashit(home_url());
        $prefix = (string) wp_parse_url($home, PHP_URL_PATH);
        $admin = 'Disallow: ' . $prefix . "/wp-admin/\nAllow: " . $prefix . '/wp-admin/admin-ajax.php';
        // Inside the group of "User-agent", before the empty line and the address of the sitemap.
        return str_replace("\n\nSitemap:", "\n" . $admin . "\n\nSitemap:", Seo::robots($home, $prefix));
    }

    public static function sitemap(): void
    {
        try {
            $xml = Seo::sitemap(Plugin::app()->db(), untrailingslashit(home_url()));
        } catch (Throwable $e) {
            if (!Connection::isUnavailable($e)) {
                throw $e;
            }
            Headers::unavailable();
            exit;
        }
        status_header(200);
        header('Content-Type: application/xml; charset=UTF-8');
        header(self::CACHE);
        echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML escaped by Seo
        exit;
    }
}
