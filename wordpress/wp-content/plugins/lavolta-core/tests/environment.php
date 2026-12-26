<?php

declare(strict_types=1);

/*
 * Common setup of tests/bootstrap.php and tests/prepare-db.php: a dedicated database whose name ends with
 * "_test", the prefix "wpt_", and the .env file of the project for host and credentials.
 */

// The vendor/ folder of the project has PHPUnit and PHPMailer.
$root = dirname(__DIR__, 5);
require $root . '/vendor/autoload.php';

// Like WordPress, which forces PHP to UTC: "today" must come from the plugin's own time zone.
date_default_timezone_set('UTC');

putenv('APP_ENV=development');
putenv('DB_NAME=' . (getenv('LAVOLTA_TEST_DB_NAME') ?: 'agriturismo_wp_test'));
putenv('LAVOLTA_TABLE_PREFIX=wpt_');

spl_autoload_register(static function (string $class): void {
    $prefix = 'LaVolta\\Tests\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

$boot = require dirname(__DIR__) . '/bootstrap.php';
$app = $boot(getenv('LAVOLTA_ENV_FILE') ?: $root . '/.env');

if (!str_ends_with($app->config->string('DB_NAME'), '_test')) {
    fwrite(STDERR, "Refusing to run: DB_NAME must end with _test.\n");
    exit(1);
}

LaVolta\Support\Paths::prepareStorage();

return $app;
