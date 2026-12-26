<?php

declare(strict_types=1);

namespace LaVolta\Database;

use LaVolta\Config;
use PDO;

final class Connection
{
    /**
     * MySQL/MariaDB error numbers that mean "the database cannot be reached right now" (an outage that may pass):
     * 1040 too many connections, 1129 host temporarily blocked, 2002/2003 cannot connect (socket/TCP),
     * 2006 server has gone away, 2013 connection lost.
     *
     * NOT in the list: 1044/1045 access denied, 1049 unknown database, 1130 host not allowed (a wrong configuration
     * the owner must fix: it stays a logged 500, not a "come back later"), and every error of a query (a bug).
     */
    private const UNAVAILABLE_CODES = [1040, 1129, 2002, 2003, 2006, 2013];

    /** True when the exception (or one it wraps) is a failure to reach the database: the public pages then answer 503. */
    public static function isUnavailable(\Throwable $e): bool
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            if ($current instanceof \PDOException) {
                $code = (int) ($current->errorInfo[1] ?? $current->getCode());
                if (in_array($code, self::UNAVAILABLE_CODES, true)) {
                    return true;
                }
            }
        }
        return false;
    }

    /** Connection from the plugin configuration: tests and scripts that run without WordPress. */
    public static function fromConfig(Config $config): PrefixedPdo
    {
        return self::open(
            sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
                $config->string('DB_HOST', 'localhost'),
                $config->int('DB_PORT', 3306),
                $config->string('DB_NAME'),
            ),
            $config->string('DB_USER'),
            $config->string('DB_PASSWORD'),
            $config->string('LAVOLTA_TABLE_PREFIX', 'wp_'),
        );
    }

    /**
     * Connection to the WordPress database, with the constants of wp-config.php.
     *
     * @param array{0: string, 1: ?int, 2: ?string}|false $address DB_HOST as split by $wpdb->parse_db_host()
     *        (host, port, socket). The caller in src/Wp passes it, so this class never touches WordPress.
     */
    public static function fromWpConfig(array|false $address, string $prefix): PrefixedPdo
    {
        [$host, $port, $socket] = $address === false ? [(string) DB_HOST, null, null] : $address;

        if ($socket !== null && $socket !== '') {
            $dsn = 'mysql:unix_socket=' . $socket;
        } else {
            $dsn = 'mysql:host=' . ($host === '' ? 'localhost' : $host) . ($port ? ';port=' . (int) $port : '');
        }
        // Like WordPress: an old wp-config.php that says "utf8" still gets the complete UTF-8 (the tables are utf8mb4).
        $charset = defined('DB_CHARSET') ? (string) DB_CHARSET : '';
        if ($charset === '' || $charset === 'utf8') {
            $charset = 'utf8mb4';
        }

        return self::open($dsn . ';dbname=' . DB_NAME . ';charset=' . $charset, (string) DB_USER, (string) DB_PASSWORD, $prefix);
    }

    private static function open(string $dsn, string $user, string $password, string $prefix): PrefixedPdo
    {
        $pdo = new PrefixedPdo($prefix, $dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        // DATETIME values are stored in UTC; DATE values (stay dates) carry no time zone.
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");

        return $pdo;
    }
}
