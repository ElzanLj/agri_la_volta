<?php

declare(strict_types=1);

namespace LaVolta\Tests\Support\Http;

use LaVolta\Media\MediaPaths;
use LaVolta\Tests\Support\ImageFixtures;

/**
 * Tests of the photographs on the test site. Its "uploads" is a folder of its own (.dev-test-uploads), never the
 * one of the development site; no photograph, attachment or use of one is left after a test.
 */
abstract class MediaHttpTestCase extends BookingHttpTestCase
{
    protected const PHOTOS = 'lavolta-foto';
    protected const UPLOADS = '/var/www/html/wp-content/uploads';
    protected const PUBLIC_DIR = self::UPLOADS . '/lavolta';
    protected const PUBLIC_URL = '/wp-content/uploads/lavolta';
    protected const MASTERS = '/var/www/html/wp-content/lavolta-storage/media';

    protected ImageFixtures $fx;

    protected function setUp(): void
    {
        // Before anything: these tests delete files, so only in the folder that run.sh marked as the test one.
        self::assertFileExists(self::UPLOADS . '/.lavolta-test-uploads', 'uploads is not the folder of the tests');
        parent::setUp();
        MediaPaths::override(self::MASTERS, self::PUBLIC_DIR);
        MediaPaths::useWeb(null, self::PUBLIC_URL);
        $this->fx = new ImageFixtures();
        $this->removePhotographs();
    }

    protected function tearDown(): void
    {
        $this->removePhotographs();
        MediaPaths::override(null, null);
        MediaPaths::useWeb(null, null);
        parent::tearDown();
    }

    private function removePhotographs(): void
    {
        $this->db->exec('DELETE FROM {{apartment_photos}}');
        $this->db->exec('UPDATE {{page_sections}} SET media_id = NULL WHERE media_id IS NOT NULL');
        $this->db->exec('UPDATE {{pages}} SET hero_media_id = NULL WHERE hero_media_id IS NOT NULL');
        $this->db->exec('DELETE FROM {{media}}');
        $this->db->exec("DELETE m FROM {{_}}postmeta m JOIN {{_}}posts p ON p.ID = m.post_id WHERE p.post_type = 'attachment'");
        $this->db->exec("DELETE FROM {{_}}posts WHERE post_type = 'attachment'");
        foreach ($this->publicFiles() as $file) {
            @unlink(self::PUBLIC_DIR . '/' . $file);
        }
        foreach ($this->masterFiles() as $file) {
            @unlink(self::MASTERS . '/' . $file);
        }
        // The folders "aa" of the variants too: hundreds of empty ones would pile up over a run.
        foreach (glob(self::PUBLIC_DIR . '/??', GLOB_ONLYDIR) ?: [] as $directory) {
            @rmdir($directory);
        }
    }

    // === What is there ==========================================================

    /**
     * Read with scandir(), never with the directory iterators of PHP: they rewind the folder, and on a bind mount of
     * Docker Desktop a rewound folder with many entries can come back empty.
     *
     * @return list<string> files under a folder, relative to it
     */
    protected static function filesUnder(string $root): array
    {
        $files = [];
        foreach (is_dir($root) ? array_diff((array) scandir($root), ['.', '..']) : [] as $name) {
            if (is_dir("$root/$name")) {
                foreach (self::filesUnder("$root/$name") as $file) {
                    $files[] = "$name/$file";
                }
            } else {
                $files[] = (string) $name;
            }
        }
        sort($files);
        return $files;
    }

    /** @return list<string> the variants (the .htaccess of the folder is not one) */
    protected function publicFiles(): array
    {
        return array_values(array_filter(self::filesUnder(self::PUBLIC_DIR), static fn (string $f): bool => $f !== '.htaccess'));
    }

    /** @return list<string> masters and scratch files */
    protected function masterFiles(): array
    {
        return self::filesUnder(self::MASTERS);
    }

    /** @return list<array<string, mixed>> newest first */
    protected function photos(): array
    {
        return $this->db->query('SELECT * FROM {{media}} ORDER BY id DESC')->fetchAll();
    }

    protected function attachments(): int
    {
        return (int) $this->scalar("SELECT COUNT(*) FROM {{_}}posts WHERE post_type = 'attachment'");
    }

    // === Actions ================================================================

    /** @param array<string, string> $over */
    protected function upload(string $path, array $over = [], string $filename = 'IMG_0001.jpg', string $type = 'image/jpeg', ?HttpClient $client = null): HttpResponse
    {
        $client ??= $this->admin;
        $form = $this->form($client, self::adminPath(self::PHOTOS), 'lavolta_form', 'media_upload');
        return $client->postMultipart(
            $form->action,
            $over + ['alt_it' => 'Soggiorno con camino acceso', 'alt_en' => 'Living room with fireplace', 'credit' => '', 'provenance' => '1'] + $form->fields,
            ['photo' => ['path' => $path, 'filename' => $filename, 'type' => $type]],
        );
    }

    /** Uploads a generated photograph and returns its row. @return array<string, mixed> */
    protected function uploadedPhoto(int $width = 1000, int $height = 700): array
    {
        $response = $this->upload($this->fx->jpeg($width, $height));
        self::assertSame(303, $response->status, $response->body);
        return $this->photos()[0];
    }

    protected function photoPage(string $query = ''): HttpResponse
    {
        return $this->admin->get(self::adminPath(self::PHOTOS, $query));
    }

    /** The form that deletes a photograph, from its page of confirmation. */
    protected function deleteForm(int $id): Form
    {
        return $this->form($this->admin, self::adminPath(self::PHOTOS, "&id=$id&view=elimina"), 'lavolta_form', 'media_delete');
    }

    /** @return array{int, string} exit code and output of WP-CLI */
    protected function wpResult(string ...$arguments): array
    {
        $process = proc_open(['wp', '--path=/var/www/html', ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        return [proc_close($process), $output];
    }
}
