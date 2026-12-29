<?php

declare(strict_types=1);

namespace LaVolta\Media;

/**
 * Removes from an MP4 what tells where, when and with what it was taken. Boxes keep their size and place (they become
 * empty "free" boxes), so no position inside the file changes and the video plays as before. A copy where a position
 * can still be read is refused.
 */
final class Mp4Cleaner
{
    /** Metadata: user data (with the position "©xyz" and "loci"), metadata, XMP and other private boxes. */
    private const REMOVED = ['udta', 'meta', "\xA9xyz", 'loci', 'uuid', 'free', 'skip'];
    private const POSITION_MARKS = ["\xA9xyz", 'ISO6709', 'loci'];
    /** Headers whose first fields are the creation and modification dates. */
    private const DATED = ['mvhd', 'tkhd', 'mdhd'];

    /**
     * @return string the cleaned bytes, as long as the original
     * @throws MediaException
     */
    public static function clean(string $data): string
    {
        $removedUntil = 0;
        foreach (Mp4Boxes::all($data) as $box) {
            if ($box['start'] < $removedUntil) {
                continue;
            }
            $payload = $box['start'] + $box['header'];
            $length = $box['size'] - $box['header'];
            if (in_array($box['type'], self::REMOVED, true)) {
                $data = substr_replace($data, 'free', $box['start'] + 4, 4);
                $data = substr_replace($data, str_repeat("\0", $length), $payload, $length);
                $removedUntil = $box['start'] + $box['size'];
            } elseif (in_array($box['type'], self::DATED, true)) {
                $dates = ord($data[$payload] ?? "\0") === 1 ? 16 : 8;
                if ($length >= 4 + $dates) {
                    $data = substr_replace($data, str_repeat("\0", $dates), $payload + 4, $dates);
                }
            }
        }
        self::assertNoPosition($data);
        return $data;
    }

    /** @throws MediaException */
    public static function assertNoPosition(string $data): void
    {
        foreach (Mp4Boxes::all($data) as $box) {
            // Containers are checked through their children; the pictures and sound are compressed bytes, where four
            // letters may appear by chance: there only the long mark counts.
            if (in_array($box['type'], Mp4Boxes::CONTAINERS, true)) {
                continue;
            }
            $bytes = substr($data, $box['start'] + 4, $box['size'] - 4);
            foreach ($box['type'] === 'mdat' ? ['ISO6709'] : self::POSITION_MARKS as $mark) {
                if (str_contains($bytes, $mark)) {
                    throw new MediaException('position', 'Nel video restano dati sulla posizione che il sito non riesce a togliere. Esportalo di nuovo senza posizione e riprova.');
                }
            }
        }
    }
}
