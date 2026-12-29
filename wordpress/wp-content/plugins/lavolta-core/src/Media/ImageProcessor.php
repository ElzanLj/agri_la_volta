<?php

declare(strict_types=1);

namespace LaVolta\Media;

use GdImage;
use LaVolta\Support\Warnings;
use Throwable;

/**
 * Turns an inspected upload into a MASTER and responsive VARIANTS (used by the admin library and by
 * bin/optimize-images.php). Every picture is decoded and written again by GD, which keeps the pixels and drops
 * everything else: EXIF, GPS, thumbnails, comments, text chunks, and any code hidden in them.
 *
 * - master: JPEG, long side at most MasterLong px, never enlarged, transparency flattened on WHITE, rotated upright
 *   from its EXIF orientation;
 * - variants: 480, 800, 1200, 1600 px wide (only those not larger than the master), WebP when the server can make it
 *   and a JPEG fallback, generated one at a time to keep the memory low.
 */
final class ImageProcessor
{
    public const VARIANT_WIDTHS = [480, 800, 1200, 1600];
    private const MASTER_QUALITY = 88;
    private const JPEG_QUALITY = 82;
    private const WEBP_QUALITY = 80;

    /** Tests only: what a server without WebP does. null = ask GD. */
    public static ?bool $webpForTests = null;

    public static function supportsWebp(): bool
    {
        if (self::$webpForTests !== null) {
            return self::$webpForTests;
        }
        if (!function_exists('imagewebp')) {
            return false;
        }
        $info = function_exists('gd_info') ? gd_info() : [];
        return !empty($info['WebP Support']);
    }

    /**
     * Writes the master JPEG.
     *
     * @param array{type: string, width: int, height: int} $info what ImageInspector::inspect() returned
     * @return array{width: int, height: int}
     * @throws MediaException
     */
    public static function writeMaster(string $source, array $info, string $target): array
    {
        $image = self::decode($source, $info['type']);
        try {
            $sourceWidth = imagesx($image);
            $sourceHeight = imagesy($image);
            $scale = min(1.0, MediaLimits::MASTER_LONG_SIDE / max($sourceWidth, $sourceHeight));
            $width = max(1, (int) round($sourceWidth * $scale));
            $height = max(1, (int) round($sourceHeight * $scale));

            // One canvas at the final size, white: transparent parts end up white, never black.
            $canvas = imagecreatetruecolor($width, $height);
            if ($canvas === false) {
                throw ImageInspector::fail('unreadable');
            }
            imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
            imagealphablending($canvas, true);
            imagecopyresampled($canvas, $image, 0, 0, 0, 0, $width, $height, $sourceWidth, $sourceHeight);
        } finally {
            imagedestroy($image); // free the (large) source before anything else is allocated
        }

        try {
            $orientation = $info['type'] === 'jpeg' ? ExifOrientation::read($source) : 1;
            $canvas = self::orient($canvas, $orientation);
            $width = imagesx($canvas);
            $height = imagesy($canvas);

            imageinterlace($canvas, true); // progressive JPEG
            if (!imagejpeg($canvas, $target, self::MASTER_QUALITY)) {
                throw new MediaException('write_failed', 'Non riesco a salvare la foto sul server (spazio o permessi). Non è stato salvato nulla.');
            }
        } finally {
            imagedestroy($canvas);
        }
        return ['width' => $width, 'height' => $height];
    }

    /**
     * Writes the variants of a master as "<directory>/<base>-<width>.jpg" and ".webp" (one at a time).
     *
     * @param list<int>|null $wantedWidths widths to make (default: VARIANT_WIDTHS); the ones larger than the master are skipped

     * @return array{widths: list<int>, webp: bool, files: list<string>} the files written, so the caller can undo them
     * @throws MediaException
     */
    public static function writeVariants(string $masterPath, string $directory, string $base, bool $webp = true, ?array $wantedWidths = null): array
    {
        $info = @getimagesize($masterPath);
        if (!is_array($info)) {
            throw ImageInspector::fail('unreadable');
        }
        $masterWidth = (int) $info[0];
        $candidates = $wantedWidths === null ? self::VARIANT_WIDTHS : array_values(array_unique(array_map('intval', $wantedWidths)));
        sort($candidates);
        $widths = array_values(array_filter($candidates, static fn (int $w): bool => $w >= 1 && $w <= $masterWidth)); // never enlarged
        if ($widths === []) {
            $widths = [$masterWidth]; // a small master: one variant at its own size, never enlarged
        }

        $webp = $webp && self::supportsWebp();
        $files = [];
        $master = self::decode($masterPath, 'jpeg');
        try {
            foreach ($widths as $width) {
                $variant = $width === $masterWidth ? $master : imagescale($master, $width, -1, IMG_BICUBIC);
                if ($variant === false) {
                    throw ImageInspector::fail('unreadable');
                }
                try {
                    imageinterlace($variant, true);
                    $jpg = "{$directory}/{$base}-{$width}.jpg";
                    $files[] = $jpg;
                    if (!imagejpeg($variant, $jpg, self::JPEG_QUALITY)) {
                        throw new MediaException('write_failed', 'Non riesco a salvare la foto sul server (spazio o permessi). Non è stato salvato nulla.');
                    }
                    if ($webp) {
                        $file = "{$directory}/{$base}-{$width}.webp";
                        $files[] = $file;
                        if (!imagewebp($variant, $file, self::WEBP_QUALITY)) {
                            throw new MediaException('write_failed', 'Non riesco a salvare la foto sul server (spazio o permessi). Non è stato salvato nulla.');
                        }
                    }
                } finally {
                    if ($variant !== $master) {
                        imagedestroy($variant);
                    }
                }
            }
        } catch (Throwable $e) {
            foreach ($files as $file) {
                @unlink($file);
            }
            throw $e instanceof MediaException ? $e : ImageInspector::fail('unreadable');
        } finally {
            imagedestroy($master);
        }
        return ['widths' => $widths, 'webp' => $webp, 'files' => $files];
    }

    /** @throws MediaException */
    private static function decode(string $path, string $type): GdImage
    {
        try {
            $image = Warnings::asExceptions(static fn () => match ($type) {
                'jpeg' => imagecreatefromjpeg($path),
                'png' => imagecreatefrompng($path),
                'webp' => imagecreatefromwebp($path),
                default => false,
            });
        } catch (Throwable $e) {
            // GD reports damaged files as warnings, which the application turns into exceptions.
            $damaged = preg_match('/premature|corrupt|truncat|incomplete|unexpected end|data error/i', $e->getMessage()) === 1;
            throw ImageInspector::fail($damaged ? 'truncated' : 'unreadable');
        }
        if (!$image instanceof GdImage) {
            throw ImageInspector::fail('unreadable');
        }
        return $image;
    }

    /** Rotates/flips a picture upright from its EXIF orientation value (1-8). */
    private static function orient(GdImage $image, int $orientation): GdImage
    {
        $result = match ($orientation) {
            2 => self::flip($image, IMG_FLIP_HORIZONTAL),
            3 => imagerotate($image, 180, 0),
            4 => self::flip($image, IMG_FLIP_VERTICAL),
            5 => self::flip(imagerotate($image, -90, 0) ?: $image, IMG_FLIP_HORIZONTAL),
            6 => imagerotate($image, -90, 0),
            7 => self::flip(imagerotate($image, 90, 0) ?: $image, IMG_FLIP_HORIZONTAL),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };
        if ($result === false) {
            return $image;
        }
        if ($result !== $image) {
            imagedestroy($image);
        }
        return $result;
    }

    private static function flip(GdImage $image, int $mode): GdImage
    {
        imageflip($image, $mode);
        return $image;
    }
}
