<?php

declare(strict_types=1);

namespace LaVolta\Service;

use LaVolta\Domain\GuestCounts;
use LaVolta\Domain\GuestRules;
use LaVolta\Domain\PriceQuote;
use LaVolta\Domain\PriceQuoter;
use LaVolta\Domain\StayDates;
use LaVolta\Domain\ValidationException;
use LaVolta\Repository\AvailabilityRepository;
use LaVolta\Site\SiteSettings;
use PDO;

/**
 * Admin simulator (prompt 23, D13): dates + guests -> what each apartment would answer, with the price line by line. It applies the
 * SAME rules and the SAME price calculation as the public request (GuestRules, the availability check, the price list through the
 * same PriceQuoter, the minimum stay), so a result here is what a guest would see. Writes nothing and reads no personal data.
 *
 * One thing differs on purpose: the public form refuses arrivals in the past or without the notice; here the manager may want to
 * try such dates, so the price is still computed and the reason is given as a note.
 */
final class StaySimulator
{
    public function __construct(private PDO $db, private PriceQuoter $quoter, private string $today)
    {
    }

    /**
     * @return array{
     *   dateNote: ?string,
     *   rows: list<array{apartment: array<string, mixed>, problems: list<array{code: string, context: array<string, mixed>}>, conflicts: list<array<string, mixed>>, quote: PriceQuote}>
     * }
     * @throws ValidationException when the dates or the numbers are not valid at all
     */
    public function simulate(StayDates $stay, GuestCounts $guests): array
    {
        $dateNote = null;
        try {
            $stay->assertBookableFromPublic($this->today, SiteSettings::fromDatabase($this->db)->minNoticeDays());
        } catch (ValidationException $e) {
            $dateNote = $e->errors()['check_in'] ?? null;
        }

        $availability = new AvailabilityRepository($this->db);
        $rows = [];
        foreach ($this->db->query('SELECT * FROM {{apartments}} WHERE is_active = 1 ORDER BY sort_order, id')->fetchAll() as $apartment) {
            $problems = [];
            if (!(int) $apartment['accepts_online_requests']) {
                $problems[] = ['code' => 'online_requests_off', 'context' => []];
            }
            if (($violation = GuestRules::violation($apartment, $guests)) !== null) {
                $problems[] = ['code' => $violation['code'], 'context' => $violation['context']];
            }
            $conflicts = $availability->conflicts((int) $apartment['id'], $stay);
            if ($conflicts !== []) {
                $problems[] = ['code' => 'not_available', 'context' => []];
            }
            $quote = $this->quoter->quote((int) $apartment['id'], $stay, $guests);
            foreach ($quote->blockingIssues() as $issue) {
                if ($issue['code'] === 'below_min_nights') {
                    $problems[] = ['code' => 'below_minimum_stay', 'context' => ['min' => (int) $issue['min_nights']]];
                }
            }
            $rows[] = ['apartment' => $apartment, 'problems' => $problems, 'conflicts' => $conflicts, 'quote' => $quote];
        }
        return ['dateNote' => $dateNote, 'rows' => $rows];
    }
}
