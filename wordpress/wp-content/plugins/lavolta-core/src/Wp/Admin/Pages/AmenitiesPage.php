<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Admin\ErrorMessages;
use LaVolta\Database\RowVersion;
use LaVolta\Domain\BusyException;
use LaVolta\Domain\InUseException;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\StateException;
use LaVolta\Domain\ValidationException;
use LaVolta\Service\AmenityService;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Flash;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\RecordPage;
use LaVolta\Wp\Plugin;

/** The catalogue of amenities that apartments can have. Screens: list, &id=N, &id=N&view=elimina. */
final class AmenitiesPage extends RecordPage
{
    public function slug(): string
    {
        return AdminUrl::slug('servizi');
    }

    public function title(): string
    {
        return __('Servizi', 'lavolta');
    }

    protected function prepare(): void
    {
        if (!$this->hasId()) {
            $this->listScreen([], []);
            return;
        }
        $row = $this->row();
        if ($row === null) {
            $this->notFound();
            return;
        }
        match (Input::query('view')) {
            '' => $this->editScreen($row, ['name_it' => (string) $row['name_it'], 'name_en' => (string) ($row['name_en'] ?? ''), 'is_active' => (string) (int) $row['is_active']], (int) $row['row_version']),
            // A page of confirmation: it writes nothing.
            'elimina' => $this->show('amenities/delete', sprintf(__('Elimina il servizio «%s»', 'lavolta'), (string) $row['name_it']), ['row' => $row, 'usedBy' => $this->service()->usedBy((int) $row['id'])]),
            default => $this->notFound(),
        };
    }

    protected function handlePost(): void
    {
        $id = $this->id() ?? 0;
        switch (Input::post('lavolta_form')) {
            case 'amenity_create':
                $this->verifyPost('amenity_create');
                $this->create();
                return;
            case 'amenity_update':
                $this->verifyPost('amenity_update', $id);
                $this->update();
                return;
            case 'amenity_up':
                $this->verifyPost('amenity_up', $id);
                $this->move('up');
                return;
            case 'amenity_down':
                $this->verifyPost('amenity_down', $id);
                $this->move('down');
                return;
            case 'amenity_delete':
                $this->verifyPost('amenity_delete', $id);
                $this->delete();
                return;
            default:
                $this->refuse();
        }
    }

    private function create(): void
    {
        $values = self::values();
        try {
            $this->service()->create($values);
        } catch (ValidationException $e) {
            $this->listScreen($values, ErrorMessages::forFields($e->errors()), 422);
            return;
        } catch (BusyException) {
            $this->listScreen($values, ['name_it' => self::busyMessage()], 409);
            return;
        }
        Flash::ok(__('Servizio aggiunto.', 'lavolta'));
        $this->redirect(AdminUrl::page('servizi'));
    }

    private function update(): void
    {
        $row = $this->row();
        if ($row === null) {
            $this->notFound();
            return;
        }
        $values = self::values();
        $version = RowVersion::parse(Input::post(RowVersion::FIELD));
        try {
            $changed = $this->service()->update((int) $row['id'], $values, $version);
        } catch (ValidationException $e) {
            $this->editScreen($row, $values, $version, ErrorMessages::forFields($e->errors()), 422);
            return;
        } catch (StaleVersionException) {
            $this->editScreen($row, $values, $version, status: 409, notice: __('Qualcun altro ha modificato questo servizio mentre lo stavi modificando: non è stato salvato nulla. Ricarica la pagina per vedere i valori attuali (quello che hai scritto qui sotto resta visibile).', 'lavolta'), stale: true);
            return;
        } catch (StateException) {
            $this->notFound();
            return;
        } catch (BusyException) {
            $this->editScreen($row, $values, $version, status: 409, notice: self::busyMessage());
            return;
        }
        Flash::ok($changed ? __('Servizio aggiornato.', 'lavolta') : __('Nessuna modifica da salvare.', 'lavolta'));
        $this->redirect(AdminUrl::page('servizi'));
    }

    /** @param 'up'|'down' $direction */
    private function move(string $direction): void
    {
        $row = $this->row();
        if ($row === null) {
            $this->notFound();
            return;
        }
        try {
            $this->service()->move((int) $row['id'], $direction);
        } catch (StateException) {
            $this->notFound();
            return;
        } catch (BusyException) {
            Flash::error(self::busyMessage());
        }
        $this->redirect(AdminUrl::page('servizi'));
    }

    private function delete(): void
    {
        $row = $this->row();
        if ($row === null) {
            $this->notFound();
            return;
        }
        try {
            $this->service()->delete((int) $row['id']);
        } catch (InUseException $e) {
            Flash::error(sprintf(__('Questo servizio è assegnato a: %s. Toglilo da lì prima di eliminarlo (oppure disattivalo: non comparirà sul sito).', 'lavolta'), implode(', ', $e->usedBy())));
            $this->redirect(AdminUrl::page('servizi'));
        } catch (StateException) {
            $this->notFound();
            return;
        } catch (BusyException) {
            Flash::error(self::busyMessage());
            $this->redirect(AdminUrl::page('servizi'));
        }
        Flash::ok(__('Servizio eliminato.', 'lavolta'));
        $this->redirect(AdminUrl::page('servizi'));
    }

    private function service(): AmenityService
    {
        return new AmenityService(Plugin::app()->db());
    }

    /** @return array<string, mixed>|null */
    private function row(): ?array
    {
        $id = $this->id();
        return $id === null ? null : $this->service()->find($id);
    }

    /** @return array<string, string> */
    private static function values(): array
    {
        return ['name_it' => Input::post('name_it'), 'name_en' => Input::post('name_en'), 'is_active' => Input::post('is_active') === '1' ? '1' : '0'];
    }

    /**
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function listScreen(array $values, array $errors, int $status = 200): void
    {
        $this->show('amenities/index', $this->title(), ['rows' => $this->service()->all(), 'values' => $values, 'errors' => $errors], $status);
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function editScreen(array $row, array $values, int $version, array $errors = [], int $status = 200, ?string $notice = null, bool $stale = false): void
    {
        $this->show('amenities/edit', sprintf(__('Servizio «%s»', 'lavolta'), (string) $row['name_it']), [
            'row' => $row,
            'values' => $values,
            'version' => $version,
            'errors' => $errors,
            'notice' => $notice,
            'stale' => $stale,
        ], $status);
    }
}
