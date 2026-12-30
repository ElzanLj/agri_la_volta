<?php

declare(strict_types=1);

namespace LaVolta\Admin;

use DateTimeImmutable;
use DateTimeZone;
use LaVolta\Domain\StayDates;

/**
 * The layout of one month of the calendar, without WordPress: the template only prints it.
 *
 * A column is a night: "night of the 10th" = from the 10th to the 11th, stays are [check_in, check_out). For each
 * apartment it gives the cells of the main row (a confirmed booking or a run of closed dates is ONE cell spanning
 * its nights in the month; every free night is a cell of its own), the lanes of the pending requests (greedy: two
 * overlapping requests never share a lane) and the agenda used on small screens.
 *
 * Confirmed bookings never overlap each other or a block (the service refuses it); blocks may overlap each other
 * and are merged; pending requests may overlap anything and so have rows of their own. Should old data break those
 * rules anyway, a booking wins over a block and the first booking wins over a later one: nothing is lost from view
 * in the agenda, which lists every record.
 */
final class CalendarMonth
{
    /** Departures offered as buttons in the box of the choice (two weeks). */
    public const DEPARTURES_SHOWN = 14;

    public readonly string $month;
    public readonly string $first;
    /** The first day of the next month: the end (excluded) of the nights of this month. */
    public readonly string $end;
    public readonly int $daysInMonth;
    public readonly string $today;

    /** @var list<array{day: int, date: string, weekday: int, weekend: bool, today: bool, past: bool}> */
    public readonly array $days;

    /** @var list<array<string, mixed>> one entry per apartment: id, name, cells, lanes, agenda */
    public readonly array $rows;

    /**
     * @param string $month YYYY-MM
     * @param string $today YYYY-MM-DD, in the farm's time zone
     * @param list<array<string, mixed>> $apartments id, name (in display order)
     * @param list<array<string, mixed>> $bookings confirmed: id, apartment_id, check_in, check_out, guest_name
     * @param list<array<string, mixed>> $blocks id, apartment_id, start_date, end_date, reason
     * @param list<array<string, mixed>> $requests pending: id, apartment_id, check_in, check_out, first_name, last_name, reference
     * @param ?array{apartment: int, from: string, to: ?string, limit: string} $selection see self::selection()
     */
    public function __construct(
        string $month,
        string $today,
        array $apartments,
        array $bookings,
        array $blocks,
        array $requests,
        public readonly ?array $selection = null,
    ) {
        $utc = new DateTimeZone('UTC');
        $firstDay = new DateTimeImmutable($month . '-01', $utc);
        $this->month = $firstDay->format('Y-m');
        $this->first = $firstDay->format('Y-m-d');
        $this->end = $firstDay->modify('+1 month')->format('Y-m-d');
        $this->daysInMonth = (int) $firstDay->format('t');
        $this->today = $today;

        $days = [];
        for ($d = 1; $d <= $this->daysInMonth; $d++) {
            $date = $firstDay->modify('+' . ($d - 1) . ' days');
            $weekday = (int) $date->format('N');
            $ymd = $date->format('Y-m-d');
            $days[] = ['day' => $d, 'date' => $ymd, 'weekday' => $weekday, 'weekend' => $weekday >= 6, 'today' => $ymd === $today, 'past' => $ymd < $today];
        }
        $this->days = $days;

        $rows = [];
        foreach ($apartments as $apartment) {
            $id = (int) $apartment['id'];
            $rows[] = $this->row(
                $id,
                (string) $apartment['name'],
                self::of($bookings, $id),
                self::of($blocks, $id),
                // An expired request (arrival already passed) can only be refused: it does not hold any night.
                array_values(array_filter(self::of($requests, $id), static fn (array $r): bool => (string) $r['check_in'] >= $today)),
            );
        }
        $this->rows = $rows;
    }

    /** True when the month contains today. */
    public function isCurrent(): bool
    {
        return $this->today >= $this->first && $this->today < $this->end;
    }

    /**
     * The selection of free nights carried by the address (sel_apt, sel_da, sel_al), validated: anything wrong gives
     * null and is simply ignored. A GET never writes: this only decides what the page shows.
     *
     * @param array<array-key, mixed> $query
     * @param list<int> $apartmentIds the apartments that exist
     * @param list<array{0: string, 1: string}> $busy the [from, to) intervals that occupy the chosen apartment from
     *                                                sel_da on (confirmed bookings and blocks)
     * @return ?array{apartment: int, from: string, to: ?string, limit: string} limit = latest possible departure
     */
    public static function selection(array $query, string $today, array $apartmentIds, array $busy): ?array
    {
        $apartment = self::text($query, 'sel_apt');
        $from = self::text($query, 'sel_da');
        $to = self::text($query, 'sel_al');
        if (preg_match('/^[1-9]\d{0,9}\z/', $apartment) !== 1 || !in_array((int) $apartment, $apartmentIds, true)) {
            return null;
        }
        if (!StayDates::isValidDate($from) || $from < $today) {
            return null;
        }
        $limit = self::addDays($from, StayDates::MAX_NIGHTS_BLOCK);
        foreach ($busy as [$start, $stop]) {
            if ($stop <= $from) {
                continue;
            }
            if ($start <= $from) {
                return null; // the arrival night is taken
            }
            $limit = min($limit, $start);
        }
        if ($to === '') {
            return ['apartment' => (int) $apartment, 'from' => $from, 'to' => null, 'limit' => $limit];
        }
        if (!StayDates::isValidDate($to) || $to <= $from || $to > $limit) {
            return null;
        }
        return ['apartment' => (int) $apartment, 'from' => $from, 'to' => $to, 'limit' => $limit];
    }

    /**
     * The departures that can be chosen after the arrival (each one = "last night" + 1), at most $max of them: two weeks
     * by default, so that the box of the choice stays short; a longer stay is chosen by clicking its last night.
     *
     * @param array{apartment: int, from: string, to: ?string, limit: string} $selection
     * @return list<string>
     */
    public static function departures(array $selection, int $max = self::DEPARTURES_SHOWN): array
    {
        $list = [];
        $day = $selection['from'];
        while (count($list) < $max) {
            $day = self::addDays($day, 1);
            if ($day > $selection['limit']) {
                break;
            }
            $list[] = $day;
        }
        return $list;
    }

    /** Nights between two dates (YYYY-MM-DD). */
    public static function nights(string $from, string $to): int
    {
        $utc = new DateTimeZone('UTC');
        return (int) (new DateTimeImmutable($from, $utc))->diff(new DateTimeImmutable($to, $utc))->days;
    }

    public static function addDays(string $date, int $days): string
    {
        return (new DateTimeImmutable($date, new DateTimeZone('UTC')))->modify(($days >= 0 ? '+' : '') . $days . ' days')->format('Y-m-d');
    }

    // --- internals -----------------------------------------------------------

    /**
     * @param list<array<string, mixed>> $bookings
     * @param list<array<string, mixed>> $blocks
     * @param list<array<string, mixed>> $requests
     * @return array<string, mixed>
     */
    private function row(int $id, string $name, array $bookings, array $blocks, array $requests): array
    {
        usort($bookings, static fn (array $a, array $b): int => [(string) $a['check_in'], (int) $a['id']] <=> [(string) $b['check_in'], (int) $b['id']]);

        // Who holds each night of the month: [kind, index]. Bookings first, so that they win.
        $owner = array_fill(1, $this->daysInMonth, null);
        $items = ['booking' => [], 'closed' => []];
        foreach ($bookings as $b) {
            $items['booking'][] = [
                'from' => (string) $b['check_in'], 'to' => (string) $b['check_out'], 'ids' => [(int) $b['id']],
                'labels' => [(string) $b['guest_name']],
            ];
        }
        $items['closed'] = self::mergeBlocks($blocks);
        foreach (['booking', 'closed'] as $kind) {
            foreach ($items[$kind] as $index => $item) {
                [$startDay, $stopDay] = $this->clip($item['from'], $item['to']);
                for ($d = $startDay; $d < $stopDay; $d++) {
                    $owner[$d] ??= [$kind, $index];
                }
            }
        }

        $cells = [];
        $d = 1;
        while ($d <= $this->daysInMonth) {
            if ($owner[$d] === null) {
                $cells[] = $this->freeCell($id, $d);
                $d++;
                continue;
            }
            $start = $d;
            while ($d <= $this->daysInMonth && $owner[$d] === $owner[$start]) {
                $d++;
            }
            [$kind, $index] = $owner[$start];
            $cells[] = $this->bar($kind, $items[$kind][$index], $start, $d - $start);
        }

        return [
            'id' => $id,
            'name' => $name,
            'cells' => $cells,
            'lanes' => $this->lanes($requests),
            'agenda' => $this->agenda($items, $requests, $cells),
        ];
    }

    /**
     * Overlapping blocks become one run of closed dates (adjacent ones stay apart: they are separate records).
     *
     * @param list<array<string, mixed>> $blocks
     * @return list<array{from: string, to: string, ids: list<int>, labels: list<string>}>
     */
    private static function mergeBlocks(array $blocks): array
    {
        usort($blocks, static fn (array $a, array $b): int => [(string) $a['start_date'], (int) $a['id']] <=> [(string) $b['start_date'], (int) $b['id']]);
        $runs = [];
        foreach ($blocks as $k) {
            $from = (string) $k['start_date'];
            $to = (string) $k['end_date'];
            $reason = trim((string) ($k['reason'] ?? ''));
            $last = count($runs) - 1;
            if ($last >= 0 && $from < $runs[$last]['to']) {
                $runs[$last]['to'] = max($runs[$last]['to'], $to);
                $runs[$last]['ids'][] = (int) $k['id'];
                if ($reason !== '' && !in_array($reason, $runs[$last]['labels'], true)) {
                    $runs[$last]['labels'][] = $reason;
                }
                continue;
            }
            $runs[] = ['from' => $from, 'to' => $to, 'ids' => [(int) $k['id']], 'labels' => $reason === '' ? [] : [$reason]];
        }
        return $runs;
    }

    /**
     * The days of this month covered by [from, to), as [first day, day after the last] (empty when start = stop).
     *
     * @return array{int, int}
     */
    private function clip(string $from, string $to): array
    {
        $start = $from < $this->first ? 1 : ($from >= $this->end ? $this->daysInMonth + 1 : (int) substr($from, 8, 2));
        $stop = $to >= $this->end ? $this->daysInMonth + 1 : ($to <= $this->first ? 1 : (int) substr($to, 8, 2));
        return [$start, max($start, $stop)];
    }

    /**
     * @param array{from: string, to: string, ids: list<int>, labels: list<string>} $item
     * @return array<string, mixed>
     */
    private function bar(string $kind, array $item, int $startDay, int $nights): array
    {
        return [
            'kind' => $kind,
            'startDay' => $startDay,
            'nights' => $nights,
            'from' => $item['from'],
            'to' => $item['to'],
            'totalNights' => self::nights($item['from'], $item['to']),
            'ids' => $item['ids'],
            'labels' => $item['labels'],
            'contBefore' => $startDay === 1 && $item['from'] < $this->first,
            'contAfter' => $startDay + $nights === $this->daysInMonth + 1 && $item['to'] > $this->end,
        ];
    }

    /** @return array<string, mixed> */
    private function freeCell(int $apartment, int $day): array
    {
        $info = $this->days[$day - 1];
        return [
            'kind' => 'free',
            'startDay' => $day,
            'nights' => 1,
            'date' => $info['date'],
            'past' => $info['past'],
            'weekend' => $info['weekend'],
            'today' => $info['today'],
            'state' => $this->freeState($apartment, $info['date'], $info['past']),
        ];
    }

    /**
     * What a free night does: "pick" (choose it as arrival), "start" (the chosen arrival: only this night), "end"
     * (choose it as last night), "selected" (inside the chosen nights) or "none" (no link).
     */
    private function freeState(int $apartment, string $date, bool $past): string
    {
        $s = $this->selection;
        if ($s !== null && $s['to'] === null) {
            // Choosing the last night: only the nights after the arrival, up to the first taken one, are links.
            if ($s['apartment'] !== $apartment) {
                return 'none';
            }
            if ($date === $s['from']) {
                return 'start';
            }
            return $date > $s['from'] && $date < $s['limit'] ? 'end' : 'none';
        }
        if ($s !== null && $s['apartment'] === $apartment && $date >= $s['from'] && $date < (string) $s['to']) {
            return 'selected';
        }
        return $past ? 'none' : 'pick';
    }

    /**
     * Pending requests in lanes: each one goes into the first lane where it fits.
     *
     * @param list<array<string, mixed>> $requests
     * @return list<list<array<string, mixed>>> each lane: request cells and the gaps between them
     */
    private function lanes(array $requests): array
    {
        usort($requests, static fn (array $a, array $b): int => [(string) $a['check_in'], (int) $a['id']] <=> [(string) $b['check_in'], (int) $b['id']]);
        $lanes = [];
        $ends = [];
        foreach ($requests as $r) {
            [$start, $stop] = $this->clip((string) $r['check_in'], (string) $r['check_out']);
            if ($stop <= $start) {
                continue;
            }
            $lane = null;
            foreach ($ends as $i => $endDay) {
                if ($endDay <= $start) {
                    $lane = $i;
                    break;
                }
            }
            $lane ??= count($ends);
            $ends[$lane] = $stop;
            $lanes[$lane][] = [
                'kind' => 'request',
                'startDay' => $start,
                'nights' => $stop - $start,
                'from' => (string) $r['check_in'],
                'to' => (string) $r['check_out'],
                'totalNights' => self::nights((string) $r['check_in'], (string) $r['check_out']),
                'ids' => [(int) $r['id']],
                'labels' => [trim((string) ($r['last_name'] ?? '')) !== '' ? trim((string) $r['last_name']) : trim((string) ($r['first_name'] ?? ''))],
                'name' => trim((string) ($r['first_name'] ?? '') . ' ' . (string) ($r['last_name'] ?? '')),
                'reference' => (string) ($r['reference'] ?? ''),
                'contBefore' => $start === 1 && (string) $r['check_in'] < $this->first,
                'contAfter' => $stop === $this->daysInMonth + 1 && (string) $r['check_out'] > $this->end,
            ];
        }

        $result = [];
        foreach ($lanes as $requestsOfLane) {
            $cells = [];
            $day = 1;
            foreach ($requestsOfLane as $cell) {
                if ($cell['startDay'] > $day) {
                    $cells[] = ['kind' => 'gap', 'startDay' => $day, 'nights' => $cell['startDay'] - $day];
                }
                $cells[] = $cell;
                $day = $cell['startDay'] + $cell['nights'];
            }
            if ($day <= $this->daysInMonth) {
                $cells[] = ['kind' => 'gap', 'startDay' => $day, 'nights' => $this->daysInMonth + 1 - $day];
            }
            $result[] = $cells;
        }
        return $result;
    }

    /**
     * The month of one apartment as a list in date order: bookings, closed dates, requests and the free stretches
     * that can still be chosen (past nights are not offered).
     *
     * @param array{booking: list<array<string, mixed>>, closed: list<array<string, mixed>>} $items
     * @param list<array<string, mixed>> $requests
     * @param list<array<string, mixed>> $cells
     * @return list<array<string, mixed>>
     */
    private function agenda(array $items, array $requests, array $cells): array
    {
        $list = [];
        foreach (['booking', 'closed'] as $kind) {
            foreach ($items[$kind] as $item) {
                [$start, $stop] = $this->clip($item['from'], $item['to']);
                if ($stop > $start) {
                    $list[] = ['kind' => $kind, 'from' => $item['from'], 'to' => $item['to'], 'nights' => self::nights($item['from'], $item['to']),
                        'ids' => $item['ids'], 'labels' => $item['labels']];
                }
            }
        }
        foreach ($requests as $r) {
            [$start, $stop] = $this->clip((string) $r['check_in'], (string) $r['check_out']);
            if ($stop > $start) {
                $list[] = ['kind' => 'request', 'from' => (string) $r['check_in'], 'to' => (string) $r['check_out'],
                    'nights' => self::nights((string) $r['check_in'], (string) $r['check_out']), 'ids' => [(int) $r['id']],
                    'labels' => [trim((string) ($r['first_name'] ?? '') . ' ' . (string) ($r['last_name'] ?? ''))]];
            }
        }

        // Free stretches: consecutive free nights not in the past.
        $run = null;
        foreach ($cells as $cell) {
            if ($cell['kind'] === 'free' && !$cell['past']) {
                $next = self::addDays($cell['date'], 1);
                if ($run !== null && $run['to'] === $cell['date']) {
                    $run['to'] = $next;
                } else {
                    if ($run !== null) {
                        $list[] = $run;
                    }
                    $run = ['kind' => 'free', 'from' => $cell['date'], 'to' => $next];
                }
                continue;
            }
            if ($run !== null) {
                $list[] = $run;
                $run = null;
            }
        }
        if ($run !== null) {
            $list[] = $run;
        }
        foreach ($list as &$entry) {
            $entry['nights'] ??= self::nights($entry['from'], $entry['to']);
        }
        unset($entry);

        $order = ['booking' => 0, 'closed' => 1, 'free' => 2, 'request' => 3];
        usort($list, static fn (array $a, array $b): int => [$a['from'], $order[$a['kind']]] <=> [$b['from'], $order[$b['kind']]]);
        return $list;
    }

    /**
     * @param list<array<string, mixed>> $records
     * @return list<array<string, mixed>>
     */
    private static function of(array $records, int $apartment): array
    {
        return array_values(array_filter($records, static fn (array $r): bool => (int) $r['apartment_id'] === $apartment));
    }

    /** @param array<array-key, mixed> $query */
    private static function text(array $query, string $name): string
    {
        return isset($query[$name]) && is_string($query[$name]) ? $query[$name] : '';
    }
}
