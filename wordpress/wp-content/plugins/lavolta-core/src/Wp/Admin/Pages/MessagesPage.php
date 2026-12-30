<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Admin\Labels;
use LaVolta\Repository\ContactMessageRepository;
use LaVolta\Repository\ListFilters;
use LaVolta\Repository\OutboxRepository;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Flash;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\RecordPage;
use LaVolta\Wp\Plugin;

/**
 * The messages of "Scriveteci": list, one message, reply from the owner's own mail program, "handled". Nothing is
 * answered automatically and nothing is deleted.
 */
final class MessagesPage extends RecordPage
{
    /** value => label of the badge */
    private const STATUSES = ['new' => 'Nuovo', 'handled' => 'Gestito'];

    public function slug(): string
    {
        return AdminUrl::slug('messaggi');
    }

    public function title(): string
    {
        return __('Messaggi', 'lavolta');
    }

    protected function prepare(): void
    {
        if (!$this->hasId()) {
            $this->index();
            return;
        }
        $id = $this->id();
        $row = $id === null ? null : $this->messages()->find($id);
        if ($row === null) {
            $this->notFound();
            return;
        }
        $this->show('messages/show', sprintf(__('Messaggio %s', 'lavolta'), $row['reference']), [
            'row' => $row,
            'emails' => (new OutboxRepository(Plugin::app()->db()))->forContactMessage((int) $row['id']),
        ]);
    }

    protected function handlePost(): void
    {
        $id = $this->id() ?? 0;
        if (Input::post('lavolta_form') !== 'handled') {
            $this->refuse();
        }
        $this->verifyPost('message_handled', $id);
        Plugin::app()->services()->contactMessages()->markHandled($id)
            ? Flash::ok(__('Messaggio segnato come gestito.', 'lavolta'))
            : Flash::error(__('Il messaggio non era più da gestire.', 'lavolta'));
        $this->redirect(AdminUrl::page('messaggi', ['id' => $id]));
    }

    private function index(): void
    {
        // "stato" like every other list; "status" (the address of fase WP 8) is still understood.
        $query = Input::queryAll();
        if (($query['stato'] ?? '') === '' && isset($query['status'])) {
            $query['stato'] = $query['status'];
        }
        // Default view «Nuovi».
        $filters = ListFilters::fromQuery($query, self::STATUSES, defaultView: ['stato' => 'new']);
        $valid = $filters->isValid();
        $messages = $this->messages();

        $this->show('messages/index', $this->title(), [
            'filters' => $filters,
            'rows' => $valid ? $messages->page($filters->status, ListFilters::PER_PAGE, $filters->offset()) : [],
            'pagination' => $this->pagination($filters->page, $valid ? $messages->count($filters->status) : 0, ListFilters::PER_PAGE),
            'counts' => $messages->countsByStatus(),
        ], $valid ? 200 : 400);
    }

    private function messages(): ContactMessageRepository
    {
        return new ContactMessageRepository(Plugin::app()->db());
    }
}
