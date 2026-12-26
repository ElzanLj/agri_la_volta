<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Database\RowVersion;
use App\Domain\BusyException;
use App\Domain\ConflictException;
use App\Domain\Money;
use App\Domain\StaleVersionException;
use App\Domain\StateException;
use App\Domain\ValidationException;
use App\Domain\WarningsException;
use App\Http\Admin\ErrorMessages;
use App\Http\Admin\Flash;
use App\Http\Admin\Labels;
use App\Http\Admin\ListFilters;
use App\Http\Request;
use App\Http\Response;
use App\Repository\OutboxRepository;
use App\Support\WhatsApp;

final class BookingController extends BasePage
{
    public function index(Request $request): Response
    {
        $filters = ListFilters::fromRequest($request, Labels::BOOKING_STATUSES, withOrigin: true);
        $valid = $filters->isValid();
        $queries = $this->queries();

        return $this->render('admin/bookings/index', [
            'title' => 'Prenotazioni',
            'filters' => $filters,
            'rows' => $valid ? $queries->bookings($filters) : [],
            'pagination' => $this->pagination($filters->page, $valid ? $queries->countBookings($filters) : 0, ListFilters::PER_PAGE),
            'apartments' => $queries->apartments(),
        ], $valid ? 200 : 400);
    }

    /** @param array<string, string> $params */
    public function show(Request $request, array $params): Response
    {
        $id = $this->id($params);
        $row = $id === null ? null : $this->queries()->booking($id);
        if ($row === null) {
            return $this->notFound();
        }
        $request = $row['booking_request_id'] === null ? null : $this->queries()->request((int) $row['booking_request_id']);
        $locale = $request === null ? 'it' : (string) $request['locale'];
        $firstName = trim((string) strtok((string) $row['guest_name'], ' '));

        return $this->render('admin/bookings/show', [
            'title' => 'Prenotazione n. ' . $row['id'],
            'row' => $row,
            'emails' => (new OutboxRepository($this->app->db()))->forBooking((int) $row['id']),
            'whatsapp' => WhatsApp::linkForPhone($row['phone'], WhatsApp::customerMessage($locale, [
                'first_name' => $firstName === '' ? (string) $row['guest_name'] : $firstName,
                'reference' => $row['request_reference'] === null ? null : (string) $row['request_reference'],
                'apartment' => (string) $row['apartment_name'], 'check_in' => (string) $row['check_in'], 'check_out' => (string) $row['check_out'],
                'adults' => (int) $row['adults'], 'children' => (int) $row['children'], 'pets' => (int) $row['pets'],
            ]), $this->defaultCountryCode()),
        ]);
    }

    /** Confirmation page: nothing changes on GET. @param array<string, string> $params */
    public function cancelForm(Request $request, array $params): Response
    {
        $id = $this->id($params);
        $row = $id === null ? null : $this->queries()->booking($id);
        if ($row === null) {
            return $this->notFound();
        }
        if ($row['status'] !== 'confirmed') {
            Flash::error(ErrorMessages::forCode('booking_not_confirmed'));
            return $this->redirect('/admin/prenotazioni/' . $id);
        }
        return $this->render('admin/bookings/cancel', ['title' => 'Cancella prenotazione n. ' . $row['id'], 'row' => $row, 'errors' => [], 'reason' => '']);
    }

    /** @param array<string, string> $params */
    public function cancel(Request $request, array $params): Response
    {
        $id = $this->id($params);
        if ($id === null) {
            return $this->notFound();
        }
        return $this->attempt(
            fn () => ($this->app->services()->bookingService())->cancelBooking($id, $request->input('motivo') ?: null),
            'Prenotazione cancellata: le date sono di nuovo disponibili. Nessuna email è stata inviata: puoi preparare la bozza di cancellazione dalla pagina della prenotazione.',
            '/admin/prenotazioni/' . $id,
            '/admin/prenotazioni/' . $id,
        );
    }

    public function newForm(Request $request): Response
    {
        return $this->form([], [], 200);
    }

    public function create(Request $request): Response
    {
        $values = [];
        foreach (['apartment_id', 'origin', 'check_in', 'check_out', 'adults', 'children', 'pets', 'guest_name', 'email', 'phone', 'total', 'notes'] as $field) {
            $values[$field] = $request->input($field);
        }

        // An emptied counter means zero, as the form shows by default.
        foreach (['children', 'pets'] as $counter) {
            if (trim($values[$counter]) === '') {
                $values[$counter] = '0';
            }
        }

        // "Calcola il totale dal listino": the form comes back with the amount filled in; nothing is saved.
        if ($request->input('suggest') === '1') {
            return $this->suggest($values);
        }

        $total = trim($values['total']);
        $input = $values + [
            // "invalid" makes the service report invalid_total instead of silently dropping the value.
            'total_cents' => $total === '' ? null : (Money::parse($total) ?? 'invalid'),
        ];

        try {
            $bookingId = ($this->app->services()->bookingService())->createManualBooking($input, $request->input('confirm_warnings') === '1');
        } catch (WarningsException $e) {
            // Nothing was saved: the form comes back with what is unusual and the box "save anyway".
            $warnings = [];
            foreach ($e->warnings() as $field => $code) {
                $warnings[$field] = ErrorMessages::warning($code, $e->context());
            }
            return $this->form($values, [], 409, null, $warnings);
        } catch (ValidationException $e) {
            return $this->form($values, ErrorMessages::forFields($e->errors()), 422);
        } catch (ConflictException $e) {
            return $this->form($values, [], 409, ErrorMessages::conflict($e));
        } catch (StateException $e) {
            return $this->form($values, ['apartment_id' => ErrorMessages::forCode($e->reason)], 422);
        } catch (BusyException) {
            return $this->form($values, [], 503, 'Il sistema è occupato: riprova tra qualche istante.');
        }

        Flash::ok('Prenotazione registrata.');
        return $this->redirect('/admin/prenotazioni/' . $bookingId);
    }

    /** @param array<string, string> $values */
    private function suggest(array $values): Response
    {
        try {
            $quote = ($this->app->services()->bookingService())->suggestedQuote($values);
        } catch (ValidationException $e) {
            return $this->form($values, ErrorMessages::forFields($e->errors()), 422);
        } catch (StateException $e) {
            return $this->form($values, ['apartment_id' => ErrorMessages::forCode($e->reason)], 422);
        }
        if ($quote->totalCents === null) {
            return $this->form($values, [], 200, null, [], 'Il listino non copre tutte le notti: non c\'è un totale da suggerire. Scrivi tu l\'importo, se lo conosci.');
        }
        $values['total'] = Money::plain($quote->totalCents);
        return $this->form($values, [], 200, null, [], 'Totale suggerito dal listino: ' . Labels::money($quote->totalCents) . ' (è già scritto nel campo «Totale»: puoi cambiarlo). La prenotazione non è stata ancora registrata.');
    }

    /** @param array<string, string> $params */
    public function editForm(Request $request, array $params): Response
    {
        $id = $this->id($params);
        $row = $id === null ? null : $this->queries()->booking($id);
        if ($row === null) {
            return $this->notFound();
        }
        if ($row['status'] !== 'confirmed') {
            Flash::error(ErrorMessages::forCode('booking_not_confirmed'));
            return $this->redirect('/admin/prenotazioni/' . $id);
        }
        return $this->editPage($row, [
            'check_in' => (string) $row['check_in'], 'check_out' => (string) $row['check_out'],
            'adults' => (string) $row['adults'], 'children' => (string) $row['children'], 'pets' => (string) $row['pets'],
            'guest_name' => (string) $row['guest_name'], 'email' => (string) ($row['email'] ?? ''), 'phone' => (string) ($row['phone'] ?? ''),
            'total' => $row['total_cents'] === null ? '' : Money::plain((int) $row['total_cents']), 'notes' => (string) ($row['notes'] ?? ''),
        ], (int) $row['row_version'], [], 200);
    }

    /** @param array<string, string> $params */
    public function update(Request $request, array $params): Response
    {
        $id = $this->id($params);
        $row = $id === null ? null : $this->queries()->booking($id);
        if ($row === null) {
            return $this->notFound();
        }
        $values = [];
        foreach (['check_in', 'check_out', 'adults', 'children', 'pets', 'guest_name', 'email', 'phone', 'total', 'notes'] as $field) {
            $values[$field] = $request->input($field);
        }
        foreach (['children', 'pets'] as $counter) {
            if (trim($values[$counter]) === '') {
                $values[$counter] = '0';
            }
        }
        $total = trim($values['total']);
        $input = $values + ['total_cents' => $total === '' ? null : (Money::parse($total) ?? 'invalid')];
        $version = RowVersion::parse($request->rawInput(RowVersion::FIELD));

        try {
            ($this->app->services()->bookingService())->updateBooking((int) $row['id'], $input, $version, $request->input('confirm_warnings') === '1');
        } catch (WarningsException $e) {
            $warnings = [];
            foreach ($e->warnings() as $field => $code) {
                $warnings[$field] = ErrorMessages::warning($code, $e->context());
            }
            return $this->editPage($row, $values, $version, [], 409, null, false, $warnings);
        } catch (StaleVersionException) {
            return $this->editPage($row, $values, $version, [], 409, 'Qualcun altro ha modificato questa prenotazione mentre la stavi modificando: non è stato salvato nulla. Ricarica la pagina per vedere i valori attuali (quello che hai scritto qui sotto resta visibile).', true);
        } catch (ValidationException $e) {
            $errors = ErrorMessages::forFields($e->errors());
            if (isset($errors['total_cents'])) {
                $errors['total'] = $errors['total_cents'];
            }
            return $this->editPage($row, $values, $version, $errors, 422);
        } catch (ConflictException $e) {
            return $this->editPage($row, $values, $version, [], 409, ErrorMessages::conflict($e));
        } catch (StateException $e) {
            Flash::error(ErrorMessages::forCode($e->reason));
            return $this->redirect('/admin/prenotazioni/' . $row['id']);
        } catch (BusyException) {
            return $this->editPage($row, $values, $version, [], 503, 'Il sistema è occupato: riprova tra qualche istante.');
        }

        Flash::ok('Prenotazione modificata. Nessuna email è stata inviata al cliente: se serve avvisarlo, scrivigli tu.');
        return $this->redirect('/admin/prenotazioni/' . $row['id']);
    }

    /** @param array<string, string> $params */
    public function restore(Request $request, array $params): Response
    {
        $id = $this->id($params);
        if ($id === null) {
            return $this->notFound();
        }
        return $this->attempt(
            fn () => ($this->app->services()->bookingService())->restoreBooking($id),
            'Prenotazione ripristinata: le date sono di nuovo occupate.',
            '/admin/prenotazioni/' . $id,
            '/admin/prenotazioni/' . $id,
        );
    }

    /** @param array<string, mixed> $row @param array<string, string> $values @param array<string, string> $errors @param array<string, string> $warnings */
    private function editPage(array $row, array $values, int $version, array $errors, int $status, ?string $notice = null, bool $stale = false, array $warnings = []): Response
    {
        return $this->render('admin/bookings/edit', [
            'title' => 'Modifica prenotazione n. ' . $row['id'],
            'row' => $row,
            'values' => $values,
            'version' => $version,
            'errors' => $errors,
            'notice' => $notice,
            'stale' => $stale,
            'warnings' => $warnings,
        ], $status);
    }

    /** @param array<string, string> $values @param array<string, string> $errors @param array<string, string> $warnings unusual but allowed: the box "save anyway" */
    private function form(array $values, array $errors, int $status, ?string $notice = null, array $warnings = [], ?string $suggestion = null): Response
    {
        $errors['total'] = $errors['total_cents'] ?? $errors['total'] ?? '';
        if ($errors['total'] === '') {
            unset($errors['total']);
        }
        return $this->render('admin/bookings/new', [
            'title' => 'Nuova prenotazione',
            'values' => $values,
            'errors' => $errors,
            'notice' => $notice,
            'warnings' => $warnings,
            'suggestion' => $suggestion,
            'apartments' => $this->queries()->apartments(),
        ], $status);
    }
}
