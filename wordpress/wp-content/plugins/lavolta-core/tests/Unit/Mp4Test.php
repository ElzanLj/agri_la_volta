<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use LaVolta\Media\MediaException;
use LaVolta\Media\Mp4Cleaner;
use LaVolta\Media\Mp4Inspector;
use LaVolta\Tests\Support\Mp4Fixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The check of an uploaded video and the removal of position and camera data. */
final class Mp4Test extends TestCase
{
    private const MAX = 10 * 1024 * 1024;

    /** @return array<string, int> */
    private static function inspect(string $bytes, int $max = self::MAX): array
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'mp4');
        file_put_contents($file, $bytes);
        try {
            return Mp4Inspector::inspect($file, $max);
        } finally {
            unlink($file);
        }
    }

    public function testAPlainH264VideoIsAccepted(): void
    {
        foreach ([[], ['brand' => 'mp42', 'codec' => 'avc3'], ['large' => true, 'moovLast' => true], ['width' => 1080, 'height' => 1920], ['seconds' => 120]] as $options) {
            $info = self::inspect(Mp4Fixtures::make($options));
            self::assertSame(($options['seconds'] ?? 12) * 1000, $info['duration_ms']);
            self::assertSame($options['width'] ?? 1280, $info['width']);
            self::assertSame($options['height'] ?? 720, $info['height']);
        }
    }

    /** @return array<string, array{string, string}> */
    public static function refused(): array
    {
        $good = Mp4Fixtures::make();
        return [
            'iPhone mov' => [Mp4Fixtures::make(['brand' => 'qt  ']), 'not_mp4'],
            'not a video' => [str_repeat('x', 100), 'not_mp4'],
            'HEVC' => [Mp4Fixtures::make(['codec' => 'hvc1']), 'codec'],
            'a data track' => [Mp4Fixtures::make(['extraTrack' => 'meta']), 'extra_track'],
            'too long' => [Mp4Fixtures::make(['seconds' => 121]), 'too_long'],
            'too wide' => [Mp4Fixtures::make(['width' => 3840, 'height' => 2160]), 'too_large'],
            'cut in half' => [substr($good, 0, strlen($good) - 100), 'truncated'],
            'bytes after the end' => [$good . 'abc', 'truncated'],
            'a box longer than the file' => [$good . pack('N', 500) . 'free', 'truncated'],
            'an impossible 64 bit size' => [$good . pack('N', 1) . 'free' . pack('N2', 1, 16), 'truncated'],
            'no film' => [Mp4Fixtures::box('ftyp', 'isom' . pack('N', 512) . 'isom') . Mp4Fixtures::box('mdat', 'x'), 'truncated'],
        ];
    }

    #[DataProvider('refused')]
    public function testWhatCannotBePublishedIsRefusedWithItsReason(string $bytes, string $reason): void
    {
        try {
            self::inspect($bytes);
            self::fail($reason);
        } catch (MediaException $e) {
            self::assertSame($reason, $e->reason(), $e->getMessage());
        }
    }

    public function testAVideoOverTheLimitIsRefused(): void
    {
        $this->expectException(MediaException::class);
        self::inspect(Mp4Fixtures::make(), 1000);
    }

    public function testThePositionIsRemovedWithoutMovingAnyByte(): void
    {
        $original = Mp4Fixtures::make(['position' => true, 'moovLast' => true]);
        self::assertStringContainsString(Mp4Fixtures::POSITION, $original);

        $clean = Mp4Cleaner::clean($original);

        self::assertSame(strlen($original), strlen($clean));
        foreach ([Mp4Fixtures::POSITION, "\xA9xyz", 'ISO6709', 'loci', 'xmpmeta', 'udta'] as $trace) {
            self::assertStringNotContainsString($trace, $clean, bin2hex($trace));
        }
        self::assertStringNotContainsString(pack('N', 3_800_000_000), $clean, 'the dates of the recording are gone too');
        self::assertSame(strpos($original, 'mdat'), strpos($clean, 'mdat'), 'the pictures stay where the index says');
        self::assertSame(self::inspect($original), self::inspect($clean));
    }

    public function testACopyThatStillNamesAPositionIsRefused(): void
    {
        $hidden = Mp4Fixtures::make() . Mp4Fixtures::box('abcd', 'com.apple.quicktime.location.ISO6709');

        $this->expectException(MediaException::class);
        Mp4Cleaner::clean($hidden);
    }
}
