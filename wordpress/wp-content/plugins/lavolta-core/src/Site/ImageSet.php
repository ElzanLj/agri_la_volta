<?php

declare(strict_types=1);

namespace LaVolta\Site;

use LaVolta\Support\Url;

/**
 * Markup for a responsive photograph: WebP sources with a JPEG fallback, explicit width and height
 * (no layout shift), lazy loading below the fold and high priority for the hero. Files follow
 * public/assets/img/<base>-<width>.webp and .jpg (made by bin/optimize-images.php).
 *
 * No photograph is registered yet (their origin is not verified): pages render placeholders.
 */
final class ImageSet
{
    private const DEFAULT_SIZES = '(min-width: 70rem) 70rem, 100vw';

    /**
     * @param array{base: string, widths: list<int>, width: int, height: int, alt: string, eager?: bool, sizes?: string} $image
     */
    public static function picture(array $image, string $class = ''): string
    {
        $widths = $image['widths'];
        sort($widths);
        $largest = (int) end($widths);
        $srcset = static fn (string $ext): string => implode(', ', array_map(
            static fn (int $w): string => Url::asset('img/' . $image['base'] . '-' . $w . '.' . $ext) . ' ' . $w . 'w',
            $widths,
        ));
        $sizes = $image['sizes'] ?? self::DEFAULT_SIZES;
        $eager = !empty($image['eager']);

        return self::markup($image, $srcset, $sizes, $eager, $class, $largest);
    }

    /**
     * Markup for a photograph of the library (a row of the media table): files and addresses of the variants come from MediaPaths.
     * The description is the Italian one; on English pages the English one when it exists (a short label: it falls back to
     * Italian rather than leaving the picture without text).
     *
     * @param array<string, mixed> $media a media row
     */
    public static function pictureFromMedia(array $media, string $locale, bool $eager = false, string $class = '', ?string $sizes = null): string
    {
        $key = (string) $media['file_key'];
        $widths = array_values(array_filter(array_map('intval', explode(',', (string) $media['variant_widths']))));
        sort($widths);
        if ($widths === []) {
            return '';
        }
        $largest = (int) end($widths);
        $versioned = static function (int $w, string $ext) use ($key): string {
            $file = \LaVolta\Media\MediaPaths::variant($key, $w, $ext);
            $version = is_file($file) ? '?v=' . (int) filemtime($file) : '';
            return \LaVolta\Media\MediaPaths::variantUrlPath($key, $w, $ext) . $version;
        };
        $srcset = static fn (string $ext): string => implode(', ', array_map(static fn (int $w): string => $versioned($w, $ext) . ' ' . $w . 'w', $widths));

        $alt = self::alt($media, $locale);
        $masterWidth = max(1, (int) $media['width']);
        $image = [
            'base' => $key,
            'widths' => $widths,
            'width' => $largest,
            'height' => (int) round((int) $media['height'] * $largest / $masterWidth),
            'alt' => $alt,
            'webp' => (int) $media['has_webp'] === 1,
            'jpg' => $versioned($largest, 'jpg'),
        ];
        $focus = (string) ($media['focus'] ?? 'center-center');
        if ($focus !== 'center-center' && in_array($focus, \LaVolta\Service\MediaService::FOCUS, true)) {
            $class = trim($class . ' lv-focus-' . $focus);
        }
        return self::markup($image, $srcset, $sizes ?? self::DEFAULT_SIZES, $eager, $class, $largest);
    }

    /**
     * The address of the largest JPEG of a photograph of the library: what a link to the photograph opens.
     *
     * @param array<string, mixed> $media a media row
     */
    public static function largestUrl(array $media): string
    {
        $widths = array_map('intval', explode(',', (string) $media['variant_widths']));
        return \LaVolta\Media\MediaPaths::variantUrlPath((string) $media['file_key'], max($widths), 'jpg');
    }

    /** The description of a photograph in a language (the Italian one when the English one is missing). @param array<string, mixed> $media */
    public static function alt(array $media, string $locale): string
    {
        return ($locale === 'en' && trim((string) ($media['alt_en'] ?? '')) !== '') ? (string) $media['alt_en'] : (string) $media['alt_it'];
    }

    /**
     * @param array<string, mixed> $image
     * @param callable(string): string $srcset
     */
    private static function markup(array $image, callable $srcset, string $sizes, bool $eager, string $class, int $largest): string
    {
        $fallback = $image['jpg'] ?? Url::asset('img/' . $image['base'] . '-' . $largest . '.jpg');
        if (array_key_exists('webp', $image) && !$image['webp']) {
            return '<picture class="photo ' . self::e($class) . '">'
                . '<img src="' . self::e($fallback) . '"'
                . ' srcset="' . self::e($srcset('jpg')) . '" sizes="' . self::e($sizes) . '"'
                . ' width="' . (int) $image['width'] . '" height="' . (int) $image['height'] . '"'
                . ' alt="' . self::e($image['alt']) . '"'
                . ($eager ? ' fetchpriority="high"' : ' loading="lazy" decoding="async"')
                . '></picture>';
        }
        return '<picture class="photo ' . self::e($class) . '">'
            . '<source type="image/webp" srcset="' . self::e($srcset('webp')) . '" sizes="' . self::e($sizes) . '">'
            . '<img src="' . self::e($fallback) . '"'
            . ' srcset="' . self::e($srcset('jpg')) . '" sizes="' . self::e($sizes) . '"'
            . ' width="' . (int) $image['width'] . '" height="' . (int) $image['height'] . '"'
            . ' alt="' . self::e($image['alt']) . '"'
            . ($eager ? ' fetchpriority="high"' : ' loading="lazy" decoding="async"')
            . '></picture>';
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
