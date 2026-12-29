<?php

declare(strict_types=1);

namespace LaVolta\Wp\Dev;

use LaVolta\Domain\ValidationException;
use LaVolta\Media\MediaException;
use LaVolta\Media\Mp4Inspector;
use LaVolta\Service\ApartmentGalleryService;
use LaVolta\Service\MediaService;
use LaVolta\Service\VideoService;
use LaVolta\Site\SiteSettings;
use LaVolta\Wp\ContentCommand;
use LaVolta\Wp\ContentSeeder;
use LaVolta\Wp\Front\Pages;
use LaVolta\Wp\Media\Library;
use LaVolta\Wp\Plugin;
use WP_CLI;

defined('ABSPATH') || exit;

/**
 * Loads the photographs and videos of the approved mock-up into a DEVELOPMENT site, marked "da verificare" because
 * the right to publish them has not been confirmed. Never on a production site; not part of the package.
 */
final class MockupCommand
{
    public static function register(): void
    {
        WP_CLI::add_command('lavolta dev load-mockup', [new self(), 'load']);
    }

    public static function allowed(): bool
    {
        // LAVOLTA_ENV must say so, and WordPress must not say the opposite where its own type is declared.
        $declared = defined('WP_ENVIRONMENT_TYPE') || getenv('WP_ENVIRONMENT_TYPE') !== false;
        return in_array(Plugin::app()->config->environment(), ['local', 'development'], true)
            && (!$declared || in_array(wp_get_environment_type(), ['local', 'development'], true));
    }

    /**
     * Carica foto e video del mockup, e i contenuti iniziali, in un sito di sviluppo.
     *
     * ## OPTIONS
     *
     * --from=<cartella>
     * : La cartella del mockup (con le sottocartelle foto e video).
     *
     * [--dry-run]
     * : Elenca cosa farebbe, senza scrivere nulla.
     *
     * [--replace=<pagine>]
     * : Pagine da riscrivere anche se modificate, separate da virgola (per esempio home|it,farm|it). WordPress tiene
     * il testo di prima tra le revisioni.
     *
     * @param list<string> $args
     * @param array<string, mixed> $assoc
     */
    public function load(array $args, array $assoc): void
    {
        // Development only: many large photographs are processed by this one process.
        ini_set('memory_limit', '1G');
        if (!self::allowed()) {
            WP_CLI::error('Solo su un sito di sviluppo (LAVOLTA_ENV local o development).');
        }
        $from = rtrim((string) ($assoc['from'] ?? ''), '/');
        if ($from === '' || !is_dir($from . '/foto')) {
            WP_CLI::error('La cartella indicata con --from non contiene la sottocartella "foto".');
        }
        $dry = !empty($assoc['dry-run']);
        $replace = ContentCommand::pageList($assoc['replace'] ?? '');
        $manifest = require __DIR__ . '/mockup-manifest.php';

        $photos = [];
        foreach ($manifest['photos'] as $file => $meta) {
            $id = $this->photo($from . '/foto/' . $file, $meta, $dry);
            if ($id !== null) {
                $photos[$file] = $id;
            }
        }
        WP_CLI::log(sprintf('Foto: %d di %d.', count($photos), count($manifest['photos'])));
        if ($dry) {
            foreach (array_keys($manifest['videos']) as $file) {
                WP_CLI::log('Video: ' . $file . (is_file($from . '/video/' . $file) ? '' : ' (manca)'));
            }
            foreach (ContentSeeder::run(true, [], $replace) as $line) {
                WP_CLI::log($line);
            }
            WP_CLI::success('Prova: nulla è stato scritto.');
            return;
        }

        $this->content($manifest, $photos, $replace);
        $this->apartments($manifest, $photos);
        $this->footerMark($photos[$manifest['footer_mark']] ?? 0);
        $this->videos($manifest, $from, $photos);
        WP_CLI::success('Fatto. Le foto e i video sono marcati "da verificare".');
    }

    /** @param array{0: string, 1: string, 2?: string, 3?: string, 4?: string} $meta */
    private function photo(string $path, array $meta, bool $dry): ?int
    {
        if (!is_file($path)) {
            WP_CLI::warning('Manca ' . basename($path));
            return null;
        }
        $db = Plugin::app()->db();
        $stmt = $db->prepare('SELECT id FROM {{media}} WHERE content_hash = ? ORDER BY id LIMIT 1');
        $stmt->execute([hash_file('sha256', $path)]);
        $existing = $stmt->fetchColumn();
        if ($existing !== false) {
            return (int) $existing;
        }
        if ($dry) {
            WP_CLI::log('Da caricare: ' . basename($path));
            return null;
        }
        try {
            $result = (new Library())->upload(
                ['name' => basename($path), 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK, 'size' => (int) filesize($path)],
                ['alt_it' => $meta[0], 'alt_en' => $meta[1], 'credit' => $meta[3] ?? '', 'provenance' => '1'],
            );
        } catch (ValidationException | MediaException $e) {
            WP_CLI::warning(basename($path) . ': ' . ($e instanceof MediaException ? $e->getMessage() : implode(', ', $e->errors())));
            return null;
        }
        $db->prepare("UPDATE {{media}} SET rights_status = 'to_verify', focus = ?, credit_url = ? WHERE id = ?")
            ->execute([$meta[2] ?? 'center-center', $meta[4] ?? null, $result['id']]);
        return $result['id'];
    }

    /**
     * @param array<string, mixed> $manifest
     * @param array<string, int> $photos
     * @param list<string> $replace
     */
    private function content(array $manifest, array $photos, array $replace): void
    {
        $slots = [];
        foreach ($manifest['slots'] as $slot => $files) {
            $ids = [];
            foreach ((array) $files as $file) {
                $attachment = isset($photos[$file]) ? Library::attachmentOf($photos[$file]) : 0;
                if ($attachment > 0) {
                    $ids[] = $attachment;
                }
            }
            if ($ids !== []) {
                $slots[$slot] = is_array($files) ? $ids : $ids[0];
            }
        }
        foreach (ContentSeeder::run(false, $slots, $replace) as $line) {
            WP_CLI::log($line);
        }
    }

    /**
     * @param array<string, mixed> $manifest
     * @param array<string, int> $photos
     */
    private function apartments(array $manifest, array $photos): void
    {
        $db = Plugin::app()->db();
        $gallery = new ApartmentGalleryService($db);
        foreach ($manifest['apartments'] as $slug => $files) {
            $stmt = $db->prepare('SELECT id FROM {{apartments}} WHERE slug = ?');
            $stmt->execute([$slug]);
            $apartment = (int) $stmt->fetchColumn();
            if ($apartment < 1 || $gallery->gallery($apartment) !== []) {
                continue; // photographs already chosen by someone stay
            }
            foreach ($files as $file) {
                if (isset($photos[$file])) {
                    $gallery->add($apartment, $photos[$file]);
                }
            }
        }
    }

    private function footerMark(int $media): void
    {
        $db = Plugin::app()->db();
        if ($media > 0) {
            $db->prepare('UPDATE {{site_settings}} SET footer_mark_media_id = ? WHERE id = 1 AND footer_mark_media_id IS NULL')->execute([$media]);
            SiteSettings::forget();
            \LaVolta\Site\SettingsCache::delete();
        }
    }

    /**
     * @param array<string, mixed> $manifest
     * @param array<string, int> $photos
     */
    private function videos(array $manifest, string $from, array $photos): void
    {
        $db = Plugin::app()->db();
        $service = new VideoService($db);
        foreach ($manifest['videos'] as $file => [$labelIt, $labelEn, $poster, $field]) {
            $path = $from . '/video/' . $file;
            if (!is_file($path)) {
                WP_CLI::warning('Manca ' . $file);
                continue;
            }
            $stmt = $db->prepare('SELECT id FROM {{videos}} WHERE content_hash = ? ORDER BY id LIMIT 1');
            $stmt->execute([hash_file('sha256', $path)]);
            $id = (int) $stmt->fetchColumn();
            if ($id < 1) {
                try {
                    $id = $service->upload(
                        ['name' => $file, 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK],
                        ['label_it' => $labelIt, 'label_en' => $labelEn, 'poster_media_id' => (string) ($photos[$poster] ?? 0), 'provenance' => '1'],
                        Mp4Inspector::DEFAULT_MAX_MB * 1024 * 1024,
                        'to_verify',
                    )['id'];
                } catch (ValidationException | MediaException $e) {
                    WP_CLI::warning($file . ': ' . ($e instanceof MediaException ? $e->getMessage() : implode(', ', $e->context()['messages'] ?? $e->errors())));
                    continue;
                }
                WP_CLI::log('Video caricato: ' . $file);
            }
            foreach (['home|it', 'home|en'] as $name) {
                $page = Pages::ids()[$name] ?? 0;
                if ($page > 0 && get_post_meta($page, $field, true) === '') {
                    update_post_meta($page, $field, (string) $id);
                }
            }
        }
    }
}
