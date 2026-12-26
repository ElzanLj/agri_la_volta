<?php

declare(strict_types=1);

namespace LaVolta\Service;

use LaVolta\Domain\GuestCounts;
use LaVolta\Domain\GuestRules;
use LaVolta\Domain\PriceQuoter;
use LaVolta\Domain\StayDates;
use LaVolta\Domain\ValidationException;
use LaVolta\Repository\AvailabilityRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

/**
 * When nothing is available for the dates asked, which nearby dates would work (prompt 23, D8 = B): the SAME number of nights with
 * the arrival moved by up to three days either way. A candidate counts only when it passes every rule of the public form (not in
 * the past, the arrival notice, not too far ahead) and at least one apartment that takes online requests is free on it, accepts the
 * group (capacity, minimum of people, children, pets) and meets the minimum stay. Read only; no personal data.
 *
 * Cost: one query for the apartments, one for the availability of each candidate and two (the price list) for each apartment that
 * is checked until one fits: a handful of queries, whatever the calendar holds.
 */
final class AlternativeDates
{
    public const MAX_SHIFT_DAYS = 3;

    public function __construct(private PDO $db, private PriceQuoter $quoter)
    {
    }

    /**
     * @return list<array{check_in: string, check_out: string, shift: int, apartments: int}> closest first (earlier before later)
     */
    public function find(StayDates $stay, GuestCounts $guests, string $today, int $noticeDays): array
    {
        $apartments = [];
        foreach ($this->db->query('SELECT * FROM {{apartments}} WHERE is_active = 1 AND accepts_online_requests = 1')->fetchAll() as $row) {
            $apartments[(int) $row['id']] = $row;
        }
        if ($apartments === []) {
            return [];
        }

        $availability = new AvailabilityRepository($this->db);
        $found = [];
        foreach (self::shifts() as $shift) {
            $candidate = $this->shifted($stay, $shift);
            if ($candidate === null) {
                continue;
            }
            try {
                $candidate->assertBookableFromPublic($today, $noticeDays);
            } catch (ValidationException) {
                continue;
            }
            $fit = 0;
            foreach ($availability->availableApartments($candidate, $guests) as $free) {
                $apartment = $apartments[(int) $free['id']] ?? null;
                if ($apartment === null || GuestRules::violation($apartment, $guests) !== null) {
                    continue;
                }
                foreach ($this->quoter->quote((int) $apartment['id'], $candidate, $guests)->blockingIssues() as $issue) {
                    if ($issue['code'] === 'below_min_nights') {
                        continue 2;
                    }
                }
                $fit++;
            }
            if ($fit > 0) {
                $found[] = ['check_in' => $candidate->checkIn, 'check_out' => $candidate->checkOut, 'shift' => $shift, 'apartments' => $fit];
            }
        }
        return $found;
    }

    /** @return list<int> -1, +1, -2, +2, -3, +3: the closest first, the earlier one before the later one */
    private static function shifts(): array
    {
        $shifts = [];
        for ($i = 1; $i <= self::MAX_SHIFT_DAYS; $i++) {
            $shifts[] = -$i;
            $shifts[] = $i;
        }
        return $shifts;
    }

    private function shifted(StayDates $stay, int $days): ?StayDates
    {
        $move = static fn (string $date): string => (new DateTimeImmutable($date, new DateTimeZone('UTC')))->modify(sprintf('%+d days', $days))->format('Y-m-d');
        try {
            return StayDates::fromStrings($move($stay->checkIn), $move($stay->checkOut));
        } catch (ValidationException) {
            return null;
        }
    }
}
