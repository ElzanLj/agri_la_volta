<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Admin\EmailStatusText;
use LaVolta\Admin\ErrorMessages;
use LaVolta\Admin\Labels;
use LaVolta\Domain\GuestCounts;
use LaVolta\Domain\PriceQuote;
use LaVolta\Domain\StayDates;
use LaVolta\Domain\ValidationException;
use LaVolta\Mail\MessageBuilder;
use LaVolta\Mail\NoRecipientException;
use LaVolta\Repository\ListFilters;
use LaVolta\Repository\OutboxRepository;
use LaVolta\Support\BusinessDay;
use LaVolta\Support\WhatsApp;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Flash;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\RecordPage;
use LaVolta\Wp\Plugin;
use Throwable;

/**
 * The requests from the website: list, detail, confirmation and rejection (view=rifiuta shows what will be sent
 * before anything is written).
 */
final class RequestsPage extends RecordPage
{
    public function slug(): string
    {
        return AdminUrl::slug('richieste');
    }

    public function title(): string
    {
        return __('Richieste', 'lavolta');
    }

    protected function prepare(): void
    {
        $view = Input::query('view');
        if (!$this->hasId() && $view === '') {
            $this->index();
            return;
        }
        $row = $this->row();
        if ($row === null || !in_array($view, ['', 'rifiuta'], true)) {
            $this->notFound();
            return;
        }
        $view === '' ? $this->detail($row) : $this->rejectForm($row);
    }

    protected function handlePost(): void
    {
        $id = $this->id() ?? 0;
        $form = Input::post('lavolta_form');
        if ($form === 'confirm') {
            $this->verifyPost('request_confirm', $id);
            $this->confirm();
        } elseif ($form === 'reject') {
            $this->verifyPost('request_reject', $id);
            $this->reject();
        } else {
            $this->refuse();
        }
    }

    /** @return array<string, mixed>|null */
    private function row(): ?array
    {
        $id = $this->id();
        return $id === null ? null : $this->queries()->request($id);
    }

    private function index(): void
    {
        // Default view «Da gestire»: the pending ones (the expired among them carry the badge «Scaduta»).
        $filters = ListFilters::fromQuery(Input::queryAll(), Labels::REQUEST_STATUSES, defaultView: ['stato' => 'pending']);
        $valid = $filters->isValid();
        $queries = $this->queries();

        $this->show('requests/index', $this->title(), [
            'filters' => $filters,
            'rows' => $valid ? $queries->requests($filters) : [],
            'pagination' => $this->pagination($filters->page, $valid ? $queries->countRequests($filters) : 0, ListFilters::PER_PAGE),
            'counts' => $valid ? $queries->requestCountsByStatus($filters) : [],
            'apartments' => $queries->apartments(),
            'today' => BusinessDay::today(),
        ], $valid ? 200 : 400);
    }

    /** @param array<string, mixed> $row */
    private function detail(array $row): void
    {
        $app = Plugin::app();
        $snapshot = json_decode((string) $row['price_breakdown'], true);

        $this->show('requests/show', sprintf(__('Richiesta %s', 'lavolta'), $row['reference']), [
            'row' => $row,
            'booking' => $this->queries()->bookingOfRequest((int) $row['id']),
            'summary' => is_array($snapshot) ? PriceQuote::fromSnapshot($snapshot)->summary('it') : null,
            'priceCheck' => $this->priceCheck($row),
            'expired' => $row['status'] === 'pending' && (string) $row['check_in'] < BusinessDay::today(),
            'emails' => (new OutboxRepository($app->db()))->forRequest((int) $row['id']),
            'whatsapp' => WhatsApp::linkForPhone($row['phone'], WhatsApp::customerMessage((string) $row['locale'], [
                'first_name' => (string) $row['first_name'], 'reference' => (string) $row['reference'], 'apartment' => (string) $row['apartment_name'],
                'check_in' => (string) $row['check_in'], 'check_out' => (string) $row['check_out'],
                'adults' => (int) $row['adults'], 'children' => (int) $row['children'], 'pets' => (int) $row['pets'],
            ]), $app->config->string('WHATSAPP_DEFAULT_COUNTRY_CODE', '39')),
        ]);
    }

    /**
     * What the price list gives TODAY for a pending request, when it differs from what the guest was quoted.
     * Only a warning: confirming always keeps the quoted price, because that is the one the guest saw.
     *
     * @param array<string, mixed> $row
     * @return array{quoted: ?int, current: ?int}|null
     */
    private function priceCheck(array $row): ?array
    {
        if ($row['status'] !== 'pending') {
            return null;
        }
        try {
            $quote = Plugin::app()->services()->priceQuoter()->quote(
                (int) $row['apartment_id'],
                StayDates::fromStrings((string) $row['check_in'], (string) $row['check_out'], 36500),
                GuestCounts::from((int) $row['adults'], (int) $row['children'], (int) $row['pets']),
            );
        } catch (ValidationException) {
            return null; // not computable (an old request with values the form no longer accepts): nothing to compare
        }
        $quoted = $row['quoted_total_cents'] === null ? null : (int) $row['quoted_total_cents'];
        return $quote->totalCents === $quoted ? null : ['quoted' => $quoted, 'current' => $quote->totalCents];
    }

    /**
     * Step before a rejection: what is being rejected and the exact e-mail the guest will receive. Reading only.
     *
     * @param array<string, mixed> $row
     */
    private function rejectForm(array $row): void
    {
        if ($row['status'] !== 'pending') {
            Flash::error(ErrorMessages::forCode('request_not_pending'));
            $this->redirect(AdminUrl::page('richieste', ['id' => (int) $row['id']]));
        }

        // The same builder that renders the e-mail when it is sent, so the preview is what the guest gets.
        $app = Plugin::app();
        $preview = null;
        $problem = null;
        try {
            $message = (new MessageBuilder($app->db(), $app->config, $app->requestLink()))->build([
                'type' => 'request_rejected', 'booking_request_id' => (int) $row['id'], 'booking_id' => null,
            ]);
            $preview = ['to' => $message->to, 'subject' => $message->subject, 'body' => $message->body];
        } catch (NoRecipientException) {
            $problem = __('Questa richiesta non ha un indirizzo email valido: il cliente non riceverà nessun messaggio.', 'lavolta');
        } catch (Throwable) {
            $problem = __('Non è stato possibile preparare l\'anteprima dell\'email.', 'lavolta');
        }

        $this->show('requests/reject', sprintf(__('Rifiuta la richiesta %s', 'lavolta'), $row['reference']), [
            'row' => $row,
            'preview' => $preview,
            'previewProblem' => $problem,
        ]);
    }

    private function confirm(): void
    {
        $row = $this->row();
        if ($row === null) {
            $this->notFound();
            return;
        }
        $id = (int) $row['id'];
        $this->attempt(
            static fn (): array => Plugin::app()->services()->bookingService()->confirmRequest($id),
            static fn (): string => __('Richiesta confermata: la prenotazione è stata creata.', 'lavolta') . ' '
                . EmailStatusText::forRequest(Plugin::app()->db(), $id, 'request_confirmed'),
            static fn (array $result): string => AdminUrl::page('prenotazioni', ['id' => (int) $result['booking_id']]),
            AdminUrl::page('richieste', ['id' => $id]),
        );
    }

    private function reject(): void
    {
        $row = $this->row();
        if ($row === null) {
            $this->notFound();
            return;
        }
        $id = (int) $row['id'];
        // Only the confirmation page sends this field: a direct POST changes nothing and leads to that page.
        if (Input::post('conferma') !== '1') {
            $this->redirect(AdminUrl::page('richieste', ['id' => $id, 'view' => 'rifiuta']));
        }
        $detail = AdminUrl::page('richieste', ['id' => $id]);
        $this->attempt(
            static fn () => Plugin::app()->services()->bookingService()->rejectRequest($id),
            static fn (): string => __('Richiesta rifiutata.', 'lavolta') . ' '
                . EmailStatusText::forRequest(Plugin::app()->db(), $id, 'request_rejected'),
            static fn (): string => $detail,
            $detail,
        );
    }
}
