<?php

declare(strict_types=1);

namespace LaVolta\Tests\Integration;

use LaVolta\Domain\GuestCounts;
use LaVolta\Domain\StayDates;
use LaVolta\Service\AlternativeDates;
use LaVolta\Service\PricingConfigService;
use PDO;
use LaVolta\Tests\Support\DatabaseTestCase;
use LaVolta\Tests\Support\PricingFixtures;

/** Prompt 23, D8 = B: the same number of nights, the arrival moved by up to three days. TODAY = 2027-01-10. */
final class AlternativeDatesTest extends DatabaseTestCase
{
    private AlternativeDates $alternatives;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db->exec("UPDATE {{apartments}} SET accepts_online_requests = 0 WHERE slug <> 'margherita'");
        $this->db->exec("UPDATE {{apartments}} SET max_guests = 4 WHERE slug = 'margherita'");
        $this->alternatives = new AlternativeDates($this->db, new \LaVolta\Service\ConfiguredPriceQuoter(new \LaVolta\Repository\PricingRepository($this->db)));
    }

    private function occupy(string $from, string $to): void
    {
        $this->service->createBlock($this->apartmentId(), $from, $to, 'prova');
    }

    /** @return list<array{check_in: string, check_out: string, shift: int, apartments: int}> */
    private function find(string $in, string $out, int $adults = 2, string $today = self::TODAY, int $notice = 1): array
    {
        return $this->alternatives->find(StayDates::fromStrings($in, $out), GuestCounts::from($adults, 0, 0), $today, $notice);
    }

    /** @param list<array{check_in: string, shift: int}> $found @return list<int> */
    private function shifts(array $found): array
    {
        return array_map(static fn (array $a): int => $a['shift'], $found);
    }

    public function testTheClosestDatesComeFirstAndTheStayKeepsItsNights(): void
    {
        $this->occupy('2027-03-10', '2027-03-14'); // the dates asked are taken

        // Asked: 10..12 (2 nights). -1 (9..11), +1 (11..13), +2 (12..14) and +3 (13..15) touch the block; -2 (8..10) and -3 (7..9) are free.
        $found = $this->find('2027-03-10', '2027-03-12');

        self::assertSame([-2, -3], $this->shifts($found));
        foreach ($found as $alt) {
            self::assertSame(2, StayDates::fromStrings($alt['check_in'], $alt['check_out'])->nights(), 'same number of nights');
            self::assertSame(1, $alt['apartments']);
        }
        self::assertSame(['2027-03-08', '2027-03-10'], [$found[0]['check_in'], $found[0]['check_out']]);
    }

    public function testOrderIsByDistanceThenEarlierFirst(): void
    {
        // Nothing free on the 10th..14th itself; everything around is free.
        $this->occupy('2027-03-10', '2027-03-11');
        $found = $this->find('2027-03-10', '2027-03-12');
        // Candidate -1 (9..11) overlaps the block, +1 (11..13) is free, -2 (8..10) is free, +2 (12..14) is free ...
        self::assertSame([1, -2, 2, -3, 3], $this->shifts($found));
    }

    public function testNothingIsFoundWhenEverythingAroundIsTaken(): void
    {
        $this->occupy('2027-03-01', '2027-03-31');
        self::assertSame([], $this->find('2027-03-10', '2027-03-14'));
    }

    public function testDatesInThePastOrInsideTheNoticeAreNeverOffered(): void
    {
        $this->occupy('2027-01-12', '2027-01-16');
        // Asked: 12..16 (taken). With 1 day of notice, the earliest arrival is 2027-01-11: -1 is the 11th (ok if it fits); -2 is today (refused).
        $found = $this->find('2027-01-12', '2027-01-14');
        foreach ($found as $alt) {
            self::assertGreaterThanOrEqual('2027-01-11', $alt['check_in']);
        }
        self::assertNotContains(-2, $this->shifts($found));
        self::assertNotContains(-3, $this->shifts($found));
        // With no notice, today (-2) is allowed, but never yesterday (-3).
        $none = $this->find('2027-01-12', '2027-01-14', 2, self::TODAY, 0);
        self::assertContains(-2, $this->shifts($none));
        self::assertNotContains(-3, $this->shifts($none));
    }

    public function testTheEndOfTheYearIsHandled(): void
    {
        $this->occupy('2027-12-30', '2028-01-02');
        $found = $this->find('2027-12-30', '2028-01-02', 2, '2027-06-01');
        $dates = array_map(static fn (array $a): string => $a['check_in'] . '>' . $a['check_out'], $found);
        self::assertContains('2027-12-27>2027-12-30', $dates, '-3 ends the day the block starts');
        self::assertNotContains('2027-12-31>2028-01-03', $dates, '+1 overlaps the block');
        self::assertContains('2027-12-27>2027-12-30', $dates);
        self::assertContains('2028-01-02>2028-01-05', $dates, '+3 crosses the new year');
    }

    public function testTheMinimumStayOfThePeriodExcludesACandidate(): void
    {
        $id = $this->apartmentId();
        (new PricingConfigService($this->db))->createRate(PricingFixtures::rateInput($id, '[TEST] Bassa', '2027-03-01', '2027-03-12', 10000, 2));
        (new PricingConfigService($this->db))->createRate(PricingFixtures::rateInput($id, '[TEST] Alta', '2027-03-12', '2027-04-01', 12000, 5));
        $this->occupy('2027-03-08', '2027-03-11'); // the dates asked: 8..11 (3 nights)

        $found = $this->find('2027-03-08', '2027-03-11');
        // Candidates that go into the period "Alta" (from the 12th) need 5 nights: -? none of the later ones with 3 nights qualify.
        foreach ($found as $alt) {
            $stay = StayDates::fromStrings($alt['check_in'], $alt['check_out']);
            $touchesHigh = $stay->checkOut > '2027-03-12';
            self::assertFalse($touchesHigh, 'a 3-night candidate reaching the period with a 5-night minimum must not be offered: ' . $alt['check_in']);
        }
        self::assertContains(-3, $this->shifts($found));
    }

    public function testGroupRulesApplyToTheCandidates(): void
    {
        $this->db->exec("UPDATE {{apartments}} SET min_guests_enabled = 1, min_guests = 2 WHERE slug = 'margherita'");
        $this->occupy('2027-03-10', '2027-03-12');
        self::assertSame([], $this->find('2027-03-10', '2027-03-12', 1), 'one person cannot book this apartment on any date');
        self::assertNotSame([], $this->find('2027-03-10', '2027-03-12', 2));
    }

    public function testAnApartmentThatTakesNoOnlineRequestsIsNotOffered(): void
    {
        $this->db->exec("UPDATE {{apartments}} SET accepts_online_requests = 0 WHERE slug = 'margherita'");
        $this->occupy('2027-03-10', '2027-03-12');
        self::assertSame([], $this->find('2027-03-10', '2027-03-12'));
    }

    public function testTheNumberOfQueriesDoesNotGrowWithTheCalendar(): void
    {
        $this->occupy('2027-03-10', '2027-03-14');
        $few = $this->measure();
        for ($d = 20; $d < 28; $d++) {
            $this->occupy("2027-03-$d", '2027-03-' . ($d + 1));
        }
        $many = $this->measure();
        self::assertSame($few, $many, 'queries for ' . $few . ' vs ' . $many);
        self::assertLessThan(40, $many);
    }

    private function measure(): int
    {
        $before = $this->questions();
        $this->find('2027-03-10', '2027-03-14');
        return $this->questions() - $before;
    }

    private function questions(): int
    {
        return (int) $this->db->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch(PDO::FETCH_NUM)[1];
    }
}
