<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use LaVolta\Media\ImageProcessor;
use LaVolta\Site\ImageSet;
use LaVolta\Tests\Support\ImageFixtures;
use PHPUnit\Framework\TestCase;

/** Markup of responsive photographs (no photograph is registered yet; this is the contract for later). */
final class ImageSetTest extends TestCase
{
    private const IMAGE = ['base' => 'rosa', 'widths' => [1200, 480, 800], 'width' => 1200, 'height' => 800, 'alt' => 'Soggiorno dell’appartamento "Rosa"'];

    public function testBelowTheFoldImageIsLazyWithDimensionsAltAndWebpSource(): void
    {
        $html = ImageSet::picture(self::IMAGE);

        self::assertStringContainsString('<source type="image/webp"', $html);
        self::assertStringContainsString('rosa-480.webp', $html);
        self::assertStringContainsString('480w, ', $html);
        self::assertStringContainsString('rosa-1200.jpg', $html, 'the JPEG fallback is the largest variant');
        self::assertStringContainsString('width="1200" height="800"', $html);
        self::assertStringContainsString('loading="lazy"', $html);
        self::assertStringNotContainsString('fetchpriority', $html);
        self::assertStringContainsString('alt="Soggiorno dell’appartamento &quot;Rosa&quot;"', $html, 'the alt text is escaped');
    }

    /** A server that cannot write WebP makes JPEG only, and the pages offer no source that does not exist. */
    public function testWithoutWebpOnlyJpegIsMadeAndOffered(): void
    {
        $fx = new ImageFixtures();
        $directory = sys_get_temp_dir() . '/lv-nowebp-' . bin2hex(random_bytes(4));
        mkdir($directory);
        ImageProcessor::$webpForTests = false;
        try {
            $result = ImageProcessor::writeVariants($fx->jpeg(900, 600), $directory, 'p');

            self::assertFalse($result['webp']);
            self::assertSame([480, 800], $result['widths']);
            self::assertSame(['p-480.jpg', 'p-800.jpg'], array_values(array_diff((array) scandir($directory), ['.', '..'])));
        } finally {
            ImageProcessor::$webpForTests = null;
            array_map('unlink', glob($directory . '/*') ?: []);
            rmdir($directory);
        }

        $html = ImageSet::picture(['webp' => false] + self::IMAGE);
        self::assertStringNotContainsString('<source', $html);
        self::assertStringNotContainsString('.webp', $html);
        self::assertStringContainsString('rosa-480.jpg 480w', $html);
    }

    public function testSourcesAreListedFromSmallestToLargest(): void
    {
        $html = ImageSet::picture(self::IMAGE);

        self::assertLessThan(strpos($html, 'rosa-800.webp'), strpos($html, 'rosa-480.webp'));
        self::assertLessThan(strpos($html, 'rosa-1200.webp'), strpos($html, 'rosa-800.webp'));
    }

    public function testTheHeroIsNeverLazyAndGetsHighPriority(): void
    {
        $html = ImageSet::picture(['eager' => true] + self::IMAGE);

        self::assertStringContainsString('fetchpriority="high"', $html);
        self::assertStringNotContainsString('loading="lazy"', $html);
    }

    public function testNoExternalUrlIsEverProduced(): void
    {
        self::assertStringNotContainsString('http', ImageSet::picture(self::IMAGE));
    }
}
