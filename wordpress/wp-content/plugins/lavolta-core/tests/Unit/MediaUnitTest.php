<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use LaVolta\Media\ExifOrientation;
use LaVolta\Media\ImageInspector;
use LaVolta\Media\MediaException;
use LaVolta\Media\MediaLimits;
use LaVolta\Media\MediaPaths;
use LaVolta\Service\MediaService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use LaVolta\Tests\Support\ImageFixtures;

/** Prompt 19: the pure parts of the photo library (no database). */
final class MediaUnitTest extends TestCase
{
    private ImageFixtures $fx;

    protected function setUp(): void
    {
        $this->fx = new ImageFixtures();
    }

    // === Orientation read from the bytes ========================================

    #[DataProvider('orientations')]
    public function testTheOrientationIsReadFromTheExifBlock(int $value): void
    {
        self::assertSame($value, ExifOrientation::read($this->fx->jpegWithExif($value, 'x', 80, 60)));
    }

    /** @return array<string, array{int}> */
    public static function orientations(): array
    {
        return array_combine(array_map(static fn (int $n): string => "orientation $n", range(1, 8)), array_map(static fn (int $n): array => [$n], range(1, 8)));
    }

    public function testAnUnknownOrNastyExifMeansNoRotation(): void
    {
        self::assertSame(1, ExifOrientation::read($this->fx->jpeg(80, 60)), 'no EXIF at all');
        self::assertSame(1, ExifOrientation::read($this->fx->jpegWithExif(9, 'x', 80, 60)), 'a value outside 1-8');
        self::assertSame(1, ExifOrientation::read($this->fx->write('png.jpg', 'not a jpeg')));
        self::assertSame(1, ExifOrientation::read($this->fx->path('does-not-exist.jpg')));
        // An EXIF block cut in the middle, and one whose offsets point outside the data.
        $cut = "\xFF\xD8\xFF\xE1\x00\x20Exif\0\0MM\x00\x2A\x00\x00\x00\x08\x00\x05";
        self::assertSame(1, ExifOrientation::read($this->fx->write('cut-exif.jpg', $cut)));
        $wild = "\xFF\xD8\xFF\xE1\x00\x16Exif\0\0MM\x00\x2A\xFF\xFF\xFF\xF0\x00\x01\x01\x12\x00\x03\x00\x00\x00\x01\x00\x06";
        self::assertSame(1, ExifOrientation::read($this->fx->write('wild-exif.jpg', $wild)));
    }

    // === Size limits ===========================================================

    public function testIniSizesAreUnderstood(): void
    {
        self::assertSame(2097152, MediaLimits::iniBytes('2M'));
        self::assertSame(2097152, MediaLimits::iniBytes('2m'));
        self::assertSame(1073741824, MediaLimits::iniBytes('1G'));
        self::assertSame(1024, MediaLimits::iniBytes('1K'));
        self::assertSame(12345, MediaLimits::iniBytes('12345'));
        self::assertSame(0, MediaLimits::iniBytes('-1'), 'unlimited');
        self::assertSame(0, MediaLimits::iniBytes(''));
        self::assertSame(0, MediaLimits::iniBytes('lots'));
    }

    public function testBytesAreShownForPeople(): void
    {
        self::assertSame('500 KB', MediaLimits::formatBytes(512000));
        self::assertSame('1 MB', MediaLimits::formatBytes(1048576));
        self::assertSame('9,5 MB', MediaLimits::formatBytes((int) (9.5 * 1048576)));
        self::assertSame('1,5 GB', MediaLimits::formatBytes((int) (1.5 * 1073741824)));
    }

    public function testThePixelLimitFollowsTheMemoryThatIsLeft(): void
    {
        $original = (string) ini_get('memory_limit');
        try {
            ini_set('memory_limit', (string) (memory_get_usage(true) + 140 * 1024 * 1024));
            $roomy = MediaLimits::maxPixels();
            ini_set('memory_limit', (string) (memory_get_usage(true) + 80 * 1024 * 1024));
            $tight = MediaLimits::maxPixels();
            self::assertGreaterThan($tight, $roomy);
            self::assertLessThanOrEqual(40_000_000, $roomy);
            self::assertTrue(MediaLimits::fits(1000, 1000));
            self::assertFalse(MediaLimits::fits(0, 100));
            self::assertFalse(MediaLimits::fits(10000, 10000), '100 megapixels never fit');
        } finally {
            ini_set('memory_limit', $original);
        }
        ini_set('memory_limit', '-1');
        try {
            self::assertSame(MediaLimits::HARD_MAX_PIXELS, MediaLimits::maxPixels(), 'with no memory limit the fixed ceiling of 40 megapixels applies');
        } finally {
            ini_set('memory_limit', $original);
        }
    }

    // === Names ==================================================================

    public function testPathsAreBuiltOnlyFromAKey(): void
    {
        $key = str_repeat('ab', 16);
        self::assertTrue(MediaPaths::isKey($key));
        self::assertStringEndsWith("/{$key}.jpg", MediaPaths::master($key));
        self::assertStringEndsWith("/ab/{$key}-800.webp", MediaPaths::variant($key, 800, 'webp'));
        self::assertSame("/media/ab/{$key}-480.jpg", MediaPaths::variantUrlPath($key, 480, 'jpg'));

        foreach (['', '../../etc/passwd', str_repeat('A', 32), str_repeat('a', 31), str_repeat('a', 33), "ab\0" . str_repeat('a', 29), 'x.php'] as $bad) {
            self::assertFalse(MediaPaths::isKey($bad), $bad);
            try {
                MediaPaths::master($bad);
                self::fail('a path must not be built from ' . json_encode($bad));
            } catch (\InvalidArgumentException) {
                // expected
            }
        }
        $this->expectException(\InvalidArgumentException::class);
        MediaPaths::variant($key, 800, 'php');
    }

    // === Descriptions ==========================================================

    #[DataProvider('genericDescriptions')]
    public function testGenericDescriptionsAreRecognised(string $alt, bool $generic, string $fileName = ''): void
    {
        self::assertSame($generic, MediaService::isGenericAlt($alt, $fileName), $alt);
    }

    /** @return array<string, array{string, bool, 2?: string}> */
    public static function genericDescriptions(): array
    {
        return [
            'foto' => ['foto', true],
            'Foto uppercase' => ['  FOTO ', true],
            'immagine' => ['immagine', true],
            'image' => ['image', true],
            'IMG_1234' => ['IMG_1234', true],
            'img-1234.jpeg' => ['img-1234.jpeg', true],
            'DSC0042' => ['DSC0042', true],
            'foto 2' => ['foto 2', true],
            'Screenshot 2026-10-01' => ['Screenshot 2026-10-01', true],
            'only digits and symbols' => ['2026-10-01 12.30', true],
            'file name' => ['camera-rossa', true, 'camera-rossa.jpg'],
            'file name with extension' => ['Camera-Rossa.JPG', true, 'camera-rossa.jpg'],
            'real description' => ['Camera matrimoniale con travi a vista', false],
            'description with a number' => ['Appartamento 2, la cucina', false],
            'name of a place' => ['Cortile', false],
            'file name inside a longer sentence' => ['La camera rossa vista dal letto', false, 'camera-rossa.jpg'],
        ];
    }

    // === The files themselves ==================================================

    public function testAGoodPhotoIsDescribedWithoutBeingDecoded(): void
    {
        $info = ImageInspector::inspect($this->fx->jpeg(1200, 800));
        self::assertSame(['jpeg', 'image/jpeg', 1200, 800], [$info['type'], $info['mime'], $info['width'], $info['height']]);

        $png = ImageInspector::inspect($this->fx->png(300, 200));
        self::assertSame('png', $png['type']);
        $webp = ImageInspector::inspect($this->fx->webp(300, 200));
        self::assertSame('webp', $webp['type']);
    }

    public function testTheTypeComesFromTheContentNotFromTheName(): void
    {
        // A real PNG called .jpg is still a PNG; a PHP script called .png is not an image.
        $png = $this->fx->png(100, 100);
        $renamed = $this->fx->write('looks-like.jpg', (string) file_get_contents($png));
        self::assertSame('png', ImageInspector::inspect($renamed)['type']);

        $this->expectException(MediaException::class);
        ImageInspector::inspect($this->fx->write('script.png', "<?php echo 'x';"));
    }

    public function testAMissingFileIsHandled(): void
    {
        try {
            ImageInspector::inspect($this->fx->path('nope.jpg'));
            self::fail('should be refused');
        } catch (MediaException $e) {
            self::assertSame('no_file', $e->reason());
        }
    }

    public function testWithoutGdNothingIsAcceptedAndThePersonIsToldWhy(): void
    {
        $photo = $this->fx->jpeg(400, 300);
        ImageInspector::$withoutGdForTests = true;
        try {
            ImageInspector::inspect($photo);
            self::fail('should be refused');
        } catch (MediaException $e) {
            self::assertSame('no_gd', $e->reason());
            self::assertStringContainsString('Non è stato salvato nulla', $e->getMessage());
        } finally {
            ImageInspector::$withoutGdForTests = false;
        }
    }

    public function testEveryRefusalHasAMessageForThePerson(): void
    {
        foreach (['no_file', 'empty', 'partial', 'not_image', 'heic', 'gif', 'svg', 'animated', 'cmyk', 'bit16', 'truncated', 'unreadable', 'no_gd'] as $reason) {
            self::assertArrayHasKey($reason, ImageInspector::MESSAGES);
            self::assertSame(ImageInspector::MESSAGES[$reason], ImageInspector::fail($reason)->getMessage());
            self::assertDoesNotMatchRegularExpression('#/var/|\.php|SQLSTATE|Exception#', ImageInspector::MESSAGES[$reason]);
        }
    }
}
