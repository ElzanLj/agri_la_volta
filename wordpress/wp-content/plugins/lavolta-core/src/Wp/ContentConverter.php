<?php

declare(strict_types=1);

namespace LaVolta\Wp;

use LaVolta\Service\MediaService;
use LaVolta\Service\PageAdminService;
use LaVolta\Site\ContentText;
use LaVolta\Support\AuditLog;
use LaVolta\Wp\Front\BlockContent;
use LaVolta\Wp\Front\BlockRules;
use LaVolta\Wp\Front\Pages;
use LaVolta\Wp\Front\SectionComments;
use Throwable;
use WP_Post;

defined('ABSPATH') || exit;

/**
 * Copies the texts of the page tables into the WordPress pages (title, excerpt, blocks, meta, featured image), once
 * per page. A page that already has a content, or was already copied, is never written again. The tables are only read.
 */
final class ContentConverter
{
    /** Meta of a page that has been copied (or found already written). */
    public const DONE_META = '_lavolta_content_version';
    /** Option set when all the pages carry the meta: nothing more to look at. */
    public const DONE_OPTION = 'lavolta_content_converted';

    /** Copies what is still to copy; does nothing, cheaply, once every page is done. */
    public static function runOnce(): void
    {
        if (get_option(self::DONE_OPTION) !== '1') {
            self::run(false);
        }
    }

    /** Option set once the hidden sections carry the mark of the plugin. */
    public const HIDDEN_OPTION = 'lavolta_sections_hidden_mark';

    /**
     * Pages copied before the mark "lv-hidden" existed: their hidden sections get it, nothing else of a content
     * changes, and neither does the date of the page. Once.
     */
    public static function markHiddenOnce(): void
    {
        global $wpdb;
        if (get_option(self::HIDDEN_OPTION) === '1') {
            return;
        }
        $changed = 0;
        foreach (Pages::ids() as $id) {
            $post = get_post($id);
            $content = $post instanceof WP_Post ? SectionComments::markHidden($post->post_content) : null;
            if ($content !== null && $content !== $post->post_content) {
                // Straight to the column: no filter rewrites the rest, no new modification date.
                if ($wpdb->update($wpdb->posts, ['post_content' => $content], ['ID' => $id]) === false) {
                    throw new \RuntimeException('A page could not be updated.');
                }
                clean_post_cache($id);
                $changed++;
            }
        }
        if ($changed > 0) {
            (new AuditLog(Plugin::app()->db()))->record('page', null, 'updated', 'Sezioni nascoste delle pagine segnate come «Nascosta sul sito» (' . $changed . ')');
        }
        update_option(self::HIDDEN_OPTION, '1', true);
    }

    /**
     * @return list<string> what was done (or would be done with $dryRun)
     */
    public static function run(bool $dryRun): array
    {
        $service = new PageAdminService(Plugin::app()->db());
        $ids = Pages::ids();
        $done = [];
        $copied = 0;
        $complete = true;
        foreach (Pages::definitions() as $name => $definition) {
            $id = $ids[$name] ?? 0;
            $post = $id > 0 ? get_post($id) : null;
            if (!$post instanceof WP_Post) {
                $complete = false;
                $done[] = sprintf(__('%s: la pagina non esiste (eseguire "wp lavolta pages install").', 'lavolta'), $name);
                continue;
            }
            if ((string) get_post_meta($id, self::DONE_META, true) !== '') {
                continue;
            }
            if (trim($post->post_content) !== '') {
                $done[] = sprintf(__('%s: ha già un contenuto, resta com\'è.', 'lavolta'), $name);
                if (!$dryRun) {
                    update_post_meta($id, self::DONE_META, '1');
                }
                continue;
            }
            [$key, $locale] = [$definition['key'], $definition['locale']];
            $page = $service->page($key);
            if ($page === null) {
                $complete = false;
                $done[] = sprintf(__('%s: mancano i testi nelle tabelle del plugin.', 'lavolta'), $name);
                continue;
            }
            $plan = self::plan($key, $locale, $page['values'], $service->sections($key), $post, $definition['title'], $done, $name);
            $done[] = sprintf(__('%1$s: %2$d sezioni (%3$d visibili).', 'lavolta'), $name, $plan['sections'], $plan['visible']);
            if (!$dryRun) {
                self::write($id, $plan);
                $copied++;
            }
        }
        if ($dryRun) {
            return $done;
        }
        if ($copied > 0) {
            (new AuditLog(Plugin::app()->db()))->record('page', null, 'updated', 'Testi delle pagine copiati nell\'editor di WordPress (' . $copied . ')');
        }
        if ($complete) {
            update_option(self::DONE_OPTION, '1', true);
        }
        return $done;
    }

    /**
     * What one page must hold, from the values of the tables.
     *
     * @param array<string, mixed> $values of PageAdminService::page()
     * @param list<array<string, mixed>> $sections of PageAdminService::sections()
     * @param list<string> $notes
     * @return array{post: array<string, string>, meta: array<string, string>, photo: int, sections: int, visible: int}
     */
    public static function plan(string $key, string $locale, array $values, array $sections, WP_Post $post, string $defaultTitle, array &$notes = [], string $name = ''): array
    {
        $text = static fn (string $field): string => trim((string) ($values[$field . '_' . $locale] ?? ''));

        $data = [];
        // The title of the home page is not shown; elsewhere a title somebody already changed in WordPress stays.
        if ($key !== 'home' && $text('title') !== '' && $post->post_title === $defaultTitle) {
            $data['post_title'] = $text('title');
        }
        $data['post_excerpt'] = $text('intro');

        $meta = [];
        if ($key === 'home' && $text('title') !== '') {
            $meta[BlockContent::META_HEADING] = $text('title');
        }
        foreach ([BlockContent::META_TITLE => 'meta_title', BlockContent::META_DESCRIPTION => 'meta_description'] as $metaKey => $field) {
            if ($text($field) !== '') {
                $meta[$metaKey] = $text($field);
            }
        }
        if (in_array($key, PageAdminService::DRAFT_PAGES, true)) {
            $meta[BlockContent::META_DRAFT] = (int) ($values['is_draft'] ?? 1) === 1 ? '1' : '0';
        }

        $photo = 0;
        if ($key === 'home' && ($values['hero_media_id'] ?? null) !== null) {
            $photo = self::attachment((new MediaService(Plugin::app()->db()))->find((int) $values['hero_media_id']), $notes, $name);
        }

        $markup = [];
        $visibleCount = 0;
        foreach (in_array($key, PageAdminService::SECTION_PAGES, true) ? $sections : [] as $section) {
            $v = $section['values'];
            $title = trim((string) $v['title_' . $locale]);
            $body = trim((string) $v['body_' . $locale]);
            $linkText = trim((string) $v['link_text_' . $locale]);
            $visible = (int) $v['is_visible'] === 1 && $title !== '';
            if ($locale !== 'it') {
                // The English page is on its own: a section never written in English is not copied into it, and one
                // written only in part (not shown so far) is copied hidden.
                if ($title === '' && $body === '' && $linkText === '') {
                    continue;
                }
                foreach (['title', 'body', 'link_text'] as $field) {
                    if (trim((string) $v[$field . '_it']) !== '' && trim((string) $v[$field . '_en']) === '') {
                        $visible = false;
                    }
                }
            }
            $image = $v['media_id'] === null ? 0 : self::attachment($section['media'] ?? null, $notes, $name);
            $markup[] = self::sectionMarkup($visible, $title, $body, $image, (string) $v['link_url'], $linkText);
            $visibleCount += (int) $visible;
        }
        $data['post_content'] = implode("\n\n", $markup);

        return ['post' => $data, 'meta' => $meta, 'photo' => $photo, 'sections' => count($markup), 'visible' => $visibleCount];
    }

    /** One section as the editor saves it. */
    public static function sectionMarkup(bool $visible, string $title, string $body, int $image, string $url, string $linkText): string
    {
        $inner = [self::block('heading', [], '<h2 class="wp-block-heading">' . self::html($title) . '</h2>')];
        foreach (ContentText::blocks($body) as $block) {
            if ($block['type'] === 'ul') {
                $items = implode("\n\n", array_map(static fn (string $line): string => self::block('list-item', [], '<li>' . self::html($line) . '</li>'), $block['lines']));
                $inner[] = self::block('list', [], '<ul class="wp-block-list">' . $items . '</ul>');
            } else {
                $inner[] = self::block('paragraph', [], '<p>' . implode('<br>', array_map(self::html(...), $block['lines'])) . '</p>');
            }
        }
        if (count($inner) === 1 && $body === '') {
            $inner[] = self::block('paragraph', [], '<p></p>'); // somewhere to write
        }
        if ($image > 0) {
            $inner[] = self::block(
                'image',
                ['id' => $image, 'sizeSlug' => 'full', 'linkDestination' => 'none'],
                '<figure class="wp-block-image size-full"><img src="' . esc_url((string) wp_get_attachment_url($image)) . '" alt="" class="wp-image-' . $image . '"/></figure>',
            );
        }
        if ($url !== '' && $linkText !== '') {
            $button = self::block('button', [], '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">' . self::html($linkText) . '</a></div>');
            $inner[] = self::block('buttons', [], '<div class="wp-block-buttons">' . $button . '</div>');
        }
        $classes = BlockContent::SECTION_CLASS . ($visible ? '' : ' ' . BlockContent::HIDDEN_CLASS);
        $attributes = ['templateLock' => 'contentOnly', 'className' => $classes];
        if ($title !== '') {
            $attributes['metadata'] = ['name' => $title]; // what the list of blocks of the editor shows
        }
        return self::block('group', $attributes, '<div class="wp-block-group ' . $classes . '">' . implode("\n\n", $inner) . '</div>');
    }

    /** Text inside an element, encoded as the editor does (quotes are left as they are). */
    private static function html(string $text): string
    {
        return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @param array<string, mixed> $attributes */
    private static function block(string $name, array $attributes, string $html): string
    {
        $attributes = $attributes === [] ? '' : serialize_block_attributes($attributes) . ' ';
        return '<!-- wp:' . $name . ' ' . $attributes . "-->\n" . $html . "\n<!-- /wp:" . $name . ' -->';
    }

    /**
     * @param array<string, mixed>|null $media a media row
     * @param list<string> $notes
     */
    private static function attachment(?array $media, array &$notes, string $name): int
    {
        $attachment = (int) ($media['attachment_id'] ?? 0);
        if ($media !== null && $attachment === 0) {
            $notes[] = sprintf(__('%1$s: la foto n. %2$d non è nella libreria di WordPress e non è stata collegata.', 'lavolta'), $name, (int) $media['id']);
        }
        return $attachment;
    }

    /**
     * Writes one page as it is: the texts are plain data, so the HTML filters of WordPress (which would rewrite "&" in
     * a title) are put aside for this write.
     *
     * @param array{post: array<string, string>, meta: array<string, string>, photo: int} $plan
     */
    public static function write(int $id, array $plan): void
    {
        $filtered = has_filter('content_save_pre', 'wp_filter_post_kses') !== false;
        BlockRules::$converting = true;
        try {
            kses_remove_filters();
            $result = wp_update_post(wp_slash(['ID' => $id] + $plan['post']), true);
            if (is_wp_error($result)) {
                throw new \RuntimeException($result->get_error_message());
            }
            foreach ($plan['meta'] as $key => $value) {
                update_post_meta($id, $key, wp_slash($value));
            }
            if ($plan['photo'] > 0) {
                set_post_thumbnail($id, $plan['photo']);
            }
            update_post_meta($id, self::DONE_META, '1');
        } finally {
            BlockRules::$converting = false;
            if ($filtered) {
                kses_init_filters();
            }
        }
    }
}
