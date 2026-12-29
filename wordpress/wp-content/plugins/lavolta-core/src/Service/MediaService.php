<?php

declare(strict_types=1);

namespace LaVolta\Service;

use LaVolta\Database\RowVersion;
use LaVolta\Database\TransactionRunner;
use LaVolta\Domain\BusyException;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\ValidationException;
use LaVolta\Media\ImageInspector;
use LaVolta\Media\ImageProcessor;
use LaVolta\Media\MediaException;
use LaVolta\Media\MediaLimits;
use LaVolta\Media\MediaPaths;
use LaVolta\Support\AuditLog;
use LaVolta\Support\SafeUrl;
use PDO;
use Throwable;

/**
 * The photo library: upload, edit of the descriptions, regeneration of the variants and deletion.
 *
 * An upload either succeeds completely or leaves nothing behind (no row, no file, no scratch folder):
 *   1. every check that does not need to decode the picture (docs/CMS_DESIGN.md section 9: ImageInspector);
 *   2. the master and the variants are built in a scratch folder under storage/ (never in the public folder);
 *   3. in ONE database transaction the row is inserted and the files are moved to their final places;
 *      any error removes what was moved and rolls the row back.
 *
 * Names are 128-bit random keys: nothing from the uploaded file name ever reaches a path, a log or an answer.
 */
final class MediaService
{
    public const DEFAULT_QUOTA_MB = 1500;
    public const QUOTA_WARNING_PERCENT = 80;
    public const ALT_MIN = 5;
    public const ALT_MAX = 150;
    public const CREDIT_MAX = 150;
    public const CREDIT_URL_MAX = 300;
    /** The part of a photograph that must stay visible where it is cut: column-row. */
    public const FOCUS = ['left-top', 'center-top', 'right-top', 'left-center', 'center-center', 'right-center', 'left-bottom', 'center-bottom', 'right-bottom'];

    private const GENERIC_ALT_WORDS = [
        'foto', 'fotografia', 'immagine', 'image', 'photo', 'picture', 'pic', 'img', 'scatto', 'file', 'senza titolo', 'untitled', 'screenshot',
    ];

    private TransactionRunner $tx;
    private AuditLog $audit;

    /**
     * @param \Closure(string): void|null $afterFileMoved called after each file has been moved into place (tests use it to
     *        simulate a failure half way through)
     * @param \Closure(int): list<string>|null $usageLookup where a photograph is used; only tests pass it, until the
     *        gallery and page tables of the next prompts are queried in usages()
     */
    public function __construct(private PDO $db, private ?\Closure $afterFileMoved = null, private ?\Closure $usageLookup = null)
    {
        $this->tx = new TransactionRunner($db);
        $this->audit = new AuditLog($db);
    }

    // === Reading ================================================================

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM {{media}} WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return list<array<string, mixed>> newest first */
    public function all(): array
    {
        return $this->db->query('SELECT * FROM {{media}} ORDER BY id DESC')->fetchAll();
    }

    /**
     * Where a photograph is used, in words: today the galleries of the apartments (prompt 20); the sections of the pages
     * (prompt 21) add their lookup here. The tables that use a photograph also reference it with ON DELETE RESTRICT, so the
     * database refuses to delete a photograph in use even if this check were skipped.
     *
     * @return list<string> human readable places, e.g. "Appartamento Rosa"
     */
    public function usages(int $id): array
    {
        if ($this->usageLookup !== null) {
            return array_values(($this->usageLookup)($id));
        }
        $stmt = $this->db->prepare('SELECT a.name FROM {{apartment_photos}} p JOIN {{apartments}} a ON a.id = p.apartment_id WHERE p.media_id = ? ORDER BY a.sort_order, a.id');
        $stmt->execute([$id]);
        $usages = array_map(static fn (string $name): string => 'Appartamento ' . $name, $stmt->fetchAll(PDO::FETCH_COLUMN));
        $settings = $this->db->query('SELECT footer_mark_media_id, map_media_id FROM {{site_settings}} WHERE id = 1')->fetch() ?: [];
        foreach (['footer_mark_media_id' => 'Impostazioni: marchio nel piè di pagina', 'map_media_id' => 'Impostazioni: immagine della mappa'] as $field => $label) {
            if ((int) ($settings[$field] ?? 0) === $id) {
                $usages[] = $label;
            }
        }
        $posters = $this->db->prepare('SELECT label_it FROM {{videos}} WHERE poster_media_id = ? ORDER BY id');
        $posters->execute([$id]);
        foreach ($posters->fetchAll(PDO::FETCH_COLUMN) as $label) {
            $usages[] = 'Video «' . $label . '»';
        }
        return [...$usages, ...(new PageAdminService($this->db))->mediaUsages($id)];
    }

    /** @return array{usedBytes: int, limitBytes: int, percent: int, warning: bool, full: bool, count: int} */
    public function quota(): array
    {
        $row = $this->db->query('SELECT COALESCE(SUM(bytes_total), 0) AS used, COUNT(*) AS n FROM {{media}}')->fetch();
        // Videos share the space of the photographs.
        $used = (int) ($row['used'] ?? 0) + (int) $this->db->query('SELECT COALESCE(SUM(bytes), 0) FROM {{videos}}')->fetchColumn();
        $limit = $this->limitBytes();
        $percent = $limit > 0 ? (int) floor($used * 100 / $limit) : 100;
        return ['usedBytes' => $used, 'limitBytes' => $limit, 'percent' => $percent, 'warning' => $percent >= self::QUOTA_WARNING_PERCENT, 'full' => $used >= $limit, 'count' => (int) ($row['n'] ?? 0)];
    }

    public function limitBytes(): int
    {
        $mb = $this->db->query('SELECT media_quota_mb FROM {{site_settings}} WHERE id = 1')->fetchColumn();
        return ((is_numeric($mb) && (int) $mb > 0) ? (int) $mb : self::DEFAULT_QUOTA_MB) * 1024 * 1024;
    }

    // === Upload =================================================================

    /**
     * @param array{tmp_name?: mixed, error?: mixed, size?: mixed, name?: mixed}|null $file the entry of $_FILES
     * @param array<string, mixed> $meta alt_it, alt_en, credit, provenance (checkbox)
     * @return array{id: int, key: string, duplicate_of: ?int, width: int, height: int, bytes: int}
     * @throws ValidationException|MediaException|BusyException
     */
    public function upload(?array $file, array $meta): array
    {
        $clean = $this->validateMeta($meta, is_string($file['name'] ?? null) ? (string) $file['name'] : '');
        $errors = $clean['errors'];
        $messages = [];
        $reason = null;

        $info = null;
        $path = '';
        try {
            $path = $this->uploadedPath($file);
            $info = ImageInspector::inspect($path);
            $this->assertRoomFor($info['bytes']);
        } catch (MediaException $e) {
            $errors['file'] = 'file_rejected';
            $messages['file'] = $e->getMessage();
            $reason = $e->reason();
        }
        if ($errors !== []) {
            throw new ValidationException($errors, ['messages' => $messages, 'file_reason' => $reason]);
        }
        \assert($info !== null);

        $hash = hash_file('sha256', $path) ?: throw ImageInspector::fail('unreadable');
        $duplicate = $this->db->prepare('SELECT id FROM {{media}} WHERE content_hash = ? ORDER BY id LIMIT 1');
        $duplicate->execute([$hash]);
        $duplicateOf = $duplicate->fetchColumn();

        $key = bin2hex(random_bytes(16));
        $work = $this->makeWorkDir();
        try {
            if (function_exists('set_time_limit')) {
                @set_time_limit(120);
            }
            $master = ImageProcessor::writeMaster($path, $info, "{$work}/{$key}.jpg");
            $variants = ImageProcessor::writeVariants("{$work}/{$key}.jpg", $work, $key);

            $bytes = (int) filesize("{$work}/{$key}.jpg");
            foreach ($variants['files'] as $variantFile) {
                $bytes += (int) filesize($variantFile);
            }
            $this->assertRoomFor($bytes);

            $this->tx->run(function () use ($key, $work, $master, $variants, $info, $bytes, $hash, $clean): void {
                $this->db->prepare(
                    'INSERT INTO {{media}} (file_key, width, height, source_type, variant_widths, has_webp, bytes_total, content_hash, alt_it, alt_en, credit, provenance_declared)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
                )->execute([
                    $key, $master['width'], $master['height'], $info['type'], implode(',', $variants['widths']), (int) $variants['webp'], $bytes, $hash,
                    $clean['values']['alt_it'], $clean['values']['alt_en'], $clean['values']['credit'],
                ]);
                $id = (int) $this->db->lastInsertId();

                $this->moveIntoPlace($key, $work, $variants['files']);
                $this->audit->record('media', $id, 'created', 'Foto caricata', null, [
                    'alt_it' => $clean['values']['alt_it'], 'alt_en' => $clean['values']['alt_en'], 'credit_present' => $clean['values']['credit'] !== null,
                    'width' => $master['width'], 'height' => $master['height'], 'bytes_total' => $bytes,
                ]);
            });
        } finally {
            self::removeDir($work);
        }

        $id = (int) $this->db->query('SELECT id FROM {{media}} WHERE file_key = ' . $this->db->quote($key))->fetchColumn();
        return ['id' => $id, 'key' => $key, 'duplicate_of' => $duplicateOf === false ? null : (int) $duplicateOf, 'width' => $master['width'], 'height' => $master['height'], 'bytes' => $bytes];
    }

    // === Editing =================================================================

    /**
     * Changes the description and credit of a photograph. The file is not touched.
     *
     * @param array<string, mixed> $meta alt_it, alt_en, credit; credit_url and focus are changed only when given
     * @throws ValidationException|StaleVersionException|BusyException|MediaException
     */
    public function updateDetails(int $id, array $meta, int $expectedVersion): bool
    {
        $clean = $this->validateMeta($meta, '', requireProvenance: false);
        if ($clean['errors'] !== []) {
            throw new ValidationException($clean['errors']);
        }
        return (bool) $this->tx->run(function () use ($id, $clean, $expectedVersion): bool {
            $stmt = $this->db->prepare('SELECT * FROM {{media}} WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!is_array($row)) {
                throw new MediaException('not_found', 'Foto non trovata.');
            }
            if ((int) $row['row_version'] !== $expectedVersion) {
                throw new StaleVersionException();
            }
            $old = ['alt_it' => (string) $row['alt_it'], 'alt_en' => $row['alt_en'], 'credit_present' => $row['credit'] !== null];
            $new = ['alt_it' => $clean['values']['alt_it'], 'alt_en' => $clean['values']['alt_en'], 'credit_present' => $clean['values']['credit'] !== null];
            $extra = array_intersect_key($clean['extra'], ['credit_url' => 0, 'focus' => 0]);
            $sameExtra = array_filter($extra, static fn (?string $v, string $k): bool => $row[$k] !== $v, ARRAY_FILTER_USE_BOTH) === [];
            if ($old === $new && $row['credit'] === $clean['values']['credit'] && $sameExtra) {
                return false;
            }
            RowVersion::update($this->db, 'media', 'id', $id, [
                'alt_it' => $clean['values']['alt_it'], 'alt_en' => $clean['values']['alt_en'], 'credit' => $clean['values']['credit'],
            ] + $extra, $expectedVersion);
            $this->audit->record('media', $id, 'updated', 'Descrizione della foto modificata', $old, $new);
            return true;
        });
    }

    /**
     * The owner declares that the photograph is hers or that she may publish it.
     *
     * @throws ValidationException|MediaException|BusyException
     */
    public function markVerified(int $id, bool $provenance): void
    {
        if (!$provenance) {
            throw new ValidationException(['provenance' => 'provenance_required']);
        }
        $this->tx->run(function () use ($id): void {
            $stmt = $this->db->prepare('SELECT * FROM {{media}} WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!is_array($row)) {
                throw new MediaException('not_found', 'Foto non trovata.');
            }
            RowVersion::update($this->db, 'media', 'id', $id, ['rights_status' => 'verified'], (int) $row['row_version']);
            $this->audit->record('media', $id, 'updated', 'Diritti della foto verificati', ['rights_status' => $row['rights_status']], ['rights_status' => 'verified']);
        });
    }

    // === Variants ================================================================

    /**
     * Builds the variants again from the master (after a lost folder, a partial restore or a change of the sizes).
     *
     * @throws MediaException|BusyException
     */
    public function regenerate(int $id): void
    {
        $row = $this->find($id) ?? throw new MediaException('not_found', 'Foto non trovata.');
        $key = (string) $row['file_key'];
        if (!is_file(MediaPaths::master($key))) {
            throw new MediaException('master_missing', 'Il file principale di questa foto non c\'è più sul server: non si possono rigenerare le versioni. Elimina la foto e caricala di nuovo.');
        }

        $work = $this->makeWorkDir();
        try {
            if (function_exists('set_time_limit')) {
                @set_time_limit(120);
            }
            $variants = ImageProcessor::writeVariants(MediaPaths::master($key), $work, $key);
            $bytes = (int) filesize(MediaPaths::master($key));
            foreach ($variants['files'] as $file) {
                $bytes += (int) filesize($file);
            }

            $obsolete = $this->tx->run(function () use ($id, $row, $key, $work, $variants, $bytes): array {
                $stmt = $this->db->prepare('SELECT row_version FROM {{media}} WHERE id = ? FOR UPDATE');
                $stmt->execute([$id]);
                $version = (int) $stmt->fetchColumn();
                if ($version < 1) {
                    throw new MediaException('not_found', 'Foto non trovata.');
                }
                $dir = MediaPaths::variantDir($key);
                if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                    throw new MediaException('write_failed', 'Non riesco a salvare la foto sul server (spazio o permessi). Non è stato salvato nulla.');
                }
                foreach ($variants['files'] as $file) {
                    if (!@rename($file, $dir . '/' . basename($file))) {
                        throw new MediaException('write_failed', 'Non riesco a salvare la foto sul server (spazio o permessi). Non è stato salvato nulla.');
                    }
                }
                RowVersion::update($this->db, 'media', 'id', $id, [
                    'variant_widths' => implode(',', $variants['widths']), 'has_webp' => (int) $variants['webp'], 'bytes_total' => $bytes,
                ], $version);
                $this->audit->record('media', $id, 'regenerated', 'Versioni della foto rigenerate', null, ['variant_widths' => implode(',', $variants['widths']), 'has_webp' => (bool) $variants['webp']]);

                // Files of the old set that the new set does not have any more.
                $keep = [];
                foreach ($variants['widths'] as $width) {
                    $keep[] = MediaPaths::variant($key, $width, 'jpg');
                    if ($variants['webp']) {
                        $keep[] = MediaPaths::variant($key, $width, 'webp');
                    }
                }
                return array_values(array_diff(self::variantFiles($row), $keep));
            });
            foreach ($obsolete as $file) {
                @unlink($file);
            }
        } finally {
            self::removeDir($work);
        }
    }

    // === Deletion ================================================================

    /**
     * Deletes the row, the variants and the master. A photograph that is in use cannot be deleted.
     *
     * @throws MediaException|BusyException
     */
    public function delete(int $id): void
    {
        $files = $this->tx->run(function () use ($id): array {
            $stmt = $this->db->prepare('SELECT * FROM {{media}} WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!is_array($row)) {
                throw new MediaException('not_found', 'Foto non trovata.');
            }
            $usages = $this->usages($id);
            if ($usages !== []) {
                throw new MediaException('in_use', 'Questa foto è in uso (' . implode(', ', $usages) . '): toglila da lì prima di eliminarla.');
            }
            $this->db->prepare('DELETE FROM {{media}} WHERE id = ?')->execute([$id]);
            $this->audit->record('media', $id, 'deleted', 'Foto eliminata', ['alt_it' => (string) $row['alt_it'], 'alt_en' => $row['alt_en'], 'credit_present' => $row['credit'] !== null], null);
            return [...self::variantFiles($row), MediaPaths::master((string) $row['file_key'])];
        });

        // Only after the row is gone: a file that cannot be removed is reported by the consistency check, never a row without file.
        foreach ($files as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }
    }

    // === Checks ==================================================================

    /**
     * @param array<string, mixed> $meta
     * @return array{errors: array<string, string>, values: array{alt_it: string, alt_en: ?string, credit: ?string}, extra: array<string, ?string>}
     */
    public function validateMeta(array $meta, string $originalName = '', bool $requireProvenance = true): array
    {
        $text = static function (string $key) use ($meta): string {
            $value = is_string($meta[$key] ?? null) ? $meta[$key] : '';
            return trim((string) preg_replace('/\s+/u', ' ', $value));
        };
        $errors = [];

        $altIt = $text('alt_it');
        if ($altIt === '') {
            $errors['alt_it'] = 'alt_required';
        } elseif (self::isGenericAlt($altIt, $originalName)) {
            $errors['alt_it'] = 'alt_generic';
        } elseif (mb_strlen($altIt) < self::ALT_MIN || mb_strlen($altIt) > self::ALT_MAX) {
            $errors['alt_it'] = 'alt_length';
        }

        $altEn = $text('alt_en');
        if ($altEn !== '') {
            if (self::isGenericAlt($altEn, $originalName)) {
                $errors['alt_en'] = 'alt_generic';
            } elseif (mb_strlen($altEn) < self::ALT_MIN || mb_strlen($altEn) > self::ALT_MAX) {
                $errors['alt_en'] = 'alt_length';
            }
        }

        $credit = $text('credit');
        if (mb_strlen($credit) > self::CREDIT_MAX) {
            $errors['credit'] = 'credit_length';
        }

        if ($requireProvenance && !filter_var($meta['provenance'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $errors['provenance'] = 'provenance_required';
        }

        $extra = [];
        if (array_key_exists('credit_url', $meta)) {
            $url = $text('credit_url');
            if ($url !== '' && (!SafeUrl::isValidHttps($url) || strlen($url) > self::CREDIT_URL_MAX)) {
                $errors['credit_url'] = 'credit_url_invalid';
            }
            $extra['credit_url'] = $url === '' ? null : $url;
        }
        if (array_key_exists('focus', $meta)) {
            $focus = $text('focus');
            if (!in_array($focus, self::FOCUS, true)) {
                $errors['focus'] = 'focus_invalid';
            }
            $extra['focus'] = $focus;
        }

        return ['errors' => $errors, 'values' => ['alt_it' => $altIt, 'alt_en' => $altEn === '' ? null : $altEn, 'credit' => $credit === '' ? null : $credit], 'extra' => $extra];
    }

    /** "foto", "IMG_1234", "DSC0042.jpg", the name of the uploaded file, only digits and symbols: not a description. */
    public static function isGenericAlt(string $alt, string $originalName = ''): bool
    {
        $normal = mb_strtolower(trim($alt));
        if (in_array($normal, self::GENERIC_ALT_WORDS, true)) {
            return true;
        }
        if (preg_match('/\p{L}/u', $normal) !== 1) {
            return true; // no letters at all
        }
        if (preg_match('/^(img|dsc|dscn|dscf|dji|image|immagine|foto|photo|pic|picture|screenshot|scan|p|pxl)[\s_\-.]*[\d\s_\-.]*(\.[a-z0-9]{2,5})?$/i', $normal) === 1 && preg_match('/\d/', $normal) === 1) {
            return true;
        }
        if ($originalName !== '') {
            $name = mb_strtolower(basename(str_replace('\\', '/', $originalName)));
            $withoutExtension = (string) preg_replace('/\.[a-z0-9]{2,5}$/i', '', $name);
            if ($normal === $name || $normal === $withoutExtension) {
                return true;
            }
        }
        return false;
    }

    // === Files ===================================================================

    /** @param array<string, mixed>|null $file */
    private function uploadedPath(?array $file): string
    {
        if ($file === null) {
            throw ImageInspector::fail('no_file');
        }
        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
        switch ($error) {
            case UPLOAD_ERR_OK:
                break;
            case UPLOAD_ERR_NO_FILE:
                throw ImageInspector::fail('no_file');
            case UPLOAD_ERR_PARTIAL:
                throw ImageInspector::fail('partial');
            case UPLOAD_ERR_INI_SIZE:
            case UPLOAD_ERR_FORM_SIZE:
                throw new MediaException('too_big', 'La foto è più grande di quanto questo server accetti (massimo ' . MediaLimits::formatBytes(MediaLimits::maxUploadBytes()) . '). Riducila (per esempio condividendola dal telefono con dimensione «Media») e riprova.');
            default:
                throw new MediaException('upload_failed', 'Il caricamento non è riuscito (errore del server). Riprova; se si ripete, avvisa chi gestisce l\'hosting.');
        }
        $path = (string) ($file['tmp_name'] ?? '');
        if ($path === '' || !is_file($path)) {
            throw ImageInspector::fail('no_file');
        }
        return $path;
    }

    /** @throws MediaException when the bytes would go over the space reserved for photographs */
    private function assertRoomFor(int $bytes): void
    {
        $quota = $this->quota();
        if ($quota['usedBytes'] + $bytes > $quota['limitBytes']) {
            throw new MediaException('quota', sprintf(
                'Lo spazio riservato alle foto è esaurito (usati %s di %s). Elimina qualche foto che non serve, oppure aumenta il limite in Impostazioni.',
                MediaLimits::formatBytes($quota['usedBytes']),
                MediaLimits::formatBytes($quota['limitBytes']),
            ));
        }
    }

    /** A private scratch folder under storage/, never inside the public folder. */
    private function makeWorkDir(): string
    {
        $root = MediaPaths::scratchRoot();
        if (!is_dir($root) && !@mkdir($root, 0775, true) && !is_dir($root)) {
            throw new MediaException('write_failed', 'La cartella delle foto sul server non è scrivibile. Non è stato salvato nulla: avvisa chi gestisce l\'hosting.');
        }
        $dir = $root . '/' . bin2hex(random_bytes(8));
        if (!@mkdir($dir, 0775)) {
            throw new MediaException('write_failed', 'La cartella delle foto sul server non è scrivibile. Non è stato salvato nulla: avvisa chi gestisce l\'hosting.');
        }
        return $dir;
    }

    /**
     * Moves the master and the variants from the scratch folder to their places. If anything fails the files already
     * moved are removed again and the exception goes on (the caller's transaction then rolls the row back).
     *
     * @param list<string> $variantFiles
     */
    private function moveIntoPlace(string $key, string $work, array $variantFiles): void
    {
        $moved = [];
        try {
            $dir = MediaPaths::variantDir($key);
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                throw new MediaException('write_failed', 'La cartella pubblica delle foto non è scrivibile. Non è stato salvato nulla: avvisa chi gestisce l\'hosting.');
            }
            foreach ($variantFiles as $file) {
                $target = $dir . '/' . basename($file);
                if (!@rename($file, $target)) {
                    throw new MediaException('write_failed', 'Non riesco a salvare la foto sul server (spazio o permessi). Non è stato salvato nulla.');
                }
                $moved[] = $target;
                $this->afterFileMoved?->__invoke($target);
            }
            $master = MediaPaths::master($key);
            if (!@rename("{$work}/{$key}.jpg", $master)) {
                throw new MediaException('write_failed', 'Non riesco a salvare la foto sul server (spazio o permessi). Non è stato salvato nulla.');
            }
            $moved[] = $master;
            $this->afterFileMoved?->__invoke($master);
        } catch (Throwable $e) {
            foreach ($moved as $file) {
                @unlink($file);
            }
            @rmdir(MediaPaths::variantDir($key)); // only succeeds when it is empty
            throw $e;
        }
    }

    /**
     * Variant files that a row says exist.
     *
     * @param array<string, mixed> $row
     * @return list<string>
     */
    public static function variantFiles(array $row): array
    {
        $key = (string) $row['file_key'];
        $files = [];
        foreach (array_filter(array_map('intval', explode(',', (string) $row['variant_widths']))) as $width) {
            $files[] = MediaPaths::variant($key, $width, 'jpg');
            if ((int) $row['has_webp'] === 1) {
                $files[] = MediaPaths::variant($key, $width, 'webp');
            }
        }
        return $files;
    }

    /** Removes a scratch folder and what is in it. */
    public static function removeDir(string $dir): void
    {
        if ($dir === '' || !is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry !== '.' && $entry !== '..') {
                $path = $dir . '/' . $entry;
                is_dir($path) ? self::removeDir($path) : @unlink($path);
            }
        }
        @rmdir($dir);
    }
}
