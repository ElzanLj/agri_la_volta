<?php

declare(strict_types=1);

namespace LaVolta\Service;

use LaVolta\Database\RowVersion;
use LaVolta\Database\TransactionRunner;
use LaVolta\Domain\BusyException;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\ValidationException;
use LaVolta\Media\MediaException;
use LaVolta\Media\MediaPaths;
use LaVolta\Media\Mp4Cleaner;
use LaVolta\Media\Mp4Inspector;
use LaVolta\Support\AuditLog;
use PDO;

/**
 * The videos of the site. Only a copy without position and camera data is kept, beside the photographs, under a
 * random name; every video has a photograph shown before and instead of it (the poster). The space they take counts
 * in the quota of the photo library.
 */
final class VideoService
{
    public const LABEL_MIN = 5;
    public const LABEL_MAX = 100;

    private TransactionRunner $tx;
    private AuditLog $audit;

    /** @param \Closure(int): list<string>|null $usageLookup where a video is shown (the pages live in WordPress) */
    public function __construct(private PDO $db, private ?\Closure $usageLookup = null)
    {
        $this->tx = new TransactionRunner($db);
        $this->audit = new AuditLog($db);
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM {{videos}} WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return list<array<string, mixed>> newest first */
    public function all(): array
    {
        return $this->db->query('SELECT * FROM {{videos}} ORDER BY id DESC')->fetchAll();
    }

    /** @return list<string> */
    public function usages(int $id): array
    {
        return $this->usageLookup === null ? [] : array_values(($this->usageLookup)($id));
    }

    public static function file(string $key): string
    {
        return MediaPaths::variantDir($key) . '/' . $key . '.mp4';
    }

    /**
     * @param array<string, mixed>|null $file the entry of $_FILES
     * @param array<string, mixed> $meta label_it, label_en, credit, poster_media_id, provenance (checkbox)
     * @return array{id: int, duplicate_of: ?int}
     * @throws ValidationException|MediaException|BusyException
     */
    public function upload(?array $file, array $meta, int $maxBytes, string $rights = 'verified'): array
    {
        $clean = $this->validate($meta, true);
        $errors = $clean['errors'];
        $messages = [];
        $info = null;
        $path = is_string($file['tmp_name'] ?? null) ? $file['tmp_name'] : '';
        try {
            $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
            if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
                throw new MediaException('too_big', 'Il video è più grande di quanto questo server accetti. Accorcialo o esportalo con una qualità più bassa.');
            }
            if ($error !== UPLOAD_ERR_OK || $path === '') {
                throw new MediaException($error === UPLOAD_ERR_PARTIAL ? 'partial' : 'no_file', $error === UPLOAD_ERR_PARTIAL
                    ? 'Il file è arrivato solo in parte (connessione interrotta?). Riprova a caricarlo.' : 'Scegli un video da caricare.');
            }
            $info = Mp4Inspector::inspect($path, $maxBytes);
            $this->assertRoomFor($info['bytes']);
        } catch (MediaException $e) {
            $errors['file'] = 'file_rejected';
            $messages['file'] = $e->getMessage();
        }
        if ($errors !== [] || $info === null) {
            throw new ValidationException($errors, ['messages' => $messages]);
        }

        $original = (string) file_get_contents($path);
        $hash = hash('sha256', $original);
        $duplicate = $this->db->prepare('SELECT id FROM {{videos}} WHERE content_hash = ? ORDER BY id LIMIT 1');
        $duplicate->execute([$hash]);
        $duplicateOf = $duplicate->fetchColumn();
        $data = Mp4Cleaner::clean($original);

        $key = bin2hex(random_bytes(16));
        $target = self::file($key);
        $id = (int) $this->tx->run(function () use ($key, $target, $data, $info, $hash, $clean, $rights): int {
            $this->db->prepare(
                'INSERT INTO {{videos}} (file_key, bytes, width, height, duration_ms, content_hash, poster_media_id, label_it, label_en, credit, rights_status, provenance_declared)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
            )->execute([
                $key, strlen($data), $info['width'], $info['height'], $info['duration_ms'], $hash, $clean['values']['poster_media_id'],
                $clean['values']['label_it'], $clean['values']['label_en'], $clean['values']['credit'], $rights === 'to_verify' ? 'to_verify' : 'verified',
            ]);
            $id = (int) $this->db->lastInsertId();
            $this->audit->record('video', $id, 'created', 'Video caricato', null, [
                'label_it' => $clean['values']['label_it'], 'width' => $info['width'], 'height' => $info['height'], 'bytes' => strlen($data),
            ]);
            $dir = dirname($target);
            if ((!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) || @file_put_contents($target, $data) !== strlen($data)) {
                @unlink($target);
                throw new MediaException('write_failed', 'Non riesco a salvare il video sul server (spazio o permessi). Non è stato salvato nulla.');
            }
            return $id;
        });
        return ['id' => $id, 'duplicate_of' => $duplicateOf === false ? null : (int) $duplicateOf];
    }

    /**
     * @param array<string, mixed> $meta label_it, label_en, credit, poster_media_id
     * @throws ValidationException|StaleVersionException|BusyException|MediaException
     */
    public function updateDetails(int $id, array $meta, int $expectedVersion): void
    {
        $clean = $this->validate($meta, false);
        if ($clean['errors'] !== []) {
            throw new ValidationException($clean['errors']);
        }
        $this->tx->run(function () use ($id, $clean, $expectedVersion): void {
            $row = $this->locked($id);
            if ((int) $row['row_version'] !== $expectedVersion) {
                throw new StaleVersionException();
            }
            RowVersion::update($this->db, 'videos', 'id', $id, $clean['values'], $expectedVersion);
            $this->audit->record('video', $id, 'updated', 'Descrizione del video modificata', ['label_it' => $row['label_it']], ['label_it' => $clean['values']['label_it']]);
        });
    }

    /** The owner declares that the video is hers or that she may publish it. @throws ValidationException|MediaException|BusyException */
    public function markVerified(int $id, bool $provenance): void
    {
        if (!$provenance) {
            throw new ValidationException(['provenance' => 'provenance_required']);
        }
        $this->tx->run(function () use ($id): void {
            $row = $this->locked($id);
            RowVersion::update($this->db, 'videos', 'id', $id, ['rights_status' => 'verified'], (int) $row['row_version']);
            $this->audit->record('video', $id, 'updated', 'Diritti del video verificati', ['rights_status' => $row['rights_status']], ['rights_status' => 'verified']);
        });
    }

    /** @throws MediaException|BusyException */
    public function delete(int $id): void
    {
        $key = $this->tx->run(function () use ($id): string {
            $row = $this->locked($id);
            $usages = $this->usages($id);
            if ($usages !== []) {
                throw new MediaException('in_use', 'Questo video è in uso (' . implode(', ', $usages) . '): toglilo da lì prima di eliminarlo.');
            }
            $this->db->prepare('DELETE FROM {{videos}} WHERE id = ?')->execute([$id]);
            $this->audit->record('video', $id, 'deleted', 'Video eliminato', ['label_it' => $row['label_it']], null);
            return (string) $row['file_key'];
        });
        if (is_file(self::file($key))) {
            @unlink(self::file($key));
        }
    }

    /** @return array<string, mixed> */
    private function locked(int $id): array
    {
        $stmt = $this->db->prepare('SELECT * FROM {{videos}} WHERE id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!is_array($row)) {
            throw new MediaException('not_found', 'Video non trovato.');
        }
        return $row;
    }

    private function assertRoomFor(int $bytes): void
    {
        $quota = (new MediaService($this->db))->quota();
        if ($quota['usedBytes'] + $bytes > $quota['limitBytes']) {
            throw new MediaException('quota', 'Lo spazio riservato a foto e video è esaurito. Elimina ciò che non serve, oppure aumenta il limite in Impostazioni.');
        }
    }

    /**
     * @param array<string, mixed> $meta
     * @return array{errors: array<string, string>, values: array{label_it: string, label_en: ?string, credit: ?string, poster_media_id: int}}
     */
    private function validate(array $meta, bool $requireProvenance): array
    {
        $text = static function (string $key) use ($meta): string {
            $value = is_string($meta[$key] ?? null) ? $meta[$key] : '';
            return trim((string) preg_replace('/\s+/u', ' ', $value));
        };
        $errors = [];
        $labelIt = $text('label_it');
        if (mb_strlen($labelIt) < self::LABEL_MIN || mb_strlen($labelIt) > self::LABEL_MAX) {
            $errors['label_it'] = 'alt_length';
        }
        $labelEn = $text('label_en');
        if ($labelEn !== '' && (mb_strlen($labelEn) < self::LABEL_MIN || mb_strlen($labelEn) > self::LABEL_MAX)) {
            $errors['label_en'] = 'alt_length';
        }
        $credit = $text('credit');
        if (mb_strlen($credit) > MediaService::CREDIT_MAX) {
            $errors['credit'] = 'credit_length';
        }
        $poster = (int) $text('poster_media_id');
        if ($poster < 1 || (new MediaService($this->db))->find($poster) === null) {
            $errors['poster_media_id'] = 'media_not_found';
        }
        if ($requireProvenance && !filter_var($meta['provenance'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $errors['provenance'] = 'provenance_required';
        }
        return ['errors' => $errors, 'values' => ['label_it' => $labelIt, 'label_en' => $labelEn === '' ? null : $labelEn, 'credit' => $credit === '' ? null : $credit, 'poster_media_id' => $poster]];
    }
}
