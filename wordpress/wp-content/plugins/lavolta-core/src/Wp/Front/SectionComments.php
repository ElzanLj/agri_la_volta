<?php

declare(strict_types=1);

namespace LaVolta\Wp\Front;

use stdClass;

defined('ABSPATH') || exit;

/**
 * Changes to the opening comment of the sections (and, for the hidden mark, to the class of their wrapper), leaving
 * every other byte of a content as it is: parse and serialize would rewrite the whole page.
 */
final class SectionComments
{
    /** An opening comment of "core/group" with its attributes (as the parser of WordPress reads them), then its wrapper. */
    private const PATTERN = '/(<!--\s+wp:group\s+)(\{(?:(?:[^}]+|}+(?=})|(?!}\s+\/?-->).)*+)?})(\s+-->)(\s*<div class="[^"]*)?/s';

    /** The name of each section in the list of blocks of the editor is its title. */
    public static function named(string $content): string
    {
        $titles = array_column(BlockContent::sections($content), 'title');
        $number = 0;
        return self::map($content, static function (stdClass $attrs, string &$wrapper) use ($titles, &$number): bool {
            $name = ($titles[$number++] ?? '') ?: __('Sezione', 'lavolta');
            $metadata = $attrs->metadata ?? new stdClass();
            if (($metadata->name ?? null) === $name) {
                return false;
            }
            $metadata->name = $name;
            $attrs->metadata = $metadata;
            return true;
        });
    }

    /** Sections hidden with "blockVisibility: false" get the mark of the plugin instead, and stay in sight in the editor. */
    public static function markHidden(string $content): string
    {
        return self::map($content, static function (stdClass $attrs, string &$wrapper): bool {
            if (($attrs->metadata->blockVisibility ?? null) !== false || $wrapper === '') {
                return false;
            }
            unset($attrs->metadata->blockVisibility);
            if ((array) $attrs->metadata === []) {
                unset($attrs->metadata);
            }
            if (!BlockContent::hasClass((string) $attrs->className, BlockContent::HIDDEN_CLASS)) {
                $attrs->className .= ' ' . BlockContent::HIDDEN_CLASS;
                $wrapper .= ' ' . BlockContent::HIDDEN_CLASS;
            }
            return true;
        });
    }

    /** @param callable(stdClass, string): bool $change true when it changed the attributes or the wrapper */
    private static function map(string $content, callable $change): string
    {
        return (string) preg_replace_callback(self::PATTERN, static function (array $match) use ($change): string {
            $attrs = json_decode($match[2]);
            $wrapper = $match[4] ?? '';
            if (!$attrs instanceof stdClass || !BlockContent::hasClass((string) ($attrs->className ?? ''), BlockContent::SECTION_CLASS)) {
                return $match[0];
            }
            return $change($attrs, $wrapper) ? $match[1] . serialize_block_attributes((array) $attrs) . $match[3] . $wrapper : $match[0];
        }, $content);
    }
}
