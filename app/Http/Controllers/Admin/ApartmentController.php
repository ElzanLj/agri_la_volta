<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Database\RowVersion;
use App\Domain\BusyException;
use App\Domain\ConsequencesException;
use App\Domain\Money;
use App\Domain\StaleVersionException;
use App\Domain\StateException;
use App\Domain\ValidationException;
use App\Http\Admin\ErrorMessages;
use App\Http\Admin\Flash;
use App\Http\Admin\Labels;
use App\Http\Request;
use App\Http\Response;
use App\Service\AmenityService;
use App\Service\ApartmentAdminService;
use App\Service\ApartmentGalleryService;

final class ApartmentController extends BasePage
{
    private const FIELDS = [
        'name', 'management_mode', 'managing_agency', 'max_guests', 'min_guests', 'max_children', 'max_pets', 'bedrooms', 'beds', 'floor', 'step_free',
        'check_in_from', 'check_in_until', 'check_out_until', 'indicative_price', 'sort_order',
    ];
    private const TEXTS = ['description', 'short_description', 'rules', 'amenities', 'meta_title', 'meta_description'];

    public function index(Request $request): Response
    {
        $counts = [];
        foreach ($this->app->db()->query('SELECT apartment_id, COUNT(*) AS n FROM apartment_photos GROUP BY apartment_id')->fetchAll() as $row) {
            $counts[(int) $row['apartment_id']] = (int) $row['n'];
        }
        return $this->render('admin/apartments/index', ['title' => 'Appartamenti', 'rows' => $this->queries()->apartments(), 'photoCounts' => $counts]);
    }

    /** @param array<string, string> $params */
    public function edit(Request $request, array $params): Response
    {
        $row = $this->row($params);
        if ($row === null) {
            return $this->notFound();
        }
        $values = $this->valuesFromDatabase($row, $this->queries()->apartmentTranslations((int) $row['id']));
        $selected = array_map('strval', $this->assignedAmenityIds((int) $row['id']));
        return $this->form($row, $values, $selected, (int) $row['row_version'], [], 200);
    }

    /** @param array<string, string> $params */
    public function update(Request $request, array $params): Response
    {
        $row = $this->row($params);
        if ($row === null) {
            return $this->notFound();
        }

        $values = [];
        foreach (self::FIELDS as $field) {
            $values[$field] = $request->input($field);
        }
        foreach (['it', 'en'] as $locale) {
            foreach (self::TEXTS as $field) {
                $values["{$field}_{$locale}"] = $request->input("{$field}_{$locale}");
            }
        }
        $values['is_active'] = $request->input('is_active') === '1' ? '1' : '0';
        $values['accepts_online_requests'] = $request->input('accepts_online_requests') === '1' ? '1' : '0';
        $values['min_guests_enabled'] = $request->input('min_guests_enabled') === '1' ? '1' : '0';
        $selected = $request->inputList('amenity_ids');
        $version = RowVersion::parse($request->rawInput(RowVersion::FIELD));
        $confirmed = $request->input('confirm_consequences') === '1';

        try {
            (new ApartmentAdminService($this->app->db()))->update((int) $row['id'], $values + ['amenity_ids' => $selected], $version, $confirmed);
        } catch (ValidationException $e) {
            return $this->form($row, $values, $selected, $version, ErrorMessages::forFields($e->errors()), 422);
        } catch (ConsequencesException $e) {
            // Nothing was saved: the form comes back with the list of what the change touches and the box to confirm.
            return $this->form($row, $values, $selected, $version, [], 409, null, false, $e->affected());
        } catch (StaleVersionException) {
            return $this->form($row, $values, $selected, $version, [], 409, 'Qualcun altro ha modificato questo appartamento mentre lo stavi modificando: non è stato salvato nulla. Ricarica la pagina per vedere i valori attuali (quello che hai scritto qui sotto resta visibile).', true);
        } catch (StateException $e) {
            Flash::error(ErrorMessages::forCode($e->reason));
            return $this->redirect('/admin/appartamenti');
        } catch (BusyException) {
            return $this->form($row, $values, $selected, $version, [], 503, 'Il sistema è occupato: riprova tra qualche istante.');
        }

        Flash::ok('Appartamento aggiornato.');
        if (($note = (new ApartmentAdminService($this->app->db()))->indicativePriceNote((int) $row['id'])) !== null) {
            Flash::warning($note);
        }
        return $this->redirect('/admin/appartamenti');
    }

    // === Gallery ================================================================

    /** @param array<string, string> $params */
    public function addPhoto(Request $request, array $params): Response
    {
        return $this->galleryAction($params, static function (ApartmentGalleryService $gallery, int $apartmentId, ?int $entry) use ($request): string {
            $mediaId = RowVersion::parse($request->input('media_id')); // a positive integer, or 0 (not found)
            $gallery->add($apartmentId, $mediaId);
            return 'Foto aggiunta alla galleria.';
        }, entryRequired: false);
    }

    /** @param array<string, string> $params */
    public function movePhotoUp(Request $request, array $params): Response
    {
        return $this->galleryAction($params, static function (ApartmentGalleryService $gallery, int $apartmentId, ?int $entry): string {
            $gallery->move($apartmentId, (int) $entry, 'up');
            return 'Foto spostata.';
        });
    }

    /** @param array<string, string> $params */
    public function movePhotoDown(Request $request, array $params): Response
    {
        return $this->galleryAction($params, static function (ApartmentGalleryService $gallery, int $apartmentId, ?int $entry): string {
            $gallery->move($apartmentId, (int) $entry, 'down');
            return 'Foto spostata.';
        });
    }

    /** @param array<string, string> $params */
    public function removePhoto(Request $request, array $params): Response
    {
        return $this->galleryAction($params, static function (ApartmentGalleryService $gallery, int $apartmentId, ?int $entry): string {
            $gallery->remove($apartmentId, (int) $entry);
            return 'Foto tolta dalla galleria (resta nella libreria).';
        });
    }

    /**
     * @param array<string, string> $params
     * @param callable(ApartmentGalleryService, int, ?int): string $action returns the success message
     */
    private function galleryAction(array $params, callable $action, bool $entryRequired = true): Response
    {
        $apartmentId = $this->id($params);
        $entry = $this->id($params, 'entry');
        if ($apartmentId === null || $this->row($params) === null || ($entryRequired && $entry === null)) {
            return $this->notFound();
        }
        try {
            Flash::ok($action(new ApartmentGalleryService($this->app->db()), $apartmentId, $entry));
        } catch (StateException $e) {
            Flash::error(ErrorMessages::forCode($e->reason));
        } catch (BusyException) {
            Flash::error('Il sistema è occupato: riprova tra qualche istante.');
        }
        return $this->redirect('/admin/appartamenti/' . $apartmentId);
    }

    // === Helpers ================================================================

    /** @param array<string, string> $params @return array<string, mixed>|null */
    private function row(array $params): ?array
    {
        $id = $this->id($params);
        return $id === null ? null : $this->queries()->apartment($id);
    }

    /** @return list<int> */
    private function assignedAmenityIds(int $apartmentId): array
    {
        $stmt = $this->app->db()->prepare('SELECT amenity_id FROM apartment_amenities WHERE apartment_id = ?');
        $stmt->execute([$apartmentId]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, string> $values
     * @param list<string> $selected ids of the amenities ticked
     * @param array<string, string> $errors
     * @param list<array<string, mixed>>|null $affected requests and bookings the change touches (to be confirmed)
     */
    private function form(array $row, array $values, array $selected, int $version, array $errors, int $status, ?string $notice = null, bool $stale = false, ?array $affected = null): Response
    {
        $db = $this->app->db();
        $gallery = new ApartmentGalleryService($db);
        return $this->render('admin/apartments/edit', [
            'title' => 'Appartamento ' . $row['name'],
            'row' => $row,
            'values' => $values,
            'selected' => $selected,
            'version' => $version,
            'errors' => $errors,
            'notice' => $notice,
            'stale' => $stale,
            'affected' => $affected,
            'photos' => $gallery->gallery((int) $row['id']),
            'available' => $gallery->available((int) $row['id']),
            'catalogue' => (new AmenityService($db))->all(),
            'galleryMax' => ApartmentGalleryService::MAX_PHOTOS,
        ], $status);
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, array<string, mixed>> $translations
     * @return array<string, string>
     */
    private function valuesFromDatabase(array $row, array $translations): array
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
        $values['is_active'] = (string) (int) $row['is_active'];
        $values['accepts_online_requests'] = (string) (int) $row['accepts_online_requests'];
        $values['min_guests_enabled'] = (string) (int) $row['min_guests_enabled'];
        foreach (['it', 'en'] as $locale) {
            foreach (self::TEXTS as $field) {
                $values["{$field}_{$locale}"] = (string) ($translations[$locale][$field] ?? '');
            }
        }
        return $values;
    }
}
