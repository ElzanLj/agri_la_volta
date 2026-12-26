<?php

declare(strict_types=1);

/* HTTP tests: they run in the "wptests" container and talk to the "wordpress-test" site. */

$plugin = dirname(__DIR__, 2);
require dirname($plugin, 4) . '/vendor/autoload.php';
require $plugin . '/bootstrap.php';

date_default_timezone_set('UTC');

spl_autoload_register(static function (string $class): void {
    $prefix = 'LaVolta\\Tests\\';
    if (str_starts_with($class, $prefix)) {
        $file = dirname(__DIR__) . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

if (!str_ends_with((string) getenv('WORDPRESS_DB_NAME'), '_test') || getenv('WORDPRESS_TABLE_PREFIX') !== 'wph_') {
    fwrite(STDERR, "Refusing to run: not the test site (database ending with _test, prefix wph_).\n");
    exit(1);
}
