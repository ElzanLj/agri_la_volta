<?php

declare(strict_types=1);

namespace App\Database;

use App\Config;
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

    public static function connect(Config $config): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $config->string('DB_HOST', 'localhost'),
            $config->int('DB_PORT', 3306),
            $config->string('DB_NAME'),
        );

        $pdo = new PDO($dsn, $config->string('DB_USER'), $config->string('DB_PASSWORD'), [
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
