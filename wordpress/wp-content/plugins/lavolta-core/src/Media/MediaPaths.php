<?php

declare(strict_types=1);

namespace LaVolta\Media;

use LaVolta\Support\Paths;
use LaVolta\Support\Url;

/**
 * Where the photographs live. Names are always built here from a 32-hex-digit key: a path never contains
 * anything that came from the browser.
 *
 *   master    <storage>/media/<key>.jpg
 *   variants  <public>/<aa>/<key>-<width>.webp|jpg
 *   scratch   <storage>/media/tmp/<random>/          (work area of one upload; always removed)
 *
 * <storage> is the private folder of the plugin (Paths::storage()). <public> is the folder the web serves: in
 * WordPress uploads/lavolta (set by the Wp layer with useWeb()), otherwise <storage>/media-public. The master
 * is never in it.
 *
 * The two roots can be redirected for tests (override()) or, without touching the code, with the environment
 * variables MEDIA_STORAGE_PATH and MEDIA_PUBLIC_PATH (the tests use them so they never touch real photographs).
 */
final class MediaPaths
{
    private static ?string $storageOverride = null;
    private static ?string $publicOverride = null;
    private static ?string $webRoot = null;
    private static ?string $webUrl = null;

    public static function override(?string $storage, ?string $public): void
    {
        self::$storageOverride = $storage;
        self::$publicOverride = $public;
    }

    /** Where this site publishes the variants: folder and address of it (without the final slash). */
    public static function useWeb(?string $root, ?string $url): void
    {
        self::$webRoot = $root;
        self::$webUrl = $url === null ? null : rtrim($url, '/');
    }

    public static function storageRoot(): string
    {
        return rtrim(self::$storageOverride ?? self::fromEnvironment('MEDIA_STORAGE_PATH', Paths::storage('media')), '/\\');
    }

    public static function publicRoot(): string
    {
        return rtrim(self::$publicOverride ?? self::fromEnvironment('MEDIA_PUBLIC_PATH', self::$webRoot ?? Paths::storage('media-public')), '/\\');
    }

    public static function isKey(string $key): bool
    {
        return preg_match('/^[0-9a-f]{32}\z/', $key) === 1;
    }

    public static function master(string $key): string
    {
        return self::storageRoot() . '/' . self::checked($key) . '.jpg';
    }

    public static function variantDir(string $key): string
    {
        return self::publicRoot() . '/' . substr(self::checked($key), 0, 2);
    }

    /** @param 'jpg'|'webp' $extension */
    public static function variant(string $key, int $width, string $extension): string
    {
        if ($width < 1 || $width > 20000 || !in_array($extension, ['jpg', 'webp'], true)) {
            throw new \InvalidArgumentException('Invalid variant.');
        }
        return self::variantDir($key) . '/' . $key . '-' . $width . '.' . $extension;
    }

    /**
     * True when the files a page needs for this photograph exist (the largest JPEG variant): a photograph whose files were
     * deleted by hand must not break the page, which shows the placeholder instead.
     *
     * @param array<string, mixed> $media a media row
     */
    public static function hasFiles(array $media): bool
    {
        $key = (string) ($media['file_key'] ?? '');
        $widths = array_filter(array_map('intval', explode(',', (string) ($media['variant_widths'] ?? ''))));
        if (!self::isKey($key) || $widths === []) {
            return false;
        }
        return is_file(self::variant($key, (int) max($widths), 'jpg'));
    }

    public static function scratchRoot(): string
    {
        return self::storageRoot() . '/tmp';
    }

    /**
     * Public address of a variant (without the version query), ready to print: under the address given by useWeb(),
     * otherwise /media/ab/abcd…-800.webp under the base path of the site.
     */
    public static function variantUrlPath(string $key, int $width, string $extension): string
    {
        $path = substr(self::checked($key), 0, 2) . '/' . $key . '-' . $width . '.' . $extension;
        return (self::$webUrl ?? Url::to('/media')) . '/' . $path;
    }

    /** Public address of a video, under the same folder as the photographs. */
    public static function videoUrlPath(string $key): string
    {
        return (self::$webUrl ?? Url::to('/media')) . '/' . substr(self::checked($key), 0, 2) . '/' . $key . '.mp4';
    }

    private static function checked(string $key): string
    {
        if (!self::isKey($key)) {
            throw new \InvalidArgumentException('Invalid media key.');
        }
        return $key;
    }

    private static function fromEnvironment(string $name, string $default): string
    {
        $value = getenv($name);
        return is_string($value) && $value !== '' ? $value : $default;
    }
}
