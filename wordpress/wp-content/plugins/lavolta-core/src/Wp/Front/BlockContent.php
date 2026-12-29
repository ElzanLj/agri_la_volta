<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use LaVolta\Media\MediaPaths;
use LaVolta\Service\PageAdminService;
use LaVolta\Site\Locale;
use LaVolta\Site\PageContent;
use PDO;
use WP_Post;

defined('ABSPATH') || exit;

/**
 * What the owner wrote for a fixed page in the editor of WordPress, read as DATA: the blocks of post_content give
 * plain strings (same shape as PageContent::load), the templates escape them, and the stored HTML is never printed.
 *
 * A section is a top-level "core/group" with the class "lv-section" and, but for the plain one, "lv-kind-<kind>"
 * (see SectionKinds); what is inside is read by role. A section of an unknown kind is not shown. A section hidden by the owner (class "lv-hidden",
 * or the "Hide" of WordPress: metadata.blockVisibility === false), without a title, or with a proposal marker in its
 * title is not read.
 * Each language is a page of its own: when the English one has no section to show and the Italian one has, 'pending'
 * tells the page to say "text in preparation".
 */
final class BlockContent
{
    public const SECTION_CLASS = 'lv-section';
    /** "Nascondi sul sito": unlike the "Hide" of WordPress, the section stays in sight in the editor. */
    public const HIDDEN_CLASS = 'lv-hidden';

    public const META_TITLE = '_lavolta_meta_title';
    public const META_DESCRIPTION = '_lavolta_meta_description';
    public const META_DRAFT = '_lavolta_draft';
    /** The main heading of the home page: its WordPress title ("Home") is never shown. */
    public const META_HEADING = '_lavolta_heading';
    /** The small word above the main heading of the home page. */
    public const META_KICKER = '_lavolta_kicker';

    /** Class of a paragraph with a special role inside a section; of a tile and of the tile that shows the mobile number. */
    public const KICKER_CLASS = 'lv-kicker';
    public const NOTE_CLASS = 'lv-note';
    public const TILE_CLASS = 'lv-tile';
    public const PHONE_CLASS = 'lv-phone';

    /** Pages that have a main photograph. */
    public const HERO_PAGES = ['home', 'farm'];

    public function __construct(private PDO $db)
    {
    }

    /**
     * @return array{
     *   title: string, intro: string, meta_title: string, meta_description: string, draft: bool, hero: ?array<string, mixed>,
     *   sections: list<array<string, mixed>>, pending: bool
     * }
     */
    public function load(string $key, string $locale): array
    {
        if (!in_array($locale, Locale::SUPPORTED, true)) {
            $locale = Locale::DEFAULT;
        }
        $ids = Pages::ids();
        $post = get_post($ids[$key . '|' . $locale] ?? 0);
        if (!$post instanceof WP_Post) {
            return PageContent::blank();
        }

        $takes = isset(SectionKinds::PAGES[$key]);
        $read = $takes ? self::visible(self::sections($post->post_content), $key) : [];
        $pending = false;
        if ($read === [] && $locale !== Locale::DEFAULT && $takes) {
            $italian = get_post($ids[$key . '|' . Locale::DEFAULT] ?? 0);
            $pending = $italian instanceof WP_Post && self::visible(self::sections($italian->post_content), $key) !== [];
        }

        $hero = 0;
        if (in_array($key, self::HERO_PAGES, true)) {
            // An English page without a photograph of its own shows the one of the Italian page.
            $hero = (int) get_post_thumbnail_id($post->ID);
            if ($hero === 0 && $locale !== Locale::DEFAULT) {
                $hero = (int) get_post_thumbnail_id($ids[$key . '|' . Locale::DEFAULT] ?? 0);
            }
        }

        $wanted = [$hero];
        foreach ($read as $section) {
            $wanted = [...$wanted, $section['image'], ...$section['photos'], ...array_column($section['items'], 'photo'), ...array_column($section['tiles'], 'image')];
        }
        $media = $this->media(array_values(array_unique(array_filter($wanted))));

        $sections = [];
        foreach ($read as $section) {
            $link = $section['link_text'] !== '' && SectionKinds::isLink($section['link_url']);
            $items = [];
            foreach ($section['items'] as $item) {
                if (isset($item['photo'])) {
                    $item['media'] = $media[$item['photo']] ?? null;
                }
                $items[] = $item;
            }
            $tiles = [];
            foreach ($section['tiles'] as $tile) {
                $tiles[] = ['title' => $tile['title'], 'blocks' => $tile['blocks'], 'media' => $media[$tile['image']] ?? null, 'phone' => $tile['phone']];
            }
            $sections[] = [
                'kind' => $section['kind'],
                'title' => $section['title'],
                'blocks' => $section['blocks'],
                'kicker' => $section['kicker'],
                'note' => $section['note'],
                'media' => $media[$section['image']] ?? null,
                'link_text' => $link ? $section['link_text'] : '',
                'link_url' => $link ? $section['link_url'] : '',
                'photos' => array_values(array_filter(array_map(static fn (int $id): ?array => $media[$id] ?? null, $section['photos']))),
                'items' => $items,
                'tiles' => $tiles,
            ];
        }

        return [
            'title' => self::line($key === 'home' ? (string) get_post_meta($post->ID, self::META_HEADING, true) : $post->post_title),
            'kicker' => $key === 'home' ? self::line((string) get_post_meta($post->ID, self::META_KICKER, true)) : '',
            'intro' => trim($post->post_excerpt),
            'meta_title' => self::line((string) get_post_meta($post->ID, self::META_TITLE, true)),
            'meta_description' => self::line((string) get_post_meta($post->ID, self::META_DESCRIPTION, true)),
            'draft' => self::isDraft($post->ID, $key),
            'hero' => $media[$hero] ?? null,
            'sections' => $sections,
            'pending' => $pending,
        ];
    }

    /** Privacy and cookie pages are drafts until the owner says otherwise. */
    public static function isDraft(int $postId, string $key): bool
    {
        return in_array($key, PageAdminService::DRAFT_PAGES, true) && (string) get_post_meta($postId, self::META_DRAFT, true) !== '0';
    }

    /**
     * Every section written in a page, hidden ones included, as plain data.
     *
     * @return list<array<string, mixed>>
     */
    public static function sections(string $content): array
    {
        $sections = [];
        foreach (parse_blocks($content) as $block) {
            if (self::isSection($block)) {
                $sections[] = self::section($block);
            }
        }
        return $sections;
    }

    /**
     * The sections the public site shows.
     *
     * @param list<array<string, mixed>> $sections of sections()
     * @param string|null $page when given, only the kinds that page takes
     * @return list<array<string, mixed>>
     */
    public static function visible(array $sections, ?string $page = null): array
    {
        $kinds = $page === null ? SectionKinds::ALL : (SectionKinds::PAGES[$page] ?? []);
        return array_values(array_filter(
            $sections,
            static fn (array $s): bool => !$s['hidden'] && $s['title'] !== '' && !PageAdminService::isProposal($s['title']) && in_array($s['kind'], $kinds, true),
        ));
    }

    /** @param array<string, mixed> $block of parse_blocks() */
    public static function isSection(array $block): bool
    {
        return ($block['blockName'] ?? null) === 'core/group'
            && self::hasClass((string) ($block['attrs']['className'] ?? ''), self::SECTION_CLASS);
    }

    public static function hasClass(string $classes, string $class): bool
    {
        return in_array($class, preg_split('/\s+/', $classes) ?: [], true);
    }

    /** @param array<string, mixed> $block */
    public static function isHidden(array $block): bool
    {
        return ($block['attrs']['metadata']['blockVisibility'] ?? null) === false;
    }

    /**
     * The text of a piece of block HTML: line breaks of <br>, no tag, no script, entities decoded.
     */
    public static function text(string $html): string
    {
        $html = (string) preg_replace('/[\r\n]+/', ' ', $html);
        $html = (string) preg_replace('/<br\s*\/?>/i', "\n", $html);
        $text = html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $text));
    }

    /**
     * Address and text of the link of a "core/button".
     *
     * @return array{string, string} address, text ('' when missing)
     */
    public static function button(string $html): array
    {
        $tags = new \WP_HTML_Tag_Processor($html);
        $url = $tags->next_tag('a') ? $tags->get_attribute('href') : null;
        return [is_string($url) ? trim($url) : '', self::line(self::text($html))];
    }

    /** One line: white space collapsed. */
    private static function line(string $text): string
    {
        return trim((string) preg_replace('/\s+/', ' ', $text));
    }

    /** A value written in a field of one of our blocks: plain text, on one line. */
    public static function plain(mixed $value): string
    {
        return is_scalar($value) ? self::line((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', (string) $value)) : '';
    }

    /**
     * The attribute "items"/"ids" of one of our blocks, whatever was written in it.
     *
     * @param array<string, mixed> $block
     * @return list<mixed>
     */
    private static function attributeList(array $block, string $name): array
    {
        $list = $block['attrs'][$name] ?? [];
        return is_array($list) ? array_values($list) : [];
    }

    private static function photoId(mixed $value): int
    {
        return is_int($value) && $value > 0 ? $value : 0;
    }

    private static function number(mixed $value): ?int
    {
        return is_int($value) && $value > 0 ? $value : null;
    }

    /**
     * @param array<string, mixed> $block
     * @return array<string, mixed> hidden, kind, title, blocks, kicker, note, image, link_url, link_text, photos, items, tiles
     */
    private static function section(array $block): array
    {
        $classes = (string) ($block['attrs']['className'] ?? '');
        $section = [
            'hidden' => self::isHidden($block) || self::hasClass($classes, self::HIDDEN_CLASS),
            'kind' => SectionKinds::of($classes),
            'title' => '', 'blocks' => [], 'kicker' => '', 'note' => '', 'image' => 0, 'link_text' => '', 'link_url' => '',
            'photos' => [], 'items' => [], 'tiles' => [],
        ];
        $titled = false;
        $linked = false;
        foreach ($block['innerBlocks'] as $inner) {
            if (self::isHidden($inner)) {
                continue;
            }
            $innerClasses = (string) ($inner['attrs']['className'] ?? '');
            switch ($inner['blockName']) {
                case 'core/heading':
                    if (!$titled) {
                        $section['title'] = self::line(self::text($inner['innerHTML']));
                        $titled = true;
                    }
                    break;
                case 'core/paragraph':
                    $lines = self::lines(self::text($inner['innerHTML']));
                    if ($lines === []) {
                        break;
                    }
                    if (self::hasClass($innerClasses, self::KICKER_CLASS)) {
                        $section['kicker'] = self::line(implode(' ', $lines));
                    } elseif (self::hasClass($innerClasses, self::NOTE_CLASS)) {
                        $section['note'] = self::line(implode(' ', $lines));
                    } else {
                        $section['blocks'][] = ['type' => 'p', 'lines' => $lines];
                    }
                    break;
                case 'core/list':
                    $items = [];
                    foreach ($inner['innerBlocks'] as $item) {
                        $text = self::isHidden($item) ? '' : self::line(self::text($item['innerHTML']));
                        if ($text !== '') {
                            $items[] = $text;
                        }
                    }
                    if ($items !== []) {
                        $section['blocks'][] = ['type' => 'ul', 'lines' => $items];
                    }
                    break;
                case 'core/image':
                    $section['image'] = $section['image'] ?: max(0, (int) ($inner['attrs']['id'] ?? 0));
                    break;
                case 'core/buttons':
                    foreach ($inner['innerBlocks'] as $button) {
                        if (!$linked && !self::isHidden($button)) {
                            [$section['link_url'], $section['link_text']] = self::button($button['innerHTML']);
                            $linked = true;
                        }
                    }
                    break;
                case Blocks::PHOTOS:
                    $section['photos'] = array_values(array_filter(array_map(self::photoId(...), self::attributeList($inner, 'ids'))));
                    break;
                case Blocks::SERVICES:
                    foreach (self::attributeList($inner, 'items') as $item) {
                        $name = self::plain($item['name'] ?? '');
                        if ($name !== '') {
                            $section['items'][] = ['name' => $name, 'text' => self::plain($item['text'] ?? '')];
                        }
                    }
                    break;
                case Blocks::PLACES:
                    foreach (self::attributeList($inner, 'items') as $item) {
                        $place = [
                            'name' => self::plain($item['name'] ?? ''),
                            'where' => self::plain($item['where'] ?? ''),
                            'activity' => self::plain($item['activity'] ?? ''),
                            'text' => self::plain($item['text'] ?? ''),
                            'minutes' => self::number($item['minutes'] ?? null),
                            'km' => self::number($item['km'] ?? null),
                            'photo' => self::photoId($item['photo'] ?? null),
                        ];
                        if ($place['name'] !== '' || $place['activity'] !== '') {
                            $section['items'][] = $place;
                        }
                    }
                    break;
                case 'core/group':
                    if (self::hasClass($innerClasses, self::TILE_CLASS)) {
                        $tile = self::section(['attrs' => [], 'innerBlocks' => $inner['innerBlocks']]);
                        $section['tiles'][] = ['title' => $tile['title'], 'blocks' => $tile['blocks'], 'image' => $tile['image'], 'phone' => self::hasClass($innerClasses, self::PHONE_CLASS)];
                    }
                    break;
            }
        }
        return $section;
    }

    /** @return list<string> the non-empty lines of a text */
    private static function lines(string $text): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", $text)), static fn (string $line): bool => $line !== ''));
    }

    /**
     * The photographs behind the attachments of a page, with one query; only those whose files exist.
     *
     * @param list<int> $attachments
     * @return array<int, array<string, mixed>> attachment id => media row
     */
    private function media(array $attachments): array
    {
        if ($attachments === []) {
            return [];
        }
        $stmt = $this->db->prepare('SELECT * FROM {{media}} WHERE attachment_id IN (' . implode(',', array_fill(0, count($attachments), '?')) . ')');
        $stmt->execute($attachments);
        $media = [];
        foreach ($stmt->fetchAll() as $row) {
            if (MediaPaths::hasFiles($row)) {
                $media[(int) $row['attachment_id']] = $row;
            }
        }
        return $media;
    }
}
