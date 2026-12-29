<?php

declare(strict_types=1);

namespace LaVolta\Media;

use Throwable;

/**
 * Looks at an uploaded file WITHOUT decoding it (docs/CMS_DESIGN.md section 9, review findings C24-C30): the kind of
 * file is decided from its CONTENT (magic bytes, finfo, getimagesize) and never from the extension or the type the
 * browser declared; formats the site does not handle get a message that says what to do; the size in pixels is
 * checked against the memory that is available before GD is asked to decode anything.
 *
 * Accepted: JPEG, PNG and WebP, still, 8 bits per channel, RGB/grey.
 */
final class ImageInspector
{
    public const MESSAGES = [
        'no_file' => 'Scegli una fotografia da caricare.',
        'empty' => 'Il file è vuoto o non è arrivato per intero. Riprova a caricarlo.',
        'partial' => 'Il file è arrivato solo in parte (connessione interrotta?). Riprova a caricarlo.',
        'not_image' => 'Questo file non è una fotografia JPEG, PNG o WebP.',
        'heic' => 'Questa foto è nel formato HEIC/HEIF dell\'iPhone, che il sito non può leggere. Sull\'iPhone vai in Impostazioni › Fotocamera › Formati e scegli «Più compatibile»; oppure condividi la foto come JPEG (nella condivisione scegli «Opzioni» e «Più compatibile») e carica quella.',
        'gif' => 'Le immagini GIF non sono accettate. Salva la foto come JPEG, PNG o WebP e riprova.',
        'svg' => 'I file SVG non sono accettati: servono fotografie JPEG, PNG o WebP.',
        'animated' => 'Le immagini animate non sono accettate. Carica una foto singola in JPEG, PNG o WebP.',
        'cmyk' => 'Questa foto usa i colori CMYK (da stampa), che il sito non riproduce bene. Esportala di nuovo in RGB (sRGB) come JPEG e riprova.',
        'bit16' => 'Questo PNG è a 16 bit per canale, un formato che il sito non gestisce. Esportalo a 8 bit, oppure salvalo come JPEG, e riprova.',
        'truncated' => 'Il file sembra danneggiato o incompleto. Riprova a caricarlo, oppure salva di nuovo la foto.',
        'unreadable' => 'Non riesco a leggere questa fotografia. Salvala di nuovo come JPEG e riprova.',
        'no_gd' => 'Su questo server manca la libreria che elabora le immagini (GD con JPEG): non è possibile caricare foto. Chiedi a chi gestisce l\'hosting di attivarla. Non è stato salvato nulla.',
    ];

    /** Longest side accepted in pixels (a sanity limit, well above any camera). */
    private const MAX_SIDE = 30000;

    /** Tests only: true = as on a server without GD. */
    public static bool $withoutGdForTests = false;

    /**
     * @return array{type: 'jpeg'|'png'|'webp', mime: string, width: int, height: int, bytes: int}
     * @throws MediaException
     */
    public static function inspect(string $path, ?int $maxBytes = null): array
    {
        if (self::$withoutGdForTests || !function_exists('imagecreatetruecolor') || !function_exists('imagecreatefromjpeg')) {
            throw self::fail('no_gd');
        }
        if (!is_file($path) || !is_readable($path)) {
            throw self::fail('no_file');
        }
        $bytes = (int) filesize($path);
        if ($bytes <= 0) {
            throw self::fail('empty');
        }
        $maxBytes ??= MediaLimits::maxUploadBytes();
        if ($bytes > $maxBytes) {
            throw new MediaException('too_big', sprintf(
                'La foto pesa %s ed è troppo grande: il massimo accettato da questo server è %s. Riducila (per esempio condividendola dal telefono con dimensione «Media», oppure salvandola con meno qualità) e riprova.',
                MediaLimits::formatBytes($bytes),
                MediaLimits::formatBytes($maxBytes),
            ));
        }

        $head = (string) file_get_contents($path, false, null, 0, 4096);
        $kind = self::kindFromContent($head);
        if ($kind === 'heic' || $kind === 'gif' || $kind === 'svg' || $kind === 'not_image') {
            throw self::fail($kind);
        }

        // Second opinion from finfo: the two must agree.
        $mime = self::finfoMime($path);
        $expected = ['jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$kind];
        if ($mime !== null && $mime !== $expected) {
            throw self::fail($mime === 'image/heic' || $mime === 'image/heif' ? 'heic' : ($mime === 'image/gif' ? 'gif' : 'not_image'));
        }

        match ($kind) {
            'jpeg' => self::checkJpeg($path, $bytes),
            'png' => self::checkPng($path, $head, $bytes),
            'webp' => self::checkWebp($path, $head, $bytes),
            default => null,
        };

        try {
            $info = @getimagesize($path);
        } catch (Throwable) {
            $info = false;
        }
        if (!is_array($info) || !isset($info[0], $info[1], $info[2])) {
            throw self::fail('unreadable');
        }
        $typeConstant = ['jpeg' => IMAGETYPE_JPEG, 'png' => IMAGETYPE_PNG, 'webp' => IMAGETYPE_WEBP][$kind];
        if ($info[2] !== $typeConstant) {
            throw self::fail('not_image');
        }
        if ($kind === 'jpeg' && (int) ($info['channels'] ?? 3) === 4) {
            throw self::fail('cmyk');
        }

        $width = (int) $info[0];
        $height = (int) $info[1];
        if ($width < 1 || $height < 1 || $width > self::MAX_SIDE || $height > self::MAX_SIDE) {
            throw self::fail('unreadable');
        }
        if (!MediaLimits::fits($width, $height)) {
            throw new MediaException('too_many_pixels', sprintf(
                'Questa foto è troppo grande in pixel (%s megapixel): su questo server il massimo è %s megapixel. Riducila (per esempio a 4000 pixel sul lato lungo) e riprova.',
                rtrim(rtrim(number_format($width * $height / 1_000_000, 1, ',', ''), '0'), ','),
                rtrim(rtrim(number_format(MediaLimits::maxMegapixels(), 1, ',', ''), '0'), ','),
            ));
        }

        return ['type' => $kind, 'mime' => $expected, 'width' => $width, 'height' => $height, 'bytes' => $bytes];
    }

    public static function fail(string $reason): MediaException
    {
        return new MediaException($reason, self::MESSAGES[$reason] ?? self::MESSAGES['unreadable']);
    }

    /** @return 'jpeg'|'png'|'webp'|'heic'|'gif'|'svg'|'not_image' */
    private static function kindFromContent(string $head): string
    {
        if (str_starts_with($head, "\xFF\xD8\xFF")) {
            return 'jpeg';
        }
        if (str_starts_with($head, "\x89PNG\r\n\x1A\n")) {
            return 'png';
        }
        if (str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP') {
            return 'webp';
        }
        if (str_starts_with($head, 'GIF87a') || str_starts_with($head, 'GIF89a')) {
            return 'gif';
        }
        if (substr($head, 4, 4) === 'ftyp' && in_array(substr($head, 8, 4), ['heic', 'heix', 'hevc', 'hevx', 'heim', 'heis', 'hevm', 'hevs', 'mif1', 'msf1'], true)) {
            return 'heic';
        }
        $text = strtolower(ltrim(substr($head, 0, 2048)));
        if (str_contains($text, '<svg') && (str_starts_with($text, '<') || str_starts_with($text, "\xEF\xBB\xBF<"))) {
            return 'svg';
        }
        return 'not_image';
    }

    private static function finfoMime(string $path): ?string
    {
        if (!function_exists('finfo_open')) {
            return null;
        }
        try {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $finfo === false ? false : finfo_file($finfo, $path);
            return is_string($mime) ? $mime : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** JPEG: the end-of-image marker must be near the end of the file (entropy-coded data never contains FF D9). */
    private static function checkJpeg(string $path, int $bytes): void
    {
        $tail = (string) file_get_contents($path, false, null, max(0, $bytes - 4096), 4096);
        if (!str_contains($tail, "��")) {
            throw self::fail('truncated');
        }
    }

    /** PNG: complete (IEND at the end), 8 bits per channel, not animated. */
    private static function checkPng(string $path, string $head, int $bytes): void
    {
        if ($bytes < 45) {
            throw self::fail('truncated');
        }
        $tail = (string) file_get_contents($path, false, null, $bytes - 12, 12);
        if ($tail !== "\x00\x00\x00\x00IEND\xAE\x42\x60\x82") {
            throw self::fail('truncated');
        }
        if (strlen($head) >= 25 && ord($head[24]) === 16) {
            throw self::fail('bit16');
        }
        // Walk the chunks until the first IDAT: an acTL chunk before it means an animated PNG (APNG).
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw self::fail('unreadable');
        }
        try {
            fseek($handle, 8);
            for ($i = 0; $i < 64; $i++) {
                $header = fread($handle, 8);
                if ($header === false || strlen($header) < 8) {
                    break;
                }
                $length = (int) unpack('N', substr($header, 0, 4))[1];
                $type = substr($header, 4, 4);
                if ($type === 'acTL') {
                    throw self::fail('animated');
                }
                if ($type === 'IDAT' || $type === 'IEND') {
                    break;
                }
                fseek($handle, $length + 4, SEEK_CUR);
            }
        } finally {
            fclose($handle);
        }
    }

    /** WebP: complete (the RIFF size matches) and not animated. */
    private static function checkWebp(string $path, string $head, int $bytes): void
    {
        if ($bytes < 20) {
            throw self::fail('truncated');
        }
        $declared = (int) unpack('V', substr($head, 4, 4))[1] + 8;
        if ($declared > $bytes) {
            throw self::fail('truncated');
        }
        $chunk = substr($head, 12, 4);
        if ($chunk === 'VP8X' && strlen($head) >= 21 && (ord($head[20]) & 0x02) !== 0) {
            throw self::fail('animated');
        }
        if (str_contains(substr($head, 12, 1024), 'ANIM') && $chunk !== 'VP8 ' && $chunk !== 'VP8L') {
            throw self::fail('animated');
        }
    }
}
