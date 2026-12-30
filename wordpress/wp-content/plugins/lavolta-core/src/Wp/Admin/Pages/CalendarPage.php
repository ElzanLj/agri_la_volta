<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use DateTimeImmutable;
use DateTimeZone;
use LaVolta\Admin\CalendarMonth;
use LaVolta\Domain\StayDates;
use LaVolta\Support\BusinessDay;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\RecordPage;

/**
 * The calendar: one row per apartment, one column per night (the night that starts that day); with one apartment
 * chosen, three months one under the other. Reading only: choosing free nights travels in the address (two clicks,
 * no script) and leads to the prefilled manual booking or to the short form that closes the dates (a POST to the
 * page of the closed dates, which checks everything again under lock).
 */
final class CalendarPage extends RecordPage
{
    /** Months shown with one apartment chosen. */
    private const MONTHS_OF_ONE = 3;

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
        $today = BusinessDay::today();
        $queries = $this->queries();
        $apartments = $queries->apartments();
        $ids = array_map(static fn (array $a): int => (int) $a['id'], $apartments);

        [$month, $validMonth] = self::month(Input::query('mese'), Input::query('mm'), Input::query('anno'), $today);

        $asked = Input::query('appartamento');
        $one = preg_match('/^[1-9]\d{0,9}\z/', $asked) === 1 && in_array((int) $asked, $ids, true) ? (int) $asked : null;
        $validApartment = $asked === '' || $one !== null;
        $shown = $one === null ? $apartments : array_values(array_filter($apartments, static fn (array $a): bool => (int) $a['id'] === $one));

        $selection = $this->selection($ids, $today);

        $utc = new DateTimeZone('UTC');
        $first = new DateTimeImmutable($month . '-01', $utc);
        $count = $one === null ? 1 : self::MONTHS_OF_ONE;
        $start = $first->format('Y-m-d');
        $end = $first->modify('+' . $count . ' months')->format('Y-m-d');
        $bookings = $queries->bookingsInRange($start, $end);
        $blocks = $queries->blocksInRange($start, $end);
        $requests = $queries->requestsInRange($start, $end, $today);

        $months = [];
        for ($i = 0; $i < $count; $i++) {
            $months[] = new CalendarMonth($first->modify("+$i months")->format('Y-m'), $today, $shown, $bookings, $blocks, $requests, $selection);
        }

        $names = array_column($apartments, 'name', 'id');
        $this->show('calendar/index', $this->title(), [
            'month' => $month,
            'months' => $months,
            'apartments' => $apartments,
            'one' => $one,
            // What every link of the page carries, so that a choice keeps the month and the apartment shown.
            'base' => ['mese' => $month] + ($one === null ? [] : ['appartamento' => $one]),
            'prev' => $first->modify('-1 month')->format('Y-m'),
            'next' => $first->modify('+1 month')->format('Y-m'),
            'years' => range(min((int) substr($today, 0, 4) - 1, (int) $first->format('Y')), max((int) substr($today, 0, 4) + StayDates::MAX_ADVANCE_YEARS, (int) $first->format('Y'))),
            'selection' => $selection,
            'selectionName' => $selection === null ? '' : (string) ($names[$selection['apartment']] ?? ''),
            'departures' => $selection === null || $selection['to'] !== null ? [] : CalendarMonth::departures($selection),
            'invalidMonth' => !$validMonth,
            'invalidApartment' => !$validApartment,
        ], $validMonth && $validApartment ? 200 : 400);
    }

    /**
     * The month asked: "mese" (YYYY-MM, from the links) or "mm" + "anno" (the two selects); the current one when
     * neither is given or when what is given is wrong.
     *
     * @return array{string, bool} month, valid
     */
    private static function month(string $mese, string $mm, string $anno, string $today): array
    {
        $current = substr($today, 0, 7);
        if ($mese === '' && $mm === '' && $anno === '') {
            return [$current, true];
        }
        if ($mese === '' && preg_match('/^(0?[1-9]|1[0-2])\z/', $mm) === 1 && preg_match('/^\d{4}\z/', $anno) === 1) {
            $mese = $anno . '-' . sprintf('%02d', (int) $mm);
        }
        $valid = preg_match('/^\d{4}-(0[1-9]|1[0-2])\z/', $mese) === 1 && $mese >= '2000-01' && $mese <= '2100-12';
        return [$valid ? $mese : $current, $valid];
    }

    /**
     * The free nights chosen in the address, checked against what really occupies the apartment; anything wrong is
     * ignored in silence (this page only reads).
     *
     * @param list<int> $ids
     * @return ?array{apartment: int, from: string, to: ?string, limit: string}
     */
    private function selection(array $ids, string $today): ?array
    {
        $query = Input::queryAll();
        $apartment = is_string($query['sel_apt'] ?? null) ? $query['sel_apt'] : '';
        $from = is_string($query['sel_da'] ?? null) ? $query['sel_da'] : '';
        if (preg_match('/^[1-9]\d{0,9}\z/', $apartment) !== 1 || !in_array((int) $apartment, $ids, true) || !StayDates::isValidDate($from) || $from < $today) {
            return null;
        }
        $busy = $this->queries()->busyIntervals((int) $apartment, $from, CalendarMonth::addDays($from, StayDates::MAX_NIGHTS_BLOCK + 1));
        return CalendarMonth::selection($query, $today, $ids, $busy);
    }

    // --- texts used by the templates of the calendar ---------------------------------------

    /** @return list<string> "gennaio" … "dicembre" */
    public static function monthNames(): array
    {
        return [
            __('gennaio', 'lavolta'), __('febbraio', 'lavolta'), __('marzo', 'lavolta'), __('aprile', 'lavolta'), __('maggio', 'lavolta'), __('giugno', 'lavolta'),
            __('luglio', 'lavolta'), __('agosto', 'lavolta'), __('settembre', 'lavolta'), __('ottobre', 'lavolta'), __('novembre', 'lavolta'), __('dicembre', 'lavolta'),
        ];
    }

    /** "2027-06" => "giugno 2027" */
    public static function monthName(string $month): string
    {
        return self::monthNames()[(int) substr($month, 5, 2) - 1] . ' ' . substr($month, 0, 4);
    }

    /** "2027-06-10" => "10 giugno" */
    public static function dayName(string $date): string
    {
        return (int) substr($date, 8, 2) . ' ' . self::monthNames()[(int) substr($date, 5, 2) - 1];
    }

    /** "2027-06-10" => "10/06" */
    public static function shortDate(string $date): string
    {
        return substr($date, 8, 2) . '/' . substr($date, 5, 2);
    }

    /**
     * Initial and full name of a weekday (ISO: 1 = Monday).
     *
     * @return array{string, string}
     */
    public static function weekday(int $iso): array
    {
        $days = [
            1 => [__('lu', 'lavolta'), __('lunedì', 'lavolta')], 2 => [__('ma', 'lavolta'), __('martedì', 'lavolta')],
            3 => [__('me', 'lavolta'), __('mercoledì', 'lavolta')], 4 => [__('gi', 'lavolta'), __('giovedì', 'lavolta')],
            5 => [__('ve', 'lavolta'), __('venerdì', 'lavolta')], 6 => [__('sa', 'lavolta'), __('sabato', 'lavolta')],
            7 => [__('do', 'lavolta'), __('domenica', 'lavolta')],
        ];
        return $days[$iso];
    }

    /** "2027-06-10", "2027-06-15" => "10–15 giu"; across two months "29 lug – 3 ago". */
    public static function range(string $from, string $to): string
    {
        $short = [__('gen', 'lavolta'), __('feb', 'lavolta'), __('mar', 'lavolta'), __('apr', 'lavolta'), __('mag', 'lavolta'), __('giu', 'lavolta'),
            __('lug', 'lavolta'), __('ago', 'lavolta'), __('set', 'lavolta'), __('ott', 'lavolta'), __('nov', 'lavolta'), __('dic', 'lavolta')];
        $f = (int) substr($from, 8, 2);
        $t = (int) substr($to, 8, 2);
        $fm = $short[(int) substr($from, 5, 2) - 1];
        $tm = $short[(int) substr($to, 5, 2) - 1];
        return substr($from, 0, 7) === substr($to, 0, 7) ? "{$f}–{$t} {$tm}" : "{$f} {$fm} – {$t} {$tm}";
    }
}
