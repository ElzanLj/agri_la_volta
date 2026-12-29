<?php

declare(strict_types=1);

namespace LaVolta\Wp\Media;

use LaVolta\Domain\BusyException;
use LaVolta\Wp\Front\Blocks;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\ValidationException;
use LaVolta\Media\MediaException;
use LaVolta\Media\MediaPaths;
use LaVolta\Service\MediaService;
use LaVolta\Wp\Plugin;
use Throwable;
use WP_Post;

defined('ABSPATH') || exit;

/**
 * The photo library of the plugin seen by WordPress. The record of a photograph is the row of the "media" table
 * (MediaService); its attachment is a mirror of it, so that the editor can choose it. The attachment is created
 * after the transaction of the upload (no WordPress hook runs inside it), is never edited by WordPress (no EXIF
 * reading, no sub-sizes, no crop) and goes away together with the photograph.
 */
final class Library
{
    /** Meta of an attachment made by the library: the id of its row. */
    public const META = '_lavolta_media_id';

    public static function register(): void
    {
        add_filter('intermediate_image_sizes_advanced', [self::class, 'noSubSizes'], PHP_INT_MAX, 3);
        add_filter('map_meta_cap', [self::class, 'noEditing'], PHP_INT_MAX, 4);
        add_filter('pre_delete_attachment', [self::class, 'deleteWithTheAttachment'], PHP_INT_MAX, 2);
    }

    /** The attachment of a photograph of the library, 0 when it has none. */
    public static function attachmentOf(int $media): int
    {
        return (int) ((new MediaService(Plugin::app()->db()))->find($media)['attachment_id'] ?? 0);
    }

    /**
     * The upload of MediaService followed by the attachment. All or nothing: if the attachment cannot be made the
     * photograph is deleted again.
     *
     * @param array<string, mixed>|null $file the entry of $_FILES
     * @param array<string, mixed> $meta
     * @return array{id: int, key: string, duplicate_of: ?int, width: int, height: int, bytes: int}
     * @throws ValidationException|MediaException|BusyException
     */
    public function upload(?array $file, array $meta): array
    {
        $result = $this->service()->upload($file, $meta);
        try {
            $this->mirror($result['id']);
        } catch (Throwable $e) {
            Plugin::app()->logger->error('Attachment of a photograph not created', ['exception' => $e]);
            $this->service()->delete($result['id']);
            throw new MediaException('write_failed', 'Non riesco a salvare la foto sul server (spazio o permessi). Non è stato salvato nulla.');
        }
        return $result;
    }

    /**
     * @param array<string, mixed> $meta
     * @throws ValidationException|StaleVersionException|BusyException|MediaException
     */
    public function updateDetails(int $id, array $meta, int $expectedVersion): bool
    {
        $changed = $this->service()->updateDetails($id, $meta, $expectedVersion);
        $row = $this->service()->find($id);
        $attachment = (int) ($row['attachment_id'] ?? 0);
        if ($changed && $row !== null && $attachment > 0 && get_post($attachment) !== null) {
            wp_update_post(wp_slash(['ID' => $attachment, 'post_title' => (string) $row['alt_it']]));
        }
        return $changed;
    }

    /**
     * Builds the variants again and points the attachment to the largest one.
     *
     * @throws MediaException|BusyException
     */
    public function regenerate(int $id): void
    {
        $this->service()->regenerate($id);
        $row = $this->service()->find($id);
        $attachment = (int) ($row['attachment_id'] ?? 0);
        if ($row !== null && $attachment > 0 && get_post($attachment) !== null) {
            $this->describeFile($attachment, $row);
        }
    }

    /**
     * Where a photograph is used, in words: the places the plugin knows, then what the editor of WordPress holds
     * (featured image and image blocks), which no foreign key protects.
     *
     * @return list<string>
     */
    public function usages(int $id): array
    {
        global $wpdb;
        $usages = $this->service()->usages($id);
        $attachment = (int) ($this->service()->find($id)['attachment_id'] ?? 0);
        if ($attachment < 1) {
            return $usages;
        }
        // Revisions are left out: they are not on the site.
        $featured = $wpdb->get_col($wpdb->prepare(
            "SELECT p.post_title FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
              WHERE m.meta_key = '_thumbnail_id' AND m.meta_value = %d AND p.post_type <> 'revision' ORDER BY p.ID",
            $attachment,
        ));
        foreach ($featured as $title) {
            $usages[] = 'Pagina ' . $title . ' (foto principale)';
        }
        $inBlocks = $wpdb->get_results($wpdb->prepare(
            "SELECT post_title, post_content FROM {$wpdb->posts}
              WHERE post_type NOT IN ('revision', 'attachment') AND post_content LIKE %s ORDER BY ID",
            '%' . $wpdb->esc_like('<!-- wp:') . '%',
        ));
        foreach ($inBlocks as $post) {
            if (self::blocksUse(parse_blocks((string) $post->post_content), $attachment)) {
                $usages[] = 'Pagina ' . $post->post_title;
            }
        }
        return $usages;
    }

    /**
     * Deletes the photograph and its attachment. A photograph in use stays.
     *
     * @throws MediaException|BusyException
     */
    public function delete(int $id): void
    {
        $attachment = (int) ($this->service()->find($id)['attachment_id'] ?? 0);
        $this->deletePhotograph($id);
        if ($attachment > 0 && get_post($attachment) !== null) {
            wp_delete_attachment($attachment, true);
        }
    }

    /**
     * Rows without their attachment and attachments without their row (for "wp lavolta doctor"). Read only.
     *
     * @return list<array{code: string, message: string, items: list<string>}>
     */
    public function problems(): array
    {
        $rows = [];
        $linked = [];
        foreach ($this->service()->all() as $row) {
            $attachment = (int) ($row['attachment_id'] ?? 0);
            if ($attachment > 0 && get_post_type($attachment) === 'attachment') {
                $linked[$attachment] = true;
            } else {
                $rows[] = 'foto n. ' . $row['id'];
            }
        }
        $orphans = [];
        foreach (get_posts(['post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC', 'suppress_filters' => true]) as $attachment) {
            if (!isset($linked[(int) $attachment])) {
                $orphans[] = 'allegato n. ' . $attachment;
            }
        }
        $problems = [];
        if ($rows !== []) {
            $problems[] = ['code' => 'media_without_attachment', 'message' => __('Foto senza l\'allegato nella libreria media di WordPress', 'lavolta'), 'items' => array_slice($rows, 0, 200)];
        }
        if ($orphans !== []) {
            $problems[] = ['code' => 'attachment_without_media', 'message' => __('Allegati di WordPress senza la riga della foto (non caricati da Sito › Foto)', 'lavolta'), 'items' => array_slice($orphans, 0, 200)];
        }
        return $problems;
    }

    // === Hooks ===================================================================

    /**
     * @param array<string, mixed> $sizes
     * @param array<string, mixed> $metadata
     * @return array<string, mixed>
     */
    public static function noSubSizes(array $sizes, array $metadata = [], int $attachment = 0): array
    {
        return $attachment > 0 && self::isOurs($attachment) ? [] : $sizes;
    }

    /**
     * No editing, crop or rotation of these attachments, whoever asks: the description is edited in Sito > Foto.
     *
     * @param list<string> $caps
     * @param list<mixed> $args
     * @return list<string>
     */
    public static function noEditing(array $caps, string $cap, int $user, array $args = []): array
    {
        if (($cap === 'edit_post' || $cap === 'edit_page') && isset($args[0])) {
            $post = get_post($args[0]); // an id or a post
            if ($post instanceof WP_Post && self::isOurs((int) $post->ID)) {
                return ['do_not_allow'];
            }
        }
        return $caps;
    }

    /**
     * Deleted from the media library of WordPress: refused when the photograph is in use, otherwise the
     * photograph goes first and WordPress removes the attachment.
     *
     * @param mixed $delete null = let WordPress delete
     * @return mixed
     */
    public static function deleteWithTheAttachment($delete, WP_Post $post)
    {
        if ($delete !== null || !self::isOurs((int) $post->ID)) {
            return $delete;
        }
        $library = new self();
        try {
            $stmt = Plugin::app()->db()->prepare('SELECT id FROM {{media}} WHERE attachment_id = ?');
            $stmt->execute([(int) $post->ID]);
            $id = $stmt->fetchColumn();
            if ($id !== false) {
                $library->deletePhotograph((int) $id);
            }
        } catch (MediaException) {
            return false;
        } catch (Throwable $e) {
            Plugin::app()->logger->error('Photograph not deleted with its attachment', ['exception' => $e]);
            return false;
        }
        return $delete;
    }

    // === Internals ===============================================================

    /** @throws MediaException|BusyException */
    private function deletePhotograph(int $id): void
    {
        $usages = $this->usages($id);
        if ($usages !== []) {
            throw new MediaException('in_use', 'Questa foto è in uso (' . implode(', ', $usages) . '): toglila da lì prima di eliminarla.');
        }
        $this->service()->delete($id);
    }

    /**
     * Makes the attachment of a row: title = Italian description, file = the largest variant, and metadata written
     * here (WordPress reads nothing from the file).
     */
    private function mirror(int $id): void
    {
        $row = $this->service()->find($id) ?? throw new \RuntimeException('No row.');
        $widths = array_map('intval', explode(',', (string) $row['variant_widths']));
        $width = max($widths);
        $file = MediaPaths::variant((string) $row['file_key'], $width, 'jpg');

        $attachment = wp_insert_attachment(wp_slash([
            'post_title' => (string) $row['alt_it'],
            'post_mime_type' => 'image/jpeg',
            'post_status' => 'inherit',
            'meta_input' => [self::META => $id],
        ]), $file, 0, true);
        if (is_wp_error($attachment)) {
            throw new \RuntimeException($attachment->get_error_message());
        }
        try {
            $this->describeFile($attachment, $row);
            $update = Plugin::app()->db()->prepare('UPDATE {{media}} SET attachment_id = ? WHERE id = ?');
            $update->execute([$attachment, $id]);
            if ($update->rowCount() !== 1) {
                throw new \RuntimeException('Row not updated.');
            }
        } catch (Throwable $e) {
            // The row does not point to it, so the hook lets WordPress delete it.
            delete_post_meta($attachment, self::META);
            wp_delete_attachment($attachment, true);
            throw $e;
        }
    }

    /**
     * The attached file (the largest variant) and the metadata of an attachment, written from the row.
     *
     * @param array<string, mixed> $row
     */
    private function describeFile(int $attachment, array $row): void
    {
        $width = max(array_map('intval', explode(',', (string) $row['variant_widths'])));
        $file = MediaPaths::variant((string) $row['file_key'], $width, 'jpg');
        update_attached_file($attachment, $file);
        wp_update_attachment_metadata($attachment, [
            'width' => $width,
            'height' => (int) round((int) $row['height'] * $width / max(1, (int) $row['width'])),
            'file' => (string) get_post_meta($attachment, '_wp_attached_file', true),
            'filesize' => (int) filesize($file),
            'sizes' => [],
            'image_meta' => [],
        ]);
    }

    private static function isOurs(int $post): bool
    {
        return get_post_type($post) === 'attachment' && get_post_meta($post, self::META, true) !== '';
    }

    /** @param array<int|string, mixed> $blocks */
    private static function blocksUse(array $blocks, int $attachment): bool
    {
        foreach ($blocks as $block) {
            $attributes = $block['attrs'] ?? [];
            // core/image and core/cover keep "id", core/media-text "mediaId", core/gallery holds image blocks.
            $found = in_array($block['blockName'] ?? '', ['core/image', 'core/cover', 'core/media-text'], true)
                && ((int) ($attributes['id'] ?? 0) === $attachment || (int) ($attributes['mediaId'] ?? 0) === $attachment);
            // The blocks of the plugin: the photographs of a gallery and of the places around.
            $found = $found
                || (($block['blockName'] ?? '') === Blocks::PHOTOS && in_array($attachment, (array) ($attributes['ids'] ?? []), true))
                || (($block['blockName'] ?? '') === Blocks::PLACES && in_array($attachment, array_column((array) ($attributes['items'] ?? []), 'photo'), true));
            if ($found || self::blocksUse($block['innerBlocks'] ?? [], $attachment)) {
                return true;
            }
        }
        return false;
    }

    private function service(): MediaService
    {
        return new MediaService(Plugin::app()->db());
    }
}
