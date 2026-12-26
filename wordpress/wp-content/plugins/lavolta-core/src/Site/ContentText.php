<?php

declare(strict_types=1);

namespace LaVolta\Site;

/**
 * Turns the long text a person types in the admin (a section of a page) into blocks the template prints with e():
 *
 *   - line breaks are normalised (\r\n and \r become \n);
 *   - blocks are separated by empty lines;
 *   - a block in which EVERY line starts with "- " is a bulleted list (one item per line);
 *   - any other block is a paragraph (a single line break inside it becomes a <br>).
 *
 * There is no HTML, no Markdown and no link in the text: the function returns plain strings and the template escapes every
 * one of them (docs/CMS_DESIGN.md section 5, rule 5). The link of a section is a separate field.
 */
final class ContentText
{
    /** @return list<array{type: 'p'|'ul', lines: list<string>}> */
    public static function blocks(string $text): array
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '') {
            return [];
        }
        $blocks = [];
        foreach (preg_split('/\n[ \t]*\n(?:[ \t]*\n)*/', $text) ?: [] as $chunk) {
            $lines = array_values(array_filter(array_map('rtrim', explode("\n", trim($chunk))), static fn (string $line): bool => $line !== ''));
            if ($lines === []) {
                continue;
            }
            $isList = true;
            foreach ($lines as $line) {
                if (!str_starts_with($line, '- ') || trim(substr($line, 2)) === '') {
                    $isList = false;
                    break;
                }
            }
            $blocks[] = $isList
                ? ['type' => 'ul', 'lines' => array_map(static fn (string $line): string => trim(substr($line, 2)), $lines)]
                : ['type' => 'p', 'lines' => array_map('trim', $lines)];
        }
        return $blocks;
    }
}
