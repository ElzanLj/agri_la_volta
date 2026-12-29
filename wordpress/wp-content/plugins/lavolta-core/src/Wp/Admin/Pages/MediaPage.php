<?php

declare(strict_types=1);

namespace LaVolta\Wp\Admin\Pages;

use LaVolta\Admin\ErrorMessages;
use LaVolta\Database\RowVersion;
use LaVolta\Domain\BusyException;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\ValidationException;
use LaVolta\Http\ClientAddress;
use LaVolta\Media\ImageProcessor;
use LaVolta\Media\MediaException;
use LaVolta\Media\MediaLimits;
use LaVolta\Security\RateLimiter;
use LaVolta\Service\MediaService;
use LaVolta\Service\VideoService;
use LaVolta\Wp\Media\HomeVideos;
use LaVolta\Wp\Admin\AdminUrl;
use LaVolta\Wp\Admin\Flash;
use LaVolta\Wp\Admin\Input;
use LaVolta\Wp\Admin\RecordPage;
use LaVolta\Wp\Media\Library;
use LaVolta\Wp\Plugin;

/** Sito > Foto: the only door of the photographs and videos. Screens: lists and uploads, &id=N, &video=N, &view=elimina. */
final class MediaPage extends RecordPage
{
    /** Uploads per hour and per address (each one costs memory and disk). */
    private const UPLOADS_PER_HOUR = 30;

    public function slug(): string
    {
        return AdminUrl::slug('foto');
    }

    public function title(): string
    {
        return __('Foto', 'lavolta');
    }

    protected function prepare(): void
    {
        if (Input::query('video') !== '') {
            $this->videoScreen();
            return;
        }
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
            '' => $this->editScreen($row, self::valuesOf($row), (int) $row['row_version']),
            // A page of confirmation: it writes nothing.
            'elimina' => $this->show('media/delete', sprintf(__('Elimina la foto n. %d', 'lavolta'), (int) $row['id']), ['row' => $row, 'usages' => (new Library())->usages((int) $row['id'])]),
            default => $this->notFound(),
        };
    }

    protected function handlePost(): void
    {
        // A request over post_max_size arrives empty, without its nonce: say what happened. Nothing is written.
        if ($this->bodyWasDropped()) {
            $message = sprintf(
                __('La foto è più grande di quanto questo server accetti (massimo %s). Riducila (per esempio condividendola dal telefono con dimensione «Media») e riprova.', 'lavolta'),
                MediaLimits::formatBytes(MediaLimits::maxUploadBytes()),
            );
            $this->listScreen([], ['file' => $message], 413);
            return;
        }
        $id = $this->id() ?? 0;
        switch (Input::post('lavolta_form')) {
            case 'media_upload':
                $this->verifyPost('media_upload');
                $this->upload();
                return;
            case 'media_update':
                $this->verifyPost('media_update', $id);
                $this->update();
                return;
            case 'media_regenerate':
                $this->verifyPost('media_regenerate', $id);
                $this->regenerate();
                return;
            case 'media_delete':
                $this->verifyPost('media_delete', $id);
                $this->delete();
                return;
            case 'media_verify':
                $this->verifyPost('media_verify', $id);
                $this->verifyRights();
                return;
            case 'video_upload':
                $this->verifyPost('video_upload');
                $this->videoUpload();
                return;
            case 'video_update':
            case 'video_verify':
            case 'video_delete':
                $this->videoAction(Input::post('lavolta_form'));
                return;
            default:
                $this->refuse();
        }
    }

    private function bodyWasDropped(): bool
    {
        $limit = MediaLimits::iniBytes((string) ini_get('post_max_size'));
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        return $limit > 0 && $_POST === [] && $_FILES === [] && (int) Input::server('CONTENT_LENGTH') > $limit;
    }

    private function upload(): void
    {
        $values = self::values();
        $db = Plugin::app()->db();
        if (!(new RateLimiter($db))->attempt('media_upload', ClientAddress::of($_SERVER), self::UPLOADS_PER_HOUR, 3600)) {
            $this->listScreen($values, ['file' => __('Troppi caricamenti in poco tempo: riprova tra un po\'.', 'lavolta')], 429);
            return;
        }
        try {
            $result = (new Library())->upload(self::uploadedFile(), $values);
        } catch (ValidationException $e) {
            $this->listScreen($values, self::messages($e), 422);
            return;
        } catch (MediaException $e) {
            $this->listScreen($values, ['file' => $e->getMessage()], 422);
            return;
        } catch (BusyException) {
            $this->listScreen($values, ['file' => self::busyMessage()], 409);
            return;
        }
        Flash::ok(sprintf(__('Foto caricata (%1$d×%2$d pixel).', 'lavolta'), $result['width'], $result['height']));
        if ($result['duplicate_of'] !== null) {
            Flash::warning(sprintf(__('Attenzione: questa foto è già presente nella libreria (foto n. %d). Se è un doppione puoi eliminare una delle due.', 'lavolta'), $result['duplicate_of']));
        }
        $this->redirect(AdminUrl::page('foto'));
    }

    /**
     * The entry of $_FILES, only when PHP itself received that file in this request.
     *
     * @return array<string, mixed>|null
     */
    private static function uploadedFile(): ?array
    {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
        $file = $_FILES['photo'] ?? null;
        if (!is_array($file) || !is_string($file['tmp_name'] ?? null) || !is_int($file['error'] ?? null)) {
            return null;
        }
        return $file['error'] === UPLOAD_ERR_OK && !is_uploaded_file($file['tmp_name']) ? null : $file;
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
            $changed = (new Library())->updateDetails((int) $row['id'], $values, $version);
        } catch (ValidationException $e) {
            $this->editScreen($row, $values, $version, self::messages($e), 422);
            return;
        } catch (StaleVersionException) {
            $this->editScreen($row, $values, $version, status: 409, notice: __('Qualcun altro ha modificato questa foto mentre la stavi modificando: non è stato salvato nulla. Ricarica la pagina per vedere i valori attuali (quello che hai scritto qui sotto resta visibile).', 'lavolta'), stale: true);
            return;
        } catch (MediaException) {
            $this->notFound();
            return;
        } catch (BusyException) {
            $this->editScreen($row, $values, $version, status: 409, notice: self::busyMessage());
            return;
        }
        Flash::ok($changed ? __('Foto aggiornata.', 'lavolta') : __('Nessuna modifica da salvare.', 'lavolta'));
        $this->redirect(AdminUrl::page('foto'));
    }

    private function verifyRights(): void
    {
        $row = $this->row();
        if ($row === null) {
            $this->notFound();
            return;
        }
        try {
            $this->service()->markVerified((int) $row['id'], Input::post('provenance') === '1');
        } catch (ValidationException $e) {
            $this->editScreen($row, self::valuesOf($row), (int) $row['row_version'], self::messages($e), 422);
            return;
        } catch (MediaException | BusyException $e) {
            Flash::error($e instanceof MediaException ? $e->getMessage() : self::busyMessage());
            $this->redirect(AdminUrl::page('foto'));
        }
        Flash::ok(__('Foto segnata come verificata.', 'lavolta'));
        $this->redirect(AdminUrl::page('foto'));
    }

    private function videos(): VideoService
    {
        return new VideoService(Plugin::app()->db(), HomeVideos::usages(...));
    }

    /** @return array<string, mixed>|null */
    private function video(): ?array
    {
        $id = Input::query('video');
        return preg_match('/^[1-9]\d{0,9}\z/', $id) === 1 ? $this->videos()->find((int) $id) : null;
    }

    /** @param array<string, string> $errors */
    private function videoScreen(array $errors = [], int $status = 200, ?string $notice = null): void
    {
        $video = $this->video();
        if ($video === null) {
            $this->notFound();
            return;
        }
        match (Input::query('view')) {
            '' => $this->show('media/video_edit', sprintf(__('Video n. %d', 'lavolta'), (int) $video['id']), ['video' => $video, 'rows' => $this->service()->all(), 'errors' => $errors, 'notice' => $notice], $status),
            'elimina' => $this->show('media/video_delete', sprintf(__('Elimina il video n. %d', 'lavolta'), (int) $video['id']), ['video' => $video, 'usages' => $this->videos()->usages((int) $video['id'])], $status),
            default => $this->notFound(),
        };
    }

    /** @return array<string, string> */
    private static function videoValues(): array
    {
        $values = [];
        foreach (['label_it', 'label_en', 'credit', 'poster_media_id', 'provenance'] as $name) {
            $values[$name] = Input::post($name);
        }
        return $values;
    }

    private function videoUpload(): void
    {
        $values = self::videoValues();
        // Same limit and same counter as the photographs.
        if (!(new RateLimiter(Plugin::app()->db()))->attempt('media_upload', ClientAddress::of($_SERVER), self::UPLOADS_PER_HOUR, 3600)) {
            $this->listScreen([], [], 429, $values, ['file' => __('Troppi caricamenti in poco tempo: riprova tra un po\'.', 'lavolta')]);
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
        $file = $_FILES['video'] ?? null;
        if (!is_array($file) || !is_string($file['tmp_name'] ?? null) || !is_int($file['error'] ?? null)
            || ($file['error'] === UPLOAD_ERR_OK && !is_uploaded_file($file['tmp_name']))) {
            $file = null;
        }
        try {
            $result = $this->videos()->upload($file, $values, HomeVideos::maxBytes());
        } catch (ValidationException $e) {
            $this->listScreen([], [], 422, $values, self::messages($e));
            return;
        } catch (MediaException $e) {
            $this->listScreen([], [], 422, $values, ['file' => $e->getMessage()]);
            return;
        } catch (BusyException) {
            $this->listScreen([], [], 409, $values, ['file' => self::busyMessage()]);
            return;
        }
        Flash::ok(__('Video caricato.', 'lavolta'));
        if ($result['duplicate_of'] !== null) {
            Flash::warning(sprintf(__('Attenzione: questo video è già presente (video n. %d).', 'lavolta'), $result['duplicate_of']));
        }
        $this->redirect(AdminUrl::page('foto'));
    }

    private function videoAction(string $form): void
    {
        $video = $this->video();
        if ($video === null) {
            $this->notFound();
            return;
        }
        $id = (int) $video['id'];
        $this->verifyPost($form, $id);
        try {
            $done = match ($form) {
                'video_update' => __('Video aggiornato.', 'lavolta'),
                'video_verify' => __('Video segnato come verificato.', 'lavolta'),
                default => __('Video eliminato.', 'lavolta'),
            };
            match ($form) {
                'video_update' => $this->videos()->updateDetails($id, self::videoValues(), RowVersion::parse(Input::post(RowVersion::FIELD))),
                'video_verify' => $this->videos()->markVerified($id, Input::post('provenance') === '1'),
                default => $this->videos()->delete($id),
            };
        } catch (ValidationException $e) {
            $this->videoScreen(self::messages($e), 422);
            return;
        } catch (StaleVersionException) {
            $this->videoScreen([], 409, __('Qualcun altro ha modificato questo video: non è stato salvato nulla.', 'lavolta'));
            return;
        } catch (MediaException $e) {
            Flash::error($e->getMessage());
            $this->redirect(AdminUrl::page('foto'));
        } catch (BusyException) {
            $this->videoScreen([], 409, self::busyMessage());
            return;
        }
        Flash::ok($done);
        $this->redirect(AdminUrl::page('foto'));
    }

    private function regenerate(): void
    {
        $this->act(static fn (int $id) => (new Library())->regenerate($id), __('Versioni della foto rigenerate.', 'lavolta'));
    }

    private function delete(): void
    {
        $this->act(static fn (int $id) => (new Library())->delete($id), __('Foto eliminata.', 'lavolta'));
    }

    /** @param \Closure(int): void $action */
    private function act(\Closure $action, string $done): void
    {
        $row = $this->row();
        if ($row === null) {
            $this->notFound();
            return;
        }
        try {
            $action((int) $row['id']);
        } catch (MediaException $e) {
            Flash::error($e->getMessage());
            $this->redirect(AdminUrl::page('foto'));
        } catch (BusyException) {
            Flash::error(self::busyMessage());
            $this->redirect(AdminUrl::page('foto'));
        }
        Flash::ok($done);
        $this->redirect(AdminUrl::page('foto'));
    }

    private function service(): MediaService
    {
        return new MediaService(Plugin::app()->db());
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
        return [
            'alt_it' => Input::post('alt_it'),
            'alt_en' => Input::post('alt_en'),
            'credit' => Input::post('credit'),
            'provenance' => Input::post('provenance') === '1' ? '1' : '',
        ] + array_intersect_key(['credit_url' => Input::post('credit_url'), 'focus' => Input::post('focus')], Input::postAll());
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, string>
     */
    private static function valuesOf(array $row): array
    {
        return ['alt_it' => (string) $row['alt_it'], 'alt_en' => (string) ($row['alt_en'] ?? ''), 'credit' => (string) ($row['credit'] ?? ''),
            'credit_url' => (string) ($row['credit_url'] ?? ''), 'focus' => (string) ($row['focus'] ?? 'center-center')];
    }

    /**
     * The standard messages by code, plus the ones written by the service (the file).
     *
     * @return array<string, string>
     */
    private static function messages(ValidationException $e): array
    {
        $messages = ErrorMessages::forFields($e->errors());
        $own = $e->context()['messages'] ?? [];
        foreach (is_array($own) ? $own : [] as $field => $text) {
            $messages[(string) $field] = (string) $text;
        }
        return $messages;
    }

    /**
     * @param array<string, string> $values
     * @param array<string, string> $errors
     * @param array<string, string> $videoValues
     * @param array<string, string> $videoErrors
     */
    private function listScreen(array $values, array $errors, int $status = 200, array $videoValues = [], array $videoErrors = []): void
    {
        $service = $this->service();
        $rows = $service->all();
        $toVerify = Input::query('diritti') === 'da-verificare';
        $this->show('media/index', $this->title(), [
            'rows' => $rows,
            'shown' => $toVerify ? array_values(array_filter($rows, static fn (array $r): bool => $r['rights_status'] === 'to_verify')) : $rows,
            'unverified' => count(array_filter($rows, static fn (array $r): bool => $r['rights_status'] === 'to_verify')),
            'toVerify' => $toVerify,
            'videos' => $this->videos()->all(),
            'videoValues' => $videoValues,
            'videoErrors' => $videoErrors,
            'videoMaxBytes' => HomeVideos::maxBytes(),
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
    private function editScreen(array $row, array $values, int $version, array $errors = [], int $status = 200, ?string $notice = null, bool $stale = false): void
    {
        $this->show('media/edit', sprintf(__('Foto n. %d', 'lavolta'), (int) $row['id']), [
            'row' => $row,
            'values' => $values,
            'version' => $version,
            'errors' => $errors,
            'notice' => $notice,
            'stale' => $stale,
        ], $status);
    }
}
