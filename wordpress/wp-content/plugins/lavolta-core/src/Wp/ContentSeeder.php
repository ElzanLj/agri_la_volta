<?php

declare(strict_types=1);

namespace LaVolta\Wp;

use LaVolta\Service\MediaService;
use LaVolta\Service\PageAdminService;
use LaVolta\Support\AuditLog;
use LaVolta\Support\Paths;
use LaVolta\Wp\Front\BlockContent;
use LaVolta\Wp\Front\Pages;
use LaVolta\Wp\Front\SectionMarkup;
use WP_Post;

defined('ABSPATH') || exit;

/**
 * Writes the initial content of the approved mock-up (content/initial/) into the pages, once: a page is written only
 * when nobody has worked on it, that is when it is empty, or still holds exactly what the copy of the tables put
 * there, or what this class itself wrote. Any other page is listed and left alone, unless it is named on purpose
 * (--replace): WordPress keeps the text it had as a revision. No text of these files is read when the site is shown.
 */
final class ContentSeeder
{
    /** Option set after the automatic run at the first visit of the control panel. */
    public const DONE_OPTION = 'lavolta_content_seeded';
    /** Fingerprint of what was written in a page: as long as it matches, nobody has changed it. */
    public const HASH_META = '_lavolta_seed_hash';

    private const LOCALES = ['it', 'en'];

    public static function runOnce(): void
    {
        if (get_option(self::DONE_OPTION) !== '1') {
            self::run(false);
        }
    }

    /**
     * @param array<string, int|list<int>> $photos slot name of the content => attachment id(s), for the development loader
     * @param list<string> $replace pages ("home|it") written even if someone changed them
     * @return list<string> what was done (or would be, with $dryRun)
     */
    public static function run(bool $dryRun, array $photos = [], array $replace = []): array
    {
        $unknown = array_diff($replace, array_keys(Pages::definitions()));
        if ($unknown !== []) {
            throw new \InvalidArgumentException(sprintf(__('Pagina sconosciuta: %s (scrivere per esempio home|it).', 'lavolta'), implode(', ', $unknown)));
        }
        $ids = Pages::ids();
        $definitions = Pages::definitions();
        $done = [];
        $written = 0;
        foreach (self::LOCALES as $locale) {
            $content = require Paths::plugin('content/initial/' . $locale . '.php');
            foreach ($content['pages'] as $key => $page) {
                $name = $key . '|' . $locale;
                $post = isset($ids[$name]) ? get_post($ids[$name]) : null;
                if (!$post instanceof WP_Post) {
                    $done[] = sprintf(__('%s: la pagina non esiste (eseguire "wp lavolta pages install").', 'lavolta'), $name);
                    continue;
                }
                $replacing = in_array($name, $replace, true);
                if (!$replacing && !self::untouched($post, $key, $locale, (string) $definitions[$name]['title'])) {
                    $done[] = sprintf(__('%s: è stata modificata, resta com\'è.', 'lavolta'), $name);
                    continue;
                }
                $plan = self::plan($key, $page, $photos, $post, $replacing);
                if ($plan === null) {
                    continue; // already as it would be written
                }
                $done[] = sprintf($dryRun ? __('%s: da scrivere.', 'lavolta') : __('%s: scritta.', 'lavolta'), $name);
                if (!$dryRun) {
                    ContentConverter::write($post->ID, $plan);
                    update_post_meta($post->ID, ContentConverter::DONE_META, '2');
                    update_post_meta($post->ID, self::HASH_META, self::hash(get_post($post->ID)));
                    $written++;
                }
            }
            $done = [...$done, ...self::shortDescriptions($content['apartments'], $locale, $dryRun)];
        }
        if (!$dryRun) {
            if ($written > 0) {
                (new AuditLog(Plugin::app()->db()))->record('page', null, 'updated', 'Contenuto iniziale scritto nelle pagine (' . $written . ')');
            }
            update_option(self::DONE_OPTION, '1', true);
        }
        return $done;
    }

    private static function hash(WP_Post $post): string
    {
        return hash('sha256', $post->post_title . "\0" . $post->post_excerpt . "\0" . $post->post_content);
    }

    /** True when nobody has written in the page: see the class comment. */
    private static function untouched(WP_Post $post, string $key, string $locale, string $defaultTitle): bool
    {
        $seeded = (string) get_post_meta($post->ID, self::HASH_META, true);
        if ($seeded !== '') {
            return hash_equals($seeded, self::hash($post));
        }
        $service = new PageAdminService(Plugin::app()->db());
        $page = $service->page($key);
        $plan = $page === null ? null : ContentConverter::plan($key, $locale, $page['values'], $service->sections($key), $post, $defaultTitle);
        $title = $post->post_title === $defaultTitle || ($plan !== null && $post->post_title === ($plan['post']['post_title'] ?? $defaultTitle));
        $excerpt = trim($post->post_excerpt) === '' || ($plan !== null && $post->post_excerpt === $plan['post']['post_excerpt']);
        $content = trim($post->post_content) === '' || ($plan !== null && $post->post_content === $plan['post']['post_content']);
        return $title && $excerpt && $content;
    }

    /**
     * @param array<string, mixed> $page of content/initial
     * @param array<string, int|list<int>> $photos
     * @param bool $replacing the heading and kicker of the mock-up replace those of the page too
     * @return ?array{post: array<string, string>, meta: array<string, string>, photo: int} null when nothing changes
     */
    private static function plan(string $key, array $page, array $photos, WP_Post $post, bool $replacing = false): ?array
    {
        $sections = [];
        foreach ($page['sections'] as [$kind, $fields]) {
            $sections[] = SectionMarkup::build($kind, self::withPhotos($fields, $photos));
        }
        $data = ['post_excerpt' => $page['excerpt'], 'post_content' => implode("\n\n", $sections)];
        if (isset($page['title'])) {
            $data['post_title'] = $page['title'];
        }
        $meta = [];
        foreach ([BlockContent::META_HEADING => 'heading', BlockContent::META_KICKER => 'kicker'] as $metaKey => $field) {
            if (isset($page[$field]) && ($replacing ? (string) get_post_meta($post->ID, $metaKey, true) !== $page[$field] : (string) get_post_meta($post->ID, $metaKey, true) === '')) {
                $meta[$metaKey] = $page[$field];
            }
        }
        $photo = (int) ($photos[$page['hero_slot'] ?? ''] ?? 0);
        $changes = $meta !== [] || ($photo > 0 && (int) get_post_thumbnail_id($post->ID) !== $photo);
        foreach ($data as $field => $value) {
            $changes = $changes || $post->$field !== $value;
        }
        return $changes ? ['post' => $data, 'meta' => $meta, 'photo' => $photo] : null;
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, int|list<int>> $photos
     * @return array<string, mixed> the slots replaced by the photographs there are
     */
    private static function withPhotos(array $fields, array $photos): array
    {
        if (isset($fields['image_slot'])) {
            $fields['image'] = (int) ($photos[$fields['image_slot']] ?? 0);
        }
        if (isset($fields['photos_slot'])) {
            $fields['photos'] = array_values((array) ($photos[$fields['photos_slot']] ?? []));
        }
        foreach ($fields['tiles'] ?? [] as $i => $tile) {
            $fields['tiles'][$i]['image'] = (int) ($photos[$tile['image_slot'] ?? ''] ?? 0);
        }
        foreach ($fields['items'] ?? [] as $i => $item) {
            $slot = $item['photo_slot'] ?? '';
            unset($fields['items'][$i]['photo_slot']);
            if (isset($photos[$slot])) {
                $fields['items'][$i]['photo'] = (int) $photos[$slot];
            }
        }
        return $fields;
    }

    /**
     * The short description of an apartment, only where there is none.
     *
     * @param array<string, string> $texts slug => text
     * @return list<string>
     */
    private static function shortDescriptions(array $texts, string $locale, bool $dryRun): array
    {
        $db = Plugin::app()->db();
        $done = [];
        foreach ($texts as $slug => $text) {
            $stmt = $db->prepare(
                'SELECT a.id, a.name, t.apartment_id AS translated, t.short_description FROM {{apartments}} a
                   LEFT JOIN {{apartment_translations}} t ON t.apartment_id = a.id AND t.locale = ? WHERE a.slug = ?'
            );
            $stmt->execute([$locale, $slug]);
            $row = $stmt->fetch();
            if (!is_array($row) || trim((string) $row['short_description']) !== '') {
                continue;
            }
            $done[] = sprintf(__('Appartamento %1$s (%2$s): descrizione breve.', 'lavolta'), $row['name'], $locale);
            if ($dryRun) {
                continue;
            }
            $sql = $row['translated'] === null
                ? 'INSERT INTO {{apartment_translations}} (short_description, apartment_id, locale) VALUES (?, ?, ?)'
                : 'UPDATE {{apartment_translations}} SET short_description = ? WHERE apartment_id = ? AND locale = ?';
            $db->prepare($sql)->execute([$text, (int) $row['id'], $locale]);
            (new AuditLog($db))->record('apartment', (int) $row['id'], 'updated', 'Descrizione breve iniziale scritta per ' . $row['name'] . ' (' . $locale . ')', null, ['short_description' => $text]);
        }
        return $done;
    }
}
