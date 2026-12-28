<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use LaVolta\Media\MediaPaths;
use LaVolta\Service\PageAdminService;
use LaVolta\Site\Locale;
use LaVolta\Site\PageContent;
use LaVolta\Support\SafeUrl;
use PDO;
use WP_Post;

defined('ABSPATH') || exit;

/**
 * What the owner wrote for a fixed page in the editor of WordPress, read as DATA: the blocks of post_content give
 * plain strings (same shape as PageContent::load), the templates escape them, and the stored HTML is never printed.
 *
 * A section is a top-level "core/group" with the class "lv-section". A section hidden by the owner (class "lv-hidden",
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

        $read = in_array($key, PageAdminService::SECTION_PAGES, true) ? self::visible(self::sections($post->post_content)) : [];
        $pending = false;
        if ($read === [] && $locale !== Locale::DEFAULT && in_array($key, PageAdminService::SECTION_PAGES, true)) {
            $italian = get_post($ids[$key . '|' . Locale::DEFAULT] ?? 0);
            $pending = $italian instanceof WP_Post && self::visible(self::sections($italian->post_content)) !== [];
        }

        $hero = 0;
        if ($key === 'home') {
            // The English home page without a photograph of its own shows the one of the Italian page.
            $hero = (int) get_post_thumbnail_id($post->ID);
            if ($hero === 0 && $locale !== Locale::DEFAULT) {
                $hero = (int) get_post_thumbnail_id($ids[$key . '|' . Locale::DEFAULT] ?? 0);
            }
        }

        $media = $this->media(array_values(array_unique(array_filter([...array_column($read, 'image'), $hero]))));

        $sections = [];
        foreach ($read as $section) {
            $link = $section['link_text'] !== '' && SafeUrl::isValidHttps($section['link_url']);
            $sections[] = [
                'title' => $section['title'],
                'blocks' => $section['blocks'],
                'media' => $media[$section['image']] ?? null,
                'link_text' => $link ? $section['link_text'] : '',
                'link_url' => $link ? $section['link_url'] : '',
            ];
        }

        return [
            'title' => self::line($key === 'home' ? (string) get_post_meta($post->ID, self::META_HEADING, true) : $post->post_title),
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
     * @return list<array{hidden: bool, title: string, blocks: list<array{type: 'p'|'ul', lines: list<string>}>, image: int, link_text: string, link_url: string}>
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
     * @return list<array<string, mixed>>
     */
    public static function visible(array $sections): array
    {
        return array_values(array_filter(
            $sections,
            static fn (array $s): bool => !$s['hidden'] && $s['title'] !== '' && !PageAdminService::isProposal($s['title']),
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

    /**
     * @param array<string, mixed> $block
     * @return array{hidden: bool, title: string, blocks: list<array{type: 'p'|'ul', lines: list<string>}>, image: int, link_text: string, link_url: string}
     */
    private static function section(array $block): array
    {
        $section = ['hidden' => self::isHidden($block) || self::hasClass((string) ($block['attrs']['className'] ?? ''), self::HIDDEN_CLASS), 'title' => '', 'blocks' => [], 'image' => 0, 'link_text' => '', 'link_url' => ''];
        $titled = false;
        $linked = false;
        foreach ($block['innerBlocks'] as $inner) {
            if (self::isHidden($inner)) {
                continue;
            }
            switch ($inner['blockName']) {
                case 'core/heading':
                    if (!$titled) {
                        $section['title'] = self::line(self::text($inner['innerHTML']));
                        $titled = true;
                    }
                    break;
                case 'core/paragraph':
                    $lines = self::lines(self::text($inner['innerHTML']));
                    if ($lines !== []) {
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
