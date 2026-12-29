<?php
/*
 * La Volta: WordPress drop-in shown while the site is being updated (a ".maintenance" file, written by WordPress
 * during updates). It must be copied to wp-content/maintenance.php (and copied again when it changes: Site Health
 * checks it). Same page, headers and contacts as the one without database; nothing of the plugin but its
 * bootstrap is used. This file must stay readable by an old PHP.
 */

defined('ABSPATH') || exit;

call_user_func(static function () {
    // A command line (cron, WP-CLI) must see a failure, not a page.
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "Sito in manutenzione.\n");
        exit(1);
    }

    try {
        $plugin = (defined('WP_PLUGIN_DIR') ? WP_PLUGIN_DIR : WP_CONTENT_DIR . '/plugins') . '/lavolta-core';
        if (PHP_VERSION_ID < 80200 || !is_file($plugin . '/bootstrap.php')) {
            throw new RuntimeException('La Volta Core is not available');
        }
        require_once $plugin . '/bootstrap.php';

        $config = new LaVolta\Config(array());
        $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
        $script = isset($_SERVER['SCRIPT_NAME']) ? (string) $_SERVER['SCRIPT_NAME'] : '/index.php';
        $locale = LaVolta\Site\UnavailablePage::locale($uri, $script);
        $html = LaVolta\Site\UnavailablePage::html($locale, LaVolta\Site\UnavailablePage::contacts($config, $locale));
        $headers = LaVolta\Site\UnavailablePage::headers($config, function_exists('is_ssl') && is_ssl());
    } catch (Throwable $e) {
        error_log('La Volta maintenance.php: ' . get_class($e));
        $html = 'Servizio temporaneamente non disponibile.';
        $headers = array('Content-Type' => 'text/plain; charset=UTF-8', 'Retry-After' => '120', 'Cache-Control' => 'no-store, max-age=0', 'X-Robots-Tag' => 'noindex');
    }

    if (!headers_sent()) {
        http_response_code(503);
        header_remove('X-Powered-By');
        header_remove('Expires');
        foreach ($headers as $name => $value) {
            header($name . ': ' . $value);
        }
    }
    echo $html;
});
