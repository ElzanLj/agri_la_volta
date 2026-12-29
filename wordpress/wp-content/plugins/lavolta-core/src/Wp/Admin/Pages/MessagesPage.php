<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Admin\Labels;
use LaVolta\Repository\ContactMessageRepository;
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
    private const PER_PAGE = 25;
    private const STATUSES = ['new', 'handled'];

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
        $status = Input::query('status');
        $status = in_array($status, self::STATUSES, true) ? $status : null;
        $page = max(1, (int) Input::query('pagina'));
        $total = $this->messages()->count($status);

        $this->show('messages/index', $this->title(), [
            'status' => $status,
            'rows' => $this->messages()->page($status, self::PER_PAGE, ($page - 1) * self::PER_PAGE),
            'pagination' => $this->pagination($page, $total, self::PER_PAGE),
        ]);
    }

    private function messages(): ContactMessageRepository
    {
        return new ContactMessageRepository(Plugin::app()->db());
    }
}
