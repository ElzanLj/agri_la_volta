<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use LaVolta\Admin\Labels;
use LaVolta\Support\BusinessDay;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Short texts of the lists and of «Oggi» (fase WP 9, block B): stays, nights, people, how long ago. */
final class LabelsTest extends TestCase
{
    protected function setUp(): void
    {
        BusinessDay::useTimezone(BusinessDay::DEFAULT_TIMEZONE);
    }

    /** @return array<string, array{string, string, string}> */
    public static function stays(): array
    {
        return [
            'same month' => ['2027-06-10', '2027-06-15', '10–15/06/2027'],
            'across months' => ['2027-07-29', '2027-08-03', '29/07–03/08/2027'],
            'across years' => ['2026-12-28', '2027-01-03', '28/12/2026–03/01/2027'],
            'not a date' => ['x', '2027-01-03', 'x–2027-01-03'],
        ];
    }

    #[DataProvider('stays')]
    public function testStayRange(string $in, string $out, string $text): void
    {
        self::assertSame($text, Labels::stayRange($in, $out));
    }

    public function testNightsAndPeople(): void
    {
        self::assertSame('1 notte', Labels::nights('2027-06-10', '2027-06-11'));
        self::assertSame('5 notti', Labels::nights('2027-06-10', '2027-06-15'));
        self::assertSame('2 notti', Labels::nights('2027-03-27', '2027-03-29'), 'the night the clock goes forward is a night');
        self::assertSame('0 notti', Labels::nights('x', '2027-06-15'));
        self::assertSame('2 ad.', Labels::people(2, 0, 0));
        self::assertSame('2 ad. + 1 bamb. · 1 anim.', Labels::people(2, 1, 1));
    }

    /** @return array<string, array{string, string, string}> stored UTC instant, now (UTC), text */
    public static function agos(): array
    {
        return [
            'seconds' => ['2027-06-10 10:00:00', '2027-06-10 10:00:30', 'adesso'],
            'one minute' => ['2027-06-10 10:00:00', '2027-06-10 10:01:10', '1 minuto fa'],
            'minutes' => ['2027-06-10 10:00:00', '2027-06-10 10:45:00', '45 minuti fa'],
            'hours, same day' => ['2027-06-10 06:00:00', '2027-06-10 09:30:00', '3 ore fa'],
            'yesterday in Italy' => ['2027-06-09 21:00:00', '2027-06-10 08:00:00', 'ieri'],
            // 23:30 UTC on the 9th is already 01:30 of the 10th in Rome: same day there.
            'same day in Italy, not in UTC' => ['2027-06-09 23:30:00', '2027-06-10 06:00:00', '6 ore fa'],
            'days' => ['2027-06-01 10:00:00', '2027-06-10 10:00:00', '9 giorni fa'],
            'older: the date' => ['2027-04-01 10:00:00', '2027-06-10 10:00:00', '01/04/2027'],
            'clock behind' => ['2027-06-10 10:05:00', '2027-06-10 10:00:00', 'adesso'],
        ];
    }

    #[DataProvider('agos')]
    public function testAgo(string $then, string $now, string $text): void
    {
        self::assertSame($text, Labels::ago($then, new DateTimeImmutable($now, new DateTimeZone('UTC'))));
    }

    public function testAgoWithoutAValue(): void
    {
        self::assertSame('—', Labels::ago(null));
        self::assertSame('—', Labels::ago(''));
    }
}
