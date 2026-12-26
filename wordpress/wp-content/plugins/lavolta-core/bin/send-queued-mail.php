<?php
/*
 * Sends the e-mails waiting in the queue (new, or failed and due for a retry). For the system cron of hosting
 * without WP-CLI; with WP-CLI use "wp lavolta mail:send".
 *
 *   php wp-content/plugins/lavolta-core/bin/send-queued-mail.php [--limit=20]
 */

if (PHP_SAPI !== 'cli') {
    if (isset($_SERVER['REQUEST_METHOD'])) {
        http_response_code(404);
        exit;
    }
    // No web request: a cron that runs the CGI binary. Say so, instead of ending in silence with success.
    // (STDERR, the constant, only exists in the command line version.)
    file_put_contents('php://stderr', "Non eseguito: serve il PHP da riga di comando (php-cli), non quello CGI. Indicare nel cron il percorso del binario CLI.\n");
    exit(1);
}

// Loads WordPress and leaves no variable behind in its global scope.
$lavolta_wp_load = (static function (): ?string {
    for ($dir = __DIR__; $dir !== dirname($dir); $dir = dirname($dir)) {
        if (is_file($dir . '/wp-load.php')) {
            return $dir . '/wp-load.php';
        }
    }
    return null;
})();
if ($lavolta_wp_load === null) {
    fwrite(STDERR, "wp-load.php non trovato risalendo le cartelle.\n");
    exit(1);
}
define('WP_USE_THEMES', false);
require $lavolta_wp_load;

if (!class_exists(LaVolta\Wp\Plugin::class)) {
    fwrite(STDERR, "Il plugin La Volta non è attivo.\n");
    exit(1);
}

$lavolta_limit = 20;
foreach (array_slice($argv, 1) as $lavolta_argument) {
    if (preg_match('/^--limit=(\d{1,3})\z/', $lavolta_argument, $lavolta_match) === 1) {
        $lavolta_limit = (int) $lavolta_match[1];
    }
}
echo LaVolta\Wp\Mail\QueueRunner::run($lavolta_limit), "\n";
