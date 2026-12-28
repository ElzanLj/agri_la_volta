<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Media\MediaPaths;
use LaVolta\Service\MediaService;
use LaVolta\Tests\Support\Http\MediaHttpTestCase;
use LaVolta\Tests\Support\ImageFixtures;
use PHPUnit\Framework\Attributes\DataProvider;

/** No position, phone model, XMP or IPTC of an uploaded picture is left in any file or record of the site. */
final class ExifStrippingHttpTest extends MediaHttpTestCase
{
    /** @return array<string, array{string, string}> */
    public static function pictures(): array
    {
        return [
            'jpeg' => ['jpegWithGps', 'image/jpeg'],
            'png' => ['pngWithExif', 'image/png'],
            'webp' => ['webpWithExif', 'image/webp'],
        ];
    }

    #[DataProvider('pictures')]
    public function testNothingPrivateSurvivesTheUpload(string $fixture, string $type): void
    {
        $path = $this->fx->{$fixture}();

        // The test proves something only if the file really carries the data.
        $exif = $this->fx->exifOf($path);
        self::assertArrayHasKey('GPSLatitude', $exif, 'the fixture has a GPS position');
        self::assertSame('FictitiousPhone 99', $exif['Model'] ?? null);
        self::assertStringContainsString('SEGRETO-XMP', (string) file_get_contents($path));

        $response = $this->upload($path, [], basename($path), $type);
        self::assertSame(303, $response->status, $response->body);
        $row = $this->photos()[0];
        $key = (string) $row['file_key'];

        $files = [MediaPaths::master($key), ...MediaService::variantFiles($row)];
        self::assertSame(count($files), count($this->publicFiles()) + count($this->masterFiles()), 'no other file, not even the original');
        foreach ($files as $file) {
            $this->assertClean((string) file_get_contents($file), basename($file));
            $found = $this->fx->exifOf($file);
            foreach (['GPSLatitude', 'GPSLongitude', 'Model'] as $name) {
                self::assertArrayNotHasKey($name, $found, basename($file));
            }
        }
        foreach (MediaService::variantFiles($row) as $file) {
            $url = self::PUBLIC_URL . '/' . substr($key, 0, 2) . '/' . basename($file);
            $this->assertClean($this->client()->get($url)->body, $url);
        }

        // Nor in the database: the row, the attachment and its metadata (WordPress read nothing from the file).
        $records = serialize([
            $row,
            $this->db->query('SELECT * FROM {{_}}posts WHERE ID = ' . (int) $row['attachment_id'])->fetchAll(),
            $this->db->query('SELECT meta_key, meta_value FROM {{_}}postmeta WHERE post_id = ' . (int) $row['attachment_id'])->fetchAll(),
        ]);
        foreach (['FictitiousPhone', 'GPS', 'SEGRETO', 'gps.'] as $marker) {
            self::assertStringNotContainsString($marker, $records);
        }
    }

    private function assertClean(string $bytes, string $where): void
    {
        foreach (ImageFixtures::PRIVATE_MARKERS as $marker) {
            self::assertStringNotContainsString($marker, $bytes, $where);
        }
    }
}
