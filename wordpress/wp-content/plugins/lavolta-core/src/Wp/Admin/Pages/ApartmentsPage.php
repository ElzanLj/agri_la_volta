<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Admin\ErrorMessages;
use LaVolta\Admin\Labels;
use LaVolta\Database\RowVersion;
use LaVolta\Domain\BusyException;
use LaVolta\Domain\ConsequencesException;
use LaVolta\Domain\Money;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\StateException;
use LaVolta\Domain\ValidationException;
use LaVolta\Service\AmenityService;
use LaVolta\Service\ApartmentAdminService;
use LaVolta\Service\ApartmentGalleryService;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Flash;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\RecordPage;
use LaVolta\Wp\Plugin;

/**
 * The apartments: list and, for one of them (&id=N), its gallery of photographs and its details. The details are
 * written by ApartmentAdminService, which replaces every field: the form must always carry all of them. The gallery
 * has small forms of its own, written by ApartmentGalleryService.
 */
final class ApartmentsPage extends RecordPage
{
    private const FIELDS = [
        'name', 'management_mode', 'managing_agency', 'max_guests', 'min_guests', 'max_children', 'max_pets', 'bedrooms', 'beds', 'floor', 'step_free',
        'check_in_from', 'check_in_until', 'check_out_until', 'indicative_price', 'sort_order',
    ];
    private const TEXTS = ['description', 'short_description', 'rules', 'amenities', 'meta_title', 'meta_description'];
    private const FLAGS = ['is_active', 'accepts_online_requests', 'min_guests_enabled'];

    public function slug(): string
    {
        return AdminUrl::slug('appartamenti');
    }

    public function title(): string
    {
        return __('Appartamenti', 'lavolta');
    }

    protected function prepare(): void
    {
        if (!$this->hasId()) {
            $this->show('apartments/index', $this->title(), ['rows' => $this->queries()->apartments(), 'photoCounts' => $this->photoCounts()]);
            return;
        }
        $row = $this->row();
        if ($row === null) {
            $this->notFound();
            return;
        }
        $id = (int) $row['id'];
        $this->storedForm($row);
    }

    protected function handlePost(): void
    {
        $id = $this->id() ?? 0;
        switch (Input::post('lavolta_form')) {
            case 'apartment_update':
                $this->verifyPost('apartment_update', $id);
                $this->update();
                return;
            case 'photo_add':
                $this->verifyPost('photo_add', $id);
                $this->addPhoto();
                return;
            case 'photo_up':
                $this->verifyPost('photo_up', $id);
                $this->changeEntry(static fn (ApartmentGalleryService $gallery, int $apartment, int $entry) => $gallery->move($apartment, $entry, 'up'), __('Foto spostata.', 'lavolta'));
                return;
            case 'photo_down':
                $this->verifyPost('photo_down', $id);
                $this->changeEntry(static fn (ApartmentGalleryService $gallery, int $apartment, int $entry) => $gallery->move($apartment, $entry, 'down'), __('Foto spostata.', 'lavolta'));
                return;
            case 'photo_remove':
                $this->verifyPost('photo_remove', $id);
                $this->changeEntry(static fn (ApartmentGalleryService $gallery, int $apartment, int $entry) => $gallery->remove($apartment, $entry), __('Foto tolta dalla galleria (resta nella libreria).', 'lavolta'));
                return;
            default:
                $this->refuse();
        }
    }

    private function addPhoto(): void
    {
        $row = $this->row();
        if ($row === null) {
            $this->notFound();
            return;
        }
        $media = RowVersion::parse(Input::post('media_id')); // a positive integer, or 0 (not found)
        $this->changeGallery($row, static fn (ApartmentGalleryService $gallery) => $gallery->add((int) $row['id'], $media), __('Foto aggiunta alla galleria.', 'lavolta'));
    }

    /** @param \Closure(ApartmentGalleryService, int, int): void $action on one entry of the gallery */
    private function changeEntry(\Closure $action, string $done): void
    {
        $row = $this->row();
        $entry = Input::post('entry_id');
        if ($row === null || preg_match('/^[1-9]\d{0,9}\z/', $entry) !== 1) {
            $this->notFound();
            return;
        }
        $this->changeGallery($row, static fn (ApartmentGalleryService $gallery) => $action($gallery, (int) $row['id'], (int) $entry), $done);
    }

    /**
     * Saved: a message and a redirect. Refused: the page of the apartment again, saying why.
     *
     * @param array<string, mixed> $row
     * @param \Closure(ApartmentGalleryService): void $action
     */
    private function changeGallery(array $row, \Closure $action, string $done): void
    {
        try {
            $action(new ApartmentGalleryService(Plugin::app()->db()));
        } catch (StateException $e) {
            match ($e->reason) {
                'apartment_not_found' => $this->notFound(),
                // What was chosen does not exist: an invalid value of the field.
                'media_not_found' => $this->storedForm($row, ['media_id' => ErrorMessages::forCode($e->reason)], 422),
                // The gallery is not what the page showed (full, already there, entry gone or of another apartment).
                default => $this->storedForm($row, status: 409, notice: ErrorMessages::forCode($e->reason)),
            };
            return;
        } catch (BusyException) {
            $this->storedForm($row, status: 409, notice: self::busyMessage());
            return;
        }
        Flash::ok($done);
        $this->redirect(AdminUrl::page('appartamenti', ['id' => (int) $row['id']]));
    }

    /** @return array<int, int> number of photographs by apartment id */
    private function photoCounts(): array
    {
        $counts = [];
        foreach (Plugin::app()->db()->query('SELECT apartment_id, COUNT(*) AS n FROM {{apartment_photos}} GROUP BY apartment_id')->fetchAll() as $row) {
            $counts[(int) $row['apartment_id']] = (int) $row['n'];
        }
        return $counts;
    }

    /**
     * The page of an apartment with what is saved in it.
     *
     * @param array<string, mixed> $row
     * @param array<string, string> $errors
     */
    private function storedForm(array $row, array $errors = [], int $status = 200, ?string $notice = null): void
    {
        $selected = array_map('strval', $this->assignedAmenityIds((int) $row['id']));
        $this->form($row, $this->valuesFromDatabase($row), $selected, (int) $row['row_version'], $errors, $status, $notice);
    }

    private function update(): void
    {
        $row = $this->row();
        if ($row === null) {
            $this->notFound();
            return;
        }
        $id = (int) $row['id'];

        $values = [];
        foreach (self::FIELDS as $field) {
            $values[$field] = Input::post($field);
        }
        foreach (['it', 'en'] as $locale) {
            foreach (self::TEXTS as $field) {
                $values["{$field}_{$locale}"] = Input::post("{$field}_{$locale}");
            }
        }
        foreach (self::FLAGS as $field) {
            $values[$field] = Input::post($field) === '1' ? '1' : '0';
        }
        // Always passed, even empty: no box ticked takes every amenity away.
        $selected = Input::postList('amenity_ids');
        // Never null: a form without a version is refused as a stale one (0).
        $version = RowVersion::parse(Input::post(RowVersion::FIELD));
        $service = new ApartmentAdminService(Plugin::app()->db());

        try {
            $service->update($id, $values + ['amenity_ids' => $selected], $version, Input::post('confirm_consequences') === '1');
        } catch (ValidationException $e) {
            $this->form($row, $values, $selected, $version, ErrorMessages::forFields($e->errors()), 422);
            return;
        } catch (ConsequencesException $e) {
            // Nothing was saved: the form comes back with the list of what the change touches and the box to confirm.
            $this->form($row, $values, $selected, $version, status: 409, affected: $e->affected());
            return;
        } catch (StaleVersionException) {
            $this->form($row, $values, $selected, $version, status: 409, notice: __('Qualcun altro ha modificato questo appartamento mentre lo stavi modificando: non è stato salvato nulla. Ricarica la pagina per vedere i valori attuali (quello che hai scritto qui sotto resta visibile).', 'lavolta'), stale: true);
            return;
        } catch (StateException $e) {
            Flash::error(ErrorMessages::forCode($e->reason));
            $this->redirect(AdminUrl::page('appartamenti'));
        } catch (BusyException) {
            $this->form($row, $values, $selected, $version, status: 409, notice: self::busyMessage());
            return;
        }

        Flash::ok(__('Appartamento aggiornato.', 'lavolta'));
        $note = $service->indicativePriceNote($id);
        if ($note !== null) {
            Flash::warning($note);
        }
        $this->redirect(AdminUrl::page('appartamenti'));
    }

    /** @return array<string, mixed>|null */
    private function row(): ?array
    {
        $id = $this->id();
        return $id === null ? null : $this->queries()->apartment($id);
    }

    /** @return list<int> */
    private function assignedAmenityIds(int $apartmentId): array
    {
        $stmt = Plugin::app()->db()->prepare('SELECT amenity_id FROM {{apartment_amenities}} WHERE apartment_id = ?');
        $stmt->execute([$apartmentId]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, string>
     */
    private function valuesFromDatabase(array $row): array
    {
        $values = [];
        foreach (['name', 'management_mode', 'managing_agency', 'max_guests', 'min_guests', 'max_children', 'max_pets', 'bedrooms', 'beds', 'floor', 'sort_order'] as $field) {
            $values[$field] = $row[$field] === null ? '' : (string) $row[$field];
        }
        $values['step_free'] = $row['step_free'] === null ? '' : (string) (int) $row['step_free'];
        foreach (['check_in_from', 'check_in_until', 'check_out_until'] as $field) {
            $values[$field] = Labels::time($row[$field]);
        }
        $values['indicative_price'] = $row['indicative_price_cents'] === null ? '' : Money::plain((int) $row['indicative_price_cents']);
        foreach (self::FLAGS as $field) {
            $values[$field] = (string) (int) $row[$field];
        }
        $translations = $this->queries()->apartmentTranslations((int) $row['id']);
        foreach (['it', 'en'] as $locale) {
            foreach (self::TEXTS as $field) {
                $values["{$field}_{$locale}"] = (string) ($translations[$locale][$field] ?? '');
            }
        }
        return $values;
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, string> $values
     * @param list<string> $selected ids of the amenities ticked
     * @param array<string, string> $errors
     * @param list<array<string, mixed>>|null $affected requests and bookings the change touches (to be confirmed)
     */
    private function form(array $row, array $values, array $selected, int $version, array $errors = [], int $status = 200, ?string $notice = null, bool $stale = false, ?array $affected = null): void
    {
        $gallery = new ApartmentGalleryService(Plugin::app()->db());
        $this->show('apartments/edit', sprintf(__('Appartamento %s', 'lavolta'), (string) $row['name']), [
            'photos' => $gallery->gallery((int) $row['id']),
            'available' => $gallery->available((int) $row['id']),
            'row' => $row,
            'values' => $values,
            'selected' => $selected,
            'version' => $version,
            'errors' => $errors,
            'notice' => $notice,
            'stale' => $stale,
            'affected' => $affected,
            'catalogue' => (new AmenityService(Plugin::app()->db()))->all(),
        ], $status);
    }
}
