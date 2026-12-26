<?php

declare(strict_types=1);

namespace LaVolta\Wp\Auth;

use WP_Error;
use WP_REST_Request;

/**
 * Doors of WordPress that the site does not use: registration, XML-RPC, application passwords, and the ways
 * of listing users.
 */
final class Hardening
{
    public static function register(): void
    {
        add_filter('pre_option_users_can_register', static fn (): string => '0');
        add_action('init', [self::class, 'refuseXmlRpc'], 0);
        add_filter('xmlrpc_enabled', '__return_false');
        add_filter('xmlrpc_methods', '__return_empty_array');
        add_filter('wp_headers', static function (array $headers): array {
            unset($headers['X-Pingback']);
            return $headers;
        });
        add_filter('wp_is_application_passwords_available', '__return_false');
        add_filter('rest_pre_dispatch', [self::class, 'hideRestUsers'], 10, 3);
        add_action('template_redirect', [self::class, 'hideAuthors'], 1);
        add_filter('wp_sitemaps_add_provider', static fn ($provider, string $name) => $name === 'users' ? false : $provider, 10, 2);
        // The feeds print the author's public name, which may still be the name used to sign in.
        add_filter('the_author', static fn ($name) => is_feed() ? get_bloginfo('name') : $name);
        add_filter('oembed_response_data', static function (array $data): array {
            unset($data['author_name'], $data['author_url']);
            return $data;
        });
    }

    public static function refuseXmlRpc(): void
    {
        if (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) {
            status_header(403);
            exit;
        }
    }

    /**
     * @param mixed $result
     * @return mixed
     */
    public static function hideRestUsers($result, $server, WP_REST_Request $request)
    {
        // Routes are matched without regard to case.
        if (preg_match('#^/wp/v2/users(/|$)#i', $request->get_route()) === 1 && !current_user_can('list_users')) {
            return new WP_Error('rest_no_route', __('Nessuna risorsa a questo indirizzo.', 'lavolta'), ['status' => 404]);
        }
        return $result;
    }

    public static function hideAuthors(): void
    {
        global $wp_query;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (!isset($_GET['author']) && !is_author()) {
            return;
        }
        $wp_query->set_404();
        status_header(404);
        nocache_headers();
        remove_action('template_redirect', 'redirect_canonical');
    }
}
