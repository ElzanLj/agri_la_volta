<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Admin\Labels;
use LaVolta\Repository\ListFilters;
use LaVolta\Repository\OutboxRepository;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Flash;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\RecordPage;
use LaVolta\Wp\Plugin;

/** The e-mail queue: status and manual retry. Nothing here writes a new message. */
final class EmailPage extends RecordPage
{
    public function slug(): string
    {
        return AdminUrl::slug('email');
    }

    public function title(): string
    {
        return __('Email', 'lavolta');
    }

    protected function prepare(): void
    {
        if ($this->hasId() || Input::query('view') !== '') {
            $this->notFound();
            return;
        }
        $filters = ListFilters::fromQuery(Input::queryAll(), Labels::EMAIL_STATUSES);
        $valid = $filters->isValid();
        $outbox = new OutboxRepository(Plugin::app()->db());

        $this->show('email/index', $this->title(), [
            'filters' => $filters,
            'rows' => $valid ? $outbox->list($filters->status, ListFilters::PER_PAGE, $filters->offset()) : [],
            'pagination' => $this->pagination($filters->page, $valid ? $outbox->count($filters->status) : 0, ListFilters::PER_PAGE),
            'counts' => $outbox->countsByStatus(),
            'transport' => strtolower(Plugin::app()->config->string('MAIL_TRANSPORT', 'smtp')),
        ], $valid ? 200 : 400);
    }

    /** "Retry" of this page and of the pages of a request or a booking (templates/admin/_email_status.php). */
    protected function handlePost(): void
    {
        if (Input::post('lavolta_form') !== 'retry') {
            $this->refuse();
        }
        $id = $this->id() ?? 0;
        $this->verifyPost('email_retry', $id);

        $app = Plugin::app();
        $outbox = new OutboxRepository($app->db());
        $row = $id === 0 ? null : $outbox->find($id);
        if ($row === null) {
            $this->notFound();
            return;
        }
        $list = AdminUrl::page('email');
        if (in_array($row['status'], ['sent', 'skipped'], true)) {
            Flash::error($row['status'] === 'sent'
                ? __('Questa email è già stata inviata.', 'lavolta')
                : __('Questa email è già stata saltata.', 'lavolta'));
            $this->redirect($list);
        }

        $outcome = $app->services()->notifications()->retry($id);
        match ($outcome) {
            'sent' => Flash::ok(__('Email inviata.', 'lavolta')),
            'skipped' => Flash::error(__('Nessun indirizzo a cui scrivere: email saltata.', 'lavolta')),
            'busy' => Flash::error(__('Questa email è già in corso di invio: riprova tra qualche istante.', 'lavolta')),
            default => Flash::error(sprintf(
                __('Email NON inviata: %s', 'lavolta'),
                (string) ($outbox->find($id)['error_message'] ?? __('errore sconosciuto', 'lavolta')),
            )),
        };
        $this->redirect($list);
    }
}
