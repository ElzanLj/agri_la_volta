<?php

declare(strict_types=1);

namespace Tests\Integration;

use PHPUnit\Framework\TestCase;
use Tests\Support\ImageFixtures;

/** Prompt 19: bin/optimize-images.php keeps working, on the same code as the admin library. */
final class OptimizeImagesCommandTest extends TestCase
{
    private ImageFixtures $fx;
    private string $outDir;
    private string $base;

    protected function setUp(): void
    {
        $this->fx = new ImageFixtures();
        $this->outDir = dirname(__DIR__, 2) . '/public/assets/img';
        $this->base = 'zz-test-' . bin2hex(random_bytes(3));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->outDir . '/' . $this->base . '-*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->outDir); // only if it is empty (it did not exist before the first photo)
    }

    /** @return array{int, string, string} exit code, standard output, standard error */
    private function optimize(string ...$arguments): array
    {
        $command = array_merge([PHP_BINARY, dirname(__DIR__, 2) . '/bin/optimize-images.php'], $arguments);
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        return [proc_close($process), $out, $err];
    }

    public function testItMakesTheVariantsAtTheRequestedWidthsWithoutEnlarging(): void
    {
        [$code, $out, $err] = $this->optimize($this->fx->jpeg(1000, 500), $this->base, '480', '800', '3000');

        self::assertSame(0, $code, $err);
        self::assertSame($this->base . "-480 (480x240)\n" . $this->base . "-800 (800x400)\n", $out, '3000 would enlarge a 1000 px photo');
        foreach ([480, 800] as $width) {
            foreach (['jpg', 'webp'] as $extension) {
                $file = "{$this->outDir}/{$this->base}-{$width}.{$extension}";
                self::assertFileExists($file);
                self::assertSame($width, getimagesize($file)[0]);
            }
        }
        self::assertFileDoesNotExist("{$this->outDir}/{$this->base}-3000.jpg");
    }

    public function testTheDefaultWidthsAreUsedAndTheOriginalIsUntouched(): void
    {
        $source = $this->fx->jpeg(1700, 900);
        $before = hash_file('sha256', $source);
        [$code, $out] = $this->optimize($source, $this->base);
        self::assertSame(0, $code);
        self::assertSame(4, substr_count($out, "\n"), '480, 800, 1200 and 1600');
        self::assertSame($before, hash_file('sha256', $source), 'the original is never modified');
    }

    public function testTheVariantsCarryNoExifOrGps(): void
    {
        [$code] = $this->optimize($this->fx->jpegWithExif(1, 'GPSLatitude=45.1234 Model=iPhone', 1200, 800), $this->base, '480');
        self::assertSame(0, $code);
        $bytes = (string) file_get_contents("{$this->outDir}/{$this->base}-480.jpg");
        self::assertStringNotContainsString('GPSLatitude', $bytes);
        self::assertStringNotContainsString('Exif', $bytes);
    }

    public function testItRefusesUnusableInputWithAMessage(): void
    {
        [$code, , $err] = $this->optimize($this->fx->phpPretendingToBeAJpeg(), $this->base);
        self::assertSame(1, $code);
        self::assertStringContainsString('non è una fotografia', $err);

        [$code, , $err] = $this->optimize($this->fx->heic(), $this->base);
        self::assertSame(1, $code);
        self::assertStringContainsString('Più compatibile', $err);

        [$code, , $err] = $this->optimize($this->fx->path('missing.jpg'), $this->base);
        self::assertSame(1, $code);
        self::assertStringContainsString('Usage', $err);

        [$code, , $err] = $this->optimize($this->fx->jpeg(), 'Bad Name!');
        self::assertSame(1, $code);
        self::assertStringContainsString('Usage', $err);

        self::assertSame([], glob($this->outDir . '/' . $this->base . '-*') ?: [], 'nothing was written');
    }
}
