<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use DateTimeImmutable;
use DateTimeZone;
use LaVolta\Support\BusinessDay;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\RecordPage;

/** A month: one row per apartment, one column per day (the night that starts that day). Reading only. */
final class CalendarPage extends RecordPage
{
    public function slug(): string
    {
        return AdminUrl::slug('calendario');
    }

    public function title(): string
    {
        return __('Calendario', 'lavolta');
    }

    protected function prepare(): void
    {
        $utc = new DateTimeZone('UTC');
        $requested = Input::query('mese');
        $valid = $requested === '' || (preg_match('/^\d{4}-(0[1-9]|1[0-2])\z/', $requested) === 1 && $requested >= '2000-01' && $requested <= '2100-12');

        $first = new DateTimeImmutable(($valid && $requested !== '' ? $requested : substr(BusinessDay::today(), 0, 7)) . '-01', $utc);
        $daysInMonth = (int) $first->format('t');
        $start = $first->format('Y-m-d');
        $end = $first->modify('+1 month')->format('Y-m-d');

        $queries = $this->queries();
        $cells = [];
        foreach ($queries->bookingsInRange($start, $end) as $b) {
            foreach (self::daysOf((string) $b['check_in'], (string) $b['check_out'], $start, $daysInMonth) as $day) {
                $cells[(int) $b['apartment_id']][$day] = ['type' => 'booking', 'id' => (int) $b['id'], 'label' => (string) $b['guest_name']];
            }
        }
        foreach ($queries->blocksInRange($start, $end) as $k) {
            foreach (self::daysOf((string) $k['start_date'], (string) $k['end_date'], $start, $daysInMonth) as $day) {
                // A confirmed booking is never overlapped by a block, so there is no cell to overwrite.
                $cells[(int) $k['apartment_id']][$day] = ['type' => 'block', 'id' => (int) $k['id'], 'label' => (string) ($k['reason'] ?? '')];
            }
        }

        $this->show('calendar/index', $this->title(), [
            'month' => $first->format('Y-m'),
            'days' => range(1, $daysInMonth),
            'apartments' => $queries->apartments(),
            'cells' => $cells,
            'prev' => $first->modify('-1 month')->format('Y-m'),
            'next' => $first->modify('+1 month')->format('Y-m'),
            'invalidMonth' => !$valid,
        ], $valid ? 200 : 400);
    }

    /**
     * Day numbers of the month whose night belongs to [$from, $to).
     *
     * @return list<int>
     */
    private static function daysOf(string $from, string $to, string $monthStart, int $daysInMonth): array
    {
        $days = [];
        $prefix = substr($monthStart, 0, 8);
        for ($d = 1; $d <= $daysInMonth; $d++) {
            $date = $prefix . sprintf('%02d', $d);
            if ($date >= $from && $date < $to) {
                $days[] = $d;
            }
        }
        return $days;
    }
}
