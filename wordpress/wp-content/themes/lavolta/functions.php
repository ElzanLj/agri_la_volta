<?php
/**
 * La Volta theme. Presentation only: addresses, language, status, headers and data come from the plugin
 * La Volta Core. One stylesheet and one deferred script (assets/site.js), both of the theme.
 */

defined('ABSPATH') || exit;

// Without the plugin the templates cannot work: a short "back soon" page instead of a fatal error.
if (!class_exists('LaVolta\\Wp\\Plugin')) {
    add_action('template_redirect', static function (): void {
        status_header(503);
        nocache_headers();
        header('Retry-After: 120');
        header('X-Robots-Tag: noindex');
        header('Content-Type: text/html; charset=UTF-8');
        echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><title>Agriturismo La Volta</title></head>'
            . '<body><h1>' . esc_html__('Torniamo presto', 'lavolta') . '</h1></body></html>';
        exit;
    }, 0);
    return;
}

add_action('after_setup_theme', static function (): void {
    add_theme_support('title-tag');
    add_theme_support('html5', ['search-form', 'gallery', 'caption', 'style', 'script']);
});

// The pages have no blocks: the styles WordPress prints for them (tens of kilobytes) are left out.
remove_action('wp_enqueue_scripts', 'wp_enqueue_global_styles');
remove_action('wp_footer', 'wp_enqueue_global_styles', 1);
remove_action('wp_enqueue_scripts', 'wp_enqueue_classic_theme_styles');
add_filter('wp_img_tag_add_auto_sizes', '__return_false');

add_action('wp_enqueue_scripts', static function (): void {
    wp_dequeue_style('wp-block-library');
    wp_enqueue_style('lavolta', get_theme_file_uri('assets/site.css'), [], (string) filemtime(get_theme_file_path('assets/site.css')));
    wp_enqueue_script('lavolta', get_theme_file_uri('assets/site.js'), [], (string) filemtime(get_theme_file_path('assets/site.js')), ['strategy' => 'defer', 'in_footer' => true]);
}, 100);
