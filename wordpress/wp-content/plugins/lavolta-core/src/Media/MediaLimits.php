<?php

declare(strict_types=1);

namespace LaVolta\Media;

/**
 * What this server allows for photographs: the size of the upload (the smaller of upload_max_filesize and
 * post_max_size, at most 10 MB) and how many pixels can be decoded with the memory available.
 *
 * GD keeps an uncompressed picture in memory (about 4 bytes per pixel plus overhead): a 40-megapixel photograph
 * does not fit in a 128 MB memory_limit, which is typical of shared hosting. The number of pixels is therefore
 * checked from the header BEFORE decoding anything.
 */
final class MediaLimits
{
    /** Never accept more than this, whatever the server allows (10 MB). */
    public const HARD_MAX_BYTES = 10 * 1024 * 1024;
    /** Largest request the upload route accepts (the file plus the form fields); also the limit in public/.htaccess. */
    public const REQUEST_MAX_BYTES = 12 * 1024 * 1024;
    /** Never more than 40 megapixels, even with plenty of memory. */
    public const HARD_MAX_PIXELS = 40_000_000;
    /** Bytes of memory needed per source pixel (the estimate of the contract: about 5). */
    public const BYTES_PER_PIXEL = 5;
    /** Long side of the master. */
    public const MASTER_LONG_SIDE = 2400;
    /** Memory kept for the master being built (a 2400 x 1600 truecolor picture and its copy) and for the script itself. */
    private const WORKING_RESERVE_BYTES = 40 * 1024 * 1024;

    /** Bytes the server lets through for one uploaded file, capped at 10 MB. */
    public static function maxUploadBytes(): int
    {
        $limits = array_filter([
            self::iniBytes((string) ini_get('upload_max_filesize')),
            self::iniBytes((string) ini_get('post_max_size')),
        ], static fn (int $v): bool => $v > 0);
        // The form fields travel in the same request: leave a little room below post_max_size.
        $perServer = $limits === [] ? self::HARD_MAX_BYTES : min($limits) - 64 * 1024;
        return max(0, min(self::HARD_MAX_BYTES, $perServer));
    }

    /** Memory still available to this script, in bytes (PHP_INT_MAX when memory_limit is -1). */
    public static function availableMemory(): int
    {
        $limit = self::iniBytes((string) ini_get('memory_limit'));
        if ($limit <= 0) {
            return PHP_INT_MAX;
        }
        return max(0, $limit - memory_get_usage(true));
    }

    /** The most pixels a photograph can have for this server and this moment. */
    public static function maxPixels(): int
    {
        $available = self::availableMemory();
        if ($available === PHP_INT_MAX) {
            return self::HARD_MAX_PIXELS;
        }
        return max(0, min(self::HARD_MAX_PIXELS, intdiv($available - self::WORKING_RESERVE_BYTES, self::BYTES_PER_PIXEL)));
    }

    /** Megapixels shown to the owner, rounded down to one decimal. */
    public static function maxMegapixels(): float
    {
        return floor(self::maxPixels() / 100_000) / 10;
    }

    /** True when a picture of this size can be decoded with the memory that is left. */
    public static function fits(int $width, int $height): bool
    {
        return $width > 0 && $height > 0 && $width * $height <= self::maxPixels();
    }

    /** "8M", "128M", "2G", "512K", "1048576" -> bytes. -1 (unlimited) and empty -> 0. */
    public static function iniBytes(string $value): int
    {
        $value = trim($value);
        if ($value === '' || $value === '-1') {
            return 0;
        }
        if (preg_match('/^(\d+)\s*([kmg]?)b?$/i', $value, $m) !== 1) {
            return 0;
        }
        $number = (int) $m[1];
        return match (strtolower($m[2])) {
            'k' => $number * 1024,
            'm' => $number * 1024 * 1024,
            'g' => $number * 1024 * 1024 * 1024,
            default => $number,
        };
    }

    public static function formatBytes(int $bytes): string
    {
        if ($bytes >= 1024 * 1024 * 1024) {
            return rtrim(rtrim(number_format($bytes / (1024 * 1024 * 1024), 1, ',', ''), '0'), ',') . ' GB';
        }
        if ($bytes >= 1024 * 1024) {
            return rtrim(rtrim(number_format($bytes / (1024 * 1024), 1, ',', ''), '0'), ',') . ' MB';
        }
        return max(1, (int) round($bytes / 1024)) . ' KB';
    }
}
