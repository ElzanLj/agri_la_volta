<?php

declare(strict_types=1);

namespace LaVolta\Media;

/**
 * Reads the "orientation" of a JPEG from its EXIF block (1 = normal, 6 = turned 90 degrees clockwise, ...).
 * It reads the bytes itself, so it works also on a server without the exif extension (review finding C32).
 * It never trusts the file: every offset is checked, and anything unexpected simply means "1" (no rotation).
 */
final class ExifOrientation
{
    public static function read(string $path): int
    {
        $data = @file_get_contents($path, false, null, 0, 262144);
        if (!is_string($data) || !str_starts_with($data, "\xFF\xD8")) {
            return 1;
        }
        $length = strlen($data);
        $pos = 2;
        while ($pos + 4 <= $length) {
            if ($data[$pos] !== "\xFF") {
                return 1;
            }
            $marker = ord($data[$pos + 1]);
            if ($marker === 0xFF) {
                $pos++; // fill byte
                continue;
            }
            if ($marker === 0xDA || $marker === 0xD9) {
                return 1; // image data starts: no EXIF
            }
            $size = (int) unpack('n', substr($data, $pos + 2, 2))[1];
            if ($size < 2) {
                return 1;
            }
            if ($marker === 0xE1 && substr($data, $pos + 4, 6) === "Exif\0\0") {
                return self::fromTiff(substr($data, $pos + 10, $size - 8));
            }
            $pos += 2 + $size;
        }
        return 1;
    }

    private static function fromTiff(string $tiff): int
    {
        if (strlen($tiff) < 14) {
            return 1;
        }
        $order = substr($tiff, 0, 2);
        if ($order !== 'II' && $order !== 'MM') {
            return 1;
        }
        $short = static fn (string $bytes): int => (int) unpack($order === 'II' ? 'v' : 'n', $bytes)[1];
        $long = static fn (string $bytes): int => (int) unpack($order === 'II' ? 'V' : 'N', $bytes)[1];

        if ($short(substr($tiff, 2, 2)) !== 42) {
            return 1;
        }
        $ifd = $long(substr($tiff, 4, 4));
        if ($ifd < 8 || $ifd + 2 > strlen($tiff)) {
            return 1;
        }
        $count = min($short(substr($tiff, $ifd, 2)), 200);
        for ($i = 0; $i < $count; $i++) {
            $entry = $ifd + 2 + $i * 12;
            if ($entry + 12 > strlen($tiff)) {
                return 1;
            }
            if ($short(substr($tiff, $entry, 2)) === 0x0112) {
                $value = $short(substr($tiff, $entry + 8, 2));
                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }
        return 1;
    }
}
