<?php

declare(strict_types=1);

namespace App\Site;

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
            static fn (int $w): string => asset('img/' . $image['base'] . '-' . $w . '.' . $ext) . ' ' . $w . 'w',
            $widths,
        ));
        $sizes = $image['sizes'] ?? self::DEFAULT_SIZES;
        $eager = !empty($image['eager']);

        return self::markup($image, $srcset, $sizes, $eager, $class, $largest);
    }

    /**
     * Markup for a photograph of the library (a row of the media table): the variants are public/media/<aa>/<key>-<w>.webp|jpg.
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
            $file = \App\Media\MediaPaths::variant($key, $w, $ext);
            $version = is_file($file) ? '?v=' . (int) filemtime($file) : '';
            return url(\App\Media\MediaPaths::variantUrlPath($key, $w, $ext)) . $version;
        };
        $srcset = static fn (string $ext): string => implode(', ', array_map(static fn (int $w): string => $versioned($w, $ext) . ' ' . $w . 'w', $widths));

        $alt = ($locale === 'en' && trim((string) ($media['alt_en'] ?? '')) !== '') ? (string) $media['alt_en'] : (string) $media['alt_it'];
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
        return self::markup($image, $srcset, $sizes ?? self::DEFAULT_SIZES, $eager, $class, $largest);
    }

    /**
     * @param array<string, mixed> $image
     * @param callable(string): string $srcset
     */
    private static function markup(array $image, callable $srcset, string $sizes, bool $eager, string $class, int $largest): string
    {
        $fallback = $image['jpg'] ?? asset('img/' . $image['base'] . '-' . $largest . '.jpg');
        if (array_key_exists('webp', $image) && !$image['webp']) {
            return '<picture class="photo ' . e($class) . '">'
                . '<img src="' . e($fallback) . '"'
                . ' srcset="' . e($srcset('jpg')) . '" sizes="' . e($sizes) . '"'
                . ' width="' . (int) $image['width'] . '" height="' . (int) $image['height'] . '"'
                . ' alt="' . e($image['alt']) . '"'
                . ($eager ? ' fetchpriority="high"' : ' loading="lazy" decoding="async"')
                . '></picture>';
        }
        return '<picture class="photo ' . e($class) . '">'
            . '<source type="image/webp" srcset="' . e($srcset('webp')) . '" sizes="' . e($sizes) . '">'
            . '<img src="' . e($fallback) . '"'
            . ' srcset="' . e($srcset('jpg')) . '" sizes="' . e($sizes) . '"'
            . ' width="' . (int) $image['width'] . '" height="' . (int) $image['height'] . '"'
            . ' alt="' . e($image['alt']) . '"'
            . ($eager ? ' fetchpriority="high"' : ' loading="lazy" decoding="async"')
            . '></picture>';
    }
}
