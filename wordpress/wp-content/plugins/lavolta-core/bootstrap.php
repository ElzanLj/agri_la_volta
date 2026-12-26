<?php

/*
 * Loads the plugin code, with or without WordPress. Returns a function that builds the application:
 *
 *   $boot = require __DIR__ . '/bootstrap.php';
 *   $app  = $boot($envFile, $connect);   // both optional: a .env file (tests), how to open the database (WordPress)
 */

declare(strict_types=1);

// PSR-4 style autoloader: LaVolta\Foo\Bar -> src/Foo/Bar.php (no Composer in production).
spl_autoload_register(static function (string $class): void {
    $prefix = 'LaVolta\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

// PHPMailer: the copy shipped with WordPress (same files and require_once as WordPress itself uses).
// The tests run without WordPress and load the one of the project through Composer.
if (!class_exists(PHPMailer\PHPMailer\PHPMailer::class) && defined('ABSPATH') && defined('WPINC')) {
    require_once ABSPATH . WPINC . '/PHPMailer/PHPMailer.php';
    require_once ABSPATH . WPINC . '/PHPMailer/SMTP.php';
    require_once ABSPATH . WPINC . '/PHPMailer/Exception.php';
}

// The private storage of a WordPress site lives outside the plugin folder. Set on load: activation prepares the
// folder before anything builds the application.
if (defined('WP_CONTENT_DIR')) {
    LaVolta\Support\Paths::useStorage(WP_CONTENT_DIR . '/lavolta-storage');
}

return static function (?string $envFile = null, ?Closure $connect = null): LaVolta\App {
    $config = $envFile === null ? new LaVolta\Config([]) : LaVolta\Config::load($envFile);

    $logger = new LaVolta\Support\Logger(LaVolta\Support\Paths::storage('logs'));
    $app = new LaVolta\App($config, $logger, $connect);

    // The plugin never changes PHP's default time zone: it has its own.
    if (!LaVolta\Support\BusinessDay::useTimezone($config->string('LAVOLTA_TIMEZONE', LaVolta\Support\BusinessDay::DEFAULT_TIMEZONE))) {
        $logger->warning('LAVOLTA_TIMEZONE is not a time zone: Europe/Rome is used');
    }
    LaVolta\Support\Url::useBasePath($app->basePath());
    if (!$config->environmentIsRecognised()) {
        // The value itself is not logged; the site runs as production (see Config::environment()).
        $logger->warning('APP_ENV is not one of production, development, testing: treated as production');
    }

    return $app;
};
