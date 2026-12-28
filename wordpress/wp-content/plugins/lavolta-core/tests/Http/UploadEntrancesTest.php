<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpResponse;
use LaVolta\Tests\Support\Http\MediaHttpTestCase;

/** Every upload door of WordPress refuses: photographs come in only from Sito > Foto. */
final class UploadEntrancesTest extends MediaHttpTestCase
{
    private const MESSAGE = 'Carica le foto da Sito › Foto';

    private function assertNothingCameIn(): void
    {
        self::assertSame(0, $this->attachments());
        self::assertSame([], $this->photos());
        clearstatcache();
        $files = array_values(array_diff(self::filesUnder(self::UPLOADS), ['.lavolta-test-uploads', 'lavolta/.htaccess']));
        self::assertSame([], $files, 'no file in uploads');
    }

    private static function json(HttpResponse $response): array
    {
        $data = json_decode($response->body, true);
        self::assertIsArray($data, $response->body);
        return $data;
    }

    public function testTheRestApiRefusesARawBodyAndAForm(): void
    {
        $headers = ['X-WP-Nonce' => $this->restNonce($this->admin)];
        $path = $this->fx->jpegWithGps();

        $raw = $this->admin->send('POST', '/wp-json/wp/v2/media', (string) file_get_contents($path), $headers + ['Content-Type' => 'image/jpeg', 'Content-Disposition' => 'attachment; filename="a.jpg"']);
        self::assertGreaterThanOrEqual(400, $raw->status);
        self::assertSame(self::MESSAGE, self::json($raw)['message']);

        $form = $this->admin->postMultipart('/wp-json/wp/v2/media', [], ['file' => ['path' => $path, 'filename' => 'b.jpg']], $headers);
        self::assertGreaterThanOrEqual(400, $form->status);
        self::assertSame(self::MESSAGE, self::json($form)['message']);

        $this->assertNothingCameIn();
    }

    public function testTheUploadsOfTheAdminRefuse(): void
    {
        $file = ['async-upload' => ['path' => $this->fx->jpeg(), 'filename' => 'a.jpg']];
        $page = $this->admin->get('/wp-admin/media-new.php')->body;
        self::assertSame(1, preg_match('/"_wpnonce":"([a-f0-9]+)"/', $page, $m), 'the nonce of the uploader');

        // The drag and drop of the media library.
        $async = $this->admin->postMultipart('/wp-admin/async-upload.php', ['action' => 'upload-attachment', 'name' => 'a.jpg', '_wpnonce' => $m[1]], $file);
        self::assertFalse(self::json($async)['success']);
        self::assertStringContainsString('Carica le foto da Sito', self::json($async)['data']['message']);

        // The plain form of the browser.
        $plain = $this->admin->postMultipart('/wp-admin/media-new.php', ['html-upload' => 'Carica', '_wpnonce' => $m[1], 'post_id' => '0'], $file);
        self::assertStringContainsString('Carica le foto da Sito', $plain->body);

        $this->assertNothingCameIn();
    }

    public function testWpCliCannotImportAFile(): void
    {
        [$code, $output] = $this->wpResult('media', 'import', $this->fx->jpeg(), '--user=' . $this->accounts['ADMIN_USER']);

        self::assertNotSame(0, $code, $output);
        self::assertStringContainsString(self::MESSAGE, $output);
        $this->assertNothingCameIn();
    }

    public function testOnlyTheFormatsOfTheLibraryAreAllowedTypes(): void
    {
        $output = $this->wp('eval', 'echo implode(",", get_allowed_mime_types());', '--user=' . $this->accounts['ADMIN_USER']);

        self::assertSame('image/jpeg,image/png,image/webp', trim($output));
    }
}
