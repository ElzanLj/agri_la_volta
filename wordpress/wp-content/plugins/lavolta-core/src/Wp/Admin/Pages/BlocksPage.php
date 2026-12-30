<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Admin\ErrorMessages;
use LaVolta\Domain\BusyException;
use LaVolta\Domain\ConflictException;
use LaVolta\Domain\StayDates;
use LaVolta\Domain\StateException;
use LaVolta\Domain\ValidationException;
use LaVolta\Support\BusinessDay;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Flash;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\RecordPage;
use LaVolta\Wp\Plugin;

/**
 * Closed dates («Date chiuse», the availability blocks): the list (filtered by apartment and month), a new block (one
 * apartment or all of them: a seasonal closure) and its removal. The form can be prefilled from the address (the
 * calendar sends apartment and dates); the short form of the calendar posts here and returns to its month.
 */
final class BlocksPage extends RecordPage
{
    public function slug(): string
    {
        return AdminUrl::slug('blocchi');
    }

    public function title(): string
    {
        // «Date chiuse» in the interface (decision D3 of fase WP 9); the record is still an availability block.
        return __('Date chiuse', 'lavolta');
    }

    protected function prepare(): void
    {
        $this->hasId() || Input::query('view') !== '' ? $this->notFound() : $this->index($this->prefill());
    }

    protected function handlePost(): void
    {
        switch (Input::post('lavolta_form')) {
            case 'create':
                $this->verifyPost('block_create');
                $this->create();
                return;
            case 'remove':
                $id = $this->id() ?? 0;
                $this->verifyPost('block_remove', $id);
                $list = AdminUrl::page('blocchi');
                $this->attempt(
                    static fn () => Plugin::app()->services()->bookingService()->removeBlock($id),
                    static fn (): string => __('Date riaperte: sono di nuovo prenotabili.', 'lavolta'),
                    static fn (): string => $list,
                    $list,
                );
                // no break: attempt() always redirects
            default:
                $this->refuse();
        }
    }

    /**
     * @param array<string, string> $values what was typed (or prefilled)
     * @param array<string, string> $errors field => message
     */
    private function index(array $values, array $errors = [], int $status = 200, ?string $notice = null): void
    {
        $queries = $this->queries();
        $apartments = $queries->apartments();
        $ids = array_map(static fn (array $a): int => (int) $a['id'], $apartments);

        $askedApartment = Input::query('appartamento');
        $apartment = self::positiveId($askedApartment, $ids);
        $askedMonth = Input::query('mese');
        $month = self::validMonth($askedMonth) ? $askedMonth : null;
        // Views: «Da oggi in poi» (a night from today on, the default), «Passate», «Tutte». With a month chosen (the
        // link of a bar of the calendar, also of a past month) the default is «Tutte».
        $askedPeriod = Input::query('periodo');
        $period = in_array($askedPeriod, ['future', 'past', 'tutte'], true) ? $askedPeriod : ($month === null ? 'future' : 'tutte');
        $invalidFilter = ($askedApartment !== '' && $apartment === null) || ($askedMonth !== '' && $month === null)
            || ($askedPeriod !== '' && !in_array($askedPeriod, ['future', 'past', 'tutte'], true));
        if ($invalidFilter) {
            $period = 'tutte'; // the whole list, as said in the message
        }
        $from = $month === null ? null : $month . '-01';
        $to = $month === null ? null : gmdate('Y-m-d', (int) strtotime($month . '-01 +1 month'));
        $today = BusinessDay::today();

        $this->show('blocks/index', $this->title(), [
            'rows' => $queries->blocks($apartment, $from, $to, $period === 'tutte' ? null : $period, $today),
            'counts' => $queries->blockViewCounts($apartment, $from, $to, $today),
            'period' => $period,
            'apartments' => $apartments,
            'values' => $values,
            'errors' => $errors,
            'notice' => $notice,
            'filterApartment' => $apartment,
            'filterMonth' => $month,
            'invalidFilter' => $invalidFilter,
            'back' => self::back($values),
        ], $invalidFilter && $status === 200 ? 400 : $status);
    }

    /**
     * Values for the new form from the address: apartment_id, start_date, end_date; each one only when valid.
     *
     * @return array<string, string>
     */
    private function prefill(): array
    {
        $ids = array_map(static fn (array $a): int => (int) $a['id'], $this->queries()->apartments());
        $values = [];
        $apartment = Input::query('apartment_id');
        if ($apartment === 'all' || self::positiveId($apartment, $ids) !== null) {
            $values['apartment_id'] = $apartment;
        }
        foreach (['start_date', 'end_date'] as $field) {
            if (StayDates::isValidDate(Input::query($field))) {
                $values[$field] = Input::query($field);
            }
        }
        return $values;
    }

    /**
     * Where to go after a new block: back to the calendar month it came from, or the list. A closed list of
     * destinations, never an address received from the request (no open redirect).
     *
     * @param array<string, string> $values
     * @return ?array{torna: string, mese: string} the return to the calendar, when asked and valid
     */
    private static function back(array $values): ?array
    {
        $torna = $values['torna'] ?? '';
        $mese = $values['mese'] ?? '';
        return $torna === 'calendario' && self::validMonth($mese) ? ['torna' => 'calendario', 'mese' => $mese] : null;
    }

    private static function validMonth(string $month): bool
    {
        return preg_match('/^\d{4}-(0[1-9]|1[0-2])\z/', $month) === 1 && $month >= '2000-01' && $month <= '2100-12';
    }

    /** @param list<int> $ids */
    private static function positiveId(string $value, array $ids): ?int
    {
        return preg_match('/^[1-9]\d{0,9}\z/', $value) === 1 && in_array((int) $value, $ids, true) ? (int) $value : null;
    }

    private function create(): void
    {
        $values = [];
        foreach (['apartment_id', 'start_date', 'end_date', 'reason', 'torna', 'mese'] as $field) {
            $values[$field] = Input::post($field);
        }
        $apartmentId = preg_match('/^[1-9]\d{0,9}\z/', $values['apartment_id']) === 1 ? (int) $values['apartment_id'] : 0;
        $all = $values['apartment_id'] === 'all';
        $reason = $values['reason'] === '' ? null : $values['reason'];
        $created = 1;

        try {
            $service = Plugin::app()->services()->bookingService();
            if ($all) {
                $created = count($service->createBlockForAll($values['start_date'], $values['end_date'], $reason));
            } else {
                $service->createBlock($apartmentId, $values['start_date'], $values['end_date'], $reason);
            }
        } catch (ValidationException $e) {
            // The service reports date errors on check_in/check_out; the form calls them start/end.
            $errors = [];
            foreach (ErrorMessages::forFields($e->errors()) as $field => $message) {
                $errors[['check_in' => 'start_date', 'check_out' => 'end_date'][$field] ?? $field] = $message;
            }
            $this->index($values, $errors, 422);
            return;
        } catch (ConflictException $e) {
            $this->index($values, [], 409, ErrorMessages::conflict($e));
            return;
        } catch (StateException $e) {
            $this->index($values, ['apartment_id' => ErrorMessages::forCode($e->reason)], 422);
            return;
        } catch (BusyException) {
            $this->index($values, [], 409, self::busyMessage());
            return;
        }

        Flash::ok($all
            ? sprintf(__('Date chiuse su tutti gli appartamenti (%d): non sono più prenotabili.', 'lavolta'), $created)
            : __('Date chiuse: non sono più prenotabili.', 'lavolta'));
        $back = self::back($values);
        $this->redirect($back === null ? AdminUrl::page('blocchi') : AdminUrl::page('calendario', ['mese' => $back['mese']]));
    }
}
