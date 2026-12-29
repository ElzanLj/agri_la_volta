<?php

declare(strict_types=1);

namespace LaVolta\Support;

/**
 * Judges whether an installation is ready for production, from facts that somebody else collects (see
 * src/Wp/ProductionFacts). No WordPress, no database, no network: the facts say what is there, never the value of
 * a secret. The words shown to the manager are in src/Wp/ProductionMessages: here only codes.
 *
 * Each result is good, recommended (should be fixed) or critical (must be fixed before the site is online). Outside
 * production nothing is critical: the same things are then only worth knowing.
 */
final class ProductionCheck
{
    public const GOOD = 'good';
    public const RECOMMENDED = 'recommended';
    public const CRITICAL = 'critical';

    public const PHP_MINIMUM = '8.2.0';
    public const MARIADB_MINIMUM = '10.6';
    /** Older versions of MySQL accept the CHECK constraints and ignore them. */
    public const MYSQL_MINIMUM = '8.0.16';
    public const SECRET_MINIMUM = 32;
    public const QUEUE_STALLED_MINUTES = 30;
    public const CRON_LATE_SECONDS = 3600;

    public const REQUIRED_EXTENSIONS = ['pdo_mysql', 'mbstring', 'openssl', 'fileinfo', 'gd'];

    /**
     * @param array{
     *     environment: string, environment_recognised: bool,
     *     php_version: string, extensions: list<string>, webp: bool,
     *     database_version: ?string,
     *     errors_displayed: bool, debug_log_public: bool,
     *     secret_length: int,
     *     mail_transport: string, smtp_host: bool, smtp_encryption: string, smtp_credentials: bool,
     *     mail_from: bool, mail_admin: bool,
     *     queue_stalled: ?int, mail_cron_age: ?int, wp_cron_late: int,
     *     site_timezone: string, plugin_timezone: string,
     *     https: bool, hsts_max_age: int,
     *     updates_off: bool, file_edit_off: bool,
     *     proxy_suspected: bool
     * } $facts
     * @return array<string, array{level: string, code: string, args: list<string>}> check id => result
     */
    public static function run(array $facts): array
    {
        $production = $facts['environment'] === 'production';
        $serious = $production ? self::CRITICAL : self::RECOMMENDED;
        $good = static fn (string $code = 'ok', string ...$args): array => ['level' => self::GOOD, 'code' => $code, 'args' => array_values($args)];
        $bad = static fn (string $level, string $code, string ...$args): array => ['level' => $level, 'code' => $code, 'args' => array_values($args)];
        // Critical in production, a note elsewhere.
        $must = static fn (bool $ok, string $code, string ...$args): array => $ok ? $good('ok', ...$args) : $bad($serious, $code, ...$args);
        $should = static fn (bool $ok, string $code, string ...$args): array => $ok ? $good('ok', ...$args) : $bad(self::RECOMMENDED, $code, ...$args);

        $results = [];
        $results['environment'] = !$facts['environment_recognised']
            ? $bad(self::RECOMMENDED, 'unrecognised')
            : ($production ? $good() : $bad(self::RECOMMENDED, 'not_production', $facts['environment']));

        $results['php'] = $must(version_compare($facts['php_version'], self::PHP_MINIMUM, '>='), 'old', $facts['php_version']);

        $loaded = array_map('strtolower', $facts['extensions']);
        $missing = array_values(array_diff(self::REQUIRED_EXTENSIONS, $loaded));
        $results['extensions'] = match (true) {
            $missing !== [] => $bad($serious, 'missing', implode(', ', $missing)),
            !$facts['webp'] => $bad(self::RECOMMENDED, 'no_webp'),
            !in_array('zip', $loaded, true) => $bad(self::RECOMMENDED, 'no_zip'),
            default => $good(),
        };

        $results['database'] = self::database($facts['database_version'], $serious);
        $results['errors'] = $must(!$facts['errors_displayed'], 'displayed');
        $results['debug_log'] = $must(!$facts['debug_log_public'], 'public');
        $results['secret'] = $should($facts['secret_length'] >= self::SECRET_MINIMUM, $facts['secret_length'] === 0 ? 'missing' : 'short');

        $results['smtp'] = match (true) {
            $facts['mail_transport'] !== 'smtp' => $bad($serious, 'transport'),
            !$facts['smtp_host'] => $bad($serious, 'no_host'),
            !in_array($facts['smtp_encryption'], ['tls', 'ssl'], true) => $bad($serious, 'no_encryption'),
            !$facts['smtp_credentials'] => $bad(self::RECOMMENDED, 'no_credentials'),
            default => $good(),
        };
        $results['mail_addresses'] = match (true) {
            !$facts['mail_from'] && !$facts['mail_admin'] => $bad($serious, 'both'),
            !$facts['mail_from'] => $bad($serious, 'from'),
            !$facts['mail_admin'] => $bad($serious, 'admin'),
            default => $good(),
        };

        $results['queue'] = match (true) {
            $facts['queue_stalled'] === null => $bad(self::RECOMMENDED, 'unknown'),
            $facts['queue_stalled'] > 0 => $bad($serious, 'stalled', (string) $facts['queue_stalled']),
            default => $good(),
        };
        $results['mail_cron'] = match (true) {
            $facts['mail_cron_age'] === null => $bad(self::RECOMMENDED, 'never'),
            $facts['mail_cron_age'] > self::CRON_LATE_SECONDS => $bad(self::RECOMMENDED, 'late', (string) intdiv($facts['mail_cron_age'], 3600)),
            default => $good(),
        };
        $results['wp_cron'] = $should($facts['wp_cron_late'] <= self::CRON_LATE_SECONDS, 'late', (string) intdiv(max(0, $facts['wp_cron_late']), 3600));

        $results['timezone'] = $should($facts['site_timezone'] === $facts['plugin_timezone'], 'differs', $facts['site_timezone'], $facts['plugin_timezone']);
        $results['https'] = $must($facts['https'], 'no_https');
        $results['hsts'] = $should($facts['hsts_max_age'] > 0, 'off');
        $results['updates'] = $should(!$facts['updates_off'], 'off');
        $results['file_edit'] = $should($facts['file_edit_off'], 'allowed');
        $results['visitor_address'] = $should(!$facts['proxy_suspected'], 'proxy');

        return $results;
    }

    /** @return array{level: string, code: string, args: list<string>} */
    private static function database(?string $version, string $serious): array
    {
        // MariaDB may announce itself as "5.5.5-10.11.8-MariaDB": the first number is only for old clients.
        $text = (string) preg_replace('/^5\.5\.5-/', '', (string) $version);
        if (preg_match('/^\d+\.\d+(?:\.\d+)?/', $text, $m) !== 1) {
            return ['level' => self::RECOMMENDED, 'code' => 'unknown', 'args' => []];
        }
        $maria = stripos($text, 'mariadb') !== false;
        $name = ($maria ? 'MariaDB ' : 'MySQL ') . $m[0];
        return version_compare($m[0], $maria ? self::MARIADB_MINIMUM : self::MYSQL_MINIMUM, '>=')
            ? ['level' => self::GOOD, 'code' => 'ok', 'args' => [$name]]
            : ['level' => $serious, 'code' => 'old', 'args' => [$name]];
    }

    /**
     * True when the address of the connection is a private one and the request carries the headers a proxy adds:
     * the limits on the access and on the form would then count every visitor together. Only the PRESENCE of the
     * headers is looked at: their content is written by whoever sends the request.
     *
     * @param array<string, mixed> $server
     */
    public static function proxySuspected(array $server): bool
    {
        $address = is_string($server['REMOTE_ADDR'] ?? null) ? $server['REMOTE_ADDR'] : '';
        if ($address === '' || filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
            return false;
        }
        foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'HTTP_CF_CONNECTING_IP', 'HTTP_FORWARDED'] as $header) {
            if (isset($server[$header])) {
                return true;
            }
        }
        return false;
    }
}
