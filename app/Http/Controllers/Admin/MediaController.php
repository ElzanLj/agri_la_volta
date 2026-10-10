<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Database\RowVersion;
use App\Domain\BusyException;
use App\Domain\StaleVersionException;
use App\Domain\ValidationException;
use App\Http\Admin\ErrorMessages;
use App\Http\Admin\Flash;
use App\Http\Request;
use App\Http\Response;
use App\Media\ImageProcessor;
use App\Media\MediaException;
use App\Media\MediaLimits;
use App\Security\RateLimiter;
use App\Service\MediaService;

/** Admin > Foto: the photo library. Everything here sits behind the three guards of the /admin prefix. */
final class MediaController extends BasePage
{
    /** Uploads per hour and per address (each one costs memory and disk). */
    private const UPLOADS_PER_HOUR = 30;

    public function index(Request $request): Response
    {
        return $this->library([], [], 200);
    }

    public function upload(Request $request): Response
    {
        $values = $this->metaFrom($request);
        if (!(new RateLimiter($this->app->db()))->attempt('media_upload', $request->ip(), self::UPLOADS_PER_HOUR, 3600)) {
            return $this->library($values, ['file' => 'Troppi caricamenti in poco tempo: riprova tra un po\'.'], 429);
        }

        try {
            $result = $this->service()->upload($request->file('photo'), $values);
        } catch (ValidationException $e) {
            return $this->library($values, $this->messages($e), 422);
        } catch (MediaException $e) {
            return $this->library($values, ['file' => $e->getMessage()], 422);
        } catch (BusyException) {
            return $this->library($values, ['file' => 'Il sistema è occupato: riprova tra qualche istante.'], 503);
        }

        Flash::ok('Foto caricata (' . $result['width'] . '×' . $result['height'] . ' pixel).');
        if ($result['duplicate_of'] !== null) {
            Flash::error('Attenzione: questa foto è già presente nella libreria (foto n. ' . $result['duplicate_of'] . '). Se è un doppione puoi eliminare una delle due.');
        }
        return $this->redirect('/admin/foto');
    }

    /** @param array<string, string> $params */
    public function edit(Request $request, array $params): Response
    {
        $row = $this->row($params);
        if ($row === null) {
            return $this->notFound();
        }
        return $this->editForm($row, $this->valuesOf($row), (int) $row['row_version'], [], 200);
    }

    /** @param array<string, string> $params */
    public function update(Request $request, array $params): Response
    {
        $row = $this->row($params);
        if ($row === null) {
            return $this->notFound();
        }
        $values = $this->metaFrom($request);
        $version = RowVersion::parse($request->rawInput(RowVersion::FIELD));

        try {
            $changed = $this->service()->updateDetails((int) $row['id'], $values, $version);
        } catch (ValidationException $e) {
            return $this->editForm($row, $values, $version, $this->messages($e), 422);
        } catch (StaleVersionException) {
            return $this->editForm($row, $values, $version, [], 409, 'Qualcun altro ha modificato questa foto mentre la stavi modificando: non è stato salvato nulla. Ricarica la pagina per vedere i valori attuali (quello che hai scritto qui sotto resta visibile).', true);
        } catch (MediaException $e) {
            return $this->notFound();
        } catch (BusyException) {
            return $this->editForm($row, $values, $version, [], 503, 'Il sistema è occupato: riprova tra qualche istante.');
        }

        Flash::ok($changed ? 'Foto aggiornata.' : 'Nessuna modifica da salvare.');
        return $this->redirect('/admin/foto');
    }

    /** @param array<string, string> $params */
    public function regenerate(Request $request, array $params): Response
    {
        $row = $this->row($params);
        if ($row === null) {
            return $this->notFound();
        }
        try {
            $this->service()->regenerate((int) $row['id']);
        } catch (MediaException $e) {
            Flash::error($e->getMessage());
            return $this->redirect('/admin/foto');
        } catch (BusyException) {
            Flash::error('Il sistema è occupato: riprova tra qualche istante.');
            return $this->redirect('/admin/foto');
        }
        Flash::ok('Versioni della foto rigenerate.');
        return $this->redirect('/admin/foto');
    }

    /** Confirmation page: writes nothing. @param array<string, string> $params */
    public function deleteForm(Request $request, array $params): Response
    {
        $row = $this->row($params);
        if ($row === null) {
            return $this->notFound();
        }
        return $this->render('admin/media/delete', ['title' => 'Elimina la foto', 'row' => $row, 'usages' => $this->service()->usages((int) $row['id'])]);
    }

    /** @param array<string, string> $params */
    public function delete(Request $request, array $params): Response
    {
        $row = $this->row($params);
        if ($row === null) {
            return $this->notFound();
        }
        try {
            $this->service()->delete((int) $row['id']);
        } catch (MediaException $e) {
            Flash::error($e->getMessage());
            return $this->redirect('/admin/foto');
        } catch (BusyException) {
            Flash::error('Il sistema è occupato: riprova tra qualche istante.');
            return $this->redirect('/admin/foto');
        }
        Flash::ok('Foto eliminata.');
        return $this->redirect('/admin/foto');
    }

    // === Helpers ================================================================

    private function service(): MediaService
    {
        return new MediaService($this->app->db());
    }

    /** @param array<string, string> $params @return array<string, mixed>|null */
    private function row(array $params): ?array
    {
        $id = $this->id($params);
        return $id === null ? null : $this->service()->find($id);
    }

    /** @return array<string, string> */
    private function metaFrom(Request $request): array
    {
        return [
            'alt_it' => $request->input('alt_it'),
            'alt_en' => $request->input('alt_en'),
            'credit' => $request->input('credit'),
            'provenance' => $request->input('provenance') === '1' ? '1' : '',
        ];
    }

    /** @param array<string, mixed> $row @return array<string, string> */
    private function valuesOf(array $row): array
    {
        return ['alt_it' => (string) $row['alt_it'], 'alt_en' => (string) ($row['alt_en'] ?? ''), 'credit' => (string) ($row['credit'] ?? ''), 'provenance' => '1'];
    }

    /** Messages of a ValidationException: the standard ones by code, plus the ones written by the service (the file). @return array<string, string> */
    private function messages(ValidationException $e): array
    {
        $messages = ErrorMessages::forFields($e->errors());
        $own = $e->context()['messages'] ?? [];
        foreach (is_array($own) ? $own : [] as $field => $text) {
            $messages[(string) $field] = (string) $text;
        }
        return $messages;
    }

    /**
     * @param array<string, string> $values what was typed
     * @param array<string, string> $errors messages by field
     */
    private function library(array $values, array $errors, int $status): Response
    {
        $service = $this->service();
        return $this->render('admin/media/index', [
            'title' => 'Foto',
            'rows' => $service->all(),
            'quota' => $service->quota(),
            'values' => $values,
            'errors' => $errors,
            'limits' => [
                'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
                'post_max_size' => (string) ini_get('post_max_size'),
                'memory_limit' => (string) ini_get('memory_limit'),
                'max_bytes' => MediaLimits::maxUploadBytes(),
                'max_megapixels' => MediaLimits::maxMegapixels(),
                'gd' => function_exists('imagecreatefromjpeg'),
                'webp' => ImageProcessor::supportsWebp(),
            ],
        ], $status);
    }

    /**
     * @param array<string, mixed> $row
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    private function editForm(array $row, array $values, int $version, array $errors, int $status, ?string $notice = null, bool $stale = false): Response
    {
        return $this->render('admin/media/edit', [
            'title' => 'Foto n. ' . $row['id'],
            'row' => $row,
            'values' => $values,
            'version' => $version,
            'errors' => $errors,
            'notice' => $notice,
            'stale' => $stale,
        ], $status);
    }
}
