<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Database\RowVersion;
use App\Domain\BusyException;
use App\Domain\InUseException;
use App\Domain\StaleVersionException;
use App\Domain\StateException;
use App\Domain\ValidationException;
use App\Http\Admin\ErrorMessages;
use App\Http\Admin\Flash;
use App\Http\Request;
use App\Http\Response;
use App\Service\AmenityService;

/** Admin > Servizi: the catalogue of amenities that apartments can have. */
final class AmenityController extends BasePage
{
    public function index(Request $request): Response
    {
        return $this->listPage([], [], 200);
    }

    public function create(Request $request): Response
    {
        $values = $this->valuesFrom($request);
        try {
            (new AmenityService($this->app->db()))->create($values);
        } catch (ValidationException $e) {
            return $this->listPage($values, ErrorMessages::forFields($e->errors()), 422);
        } catch (BusyException) {
            return $this->listPage($values, ['name_it' => 'Il sistema è occupato: riprova tra qualche istante.'], 503);
        }
        Flash::ok('Servizio aggiunto.');
        return $this->redirect('/admin/servizi');
    }

    /** @param array<string, string> $params */
    public function edit(Request $request, array $params): Response
    {
        $row = $this->row($params);
        if ($row === null) {
            return $this->notFound();
        }
        return $this->editPage($row, ['name_it' => (string) $row['name_it'], 'name_en' => (string) ($row['name_en'] ?? ''), 'is_active' => (string) (int) $row['is_active']], (int) $row['row_version'], [], 200);
    }

    /** @param array<string, string> $params */
    public function update(Request $request, array $params): Response
    {
        $row = $this->row($params);
        if ($row === null) {
            return $this->notFound();
        }
        $values = $this->valuesFrom($request);
        $version = RowVersion::parse($request->rawInput(RowVersion::FIELD));
        try {
            $changed = (new AmenityService($this->app->db()))->update((int) $row['id'], $values, $version);
        } catch (ValidationException $e) {
            return $this->editPage($row, $values, $version, ErrorMessages::forFields($e->errors()), 422);
        } catch (StaleVersionException) {
            return $this->editPage($row, $values, $version, [], 409, 'Qualcun altro ha modificato questo servizio mentre lo stavi modificando: non è stato salvato nulla. Ricarica la pagina per vedere i valori attuali (quello che hai scritto qui sotto resta visibile).', true);
        } catch (StateException) {
            return $this->notFound();
        } catch (BusyException) {
            return $this->editPage($row, $values, $version, [], 503, 'Il sistema è occupato: riprova tra qualche istante.');
        }
        Flash::ok($changed ? 'Servizio aggiornato.' : 'Nessuna modifica da salvare.');
        return $this->redirect('/admin/servizi');
    }

    /** @param array<string, string> $params */
    public function moveUp(Request $request, array $params): Response
    {
        return $this->move($params, 'up');
    }

    /** @param array<string, string> $params */
    public function moveDown(Request $request, array $params): Response
    {
        return $this->move($params, 'down');
    }

    /** Confirmation page: writes nothing. @param array<string, string> $params */
    public function deleteForm(Request $request, array $params): Response
    {
        $row = $this->row($params);
        if ($row === null) {
            return $this->notFound();
        }
        return $this->render('admin/amenities/delete', ['title' => 'Elimina il servizio', 'row' => $row, 'usedBy' => (new AmenityService($this->app->db()))->usedBy((int) $row['id'])]);
    }

    /** @param array<string, string> $params */
    public function delete(Request $request, array $params): Response
    {
        $row = $this->row($params);
        if ($row === null) {
            return $this->notFound();
        }
        try {
            (new AmenityService($this->app->db()))->delete((int) $row['id']);
        } catch (InUseException $e) {
            Flash::error('Questo servizio è assegnato a: ' . implode(', ', $e->usedBy()) . '. Toglilo da lì prima di eliminarlo (oppure disattivalo: non comparirà sul sito).');
            return $this->redirect('/admin/servizi');
        } catch (StateException) {
            return $this->notFound();
        } catch (BusyException) {
            Flash::error('Il sistema è occupato: riprova tra qualche istante.');
            return $this->redirect('/admin/servizi');
        }
        Flash::ok('Servizio eliminato.');
        return $this->redirect('/admin/servizi');
    }

    // === Helpers ================================================================

    /** @param array<string, string> $params */
    private function move(array $params, string $direction): Response
    {
        $row = $this->row($params);
        if ($row === null) {
            return $this->notFound();
        }
        try {
            (new AmenityService($this->app->db()))->move((int) $row['id'], $direction);
        } catch (StateException) {
            return $this->notFound();
        } catch (BusyException) {
            Flash::error('Il sistema è occupato: riprova tra qualche istante.');
        }
        return $this->redirect('/admin/servizi');
    }

    /** @param array<string, string> $params @return array<string, mixed>|null */
    private function row(array $params): ?array
    {
        $id = $this->id($params);
        return $id === null ? null : (new AmenityService($this->app->db()))->find($id);
    }

    /** @return array<string, string> */
    private function valuesFrom(Request $request): array
    {
        return ['name_it' => $request->input('name_it'), 'name_en' => $request->input('name_en'), 'is_active' => $request->input('is_active') === '1' ? '1' : '0'];
    }

    /**
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function listPage(array $values, array $errors, int $status): Response
    {
        return $this->render('admin/amenities/index', ['title' => 'Servizi', 'rows' => (new AmenityService($this->app->db()))->all(), 'values' => $values, 'errors' => $errors], $status);
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function editPage(array $row, array $values, int $version, array $errors, int $status, ?string $notice = null, bool $stale = false): Response
    {
        return $this->render('admin/amenities/edit', ['title' => 'Servizio ' . $row['name_it'], 'row' => $row, 'values' => $values, 'version' => $version, 'errors' => $errors, 'notice' => $notice, 'stale' => $stale], $status);
    }
}
