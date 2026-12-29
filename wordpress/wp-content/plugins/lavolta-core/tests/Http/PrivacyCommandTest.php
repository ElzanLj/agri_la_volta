<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpTestCase;

/** "wp lavolta privacy …" and the daily clean-up, which runs only with a configured retention period. */
final class PrivacyCommandTest extends HttpTestCase
{
    private const EMAIL = 'anna.bianchi@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        $apartment = (int) $this->scalar("SELECT id FROM {{apartments}} WHERE slug = 'rosa'");
        $this->db->prepare("INSERT INTO {{bookings}} (apartment_id, origin, status, check_in, check_out, adults, guest_name, email) VALUES (?, 'phone', 'confirmed', '2020-06-10', '2020-06-15', 2, 'Anna Bianchi', ?)")
            ->execute([$apartment, self::EMAIL]);
    }

    protected function tearDown(): void
    {
        putenv('DATA_RETENTION_MONTHS');
        $this->wp('eval', '1;'); // without a period the event goes away
        parent::tearDown();
    }

    private function guestName(): string
    {
        return (string) $this->scalar('SELECT guest_name FROM {{bookings}}');
    }

    public function testExportAndAnonymisationByAddress(): void
    {
        $export = $this->wp('lavolta', 'privacy', 'export', self::EMAIL);
        self::assertStringContainsString('"guest_name": "Anna Bianchi"', $export);

        $simulated = $this->wp('lavolta', 'privacy', 'anonymize', self::EMAIL);
        self::assertStringContainsString('Simulazione', $simulated);
        self::assertStringContainsString('prenotazioni: 1', $simulated);
        self::assertSame('Anna Bianchi', $this->guestName());

        $done = $this->wp('lavolta', 'privacy', 'anonymize', self::EMAIL, '--apply');
        self::assertStringContainsString('eseguita', $done);
        self::assertSame('[eliminato]', $this->guestName());
        self::assertSame(1, $this->countRows('bookings'));
    }

    public function testThePurgeNeedsAPeriodAndIsASimulationUnlessApplied(): void
    {
        $process = proc_open(['wp', '--path=/var/www/html', 'lavolta', 'privacy', 'purge', '--apply'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        self::assertSame(1, proc_close($process));
        self::assertStringContainsString('Nessun periodo di conservazione', $output);
        self::assertSame('Anna Bianchi', $this->guestName());

        self::assertStringContainsString('Simulazione', $this->wp('lavolta', 'privacy', 'purge', '--months=12'));
        self::assertSame('Anna Bianchi', $this->guestName());

        $this->wp('lavolta', 'privacy', 'purge', '--months=12', '--apply');
        self::assertSame('[eliminato]', $this->guestName());
    }

    public function testTheDailyEventExistsOnlyWithAConfiguredPeriod(): void
    {
        $scheduled = fn (): bool => str_ends_with(trim($this->wp('eval', 'echo wp_next_scheduled("lavolta_retention") ? "yes" : "no";')), 'yes');
        self::assertFalse($scheduled());

        putenv('DATA_RETENTION_MONTHS=24');
        self::assertTrue($scheduled());
        $this->wp('cron', 'event', 'run', 'lavolta_retention');
        self::assertSame('[eliminato]', $this->guestName());

        putenv('DATA_RETENTION_MONTHS');
        self::assertFalse($scheduled());
    }
}
