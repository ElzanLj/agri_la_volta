<?php

declare(strict_types=1);

namespace LaVolta\Tests\Support;

/** Small MP4 files built box by box: enough structure for the checks of the site, no real pictures. */
final class Mp4Fixtures
{
    public const POSITION = '+44.8170+009.9800/';

    public static function box(string $type, string $payload, bool $large = false): string
    {
        return $large
            ? pack('N', 1) . $type . pack('N2', 0, 16 + strlen($payload)) . $payload
            : pack('N', 8 + strlen($payload)) . $type . $payload;
    }

    /**
     * @param array{brand?: string, codec?: string, width?: int, height?: int, seconds?: int, handler?: string,
     *   position?: bool, large?: bool, moovLast?: bool, extraTrack?: string} $o
     */
    public static function make(array $o = []): string
    {
        $brand = $o['brand'] ?? 'isom';
        $mvhd = self::box('mvhd', "\0\0\0\0" . pack('N4', 3_800_000_000, 3_800_000_000, 1000, ($o['seconds'] ?? 12) * 1000) . str_repeat("\0", 80));
        $tracks = self::track($o['handler'] ?? 'vide', $o['codec'] ?? 'avc1', $o['width'] ?? 1280, $o['height'] ?? 720)
            . (isset($o['extraTrack']) ? self::track($o['extraTrack'], 'mebx', 0, 0) : '');
        $extra = '';
        if (!empty($o['position'])) {
            $extra = self::box('udta', self::box("\xA9xyz", pack('n2', strlen(self::POSITION), 0x15C7) . self::POSITION) . self::box('loci', str_repeat('l', 12)))
                . self::box('meta', "\0\0\0\0" . self::box('keys', 'com.apple.quicktime.location.ISO6709') . self::box('ilst', self::POSITION));
        }
        $moov = self::box('moov', $mvhd . $tracks . $extra);
        $mdat = self::box('mdat', str_repeat("\x42", 2000), !empty($o['large']));
        $xmp = empty($o['position']) ? '' : self::box('uuid', str_repeat('u', 16) . '<x:xmpmeta>' . self::POSITION . '</x:xmpmeta>');
        return self::box('ftyp', $brand . pack('N', 512) . $brand . 'mp41') . (empty($o['moovLast']) ? $moov . $mdat : $mdat . $moov) . $xmp;
    }

    private static function track(string $handler, string $codec, int $width, int $height): string
    {
        $entry = str_repeat("\0", 6) . pack('n', 1) . str_repeat("\0", 16) . pack('n2', $width, $height) . str_repeat("\0", 50);
        $stsd = self::box('stsd', "\0\0\0\0" . pack('N', 1) . self::box($codec, $entry));
        $mdia = self::box('mdhd', "\0\0\0\0" . pack('N4', 3_800_000_000, 3_800_000_000, 1000, 12000) . "\0\0\0\0")
            . self::box('hdlr', "\0\0\0\0\0\0\0\0" . $handler . str_repeat("\0", 13))
            . self::box('minf', self::box('stbl', $stsd));
        return self::box('trak', self::box('tkhd', str_repeat("\0", 84)) . self::box('mdia', $mdia));
    }
}
