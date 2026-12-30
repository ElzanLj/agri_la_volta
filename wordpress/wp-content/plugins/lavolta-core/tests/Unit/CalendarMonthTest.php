<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use LaVolta\Admin\CalendarMonth;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The layout of a month of the calendar (fase WP 9, blocco C): pure, without WordPress or database. */
final class CalendarMonthTest extends TestCase
{
    private const TODAY = '2027-06-05';
    private const APARTMENTS = [['id' => 1, 'name' => 'Rosa'], ['id' => 2, 'name' => 'Girasole']];

    /**
     * @param list<array<string, mixed>> $bookings
     * @param list<array<string, mixed>> $blocks
     * @param list<array<string, mixed>> $requests
     */
    private static function month(string $month, array $bookings = [], array $blocks = [], array $requests = [], ?array $selection = null, string $today = self::TODAY): CalendarMonth
    {
        return new CalendarMonth($month, $today, self::APARTMENTS, $bookings, $blocks, $requests, $selection);
    }

    private static function booking(int $id, string $in, string $out, int $apartment = 1, string $name = 'Mario Rossi'): array
    {
        return ['id' => $id, 'apartment_id' => $apartment, 'check_in' => $in, 'check_out' => $out, 'guest_name' => $name];
    }

    private static function block(int $id, string $from, string $to, ?string $reason = null, int $apartment = 1): array
    {
        return ['id' => $id, 'apartment_id' => $apartment, 'start_date' => $from, 'end_date' => $to, 'reason' => $reason];
    }

    private static function request(int $id, string $in, string $out, int $apartment = 1, string $last = 'Bianchi'): array
    {
        return ['id' => $id, 'apartment_id' => $apartment, 'check_in' => $in, 'check_out' => $out, 'first_name' => 'Anna', 'last_name' => $last, 'reference' => 'LV-' . $id];
    }

    /** @return list<array<string, mixed>> the cells of the main row of an apartment */
    private static function cells(CalendarMonth $m, int $apartment = 1): array
    {
        foreach ($m->rows as $row) {
            if ($row['id'] === $apartment) {
                return $row['cells'];
            }
        }
        self::fail("no row $apartment");
    }

    /** @return list<array<string, mixed>> */
    private static function bars(CalendarMonth $m, string $kind, int $apartment = 1): array
    {
        return array_values(array_filter(self::cells($m, $apartment), static fn (array $c): bool => $c['kind'] === $kind));
    }

    /** Every row covers every night exactly once: the colspans add up to the days of the month. */
    private static function assertRowsCoverTheMonth(CalendarMonth $m): void
    {
        foreach ($m->rows as $row) {
            $day = 1;
            foreach ($row['cells'] as $cell) {
                self::assertSame($day, $cell['startDay']);
                $day += $cell['nights'];
            }
            self::assertSame($m->daysInMonth + 1, $day, $row['name']);
            foreach ($row['lanes'] as $lane) {
                $day = 1;
                foreach ($lane as $cell) {
                    self::assertSame($day, $cell['startDay']);
                    $day += $cell['nights'];
                }
                self::assertSame($m->daysInMonth + 1, $day, 'lane of ' . $row['name']);
            }
        }
    }

    /** @return array<string, array{string, int}> */
    public static function lengths(): array
    {
        return [
            'February, 28 days' => ['2027-02', 28],
            'February of a leap year, 29 days' => ['2028-02', 29],
            'June, 30 days' => ['2027-06', 30],
            'July, 31 days' => ['2027-07', 31],
        ];
    }

    #[DataProvider('lengths')]
    public function testEveryMonthHasItsNumberOfNights(string $month, int $days): void
    {
        $m = self::month($month, [self::booking(1, $month . '-10', $month . '-12')], [], [], null, '2026-01-01');

        self::assertSame($days, $m->daysInMonth);
        self::assertCount($days, $m->days);
        self::assertSame($month . '-' . sprintf('%02d', $days), $m->days[$days - 1]['date']);
        self::assertRowsCoverTheMonth($m);
        self::assertCount($days - 2 + 1, self::cells($m), 'one cell per free night plus one for the booking');
    }

    public function testAnEmptyMonthIsAllFreeNightsAndAnAgendaOfOneStretch(): void
    {
        $m = self::month('2027-07');

        foreach ($m->rows as $row) {
            self::assertCount(31, $row['cells']);
            self::assertSame(['free'], array_values(array_unique(array_column($row['cells'], 'kind'))));
            self::assertSame(['pick'], array_values(array_unique(array_column($row['cells'], 'state'))), 'no night is in the past');
            self::assertSame([], $row['lanes']);
            self::assertSame([['kind' => 'free', 'from' => '2027-07-01', 'to' => '2027-08-01', 'nights' => 31]], $row['agenda']);
        }
        self::assertFalse($m->isCurrent());
    }

    public function testTheDepartureDayIsFree(): void
    {
        $m = self::month('2027-06', [self::booking(7, '2027-06-10', '2027-06-15')]);

        $bar = self::bars($m, 'booking')[0];
        self::assertSame(10, $bar['startDay']);
        self::assertSame(5, $bar['nights'], 'nights 10..14');
        self::assertSame([7], $bar['ids']);
        self::assertSame(['Mario Rossi'], $bar['labels']);
        self::assertFalse($bar['contBefore']);
        self::assertFalse($bar['contAfter']);
        $cells = self::cells($m);
        $after = $cells[array_search($bar, $cells, true) + 1];
        self::assertSame(['kind' => 'free', 'date' => '2027-06-15'], ['kind' => $after['kind'], 'date' => $after['date']]);
        self::assertSame([], self::bars($m, 'booking', 2), 'the other apartment is untouched');
        self::assertRowsCoverTheMonth($m);
    }

    public function testAStayAcrossTheMonthBoundaryIsCutAndMarked(): void
    {
        $stay = [self::booking(3, '2027-07-29', '2027-08-03')];

        $july = self::bars(self::month('2027-07', $stay), 'booking')[0];
        self::assertSame([29, 3, false, true, 5], [$july['startDay'], $july['nights'], $july['contBefore'], $july['contAfter'], $july['totalNights']]);

        $august = self::bars(self::month('2027-08', $stay), 'booking')[0];
        self::assertSame([1, 2, true, false, 5], [$august['startDay'], $august['nights'], $august['contBefore'], $august['contAfter'], $august['totalNights']]);
        self::assertSame('free', self::cells(self::month('2027-08', $stay))[1]['kind'], '3 August, the departure, is free');

        // A stay that covers the whole month continues on both sides.
        $whole = self::bars(self::month('2027-07', [self::booking(4, '2027-06-20', '2027-08-10')]), 'booking')[0];
        self::assertSame([1, 31, true, true], [$whole['startDay'], $whole['nights'], $whole['contBefore'], $whole['contAfter']]);
    }

    public function testOverlappingBlocksBecomeOneBarWithEveryReason(): void
    {
        $m = self::month('2027-06', [], [
            self::block(1, '2027-06-10', '2027-06-14', 'lavori'),
            self::block(2, '2027-06-12', '2027-06-18', 'uso personale'),
            self::block(3, '2027-06-13', '2027-06-15', 'lavori'),
            self::block(4, '2027-06-18', '2027-06-20'), // adjacent: a separate record, a separate bar
        ]);

        $closed = self::bars($m, 'closed');
        self::assertCount(2, $closed);
        self::assertSame([10, 8, [1, 2, 3], ['lavori', 'uso personale']], [$closed[0]['startDay'], $closed[0]['nights'], $closed[0]['ids'], $closed[0]['labels']]);
        self::assertSame([18, 2, [4], []], [$closed[1]['startDay'], $closed[1]['nights'], $closed[1]['ids'], $closed[1]['labels']]);
        self::assertRowsCoverTheMonth($m);

        $agenda = array_values(array_filter($m->rows[0]['agenda'], static fn (array $e): bool => $e['kind'] === 'closed'));
        self::assertSame(['2027-06-10', '2027-06-18'], [$agenda[0]['from'], $agenda[0]['to']]);
    }

    public function testABlockRightAfterABookingIsASeparateBar(): void
    {
        $m = self::month('2027-06', [self::booking(1, '2027-06-10', '2027-06-15')], [self::block(9, '2027-06-15', '2027-06-17', 'pulizie')]);

        $cells = self::cells($m);
        $kinds = array_map(static fn (array $c): string => $c['kind'] . '@' . $c['startDay'] . '+' . $c['nights'], array_slice($cells, 9, 3));
        self::assertSame(['booking@10+5', 'closed@15+2', 'free@17+1'], $kinds);
        self::assertRowsCoverTheMonth($m);
    }

    public function testABookingWinsOverABlockOnTheSameNightsInOldData(): void
    {
        $m = self::month('2027-06', [self::booking(1, '2027-06-10', '2027-06-12')], [self::block(2, '2027-06-08', '2027-06-14')]);

        $kinds = array_map(static fn (array $c): string => $c['kind'] . '@' . $c['startDay'] . '+' . $c['nights'], array_slice($m->rows[0]['cells'], 7, 3));
        self::assertSame(['closed@8+2', 'booking@10+2', 'closed@12+2'], $kinds);
        self::assertRowsCoverTheMonth($m);
    }

    public function testOverlappingRequestsGetLanesGreedily(): void
    {
        $m = self::month('2027-06', [], [], [
            self::request(1, '2027-06-10', '2027-06-15'),
            self::request(2, '2027-06-12', '2027-06-14', 1, 'Verdi'),
            self::request(3, '2027-06-15', '2027-06-20', 1, 'Neri'), // fits after the first one
            self::request(4, '2027-06-13', '2027-06-16', 1, 'Gialli'), // third lane
            self::request(5, '2027-06-28', '2027-07-04', 1, 'Blu'),
        ]);

        $lanes = $m->rows[0]['lanes'];
        $requestsOf = static fn (array $lane): array => array_map(static fn (array $c): int => $c['ids'][0], array_values(array_filter($lane, static fn (array $c): bool => $c['kind'] === 'request')));
        self::assertSame([[1, 3, 5], [2], [4]], array_map($requestsOf, $lanes));
        self::assertSame(['Bianchi'], $lanes[0][1]['labels']);
        $last = array_values(array_filter($lanes[0], static fn (array $c): bool => $c['kind'] === 'request'))[2];
        self::assertSame([28, 3, true, 6], [$last['startDay'], $last['nights'], $last['contAfter'], $last['totalNights']]);
        self::assertSame([], $m->rows[1]['lanes'], 'no lane where there is no request');
        self::assertRowsCoverTheMonth($m);
        self::assertSame(30, count(self::cells($m)), 'requests never take a night of the main row');
    }

    public function testAnExpiredRequestIsLeftOut(): void
    {
        $m = self::month('2027-06', [], [], [self::request(1, '2027-06-03', '2027-06-08'), self::request(2, '2027-06-05', '2027-06-07')]);

        $lanes = $m->rows[0]['lanes'];
        self::assertCount(1, $lanes, 'the request arriving on the 3rd (before today, the 5th) can only be refused');
        self::assertSame([2], $lanes[0][1]['ids'], 'arriving today still counts');
        self::assertCount(1, array_filter($m->rows[0]['agenda'], static fn (array $e): bool => $e['kind'] === 'request'));
    }

    public function testWeekendsTodayAndPastNights(): void
    {
        $m = self::month('2027-06');

        // 5 June 2027 is a Saturday.
        self::assertSame(['weekday' => 6, 'weekend' => true, 'today' => true, 'past' => false], array_intersect_key($m->days[4], array_flip(['weekday', 'weekend', 'today', 'past'])));
        self::assertSame([7, true], [$m->days[5]['weekday'], $m->days[5]['weekend']]);
        self::assertSame([1, false], [$m->days[6]['weekday'], $m->days[6]['weekend']]);
        self::assertSame(1, count(array_filter($m->days, static fn (array $d): bool => $d['today'])));
        self::assertTrue($m->isCurrent());
        self::assertFalse(self::month('2027-07')->isCurrent());
        self::assertSame([], array_filter(self::month('2027-07')->days, static fn (array $d): bool => $d['today']));

        $cells = self::cells($m);
        self::assertSame(['none', true], [$cells[3]['state'], $cells[3]['past']], 'the 4th has passed: free, no link');
        self::assertSame(['pick', true, true], [$cells[4]['state'], $cells[4]['today'], $cells[4]['weekend']]);
        $agenda = $m->rows[0]['agenda'];
        self::assertSame([['kind' => 'free', 'from' => '2027-06-05', 'to' => '2027-07-01', 'nights' => 26]], $agenda, 'past nights are not offered');
    }

    public function testTheAgendaListsEverythingInDateOrder(): void
    {
        $m = self::month('2027-06', [self::booking(1, '2027-06-10', '2027-06-15')], [self::block(2, '2027-06-20', '2027-06-23', 'lavori')], [self::request(3, '2027-06-25', '2027-06-28')]);

        $agenda = array_map(static fn (array $e): string => $e['kind'] . ' ' . $e['from'] . '/' . $e['to'], $m->rows[0]['agenda']);
        self::assertSame([
            'free 2027-06-05/2027-06-10',
            'booking 2027-06-10/2027-06-15',
            'free 2027-06-15/2027-06-20',
            'closed 2027-06-20/2027-06-23',
            'free 2027-06-23/2027-07-01',
            'request 2027-06-25/2027-06-28',
        ], $agenda);
    }

    // === Selection of free nights ===================================================

    /** @return array<string, array{array<string, mixed>, list<array{0: string, 1: string}>}> */
    public static function invalidSelections(): array
    {
        $ok = ['sel_apt' => '1', 'sel_da' => '2027-06-10'];
        return [
            'no apartment' => [['sel_da' => '2027-06-10'], []],
            'unknown apartment' => [['sel_apt' => '99'] + $ok, []],
            'apartment not a number' => [['sel_apt' => '1 OR 1=1'] + $ok, []],
            'apartment as an array' => [['sel_apt' => ['1']] + $ok, []],
            'zero' => [['sel_apt' => '0'] + $ok, []],
            'date not a date' => [['sel_da' => '2027-02-30'] + $ok, []],
            'date in another format' => [['sel_da' => '10/06/2027'] + $ok, []],
            'arrival in the past' => [['sel_da' => '2027-06-04'] + $ok, []],
            'arrival night taken' => [$ok, [['2027-06-08', '2027-06-11']]],
            'departure before the arrival' => [$ok + ['sel_al' => '2027-06-10'], []],
            'departure not a date' => [$ok + ['sel_al' => 'domani'], []],
            'departure past a taken night' => [$ok + ['sel_al' => '2027-06-14'], [['2027-06-12', '2027-06-20']]],
            'departure too far' => [$ok + ['sel_al' => '2028-06-11'], []],
        ];
    }

    /**
     * @param array<string, mixed> $query
     * @param list<array{0: string, 1: string}> $busy
     */
    #[DataProvider('invalidSelections')]
    public function testAWrongSelectionIsIgnored(array $query, array $busy): void
    {
        self::assertNull(CalendarMonth::selection($query, self::TODAY, [1, 2], $busy));
    }

    public function testASelectionStopsAtTheFirstTakenNight(): void
    {
        $busy = [['2027-06-01', '2027-06-10'], ['2027-06-14', '2027-06-16'], ['2027-06-20', '2027-06-25']];

        $first = CalendarMonth::selection(['sel_apt' => '1', 'sel_da' => '2027-06-10'], self::TODAY, [1, 2], $busy);
        self::assertSame(['apartment' => 1, 'from' => '2027-06-10', 'to' => null, 'limit' => '2027-06-14'], $first, 'the day the previous guest leaves is a valid arrival');
        self::assertSame(['2027-06-11', '2027-06-12', '2027-06-13', '2027-06-14'], CalendarMonth::departures($first));

        $second = CalendarMonth::selection(['sel_apt' => '1', 'sel_da' => '2027-06-10', 'sel_al' => '2027-06-14'], self::TODAY, [1, 2], $busy);
        self::assertSame('2027-06-14', $second['to'], 'leaving on the day the next one arrives');
        self::assertSame(4, CalendarMonth::nights($second['from'], (string) $second['to']));

        $open = CalendarMonth::selection(['sel_apt' => '2', 'sel_da' => '2027-06-05'], self::TODAY, [1, 2], []);
        self::assertSame('2028-06-05', $open['limit'], 'at most the longest closure');
        // Block B: at most two weeks of departures in the box (longer stays: the last night in the calendar).
        self::assertCount(CalendarMonth::DEPARTURES_SHOWN, CalendarMonth::departures($open));
        self::assertSame('2027-06-19', CalendarMonth::departures($open)[13], '14 nights at most');
        self::assertCount(31, CalendarMonth::departures($open, 31), 'the limit can still be asked');
    }

    public function testChoosingTheLastNightOffersOnlyTheFollowingFreeNights(): void
    {
        $busy = [['2027-06-14', '2027-06-16']];
        $selection = CalendarMonth::selection(['sel_apt' => '1', 'sel_da' => '2027-06-10'], self::TODAY, [1, 2], $busy);
        $m = self::month('2027-06', [self::booking(1, '2027-06-14', '2027-06-16')], [], [], $selection);

        $states = [];
        foreach (self::cells($m) as $cell) {
            if ($cell['kind'] === 'free') {
                $states[$cell['startDay']] = $cell['state'];
            }
        }
        self::assertSame('none', $states[9]);
        self::assertSame('start', $states[10]);
        self::assertSame(['end', 'end', 'end'], [$states[11], $states[12], $states[13]]);
        self::assertSame('none', $states[16], 'after the taken nights nothing can be chosen');
        foreach (self::cells($m, 2) as $cell) {
            self::assertSame('none', $cell['state'], 'the other apartments are not links meanwhile');
        }
    }

    public function testTheChosenNightsAreMarked(): void
    {
        $selection = CalendarMonth::selection(['sel_apt' => '1', 'sel_da' => '2027-06-10', 'sel_al' => '2027-06-13'], self::TODAY, [1, 2], []);
        $m = self::month('2027-06', [], [], [], $selection);

        $cells = self::cells($m);
        self::assertSame(['pick', 'selected', 'selected', 'selected', 'pick'], array_column(array_slice($cells, 8, 5), 'state'));
        self::assertSame('pick', self::cells($m, 2)[9]['state']);
    }
}
