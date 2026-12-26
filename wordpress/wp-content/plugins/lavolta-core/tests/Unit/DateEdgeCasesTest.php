<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use LaVolta\Domain\GuestCounts;
use LaVolta\Domain\PriceCalculator;
use LaVolta\Domain\StayDates;
use LaVolta\Domain\ValidationException;
use LaVolta\Support\BusinessDay;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use LaVolta\Tests\Support\PricingFixtures as F;

/**
 * Prompt 23 (D11): the dates that break calendars. Midnight in Italy when UTC is still the day before, 29 February, the two changes of
 * the clock, the turn of the year, the exact limits (60 nights, two years ahead) and "today" and "tomorrow" with the arrival notice.
 */
final class DateEdgeCasesTest extends TestCase
{
    private function at(string $utc): DateTimeImmutable
    {
        return new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    }

    // === "Today" is the Italian date, not the UTC one =========================================

    /** @return array<string, array{string, string}> UTC instant => the date in Italy */
    public static function instants(): array
    {
        return [
            'Rome 23:59 in winter (UTC 22:59)' => ['2027-01-09 22:59:00', '2027-01-09'],
            'Rome 00:01 in winter (UTC 23:01 the day before)' => ['2027-01-09 23:01:00', '2027-01-10'],
            'Rome 23:59 in summer (UTC 21:59)' => ['2027-07-09 21:59:00', '2027-07-09'],
            'Rome 00:01 in summer (UTC 22:01 the day before)' => ['2027-07-09 22:01:00', '2027-07-10'],
            'Rome 00:30 on 1 January (UTC still 31 December)' => ['2027-12-31 23:30:00', '2028-01-01'],
            'Rome 01:30 in the night the clock goes forward (UTC 00:30)' => ['2027-03-28 00:30:00', '2027-03-28'],
            'Rome 03:30 right after it went forward (UTC 01:30)' => ['2027-03-28 01:30:00', '2027-03-28'],
            'Rome 02:30 in the night the clock goes back (UTC 00:30, summer time)' => ['2027-10-31 00:30:00', '2027-10-31'],
            'Rome 02:30 the second time (UTC 01:30, winter time)' => ['2027-10-31 01:30:00', '2027-10-31'],
            'Rome 23:30 the evening before the clock goes forward (UTC 22:30)' => ['2027-03-27 22:30:00', '2027-03-27'],
            'Rome 00:30 the night of 29 February (UTC 23:30 on the 28th)' => ['2028-02-28 23:30:00', '2028-02-29'],
        ];
    }

    public function testTheTenthOfAugustAtHalfPastMidnightInItalyIsTheTenthEvenWithPhpInUtc(): void
    {
        self::assertSame('UTC', date_default_timezone_get(), 'the tests run like WordPress');
        self::assertSame('2027-08-10', BusinessDay::today($this->at('2027-08-09 22:30:00')));
    }

    public function testAnotherBusinessTimeZoneCanBeSetAndAWrongOneFallsBackToRome(): void
    {
        try {
            self::assertTrue(BusinessDay::useTimezone('America/New_York'));
            self::assertSame('2027-08-09', BusinessDay::today($this->at('2027-08-09 22:30:00')));
            self::assertFalse(BusinessDay::useTimezone('Europe/Roma'));
            self::assertSame('2027-08-10', BusinessDay::today($this->at('2027-08-09 22:30:00')));
            self::assertSame('UTC', date_default_timezone_get(), 'PHP\'s default is never changed');
        } finally {
            BusinessDay::useTimezone(BusinessDay::DEFAULT_TIMEZONE);
        }
    }

    #[DataProvider('instants')]
    public function testTodayIsTheItalianDate(string $utc, string $expected): void
    {
        self::assertSame($expected, BusinessDay::today($this->at($utc)));
    }

    public function testJustAfterItalianMidnightYesterdayAndTodayAreRefusedAndTomorrowIsAccepted(): void
    {
        // 00:01 in Italy on 10 January: UTC is still 9 January. With a notice of 1 day the earliest arrival is the 11th.
        $today = BusinessDay::today($this->at('2027-01-09 23:01:00'));
        self::assertSame('2027-01-10', $today);
        foreach (['2027-01-09' => false, '2027-01-10' => false, '2027-01-11' => true] as $arrival => $accepted) {
            $stay = StayDates::fromStrings($arrival, (new DateTimeImmutable($arrival))->modify('+3 days')->format('Y-m-d'));
            try {
                $stay->assertBookableFromPublic($today, 1);
                self::assertTrue($accepted, "$arrival was accepted");
            } catch (ValidationException $e) {
                self::assertFalse($accepted, "$arrival was refused with " . json_encode($e->errors()));
            }
        }
    }

    public function testJustBeforeItalianMidnightTheDayIsStillToday(): void
    {
        $today = BusinessDay::today($this->at('2027-01-09 22:59:00')); // 23:59 in Italy on the 9th
        self::assertSame('2027-01-09', $today);
        $this->expectException(ValidationException::class);
        StayDates::fromStrings('2027-01-09', '2027-01-12')->assertBookableFromPublic($today, 1);
    }

    /** @return array<string, array{string, int, string, bool}> today, notice days, arrival, accepted */
    public static function notice(): array
    {
        return [
            'no notice: today' => ['2027-05-10', 0, '2027-05-10', true],
            'no notice: yesterday' => ['2027-05-10', 0, '2027-05-09', false],
            '1 day: today' => ['2027-05-10', 1, '2027-05-10', false],
            '1 day: tomorrow' => ['2027-05-10', 1, '2027-05-11', true],
            '2 days: tomorrow' => ['2027-05-10', 2, '2027-05-11', false],
            '2 days: the day after' => ['2027-05-10', 2, '2027-05-12', true],
            '1 day on the last day of the year: 1 January' => ['2027-12-31', 1, '2028-01-01', true],
            '2 days on the last day of the year: 1 January' => ['2027-12-31', 2, '2028-01-01', false],
            '2 days on the last day of the year: 2 January' => ['2027-12-31', 2, '2028-01-02', true],
            '1 day on 28 February 2028 (leap year): 29 February' => ['2028-02-28', 1, '2028-02-29', true],
            '2 days on 28 February 2028: 29 February' => ['2028-02-28', 2, '2028-02-29', false],
            '2 days on 28 February 2028: 1 March' => ['2028-02-28', 2, '2028-03-01', true],
            '2 days on 28 February 2027 (not a leap year): 1 March' => ['2027-02-28', 2, '2027-03-02', true],
            '1 day on 27 March 2027, the day before the clock goes forward: 28 March' => ['2027-03-27', 1, '2027-03-28', true],
            '1 day on 30 October 2027, the day before the clock goes back: 31 October' => ['2027-10-30', 1, '2027-10-31', true],
            '30 days across the clock change' => ['2027-10-01', 30, '2027-10-31', true],
            '30 days across the clock change: one day short' => ['2027-10-01', 30, '2027-10-30', false],
        ];
    }

    #[DataProvider('notice')]
    public function testTheNoticeCountsCalendarDays(string $today, int $days, string $arrival, bool $accepted): void
    {
        $out = (new DateTimeImmutable($arrival, new DateTimeZone('UTC')))->modify('+2 days')->format('Y-m-d');
        $stay = StayDates::fromStrings($arrival, $out);
        try {
            $stay->assertBookableFromPublic($today, $days);
            self::assertTrue($accepted, "$arrival with $days day(s) of notice from $today was accepted");
        } catch (ValidationException $e) {
            self::assertFalse($accepted, "$arrival was refused: " . json_encode($e->errors()));
        }
    }

    // === Stays across the odd days =========================================================

    /** @return array<string, array{string, string, int}> */
    public static function nights(): array
    {
        return [
            'over 29 February (leap year)' => ['2028-02-28', '2028-03-01', 2],
            'over 28 February (common year)' => ['2027-02-28', '2027-03-01', 1],
            'staying on 29 February alone' => ['2028-02-29', '2028-03-01', 1],
            'the night the clock goes forward is one night' => ['2027-03-27', '2027-03-29', 2],
            'the night the clock goes back is one night' => ['2027-10-30', '2027-11-01', 2],
            'the turn of the year' => ['2027-12-30', '2028-01-02', 3],
            'the last night of the year' => ['2027-12-31', '2028-01-01', 1],
            'a whole leap year' => ['2028-01-01', '2029-01-01', 366],
            'a whole common year' => ['2027-01-01', '2028-01-01', 365],
        ];
    }

    #[DataProvider('nights')]
    public function testNightsAreCalendarNights(string $in, string $out, int $expected): void
    {
        $stay = StayDates::fromStrings($in, $out, 400);
        self::assertSame($expected, $stay->nights());
        self::assertCount($expected, $stay->nightDates());
        self::assertSame($in, $stay->nightDates()[0]);
        self::assertSame(date('Y-m-d', strtotime($out . ' -1 day')), $stay->nightDates()[$expected - 1], 'the last night is the one before the departure');
    }

    public function testAPriceAcrossTheClockChangeAndTheNewYearBillsEveryNightOnce(): void
    {
        $periods = [
            F::period(1, '[TEST] Autunno', '2027-10-01', '2027-11-01', 1000),
            F::period(2, '[TEST] Fine anno', '2027-12-20', '2028-01-10', 2000),
            F::period(3, '[TEST] Inverno', '2028-02-01', '2028-03-15', 1500),
        ];
        $calc = new PriceCalculator();
        $guests = GuestCounts::from(2, 0, 0);

        $clock = $calc->calculate(F::APARTMENT, StayDates::fromStrings('2027-10-29', '2027-11-01'), $guests, $periods, []);
        self::assertSame(3000, $clock->totalCents, 'three nights, the one of the clock change included');

        $newYear = $calc->calculate(F::APARTMENT, StayDates::fromStrings('2027-12-30', '2028-01-03'), $guests, $periods, []);
        self::assertSame(4 * 2000, $newYear->totalCents);
        self::assertSame(1, count($newYear->lines), 'one period, one line, across 31 December');

        $leap = $calc->calculate(F::APARTMENT, StayDates::fromStrings('2028-02-27', '2028-03-02'), $guests, $periods, []);
        self::assertSame(4 * 1500, $leap->totalCents, '27, 28, 29 February and 1 March');
    }

    // === The exact limits =================================================================

    public function testSixtyNightsExactlyAreAccepted(): void
    {
        $stay = StayDates::fromStrings('2027-06-01', '2027-07-31'); // 60 nights
        self::assertSame(60, $stay->nights());
    }

    public function testSixtyOneNightsAreRefused(): void
    {
        try {
            StayDates::fromStrings('2027-06-01', '2027-08-01');
            self::fail('61 nights');
        } catch (ValidationException $e) {
            self::assertSame(['check_out' => 'stay_too_long'], $e->errors());
        }
    }

    public function testSixtyNightsAcrossTheNewYearAndAcrossFebruary(): void
    {
        self::assertSame(60, StayDates::fromStrings('2027-12-10', '2028-02-08')->nights());
        self::assertSame(60, StayDates::fromStrings('2028-01-15', '2028-03-15')->nights(), 'includes 29 February');
        $this->expectException(ValidationException::class);
        StayDates::fromStrings('2028-01-15', '2028-03-16');
    }

    /** @return array<string, array{string, string, bool}> today, arrival, accepted */
    public static function twoYears(): array
    {
        return [
            'exactly two years ahead' => ['2027-01-10', '2029-01-10', true],
            'one day beyond two years' => ['2027-01-10', '2029-01-11', false],
            'one day before two years' => ['2027-01-10', '2029-01-09', true],
            'from the last day of the year' => ['2027-12-31', '2029-12-31', true],
            'from the last day of the year, one more day' => ['2027-12-31', '2030-01-01', false],
            'from 28 February of a common year, into a leap year' => ['2027-02-28', '2029-02-28', true],
            'from 29 February: the two years end on 1 March (PHP adds 2 years to the date)' => ['2028-02-29', '2030-03-01', true],
            'from 29 February: the day after that' => ['2028-02-29', '2030-03-02', false],
        ];
    }

    #[DataProvider('twoYears')]
    public function testTheArrivalMayBeAtMostTwoYearsAhead(string $today, string $arrival, bool $accepted): void
    {
        $out = (new DateTimeImmutable($arrival, new DateTimeZone('UTC')))->modify('+2 days')->format('Y-m-d');
        try {
            StayDates::fromStrings($arrival, $out)->assertBookableFromPublic($today, 1);
            self::assertTrue($accepted, "$arrival was accepted from $today");
        } catch (ValidationException $e) {
            self::assertFalse($accepted, "$arrival was refused from $today: " . json_encode($e->errors()));
        }
    }

    public function testInvalidCalendarDatesAreRefused(): void
    {
        foreach (['2027-02-29', '2028-02-30', '2027-13-01', '2027-00-10', '2027-04-31', '2027-06-1', '10/06/2027', '2027-06-10 '] as $bad) {
            try {
                StayDates::fromStrings($bad, '2028-06-20');
                self::fail("$bad was accepted");
            } catch (ValidationException $e) {
                self::assertSame('invalid_date', $e->errors()['check_in'] ?? null, $bad);
            }
        }
        self::assertSame(1, StayDates::fromStrings('2028-02-29', '2028-03-01')->nights(), '29 February 2028 is a real date');
    }
}
