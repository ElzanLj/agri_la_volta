<?php

declare(strict_types=1);

namespace LaVolta\Tests\Integration;

use LaVolta\Tests\Support\DatabaseTestCase;

/** prepare(), query() and exec() expand the statement; bound values are never touched. */
final class PrefixedPdoTest extends DatabaseTestCase
{
    public function testQueryExecAndPrepareUseThePrefix(): void
    {
        self::assertSame(6, (int) $this->db->query('SELECT COUNT(*) FROM {{apartments}}')->fetchColumn());
        self::assertSame(6, (int) $this->db->query('SELECT COUNT(*) FROM wpt_lavolta_apartments')->fetchColumn());
        self::assertSame(6, $this->db->exec('UPDATE {{apartments}} SET sort_order = sort_order + 1'));
    }

    public function testAPlaceholderInABoundValueIsStoredAsTyped(): void
    {
        $text = 'Ciao {{bookings}} e {{_}} e {{nessuna}}';
        $this->db->prepare('UPDATE {{apartments}} SET managing_agency = ? WHERE slug = ?')->execute([$text, 'rosa']);

        self::assertSame($text, $this->scalar('SELECT managing_agency FROM {{apartments}} WHERE slug = ?', ['rosa']));
    }

    public function testTheConnectionIsInUtcAndStrict(): void
    {
        self::assertSame('+00:00', $this->db->query('SELECT @@session.time_zone')->fetchColumn());
        self::assertStringContainsString('STRICT_ALL_TABLES', (string) $this->db->query('SELECT @@session.sql_mode')->fetchColumn());
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess] // the constants of wp-config.php must not leak into other tests
    public function testTheWordPressConstantsAndHostPartsOpenTheSameDatabase(): void
    {
        $config = \LaVolta\App::current()->config;
        foreach (['DB_NAME', 'DB_USER', 'DB_PASSWORD'] as $name) {
            if (!defined($name)) {
                define($name, $config->string($name));
            }
        }
        // What $wpdb->parse_db_host() returns for "db:3306": host, port, socket, is_ipv6.
        $pdo = \LaVolta\Database\Connection::fromWpConfig([$config->string('DB_HOST'), 3306, null, false], 'wpt_');

        self::assertSame(6, (int) $pdo->query('SELECT COUNT(*) FROM {{apartments}}')->fetchColumn());
        self::assertSame('+00:00', $pdo->query('SELECT @@session.time_zone')->fetchColumn());
    }
}
