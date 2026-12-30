<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Admin\ErrorMessages;
use LaVolta\Admin\Labels;
use LaVolta\Database\RowVersion;
use LaVolta\Domain\BusyException;
use LaVolta\Domain\ConflictException;
use LaVolta\Domain\Money;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\StateException;
use LaVolta\Domain\StayDates;
use LaVolta\Domain\ValidationException;
use LaVolta\Domain\WarningsException;
use LaVolta\Mail\CancellationDraft;
use LaVolta\Repository\ListFilters;
use LaVolta\Repository\OutboxRepository;
use LaVolta\Site\Contacts;
use LaVolta\Site\SiteSettings;
use LaVolta\Support\AuditLog;
use LaVolta\Support\BusinessDay;
use LaVolta\Support\WhatsApp;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Flash;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\RecordPage;
use LaVolta\Wp\Plugin;
use Throwable;

/**
 * The bookings: list, detail, manual booking (view=nuova), modification (view=modifica), cancellation
 * (view=cancella), restore and the cancellation e-mail (view=bozza), which leaves only on an explicit POST.
 */
final class BookingsPage extends RecordPage
{
    private const SUBJECT_MAX = 200;
    private const BODY_MAX = 10000;

    /** Fields shared by the manual booking and the modification. */
    private const FIELDS = ['check_in', 'check_out', 'adults', 'children', 'pets', 'guest_name', 'email', 'phone', 'total', 'notes'];

    public function slug(): string
    {
        return AdminUrl::slug('prenotazioni');
    }

    public function title(): string
    {
        return __('Prenotazioni', 'lavolta');
    }

    protected function prepare(): void
    {
        $view = Input::query('view');
        if (!$this->hasId()) {
            match ($view) {
                '' => $this->index(),
                'nuova' => $this->newForm($this->prefill()),
                default => $this->notFound(),
            };
            return;
        }
        $row = $this->row();
        if ($row === null) {
            $this->notFound();
            return;
        }
        match ($view) {
            '' => $this->detail($row),
            'modifica' => $this->editForm($row),
            'cancella' => $this->cancelForm($row),
            'bozza' => $this->draftForm($row),
            default => $this->notFound(),
        };
    }

    protected function handlePost(): void
    {
        $id = $this->id() ?? 0;
        switch (Input::post('lavolta_form')) {
            case 'create':
                $this->verifyPost('booking_create');
                $this->create();
                return;
            case 'update':
                $this->verifyPost('booking_update', $id);
                $action = $this->update(...);
                break;
            case 'cancel':
                $this->verifyPost('booking_cancel', $id);
                $action = $this->cancel(...);
                break;
            case 'restore':
                $this->verifyPost('booking_restore', $id);
                $action = $this->restore(...);
                break;
            case 'draft':
                $this->verifyPost('booking_draft', $id);
                $action = $this->draftSend(...);
                break;
            default:
                $this->refuse();
        }
        $row = $this->row();
        if ($row === null) {
            $this->notFound();
            return;
        }
        $action($row);
    }

    /** @return array<string, mixed>|null */
    private function row(): ?array
    {
        $id = $this->id();
        return $id === null ? null : $this->queries()->booking($id);
    }

    /** @param array<string, mixed> $row */
    private static function detailUrl(array $row): string
    {
        return AdminUrl::page('prenotazioni', ['id' => (int) $row['id']]);
    }

    /** A screen for confirmed bookings only. @param array<string, mixed> $row */
    private function requireConfirmed(array $row): void
    {
        if ($row['status'] !== 'confirmed') {
            Flash::error(ErrorMessages::forCode('booking_not_confirmed'));
            $this->redirect(self::detailUrl($row));
        }
    }

    // === List and detail =========================================================

    private function index(): void
    {
        // Default view «In arrivo e in corso»: confirmed, departure today or later, the nearest arrival first.
        $filters = ListFilters::fromQuery(Input::queryAll(), Labels::BOOKING_STATUSES, withOrigin: true,
            defaultView: ['stato' => 'confirmed', 'periodo' => 'future'], withPeriod: true);
        $valid = $filters->isValid();
        $queries = $this->queries();
        $today = BusinessDay::today();

        $this->show('bookings/index', $this->title(), [
            'filters' => $filters,
            'rows' => $valid ? $queries->bookings($filters, true, $today) : [],
            'pagination' => $this->pagination($filters->page, $valid ? $queries->countBookings($filters, $today) : 0, ListFilters::PER_PAGE),
            'counts' => $valid ? $queries->bookingViewCounts($filters, $today) : null,
            'apartments' => $queries->apartments(),
            'today' => $today,
        ], $valid ? 200 : 400);
    }

    /** @param array<string, mixed> $row */
    private function detail(array $row): void
    {
        $app = Plugin::app();
        $request = $row['booking_request_id'] === null ? null : $this->queries()->request((int) $row['booking_request_id']);
        $locale = $request === null ? 'it' : (string) $request['locale'];
        $firstName = trim((string) strtok((string) $row['guest_name'], ' '));

        $this->show('bookings/show', sprintf(__('Prenotazione n. %d', 'lavolta'), $row['id']), [
            'row' => $row,
            'emails' => (new OutboxRepository($app->db()))->forBooking((int) $row['id']),
            'whatsapp' => WhatsApp::linkForPhone($row['phone'], WhatsApp::customerMessage($locale, [
                'first_name' => $firstName === '' ? (string) $row['guest_name'] : $firstName,
                'reference' => $row['request_reference'] === null ? null : (string) $row['request_reference'],
                'apartment' => (string) $row['apartment_name'], 'check_in' => (string) $row['check_in'], 'check_out' => (string) $row['check_out'],
                'adults' => (int) $row['adults'], 'children' => (int) $row['children'], 'pets' => (int) $row['pets'],
            ]), $app->config->string('WHATSAPP_DEFAULT_COUNTRY_CODE', '39')),
        ]);
    }

    // === Manual booking ==========================================================

    /**
     * What was typed; an emptied counter means zero, as the form shows by default.
     *
     * @param list<string> $fields
     * @return array<string, string>
     */
    private static function posted(array $fields): array
    {
        $values = [];
        foreach ($fields as $field) {
            $values[$field] = Input::post($field);
        }
        foreach (['children', 'pets'] as $counter) {
            if ($values[$counter] === '') {
                $values[$counter] = '0';
            }
        }
        return $values;
    }

    /**
     * The values as the service wants them: "invalid" makes it report invalid_total instead of silently dropping
     * an amount it cannot read.
     *
     * @param array<string, string> $values
     * @return array<string, mixed>
     */
    private static function serviceInput(array $values): array
    {
        return $values + ['total_cents' => $values['total'] === '' ? null : (Money::parse($values['total']) ?? 'invalid')];
    }

    /**
     * @param array<string, string> $errors field => code
     * @return array<string, string> field => message, the total under the name of its field
     */
    private static function fieldErrors(array $errors): array
    {
        $messages = ErrorMessages::forFields($errors);
        if (isset($messages['total_cents'])) {
            $messages['total'] = $messages['total_cents'];
        }
        return $messages;
    }

    /** @return array<string, string> */
    private static function warningMessages(WarningsException $e): array
    {
        $warnings = [];
        foreach ($e->warnings() as $field => $code) {
            $warnings[$field] = ErrorMessages::warning($code, $e->context());
        }
        return $warnings;
    }

    /**
     * Values of the new form from the address (the calendar sends apartment and dates): each one only when valid,
     * otherwise left empty. Nothing is checked against the occupancy here: the service does it, under lock, on saving.
     *
     * @return array<string, string>
     */
    private function prefill(): array
    {
        $values = [];
        $apartment = Input::query('apartment_id');
        if (preg_match('/^[1-9]\d{0,9}\z/', $apartment) === 1 && $this->queries()->apartment((int) $apartment) !== null) {
            $values['apartment_id'] = $apartment;
        }
        foreach (['check_in', 'check_out'] as $field) {
            if (StayDates::isValidDate(Input::query($field))) {
                $values[$field] = Input::query($field);
            }
        }
        return $values;
    }

    /**
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @param array<string, string> $warnings unusual but allowed: the box "save anyway"
     */
    private function newForm(array $values, array $errors = [], int $status = 200, ?string $notice = null, array $warnings = [], ?string $suggestion = null): void
    {
        $this->show('bookings/new', __('Nuova prenotazione manuale', 'lavolta'), [
            'values' => $values,
            'errors' => $errors,
            'notice' => $notice,
            'warnings' => $warnings,
            'suggestion' => $suggestion,
            'apartments' => $this->queries()->apartments(),
        ], $status);
    }

    private function create(): void
    {
        $values = self::posted(['apartment_id', 'origin', ...self::FIELDS]);

        // "Calcola il totale dal listino": the form comes back with the amount filled in; nothing is saved.
        if (Input::post('suggest') === '1') {
            $this->suggest($values);
            return;
        }

        try {
            $id = Plugin::app()->services()->bookingService()->createManualBooking(self::serviceInput($values), Input::post('confirm_warnings') === '1');
        } catch (WarningsException $e) {
            // Nothing was saved: the form comes back with what is unusual and the box "save anyway".
            $this->newForm($values, [], 409, null, self::warningMessages($e));
            return;
        } catch (ValidationException $e) {
            $this->newForm($values, self::fieldErrors($e->errors()), 422);
            return;
        } catch (ConflictException $e) {
            $this->newForm($values, [], 409, ErrorMessages::conflict($e));
            return;
        } catch (StateException $e) {
            $this->newForm($values, ['apartment_id' => ErrorMessages::forCode($e->reason)], 422);
            return;
        } catch (BusyException) {
            $this->newForm($values, [], 409, self::busyMessage());
            return;
        }

        Flash::ok(__('Prenotazione registrata.', 'lavolta'));
        $this->redirect(AdminUrl::page('prenotazioni', ['id' => $id]));
    }

    /** @param array<string, string> $values */
    private function suggest(array $values): void
    {
        try {
            $quote = Plugin::app()->services()->bookingService()->suggestedQuote($values);
        } catch (ValidationException $e) {
            $this->newForm($values, self::fieldErrors($e->errors()), 422);
            return;
        } catch (StateException $e) {
            $this->newForm($values, ['apartment_id' => ErrorMessages::forCode($e->reason)], 422);
            return;
        }
        if ($quote->totalCents === null) {
            $this->newForm($values, suggestion: __('Il listino non copre tutte le notti: non c\'è un totale da suggerire. Scrivi tu l\'importo, se lo conosci.', 'lavolta'));
            return;
        }
        $values['total'] = Money::plain($quote->totalCents);
        $this->newForm($values, suggestion: sprintf(
            __('Totale suggerito dal listino: %s (è già scritto nel campo «Totale»: puoi cambiarlo). La prenotazione non è stata ancora registrata.', 'lavolta'),
            Labels::money($quote->totalCents),
        ));
    }

    // === Modification ============================================================

    /** @param array<string, mixed> $row */
    private function editForm(array $row): void
    {
        $this->requireConfirmed($row);
        $this->editScreen($row, [
            'check_in' => (string) $row['check_in'], 'check_out' => (string) $row['check_out'],
            'adults' => (string) $row['adults'], 'children' => (string) $row['children'], 'pets' => (string) $row['pets'],
            'guest_name' => (string) $row['guest_name'], 'email' => (string) ($row['email'] ?? ''), 'phone' => (string) ($row['phone'] ?? ''),
            'total' => $row['total_cents'] === null ? '' : Money::plain((int) $row['total_cents']), 'notes' => (string) ($row['notes'] ?? ''),
        ], (int) $row['row_version']);
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @param array<string, string> $warnings
     */
    private function editScreen(array $row, array $values, int $version, array $errors = [], int $status = 200, ?string $notice = null, bool $stale = false, array $warnings = []): void
    {
        $this->show('bookings/edit', sprintf(__('Modifica prenotazione n. %d', 'lavolta'), $row['id']), [
            'row' => $row,
            'values' => $values,
            'version' => $version,
            'errors' => $errors,
            'notice' => $notice,
            'stale' => $stale,
            'warnings' => $warnings,
        ], $status);
    }

    /** @param array<string, mixed> $row */
    private function update(array $row): void
    {
        $values = self::posted(self::FIELDS);
        $version = RowVersion::parse(Input::post(RowVersion::FIELD));

        try {
            Plugin::app()->services()->bookingService()->updateBooking((int) $row['id'], self::serviceInput($values), $version, Input::post('confirm_warnings') === '1');
        } catch (WarningsException $e) {
            $this->editScreen($row, $values, $version, [], 409, null, false, self::warningMessages($e));
            return;
        } catch (StaleVersionException) {
            $this->editScreen($row, $values, $version, [], 409, __('Qualcun altro ha modificato questa prenotazione mentre la stavi modificando: non è stato salvato nulla. Ricarica la pagina per vedere i valori attuali (quello che hai scritto qui sotto resta visibile).', 'lavolta'), true);
            return;
        } catch (ValidationException $e) {
            $this->editScreen($row, $values, $version, self::fieldErrors($e->errors()), 422);
            return;
        } catch (ConflictException $e) {
            $this->editScreen($row, $values, $version, [], 409, ErrorMessages::conflict($e));
            return;
        } catch (StateException $e) {
            Flash::error(ErrorMessages::forCode($e->reason));
            $this->redirect(self::detailUrl($row));
        } catch (BusyException) {
            $this->editScreen($row, $values, $version, [], 409, self::busyMessage());
            return;
        }

        Flash::ok(__('Prenotazione modificata. Nessuna email è stata inviata al cliente: se serve avvisarlo, scrivigli tu.', 'lavolta'));
        $this->redirect(self::detailUrl($row));
    }

    // === Cancellation and restore ================================================

    /** @param array<string, mixed> $row */
    private function cancelForm(array $row): void
    {
        $this->requireConfirmed($row);
        $this->cancelScreen($row, '');
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, string> $errors
     */
    private function cancelScreen(array $row, string $reason, array $errors = [], int $status = 200, ?string $notice = null): void
    {
        $this->show('bookings/cancel', sprintf(__('Cancella la prenotazione n. %d', 'lavolta'), $row['id']), [
            'row' => $row,
            'reason' => $reason,
            'errors' => $errors,
            'notice' => $notice,
        ], $status);
    }

    /** @param array<string, mixed> $row */
    private function cancel(array $row): void
    {
        $reason = Input::post('motivo');
        try {
            Plugin::app()->services()->bookingService()->cancelBooking((int) $row['id'], $reason === '' ? null : $reason);
        } catch (ValidationException $e) {
            // The service names the field "reason"; the form calls it "motivo".
            $this->cancelScreen($row, $reason, ['motivo' => implode(' ', ErrorMessages::forFields($e->errors()))], 422);
            return;
        } catch (BusyException) {
            $this->cancelScreen($row, $reason, [], 409, self::busyMessage());
            return;
        } catch (StateException $e) {
            Flash::error(ErrorMessages::forCode($e->reason));
            $this->redirect(self::detailUrl($row));
        }

        Flash::ok(__('Prenotazione cancellata: le date sono di nuovo disponibili. Nessuna email è stata inviata: puoi preparare la bozza di cancellazione dalla pagina della prenotazione.', 'lavolta'));
        $this->redirect(self::detailUrl($row));
    }

    /** @param array<string, mixed> $row */
    private function restore(array $row): void
    {
        $id = (int) $row['id'];
        $this->attempt(
            static fn () => Plugin::app()->services()->bookingService()->restoreBooking($id),
            static fn (): string => __('Prenotazione ripristinata: le date sono di nuovo occupate.', 'lavolta'),
            static fn (): string => self::detailUrl($row),
            self::detailUrl($row),
        );
    }

    // === Cancellation e-mail =====================================================

    /** @param array<string, mixed> $row */
    private function requireCancelled(array $row): void
    {
        if ($row['status'] !== 'cancelled') {
            Flash::error(__('La bozza di cancellazione è disponibile solo dopo aver cancellato la prenotazione.', 'lavolta'));
            $this->redirect(self::detailUrl($row));
        }
    }

    /** The language asked for, otherwise that of the request the booking came from. @param array<string, mixed> $row */
    private function locale(string $asked, array $row): string
    {
        if (in_array($asked, ['it', 'en'], true)) {
            return $asked;
        }
        $request = $row['booking_request_id'] === null ? null : $this->queries()->request((int) $row['booking_request_id']);
        return $request === null ? 'it' : (string) $request['locale'];
    }

    /** @param array<string, mixed> $row @return array{subject: string, body: string} */
    private static function defaultDraft(array $row, string $locale): array
    {
        $app = Plugin::app();
        try {
            $settings = SiteSettings::fromDatabase($app->db());
        } catch (Throwable) {
            $settings = SiteSettings::empty();
        }
        return CancellationDraft::build($row, $locale, Contacts::fromSettings($settings, $app->config, $locale)->signature('Agriturismo La Volta'));
    }

    /** @param array<string, mixed> $row */
    private function draftForm(array $row): void
    {
        $this->requireCancelled($row);
        $locale = $this->locale(Input::query('lingua'), $row);
        $draft = self::defaultDraft($row, $locale);
        $this->draftScreen($row, $locale, $draft['subject'], $draft['body']);
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, string> $errors
     */
    private function draftScreen(array $row, string $locale, string $subject, string $body, array $errors = [], int $status = 200): void
    {
        $email = trim((string) ($row['email'] ?? ''));
        $default = self::defaultDraft($row, $locale);
        // mailto: uses the default text (a link cannot follow edits made in the page).
        $mailto = $email === '' ? null : 'mailto:' . rawurlencode($email) . '?subject=' . rawurlencode($default['subject'])
            . (strlen($default['body']) <= 1500 ? '&body=' . rawurlencode($default['body']) : '');

        $this->show('email/draft', sprintf(__('Bozza di cancellazione — prenotazione n. %d', 'lavolta'), $row['id']), [
            'booking' => $row,
            'locale' => $locale,
            'subject' => $subject,
            'body' => $body,
            'errors' => $errors,
            'mailto' => $mailto,
            'hasEmail' => $email !== '',
        ], $status);
    }

    /** @param array<string, mixed> $row */
    private function draftSend(array $row): void
    {
        $this->requireCancelled($row);
        $locale = $this->locale(Input::post('lingua'), $row);
        $subject = Input::post('subject');
        $body = trim(str_replace("\r\n", "\n", Input::post('body')));

        $errors = [];
        if (trim((string) ($row['email'] ?? '')) === '') {
            $errors['body'] = __('La prenotazione non ha un indirizzo email: copia il testo e invialo con un altro mezzo.', 'lavolta');
        }
        if ($subject === '' || mb_strlen($subject) > self::SUBJECT_MAX) {
            $errors['subject'] = sprintf(__('Indica l\'oggetto (massimo %d caratteri).', 'lavolta'), self::SUBJECT_MAX);
        }
        if ($body === '' || mb_strlen($body) > self::BODY_MAX) {
            $errors['body'] ??= sprintf(__('Il testo è obbligatorio (massimo %d caratteri).', 'lavolta'), self::BODY_MAX);
        } elseif (CancellationDraft::hasPlaceholder($body)) {
            $errors['body'] = __('Sostituisci o rimuovi il testo tra parentesi quadre prima di inviare.', 'lavolta');
        }
        if ($errors !== []) {
            $this->draftScreen($row, $locale, $subject, $body, $errors, 422);
            return;
        }

        // Only now, on an explicit admin action, the message is queued; it is sent after the insert has committed.
        $app = Plugin::app();
        $outbox = new OutboxRepository($app->db());
        $id = $outbox->enqueue('cancellation', $row['booking_request_id'] === null ? null : (int) $row['booking_request_id'], (int) $row['id'], $locale, $subject, $body);
        (new AuditLog($app->db()))->record('booking', (int) $row['id'], 'email_queued', 'Email di cancellazione inviata dall\'amministratore', null, ['outbox_id' => $id]);
        $app->services()->notifications()->dispatch($id); // never throws
        $sent = $outbox->find($id);

        match ($sent['status'] ?? '') {
            'sent' => Flash::ok(__('Email di cancellazione inviata.', 'lavolta')),
            'failed' => Flash::error(sprintf(__('Email NON inviata: %s. Puoi riprovare dalla pagina Email.', 'lavolta'), (string) $sent['error_message'])),
            default => Flash::ok(__('Email di cancellazione in coda: verrà inviata a breve.', 'lavolta')),
        };
        $this->redirect(self::detailUrl($row));
    }
}
