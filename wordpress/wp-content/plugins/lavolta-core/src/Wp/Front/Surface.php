<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use WP_Error;

defined('ABSPATH') || exit;

/** Features of WordPress the site does not use. What still has an address answers 404 through the Resolver. */
final class Surface
{
    public static function register(): void
    {
        // The Resolver and the Redirects decide: WordPress must not correct or guess addresses.
        remove_action('template_redirect', 'redirect_canonical');
        add_filter('do_redirect_guess_404_permalink', '__return_false');
        add_filter('pre_option_permalink_structure', static fn (): string => '/%postname%');
        add_filter('pre_option_wp_attachment_pages_enabled', static fn (): string => '0');

        // Head, headers and footer.
        foreach (['feed_links' => 2, 'feed_links_extra' => 3, 'rsd_link' => 10, 'wp_generator' => 10, 'wp_shortlink_wp_head' => 10,
            'rest_output_link_wp_head' => 10, 'adjacent_posts_rel_link_wp_head' => 10, 'rel_canonical' => 10, 'wp_resource_hints' => 2,
            'wp_oembed_add_host_js' => 10, 'print_emoji_detection_script' => 7] as $function => $priority) {
            remove_action('wp_head', $function, $priority);
        }
        remove_action('wp_head', 'wp_oembed_add_discovery_links', 4);
        remove_action('wp_head', 'wp_oembed_add_discovery_links');
        remove_action('wp_enqueue_scripts', 'wp_enqueue_emoji_styles');
        remove_action('wp_print_styles', 'print_emoji_styles');
        remove_action('template_redirect', 'rest_output_link_header', 11);
        remove_action('template_redirect', 'wp_shortlink_header', 11);
        add_filter('wp_speculation_rules_configuration', '__return_null');
        add_filter('wp_sitemaps_enabled', '__return_false');

        // oEmbed: no embed view either, it would print a title and an excerpt as stored.
        remove_action('rest_api_init', 'wp_oembed_register_route');
        add_filter('request', static function (array $vars): array {
            unset($vars['embed']);
            return $vars;
        });

        // Comments and trackbacks.
        add_filter('comments_open', '__return_false', 99);
        add_filter('pings_open', '__return_false', 99);
        add_action('pre_comment_on_post', static function (): void {
            wp_die(esc_html__('I commenti sono chiusi.', 'lavolta'), '', ['response' => 403]);
        });
        add_action('init', [self::class, 'removeCommentSupport'], 99);
        add_action('admin_menu', [self::class, 'hideMenus'], 999);

        // Toolbar on the site and Customizer.
        add_filter('show_admin_bar', '__return_false');
        add_filter('map_meta_cap', static fn (array $caps, string $cap): array => $cap === 'customize' ? ['do_not_allow'] : $caps, 10, 2);

        // After the cookie check (priority 100), which sets the user.
        add_filter('rest_authentication_errors', [self::class, 'closeRestToVisitors'], 101);
    }

    public static function removeCommentSupport(): void
    {
        foreach (get_post_types() as $type) {
            remove_post_type_support($type, 'comments');
            remove_post_type_support($type, 'trackbacks');
        }
    }

    public static function hideMenus(): void
    {
        remove_menu_page('edit.php');
        remove_menu_page('edit-comments.php');
    }

    /**
     * @param mixed $result
     * @return mixed
     */
    public static function closeRestToVisitors($result)
    {
        if (is_wp_error($result) || is_user_logged_in()) {
            return $result;
        }
        return new WP_Error('rest_not_logged_in', __('Accesso richiesto.', 'lavolta'), ['status' => 401]);
    }
}
