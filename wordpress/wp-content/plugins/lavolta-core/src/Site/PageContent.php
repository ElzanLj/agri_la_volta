<?php

declare(strict_types=1);

namespace LaVolta\Site;

use LaVolta\Media\MediaPaths;
use PDO;

/**
 * What the owner wrote for a fixed page (Admin > Pagine), read for the public site with THREE queries however many
 * sections and photographs there are: the page with its translations, the visible sections with theirs, the photographs.
 *
 * Nothing here invents text: an empty value is returned as '' and the caller falls back to content/<lang>.php (so with
 * the tables empty the pages are the ones the site always had). Hidden sections are never read at all.
 *
 * English (docs/CMS_DESIGN.md section 5, rule 3): a section is shown on the English page only when it is COMPLETE in English
 * (for every field filled in Italian - title, text, link text - the English one exists); otherwise it is left out, and
 * 'pending' tells the page to say "text in preparation". The page itself is never marked noindex.
 */
final class PageContent
{
    public function __construct(private PDO $db)
    {
    }

    /**
     * Nothing written: every text falls back to content/<lang>.php. Also what the contact page shows while the database does
     * not answer (its contacts come from the settings cache).
     *
     * @return array{
     *   title: string, intro: string, meta_title: string, meta_description: string, draft: bool, hero: ?array<string, mixed>,
     *   sections: list<array<string, mixed>>, pending: bool
     * }
     */
    public static function blank(): array
    {
        return ['title' => '', 'intro' => '', 'meta_title' => '', 'meta_description' => '', 'draft' => false, 'hero' => null, 'sections' => [], 'pending' => false];
    }

    /**
     * @return array{
     *   title: string, intro: string, meta_title: string, meta_description: string, draft: bool, hero: ?array<string, mixed>,
     *   sections: list<array<string, mixed>>, pending: bool
     * }
     */
    public function load(string $pageKey, string $locale): array
    {
        $empty = self::blank();
        if (!in_array($locale, Locale::SUPPORTED, true)) {
            $locale = Locale::DEFAULT;
        }

        $stmt = $this->db->prepare(
            'SELECT p.is_draft, p.hero_media_id, t.title, t.intro, t.meta_title, t.meta_description
               FROM {{pages}} p LEFT JOIN {{page_translations}} t ON t.page_key = p.page_key AND t.locale = ? WHERE p.page_key = ?'
        );
        $stmt->execute([$locale, $pageKey]);
        $page = $stmt->fetch();
        if (!is_array($page)) {
            return $empty;
        }

        $stmt = $this->db->prepare(
            'SELECT s.id, s.media_id, s.link_url, t.locale, t.title, t.body, t.link_text
               FROM {{page_sections}} s LEFT JOIN {{page_section_translations}} t ON t.section_id = s.id
              WHERE s.page_key = ? AND s.is_visible = 1 ORDER BY s.sort_order, s.id'
        );
        $stmt->execute([$pageKey]);
        /** @var array<int, array{media_id: ?int, link_url: string, it: array<string, string>, en: array<string, string>}> $raw */
        $raw = [];
        foreach ($stmt->fetchAll() as $row) {
            $id = (int) $row['id'];
            $raw[$id] ??= ['media_id' => $row['media_id'] === null ? null : (int) $row['media_id'], 'link_url' => (string) ($row['link_url'] ?? ''), 'it' => [], 'en' => []];
            if (in_array($row['locale'], Locale::SUPPORTED, true)) {
                $raw[$id][$row['locale']] = [
                    'title' => trim((string) ($row['title'] ?? '')),
                    'body' => trim((string) ($row['body'] ?? '')),
                    'link_text' => trim((string) ($row['link_text'] ?? '')),
                ];
            }
        }

        $blank = ['title' => '', 'body' => '', 'link_text' => ''];
        $shown = [];
        foreach ($raw as $id => $section) {
            $it = $section['it'] + $blank;
            if ($it['title'] === '') {
                continue; // a visible section always has an Italian title (the admin enforces it); never show a headless one
            }
            $text = $locale === 'it' ? $it : $section[$locale] + $blank;
            if ($locale !== 'it') {
                foreach (['title', 'body', 'link_text'] as $field) {
                    if ($it[$field] !== '' && $text[$field] === '') {
                        continue 2; // not complete in this language: left out
                    }
                }
            }
            $shown[$id] = $text + ['link_url' => $section['link_url'], 'media_id' => $section['media_id']];
        }

        $mediaIds = array_values(array_unique(array_filter(
            [...array_column($shown, 'media_id'), $page['hero_media_id'] === null ? null : (int) $page['hero_media_id']],
            static fn ($id): bool => $id !== null
        )));
        $media = [];
        if ($mediaIds !== []) {
            $stmt = $this->db->prepare('SELECT * FROM {{media}} WHERE id IN (' . implode(',', array_fill(0, count($mediaIds), '?')) . ')');
            $stmt->execute($mediaIds);
            foreach ($stmt->fetchAll() as $row) {
                if (MediaPaths::hasFiles($row)) {
                    $media[(int) $row['id']] = $row;
                }
            }
        }

        $sections = [];
        foreach ($shown as $section) {
            $link = $section['link_url'] !== '' && $section['link_text'] !== '';
            $sections[] = [
                'title' => $section['title'],
                'blocks' => ContentText::blocks($section['body']),
                'media' => $section['media_id'] === null ? null : ($media[$section['media_id']] ?? null),
                'link_text' => $link ? $section['link_text'] : '',
                'link_url' => $link ? $section['link_url'] : '',
            ];
        }

        return [
            'title' => trim((string) ($page['title'] ?? '')),
            'intro' => trim((string) ($page['intro'] ?? '')),
            'meta_title' => trim((string) ($page['meta_title'] ?? '')),
            'meta_description' => trim((string) ($page['meta_description'] ?? '')),
            'draft' => (int) $page['is_draft'] === 1,
            'hero' => $page['hero_media_id'] === null ? null : ($media[(int) $page['hero_media_id']] ?? null),
            'sections' => $sections,
            'pending' => $raw !== [] && $sections === [],
        ];
    }
}
