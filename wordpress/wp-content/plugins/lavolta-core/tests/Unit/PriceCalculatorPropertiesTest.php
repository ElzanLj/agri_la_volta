<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use LaVolta\Domain\ChargeRule;
use LaVolta\Domain\GuestCounts;
use LaVolta\Domain\PriceCalculator;
use LaVolta\Domain\PriceQuote;
use LaVolta\Domain\RatePeriod;
use LaVolta\Domain\StayDates;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use LaVolta\Tests\Support\PricingFixtures as F;

/**
 * Prompt 23: properties of the price calculation, checked on many generated scenarios (a fixed seed: a failure is reproducible, and
 * the message carries the scenario number). Periods, rules, stays and groups are random; the prices are FICTITIOUS.
 *
 * Properties:
 *  - the total is the sum of the lines, and an incomplete quote has no total at all;
 *  - a total is never negative;
 *  - the nights of the base lines are the nights of the stay (when every night has a rate);
 *  - a stay split in two consecutive stays with the same people has the same base rate (base lines add up);
 *  - the total does not fall when an adult is added, whatever the free units;
 *  - the same input always gives the same quote (no clock, no randomness inside).
 */
final class PriceCalculatorPropertiesTest extends TestCase
{
    private const SCENARIOS = 400;
    private const FROM = '2027-03-01';
    private const TO = '2028-04-01'; // contains 29 February 2028

    private function day(string $date, int $plus): string
    {
        return (new DateTimeImmutable($date, new DateTimeZone('UTC')))->modify(sprintf('%+d days', $plus))->format('Y-m-d');
    }

    /** @return list<RatePeriod> consecutive, non-overlapping periods with random rates; some inactive (holes) */
    private function periods(): array
    {
        $periods = [];
        $start = self::FROM;
        $id = 1;
        while ($start < self::TO) {
            $length = mt_rand(5, 60);
            $end = min($this->day($start, $length), self::TO);
            $active = mt_rand(1, 10) > 1; // one in ten is switched off: a hole in the list
            $periods[] = F::period($id++, '[TEST] P' . $id, $start, $end, mt_rand(0, 3) === 0 ? mt_rand(0, 500) : mt_rand(3000, 30000), mt_rand(0, 2) === 0 ? mt_rand(1, 6) : null, $active);
            $start = $end;
        }
        return $periods;
    }

    /** @return list<ChargeRule> */
    private function rules(): array
    {
        $rules = [];
        foreach (range(1, mt_rand(0, 5)) as $i) {
            if ($i === 0) {
                continue;
            }
            $applies = ['adult', 'child', 'pet', 'stay'][mt_rand(0, 3)];
            $from = mt_rand(0, 2) === 0 ? $this->day(self::FROM, mt_rand(0, 300)) : null;
            $to = $from !== null && mt_rand(0, 1) === 1 ? $this->day($from, mt_rand(1, 120)) : null;
            $rules[] = F::rule($i, $applies, ['per_night', 'per_stay'][mt_rand(0, 1)], mt_rand(0, 4) === 0 ? 0 : mt_rand(100, 5000), $applies === 'stay' ? 0 : mt_rand(0, 3), null, $from, $to, mt_rand(1, 8) > 1, mt_rand(-5, 5));
        }
        return $rules;
    }

    /** @return array{periods: list<RatePeriod>, rules: list<ChargeRule>, in: string, out: string, adults: int, children: int, pets: int} */
    private function scenario(): array
    {
        $in = $this->day(self::FROM, mt_rand(0, 400));
        return [
            'periods' => $this->periods(), 'rules' => $this->rules(), 'in' => $in, 'out' => $this->day($in, mt_rand(1, 30)),
            'adults' => mt_rand(1, 8), 'children' => mt_rand(0, 6), 'pets' => mt_rand(0, 3),
        ];
    }

    private function quote(array $s, ?string $in = null, ?string $out = null, ?int $adults = null): PriceQuote
    {
        return (new PriceCalculator())->calculate(
            F::APARTMENT,
            StayDates::fromStrings($in ?? $s['in'], $out ?? $s['out']),
            GuestCounts::from($adults ?? $s['adults'], $s['children'], $s['pets']),
            $s['periods'],
            $s['rules'],
        );
    }

    /** @return int sum of the "base" lines */
    private function baseTotal(PriceQuote $quote): int
    {
        return array_sum(array_map(static fn (array $l): int => $l['kind'] === 'base' ? (int) $l['total_cents'] : 0, $quote->lines));
    }

    private function eachScenario(callable $check): void
    {
        mt_srand(20271011);
        for ($n = 1; $n <= self::SCENARIOS; $n++) {
            $check($this->scenario(), $n);
        }
    }

    public function testTheTotalIsTheSumOfTheLinesAndAnIncompleteQuoteHasNone(): void
    {
        $complete = 0;
        $this->eachScenario(function (array $s, int $n) use (&$complete): void {
            $quote = $this->quote($s);
            $sum = array_sum(array_column($quote->lines, 'total_cents'));
            if ($quote->isComplete()) {
                $complete++;
                self::assertSame($sum, $quote->totalCents, "scenario $n");
            } else {
                self::assertNull($quote->totalCents, "scenario $n: an incomplete quote must not invent a total");
            }
        });
        self::assertGreaterThan(50, $complete, 'the generator must produce plenty of complete quotes, or the property proves nothing');
    }

    public function testATotalIsNeverNegativeAndEveryLineIsNonNegative(): void
    {
        $this->eachScenario(function (array $s, int $n): void {
            $quote = $this->quote($s);
            if ($quote->totalCents !== null) {
                self::assertGreaterThanOrEqual(0, $quote->totalCents, "scenario $n");
            }
            foreach ($quote->lines as $line) {
                self::assertGreaterThanOrEqual(0, $line['total_cents'], "scenario $n: " . json_encode($line));
                self::assertGreaterThanOrEqual(1, $line['quantity'], "scenario $n");
            }
        });
    }

    public function testTheNightsOfTheBaseLinesAreTheNightsOfTheStay(): void
    {
        $checked = 0;
        $this->eachScenario(function (array $s, int $n) use (&$checked): void {
            $quote = $this->quote($s);
            $nights = StayDates::fromStrings($s['in'], $s['out'])->nights();
            self::assertSame($nights, $quote->nights, "scenario $n");
            $billed = array_sum(array_map(static fn (array $l): int => $l['kind'] === 'base' ? (int) $l['nights'] : 0, $quote->lines));
            if ($quote->isComplete()) {
                $checked++;
                self::assertSame($nights, $billed, "scenario $n: nights per period must add up to the nights of the stay");
            } else {
                self::assertLessThanOrEqual($nights, $billed, "scenario $n");
            }
        });
        self::assertGreaterThan(50, $checked);
    }

    public function testAStaySplitInTwoConsecutiveStaysHasTheSameBaseRate(): void
    {
        $checked = 0;
        $this->eachScenario(function (array $s, int $n) use (&$checked): void {
            $nights = StayDates::fromStrings($s['in'], $s['out'])->nights();
            if ($nights < 2) {
                return;
            }
            $middle = $this->day($s['in'], mt_rand(1, $nights - 1));
            $whole = $this->baseTotal($this->quote($s));
            $parts = $this->baseTotal($this->quote($s, $s['in'], $middle)) + $this->baseTotal($this->quote($s, $middle, $s['out']));
            self::assertSame($whole, $parts, "scenario $n: {$s['in']} -> $middle -> {$s['out']}");
            $checked++;
        });
        self::assertGreaterThan(100, $checked);
    }

    public function testTheTotalDoesNotFallWhenAnAdultIsAdded(): void
    {
        $compared = 0;
        $this->eachScenario(function (array $s, int $n) use (&$compared): void {
            $fewer = $this->quote($s);
            $more = $this->quote($s, null, null, $s['adults'] + 1);
            if ($fewer->totalCents !== null && $more->totalCents !== null) {
                $compared++;
                self::assertGreaterThanOrEqual($fewer->totalCents, $more->totalCents, "scenario $n: adults {$s['adults']} -> " . ($s['adults'] + 1));
            }
        });
        self::assertGreaterThan(50, $compared);
    }

    public function testTheSameInputGivesTheSameQuote(): void
    {
        $this->eachScenario(function (array $s, int $n): void {
            self::assertEquals($this->quote($s), $this->quote($s), "scenario $n");
        });
    }

    public function testTheMinimumStayIsTheHighestOfThePeriodsGoneThrough(): void
    {
        $blocked = 0;
        $this->eachScenario(function (array $s, int $n) use (&$blocked): void {
            $quote = $this->quote($s);
            $stay = StayDates::fromStrings($s['in'], $s['out']);
            $expected = null;
            foreach ($stay->nightDates() as $night) {
                $matches = array_filter($s['periods'], static fn (RatePeriod $p): bool => $p->isActive && $p->coversNight($night));
                if (count($matches) === 1) {
                    $min = array_values($matches)[0]->minNights;
                    if ($min !== null && ($expected === null || $min > $expected)) {
                        $expected = $min;
                    }
                }
            }
            self::assertSame($expected, $quote->minNights, "scenario $n");
            $isBlocked = $quote->blockingIssues() !== [];
            self::assertSame($expected !== null && $stay->nights() < $expected, $isBlocked, "scenario $n");
            $blocked += $isBlocked ? 1 : 0;
        });
        self::assertGreaterThan(5, $blocked, 'some generated stays must be below a minimum');
    }
}
