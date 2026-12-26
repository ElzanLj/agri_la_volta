<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Admin\ErrorMessages;
use LaVolta\Domain\BusyException;
use LaVolta\Domain\ConflictException;
use LaVolta\Domain\StateException;
use LaVolta\Domain\ValidationException;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Flash;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\RecordPage;
use LaVolta\Wp\Plugin;

/** Closed dates: the list, a new block (one apartment or all of them: a seasonal closure) and its removal. */
final class BlocksPage extends RecordPage
{
    public function slug(): string
    {
        return AdminUrl::slug('blocchi');
    }

    public function title(): string
    {
        return __('Blocchi di disponibilità', 'lavolta');
    }

    protected function prepare(): void
    {
        $this->hasId() || Input::query('view') !== '' ? $this->notFound() : $this->index([]);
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
                    static fn (): string => __('Blocco rimosso: le date sono di nuovo disponibili.', 'lavolta'),
                    static fn (): string => $list,
                    $list,
                );
                // no break: attempt() always redirects
            default:
                $this->refuse();
        }
    }

    /**
     * @param array<string, string> $values what was typed
     * @param array<string, string> $errors field => message
     */
    private function index(array $values, array $errors = [], int $status = 200, ?string $notice = null): void
    {
        $queries = $this->queries();
        $this->show('blocks/index', $this->title(), [
            'rows' => $queries->blocks(),
            'apartments' => $queries->apartments(),
            'values' => $values,
            'errors' => $errors,
            'notice' => $notice,
        ], $status);
    }

    private function create(): void
    {
        $values = [];
        foreach (['apartment_id', 'start_date', 'end_date', 'reason'] as $field) {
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
            ? sprintf(__('Blocchi creati su tutti gli appartamenti (%d): le date non sono più disponibili.', 'lavolta'), $created)
            : __('Blocco creato: le date non sono più disponibili.', 'lavolta'));
        $this->redirect(AdminUrl::page('blocchi'));
    }
}
