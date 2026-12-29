<?php

declare(strict_types=1);

namespace LaVolta\Media;

/**
 * Looks at an uploaded video WITHOUT decoding it: MP4 with H.264 pictures and, at most, sound; short, small and no
 * larger than Full HD. Anything else is refused with a message that says what to do.
 */
final class Mp4Inspector
{
    public const MAX_SECONDS = 120;
    public const MAX_LONG_SIDE = 1920;
    public const MAX_SHORT_SIDE = 1080;
    public const DEFAULT_MAX_MB = 10;

    private const BRANDS = ['isom', 'mp42', 'avc1'];

    /**
     * @return array{bytes: int, width: int, height: int, duration_ms: int}
     * @throws MediaException
     */
    public static function inspect(string $path, int $maxBytes): array
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new MediaException('no_file', 'Scegli un video da caricare.');
        }
        $bytes = (int) filesize($path);
        if ($bytes <= 0) {
            throw new MediaException('empty', 'Il file è vuoto o non è arrivato per intero. Riprova a caricarlo.');
        }
        if ($bytes > $maxBytes) {
            throw new MediaException('too_big', sprintf(
                'Il video pesa %s ed è troppo grande: il massimo è %s. Accorcialo o esportalo con una qualità più bassa.',
                MediaLimits::formatBytes($bytes),
                MediaLimits::formatBytes($maxBytes),
            ));
        }
        $data = (string) file_get_contents($path);
        // The first box names the family of the file: an iPhone .mov says "qt  ".
        if (strlen($data) < 16 || substr($data, 4, 4) !== 'ftyp' || !in_array(substr($data, 8, 4), self::BRANDS, true)) {
            throw new MediaException('not_mp4', 'Questo file non è un video MP4 adatto (i .mov dell\'iPhone non vanno bene). Esportalo come MP4 (H.264) e riprova.');
        }

        $durationMs = 0;
        $videoTracks = 0;
        $width = 0;
        $height = 0;
        $boxes = Mp4Boxes::all($data);
        $handler = null;
        foreach ($boxes as $box) {
            $payload = $box['start'] + $box['header'];
            if ($box['path'] === 'moov/mvhd') {
                $durationMs = self::duration($data, $payload);
            } elseif ($box['path'] === 'moov/trak') {
                $handler = null;
            } elseif ($box['path'] === 'moov/trak/mdia/hdlr') {
                $handler = substr($data, $payload + 8, 4);
                if (!in_array($handler, ['vide', 'soun'], true)) {
                    // Cameras and drones record the position in tracks of their own: nothing of that is published.
                    throw new MediaException('extra_track', 'Il video contiene una traccia di dati (per esempio la posizione GPS o i sottotitoli del drone). Esportalo di nuovo con un programma di montaggio, solo immagini e audio, e riprova.');
                }
            } elseif ($box['path'] === 'moov/trak/mdia/minf/stbl/stsd') {
                if ($handler === null || Mp4Boxes::uint32($data, $payload + 4) !== 1) {
                    throw Mp4Boxes::broken();
                }
                $entry = $payload + 8;
                $format = substr($data, $entry + 4, 4);
                if ($handler === 'soun') {
                    if ($format !== 'mp4a') {
                        throw self::codec();
                    }
                    continue;
                }
                if (!in_array($format, ['avc1', 'avc3'], true)) {
                    throw self::codec();
                }
                $videoTracks++;
                // VisualSampleEntry: width and height 24 bytes after the header of the entry.
                $sizes = Mp4Boxes::uint32($data, $entry + 8 + 24);
                $width = $sizes >> 16;
                $height = $sizes & 0xFFFF;
            }
        }
        if ($videoTracks !== 1 || $width < 1 || $height < 1 || $durationMs < 1) {
            throw Mp4Boxes::broken();
        }
        if (max($width, $height) > self::MAX_LONG_SIDE || min($width, $height) > self::MAX_SHORT_SIDE) {
            throw new MediaException('too_large', sprintf('Il video è di %d×%d pixel: al massimo %d×%d. Esportalo in Full HD e riprova.', $width, $height, self::MAX_LONG_SIDE, self::MAX_SHORT_SIDE));
        }
        if ($durationMs > self::MAX_SECONDS * 1000) {
            throw new MediaException('too_long', sprintf('Il video dura più di %d secondi. Accorcialo e riprova.', self::MAX_SECONDS));
        }
        return ['bytes' => $bytes, 'width' => $width, 'height' => $height, 'duration_ms' => $durationMs];
    }

    private static function duration(string $data, int $payload): int
    {
        $version = ord($data[$payload] ?? "\0");
        if ($version === 1) {
            // flags, creation and modification (8 bytes each), timescale, duration (8 bytes)
            $scale = Mp4Boxes::uint32($data, $payload + 20);
            $duration = (Mp4Boxes::uint32($data, $payload + 24) << 32) | Mp4Boxes::uint32($data, $payload + 28);
        } else {
            $scale = Mp4Boxes::uint32($data, $payload + 12);
            $duration = Mp4Boxes::uint32($data, $payload + 16);
        }
        if ($scale < 1 || $duration < 1 || $duration > $scale * 86400) {
            return 0;
        }
        return (int) ceil($duration * 1000 / $scale);
    }

    private static function codec(): MediaException
    {
        return new MediaException('codec', 'Il video non è in H.264 (per esempio è HEVC, il formato «ad alta efficienza» del telefono). Esportalo come MP4 H.264 e riprova.');
    }
}
