<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

defined('ABSPATH') || exit;

/**
 * A section of each kind as the editor saves it: the empty schemas the owner inserts and the initial content of the
 * site (ContentSeeder). Every place of the schema is always there, also when empty, so that it can be filled later:
 * the sections are locked to their content and nothing can be added inside them.
 */
final class SectionMarkup
{
    /**
     * @param array{
     *   title?: string, kicker?: string, note?: string, body?: list<string>, image?: int, link?: array{string, string},
     *   photos?: list<int>, items?: list<array<string, mixed>>, tiles?: list<array{title?: string, text?: string, image?: int, phone?: bool}>,
     *   hidden?: bool
     * } $v plain texts
     */
    public static function build(string $kind, array $v = []): string
    {
        $title = self::heading((string) ($v['title'] ?? ''), 2);
        $kicker = self::paragraph((string) ($v['kicker'] ?? ''), BlockContent::KICKER_CLASS, __('Occhiello', 'lavolta'));
        $note = self::paragraph((string) ($v['note'] ?? ''), BlockContent::NOTE_CLASS, __('Frase in evidenza', 'lavolta'));
        $body = implode('', array_map(
            static fn (string $text): string => self::paragraph($text, '', __('Testo', 'lavolta')),
            ($v['body'] ?? []) ?: [''],
        ));
        $image = self::image((int) ($v['image'] ?? 0));
        $button = self::button($v['link'] ?? ['', '']);

        $inner = match ($kind) {
            'welcome' => $title . $kicker . $body,
            'gallery' => $title . Blocks::markup(Blocks::PHOTOS, ($v['photos'] ?? []) === [] ? [] : ['ids' => $v['photos']]),
            'apartments' => $title . $body,
            'services' => $title . $body . Blocks::markup(Blocks::SERVICES, ($v['items'] ?? []) === [] ? [] : ['items' => $v['items']]),
            'band' => $kicker . $title . $body . $image . $button,
            'feature' => $title . $body . $note . $image . $button,
            'mosaic' => $title . implode('', array_map(self::tile(...), self::tiles($v['tiles'] ?? []))),
            'where' => $title,
            'places' => $title . $image . Blocks::markup(Blocks::PLACES, ($v['items'] ?? []) === [] ? [] : ['items' => $v['items']]),
            default => $title . $body . $image . $button,
        };

        $classes = BlockContent::SECTION_CLASS . ($kind === SectionKinds::PLAIN ? '' : ' lv-kind-' . $kind)
            . (empty($v['hidden']) ? '' : ' ' . BlockContent::HIDDEN_CLASS);
        $attributes = ['templateLock' => 'contentOnly', 'className' => $classes];
        if (($v['title'] ?? '') !== '') {
            $attributes['metadata'] = ['name' => $v['title']];
        }
        return self::block('group', $attributes, '<div class="wp-block-group ' . $classes . '">' . $inner . '</div>');
    }

    /**
     * The mosaic has three tiles; the last one of the schema shows the mobile number of the settings when marked.
     *
     * @param list<array<string, mixed>> $tiles
     * @return list<array<string, mixed>>
     */
    private static function tiles(array $tiles): array
    {
        while (count($tiles) < SectionKinds::MAX_TILES) {
            $tiles[] = ['phone' => count($tiles) === 1];
        }
        return $tiles;
    }

    /** @param array<string, mixed> $tile */
    private static function tile(array $tile): string
    {
        $classes = BlockContent::TILE_CLASS . (empty($tile['phone']) ? '' : ' ' . BlockContent::PHONE_CLASS);
        return self::block('group', ['className' => $classes], '<div class="wp-block-group ' . $classes . '">'
            . self::heading((string) ($tile['title'] ?? ''), 3)
            . self::paragraph((string) ($tile['text'] ?? ''), '', __('Testo', 'lavolta'))
            . self::image((int) ($tile['image'] ?? 0))
            . '</div>');
    }

    private static function heading(string $text, int $level): string
    {
        return self::block('heading', $level === 2 ? [] : ['level' => $level], '<h' . $level . ' class="wp-block-heading">' . self::html($text) . '</h' . $level . '>');
    }

    private static function paragraph(string $text, string $class, string $placeholder): string
    {
        $attributes = ['placeholder' => $placeholder] + ($class === '' ? [] : ['className' => $class]);
        return self::block('paragraph', $attributes, '<p' . ($class === '' ? '' : ' class="' . $class . '"') . '>' . self::html($text) . '</p>');
    }

    private static function image(int $attachment): string
    {
        if ($attachment < 1) {
            return self::block('image', [], '<figure class="wp-block-image"><img alt=""/></figure>');
        }
        return self::block(
            'image',
            ['id' => $attachment, 'sizeSlug' => 'full', 'linkDestination' => 'none'],
            '<figure class="wp-block-image size-full"><img src="' . esc_url((string) wp_get_attachment_url($attachment)) . '" alt="" class="wp-image-' . $attachment . '"/></figure>',
        );
    }

    /** @param array{string, string} $link address, text */
    private static function button(array $link): string
    {
        [$url, $text] = $link;
        $href = $url === '' ? '' : ' href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '"';
        $button = self::block('button', [], '<div class="wp-block-button"><a class="wp-block-button__link wp-element-button"' . $href . '>' . self::html($text) . '</a></div>');
        return self::block('buttons', [], '<div class="wp-block-buttons">' . $button . '</div>');
    }

    /** Text inside an element, encoded as the editor does. */
    private static function html(string $text): string
    {
        return htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @param array<string, mixed> $attributes */
    private static function block(string $name, array $attributes, string $html): string
    {
        return '<!-- wp:' . $name . ' ' . ($attributes === [] ? '' : serialize_block_attributes($attributes) . ' ') . '-->' . $html . '<!-- /wp:' . $name . ' -->';
    }
}
