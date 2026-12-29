<?php

declare(strict_types=1);

namespace LaVolta\Media;

/**
 * The boxes of an MP4 file held in memory (ISO/IEC 14496-12). Sizes are checked against the file: a box that goes
 * past its parent, a size that does not add up or too many boxes make the whole file refused.
 */
final class Mp4Boxes
{
    private const MAX_BOXES = 20000;

    /** Boxes that only hold other boxes, on the way to what the site reads or removes. */
    public const CONTAINERS = ['moov', 'trak', 'mdia', 'minf', 'stbl', 'edts', 'dinf', 'mvex', 'moof', 'traf', 'mfra'];

    /**
     * Every box, parents before children.
     *
     * @return list<array{type: string, start: int, header: int, size: int, path: string}> path: "moov/trak/tkhd"
     * @throws MediaException
     */
    public static function all(string $data): array
    {
        $boxes = [];
        self::walk($data, 0, strlen($data), '', 0, $boxes);
        return $boxes;
    }

    /** @param list<array{type: string, start: int, header: int, size: int, path: string}> $boxes */
    private static function walk(string $data, int $from, int $to, string $parent, int $depth, array &$boxes): void
    {
        $at = $from;
        while ($at < $to) {
            if ($to - $at < 8 || count($boxes) >= self::MAX_BOXES || $depth > 8) {
                throw self::broken();
            }
            $size = self::uint32($data, $at);
            $type = substr($data, $at + 4, 4);
            $header = 8;
            if ($size === 1) {
                if ($to - $at < 16 || self::uint32($data, $at + 8) !== 0) {
                    throw self::broken(); // more than 4 GB cannot be true for an accepted file
                }
                $size = self::uint32($data, $at + 12);
                $header = 16;
            } elseif ($size === 0) {
                if ($parent !== '') {
                    throw self::broken();
                }
                $size = $to - $at; // "to the end of the file"
            }
            if ($size < $header || $size > $to - $at) {
                throw self::broken();
            }
            $path = $parent === '' ? $type : $parent . '/' . $type;
            $boxes[] = ['type' => $type, 'start' => $at, 'header' => $header, 'size' => $size, 'path' => $path];
            if (in_array($type, self::CONTAINERS, true)) {
                self::walk($data, $at + $header, $at + $size, $path, $depth + 1, $boxes);
            }
            $at += $size;
        }
    }

    public static function uint32(string $data, int $at): int
    {
        if ($at < 0 || $at + 4 > strlen($data)) {
            throw self::broken();
        }
        return (int) unpack('N', $data, $at)[1];
    }

    public static function broken(): MediaException
    {
        return new MediaException('truncated', 'Il video sembra danneggiato o incompleto. Esportalo di nuovo come MP4 (H.264) e riprova.');
    }
}
