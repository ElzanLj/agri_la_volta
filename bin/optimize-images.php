<?php

declare(strict_types=1);

/*
 * Makes the responsive variants of VERIFIED photographs (owner-supplied or properly licensed) from the command line.
 *
 *   php bin/optimize-images.php <source.jpg|png|webp> <base-name> [width ...]
 *
 * Writes public/assets/img/<base-name>-<width>.webp and .jpg for every width (default 480 800 1200 1600),
 * never upscaling and never touching the original. It uses the same code as the photo library in the admin area
 * (App\Media): the file is checked first (real type, size in pixels against the memory available), decoded and
 * written again, so EXIF and GPS data are NOT copied into the variants. Needs PHP with GD and WebP support.
 * Do NOT run it on photographs whose origin is uncertain: see docs/IMAGES.md.
 *
 * For photographs managed from the site use Admin > Foto instead.
 */

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Media\ImageInspector;
use App\Media\ImageProcessor;
use App\Media\MediaException;

if (!function_exists('imagewebp') || !function_exists('imagecreatefromjpeg')) {
    fwrite(STDERR, "This script needs PHP with GD and WebP support (extension gd).\n");
    exit(1);
}

$source = $argv[1] ?? '';
$base = $argv[2] ?? '';
$widths = array_map('intval', array_slice($argv, 3)) ?: ImageProcessor::VARIANT_WIDTHS;

if (!is_file($source) || !preg_match('/^[a-z0-9-]{1,60}$/', $base)) {
    fwrite(STDERR, "Usage: php bin/optimize-images.php <source.jpg> <base-name (a-z, 0-9, -)> [width ...]\n");
    exit(1);
}

$outDir = dirname(__DIR__) . '/public/assets/img';
if (!is_dir($outDir) && !mkdir($outDir, 0755, true) && !is_dir($outDir)) {
    fwrite(STDERR, "Cannot create $outDir\n");
    exit(1);
}

$master = tempnam(sys_get_temp_dir(), 'lvm');
if ($master === false) {
    fwrite(STDERR, "Cannot create a temporary file.\n");
    exit(1);
}

try {
    // On the command line the size of the file is not limited by the web server.
    $info = ImageInspector::inspect($source, PHP_INT_MAX);
    $made = ImageProcessor::writeMaster($source, $info, $master);
    $result = ImageProcessor::writeVariants($master, $outDir, $base, true, $widths);
} catch (MediaException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
} finally {
    @unlink($master);
}

foreach ($result['widths'] as $width) {
    printf("%s-%d (%dx%d)\n", $base, $width, $width, (int) round($made['height'] * $width / $made['width']));
}
