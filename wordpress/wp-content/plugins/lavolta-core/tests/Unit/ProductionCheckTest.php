<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use LaVolta\Support\ProductionCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The judgement of Site Health "La Volta: produzione" (ported from app/Support/ProductionCheck). */
final class ProductionCheckTest extends TestCase
{
    /** @return array<string, mixed> a production site with everything in order */
    private static function facts(array $over = []): array
    {
        return $over + [
            'environment' => 'production', 'environment_recognised' => true,
            'php_version' => '8.2.0', 'extensions' => ['pdo_mysql', 'mbstring', 'openssl', 'fileinfo', 'gd', 'zip', 'Core'], 'webp' => true,
            'database_version' => '10.11.8-MariaDB-log',
            'errors_displayed' => false, 'debug_log_public' => false, 'secret_length' => 64,
            'mail_transport' => 'smtp', 'smtp_host' => true, 'smtp_encryption' => 'tls', 'smtp_credentials' => true,
            'mail_from' => true, 'mail_admin' => true,
            'queue_stalled' => 0, 'mail_cron_age' => 120, 'wp_cron_late' => 0,
            'site_timezone' => 'Europe/Rome', 'plugin_timezone' => 'Europe/Rome',
            'https' => true, 'hsts_max_age' => 600, 'updates_off' => false, 'file_edit_off' => true, 'proxy_suspected' => false,
        ];
    }

    public function testASiteInOrderIsGoodEverywhere(): void
    {
        foreach (ProductionCheck::run(self::facts()) as $id => $result) {
            self::assertSame(ProductionCheck::GOOD, $result['level'], $id);
            self::assertSame('ok', $result['code'], $id);
        }
    }

    /** @return array<string, array{array<string, mixed>, string, string, string}> facts, check, code, level in production */
    public static function problems(): array
    {
        $critical = ProductionCheck::CRITICAL;
        $note = ProductionCheck::RECOMMENDED;
        return [
            'environment' => [['environment' => 'development'], 'environment', 'not_production', $note],
            'environment typo' => [['environment_recognised' => false], 'environment', 'unrecognised', $note],
            'old php' => [['php_version' => '8.1.30'], 'php', 'old', $critical],
            'no gd' => [['extensions' => ['pdo_mysql', 'mbstring', 'openssl', 'fileinfo', 'zip']], 'extensions', 'missing', $critical],
            'no webp' => [['webp' => false], 'extensions', 'no_webp', $note],
            'no zip' => [['extensions' => ['pdo_mysql', 'mbstring', 'openssl', 'fileinfo', 'gd']], 'extensions', 'no_zip', $note],
            'old mariadb' => [['database_version' => '10.5.9-MariaDB'], 'database', 'old', $critical],
            'old mysql' => [['database_version' => '8.0.15'], 'database', 'old', $critical],
            'unknown database' => [['database_version' => null], 'database', 'unknown', $note],
            'errors on screen' => [['errors_displayed' => true], 'errors', 'displayed', $critical],
            'public log' => [['debug_log_public' => true], 'debug_log', 'public', $critical],
            'no secret' => [['secret_length' => 0], 'secret', 'missing', $note],
            'short secret' => [['secret_length' => 31], 'secret', 'short', $note],
            'log transport' => [['mail_transport' => 'log'], 'smtp', 'transport', $critical],
            'no smtp host' => [['smtp_host' => false], 'smtp', 'no_host', $critical],
            'smtp in clear' => [['smtp_encryption' => 'none'], 'smtp', 'no_encryption', $critical],
            'no credentials' => [['smtp_credentials' => false], 'smtp', 'no_credentials', $note],
            'no sender' => [['mail_from' => false], 'mail_addresses', 'from', $critical],
            'no manager' => [['mail_admin' => false], 'mail_addresses', 'admin', $critical],
            'no addresses' => [['mail_from' => false, 'mail_admin' => false], 'mail_addresses', 'both', $critical],
            'queue stalled' => [['queue_stalled' => 3], 'queue', 'stalled', $critical],
            'queue unreadable' => [['queue_stalled' => null], 'queue', 'unknown', $note],
            'cron never ran' => [['mail_cron_age' => null], 'mail_cron', 'never', $note],
            'cron stopped' => [['mail_cron_age' => 7201], 'mail_cron', 'late', $note],
            'wp cron late' => [['wp_cron_late' => 90000], 'wp_cron', 'late', $note],
            'time zone' => [['site_timezone' => '+00:00'], 'timezone', 'differs', $note],
            'no https' => [['https' => false], 'https', 'no_https', $critical],
            'no hsts' => [['hsts_max_age' => 0], 'hsts', 'off', $note],
            'no updates' => [['updates_off' => true], 'updates', 'off', $note],
            'file editor' => [['file_edit_off' => false], 'file_edit', 'allowed', $note],
            'behind a proxy' => [['proxy_suspected' => true], 'visitor_address', 'proxy', $note],
        ];
    }

    /** @param array<string, mixed> $over */
    #[DataProvider('problems')]
    public function testEachProblemIsFoundAndOnlyProductionMakesItCritical(array $over, string $check, string $code, string $level): void
    {
        $result = ProductionCheck::run(self::facts($over))[$check];
        self::assertSame([$code, $level], [$result['code'], $result['level']]);

        $elsewhere = ProductionCheck::run(self::facts($over + ['environment' => 'testing']))[$check];
        self::assertNotSame(ProductionCheck::CRITICAL, $elsewhere['level'], 'nothing is critical outside production');
    }

    public function testNothingElseChangesWhenOneThingIsWrong(): void
    {
        $results = ProductionCheck::run(self::facts(['smtp_host' => false]));

        self::assertSame(['smtp'], array_keys(array_filter($results, static fn (array $r): bool => $r['level'] !== ProductionCheck::GOOD)));
    }

    public function testTheOldMariaDbPrefixIsNotReadAsTheVersion(): void
    {
        $results = ProductionCheck::run(self::facts(['database_version' => '5.5.5-10.6.18-MariaDB']));

        self::assertSame(['good', ['MariaDB 10.6.18']], [$results['database']['level'], $results['database']['args']]);
    }

    public function testAProxyIsSuspectedOnlyFromAPrivateAddressThatForwards(): void
    {
        self::assertTrue(ProductionCheck::proxySuspected(['REMOTE_ADDR' => '10.0.0.2', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9']));
        self::assertTrue(ProductionCheck::proxySuspected(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REAL_IP' => '']));
        self::assertFalse(ProductionCheck::proxySuspected(['REMOTE_ADDR' => '10.0.0.2']), 'a local network without a proxy');
        self::assertFalse(ProductionCheck::proxySuspected(['REMOTE_ADDR' => '93.184.216.34', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4']), 'written by the visitor');
        self::assertFalse(ProductionCheck::proxySuspected([]));
    }
}
