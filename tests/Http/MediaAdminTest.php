<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Media\MediaPaths;
use App\Service\MediaService;
use Tests\Support\HttpClient;
use Tests\Support\HttpResponse;
use Tests\Support\PublicSiteTestCase;
use Tests\Support\ImageFixtures;

/** Prompt 19, over real HTTP: the Foto page, the upload and the files that end up on the web. */
final class MediaAdminTest extends PublicSiteTestCase
{
    private ImageFixtures $fx;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fx = new ImageFixtures();
    }

    /** @param array<string, string> $over */
    private function upload(HttpClient $client, string $path, array $over = [], string $filename = 'IMG_0001.jpg', string $type = 'image/jpeg'): HttpResponse
    {
        $token = $this->tokenFor($client, '/admin/foto');
        return $client->postMultipart('/admin/foto', $over + [
            '_csrf' => $token, 'alt_it' => 'Soggiorno con camino acceso', 'alt_en' => 'Living room with fireplace', 'credit' => '', 'provenance' => '1',
        ], ['photo' => ['path' => $path, 'filename' => $filename, 'type' => $type]]);
    }

    private function rows(): array
    {
        return (new MediaService($this->db))->all();
    }

    // === Access =================================================================

    public function testAnonymousVisitorsCannotSeeOrUploadPhotos(): void
    {
        $client = $this->client();
        self::assertSame(303, $client->get('/admin/foto')->status);

        $post = $client->postMultipart('/admin/foto', ['alt_it' => 'Una descrizione'], ['photo' => ['path' => $this->fx->jpeg(), 'filename' => 'a.jpg']]);
        self::assertSame(401, $post->status);
        self::assertSame([], $this->rows());
        self::assertSame([], glob(MediaPaths::storageRoot() . '/*.jpg') ?: []);
    }

    public function testAnUploadWithoutTheCsrfTokenIsRefused(): void
    {
        $client = $this->loggedInClient();
        $response = $client->postMultipart('/admin/foto', ['alt_it' => 'Una descrizione', 'provenance' => '1'], ['photo' => ['path' => $this->fx->jpeg(), 'filename' => 'a.jpg']]);
        self::assertSame(403, $response->status);
        self::assertSame([], $this->rows());
    }

    public function testEveryPhotoActionNeedsLoginAndAToken(): void
    {
        $client = $this->loggedInClient();
        $id = (new MediaService($this->db))->upload(
            ['name' => 'a.jpg', 'tmp_name' => $this->fx->jpeg(), 'error' => 0, 'size' => 1],
            ['alt_it' => 'Una descrizione vera', 'provenance' => '1'],
        )['id'];

        foreach (['/admin/foto/' . $id, '/admin/foto/' . $id . '/rigenera', '/admin/foto/' . $id . '/elimina'] as $path) {
            self::assertSame(403, $client->post($path, ['alt_it' => 'Un altro testo'])->status, "$path without token");
            self::assertSame(401, $this->client()->post($path, [])->status, "$path anonymous");
        }
        self::assertNotNull((new MediaService($this->db))->find($id), 'nothing was deleted');
    }

    public function testTheMenuLinksToThePhotoLibrary(): void
    {
        self::assertStringContainsString('href="/admin/foto"', $this->loggedInClient()->get('/admin')->body);
    }

    // === The page ===============================================================

    public function testThePageShowsTheLimitsOfThisServerAndTheSpaceUsed(): void
    {
        $page = $this->loggedInClient()->get('/admin/foto');
        self::assertSame(200, $page->status);
        $body = $page->body;

        self::assertStringContainsString('enctype="multipart/form-data"', $body);
        self::assertStringContainsString('name="_csrf"', $body);
        self::assertStringContainsString('<label for="f-photo">', $body);
        self::assertStringContainsString('accept="image/jpeg,image/png,image/webp"', $body);
        self::assertStringContainsString('Spazio usato dalle foto', $body);
        self::assertStringContainsString('su 1,5 GB', $body);
        self::assertStringContainsString('Peso massimo di una foto', $body);
        self::assertStringContainsString((string) ini_get('upload_max_filesize'), $body);
        self::assertStringContainsString((string) ini_get('post_max_size'), $body);
        self::assertStringContainsString((string) ini_get('memory_limit'), $body);
        self::assertMatchesRegularExpression('/[\d,]+ megapixel/', $body);
        self::assertStringContainsString('Il file originale non viene conservato', $body);
        self::assertStringContainsString('Più compatibile', $body, 'tells iPhone users what to do');
        self::assertStringContainsString('Non c\'è ancora nessuna foto', $body);
        self::assertStringNotContainsString('<script', $body);
        foreach (['alt_it', 'alt_en', 'credit', 'provenance'] as $field) {
            self::assertStringContainsString('name="' . $field . '"', $body);
        }
        self::assertStringContainsString('Se lo lasci vuoto', $body);
    }

    // === Uploading ==============================================================

    public function testAPhotoIsUploadedListedAndServed(): void
    {
        $client = $this->loggedInClient();
        $response = $this->upload($client, $this->fx->jpegWithExif(1, 'GPSLatitude=45.12 Model=iPhone', 2000, 1500), [], '../IMG_0001.jpg');

        self::assertSame(303, $response->status, $response->body);
        self::assertSame('/admin/foto', parse_url((string) $response->location(), PHP_URL_PATH));

        $rows = $this->rows();
        self::assertCount(1, $rows);
        $row = $rows[0];
        $key = (string) $row['file_key'];
        self::assertFileExists(MediaPaths::master($key));
        self::assertFileExists(MediaPaths::variant($key, 800, 'jpg'));

        $page = $client->get('/admin/foto');
        self::assertStringContainsString('Foto caricata (2000×1500 pixel)', $page->body);
        self::assertStringContainsString('Soggiorno con camino acceso', $page->body);
        self::assertStringContainsString('2000×1500 px', $page->body);
        self::assertMatchesRegularExpression('#<img src="/media/' . substr($key, 0, 2) . '/' . $key . '-1600\.jpg\?v=\d+"#', $page->body);
        self::assertStringContainsString('type="image/webp"', $page->body);
        self::assertStringContainsString('alt="Soggiorno con camino acceso"', $page->body);
        self::assertStringContainsString('width="1600" height="1200"', $page->body, 'the size is declared: no layout shift');
        self::assertStringNotContainsString('IMG_0001', $page->body, 'the file name is never shown');

        // The variants are plain files that the web server hands out, without metadata.
        $jpg = $this->client()->get(MediaPaths::variantUrlPath($key, 800, 'jpg'));
        self::assertSame(200, $jpg->status);
        self::assertStringStartsWith('image/jpeg', (string) $jpg->header('Content-Type'));
        self::assertStringStartsWith("\xFF\xD8", $jpg->body);
        self::assertStringNotContainsString('GPSLatitude', $jpg->body);
        self::assertStringNotContainsString('iPhone', $jpg->body);
        $webp = $this->client()->get(MediaPaths::variantUrlPath($key, 800, 'webp'));
        self::assertSame(200, $webp->status);
        self::assertStringStartsWith('RIFF', $webp->body);

        // The master is NOT reachable from the web.
        self::assertSame(404, $this->client()->get('/media/' . $key . '.jpg')->status);
        self::assertSame(404, $this->client()->get('/storage/media/' . $key . '.jpg')->status);
    }

    public function testADuplicateIsAllowedButFlagged(): void
    {
        $client = $this->loggedInClient();
        $path = $this->fx->jpeg(900, 600);
        $this->upload($client, $path);
        $second = $this->upload($client, $path);
        self::assertSame(303, $second->status);
        $page = $client->get('/admin/foto');
        self::assertStringContainsString('questa foto è già presente nella libreria', $page->body);
        self::assertCount(2, $this->rows());
    }

    public function testUnusableFilesShowAMessageAndKeepWhatWasTyped(): void
    {
        $client = $this->loggedInClient();

        $heic = $this->upload($client, $this->fx->heic(), ['alt_it' => 'Foto della piscina al tramonto'], 'IMG_9999.HEIC', 'image/heic');
        self::assertSame(422, $heic->status);
        self::assertStringContainsString('Impostazioni › Fotocamera › Formati', $heic->body);
        self::assertStringContainsString('role="alert"', $heic->body);
        self::assertStringContainsString('value="Foto della piscina al tramonto"', $heic->body, 'the description is kept');
        self::assertStringContainsString('aria-invalid="true"', $heic->body);
        self::assertStringContainsString('href="#f-photo"', $heic->body);
        self::assertStringNotContainsString('IMG_9999', $heic->body, 'the file name is not repeated');

        $php = $this->upload($client, $this->fx->phpPretendingToBeAJpeg(), [], 'shell.jpg', 'image/jpeg');
        self::assertSame(422, $php->status);
        self::assertStringContainsString('non è una fotografia', $php->body);

        $bomb = $this->upload($client, $this->fx->pngBomb(), [], 'big.png', 'image/png');
        self::assertSame(422, $bomb->status);
        self::assertStringContainsString('megapixel', $bomb->body);

        foreach ([$heic, $php, $bomb] as $response) {
            foreach (['SQLSTATE', 'Stack trace', '/var/www', '.php on line', 'Fatal error', 'Warning:'] as $leak) {
                self::assertStringNotContainsString($leak, $response->body);
            }
        }
        self::assertSame([], $this->rows());
        self::assertSame([], glob(MediaPaths::storageRoot() . '/*.jpg') ?: []);
        self::assertSame([], glob(MediaPaths::scratchRoot() . '/*') ?: []);
    }

    public function testWithoutAFileOrWithBadDescriptionsTheErrorsAreNextToTheFields(): void
    {
        $client = $this->loggedInClient();
        $token = $this->tokenFor($client, '/admin/foto');

        $none = $client->post('/admin/foto', ['_csrf' => $token, 'alt_it' => 'Una descrizione vera', 'provenance' => '1']);
        self::assertSame(422, $none->status);
        self::assertStringContainsString('Scegli una fotografia', $none->body);

        $bad = $this->upload($client, $this->fx->jpeg(), ['alt_it' => 'IMG_1234', 'alt_en' => 'x', 'provenance' => '', 'credit' => str_repeat('a', 151)]);
        self::assertSame(422, $bad->status);
        self::assertStringContainsString('Foto non caricata', $bad->body);
        self::assertStringContainsString('non il nome del file', $bad->body);
        self::assertStringContainsString('da 5 a 150 caratteri', $bad->body);
        self::assertStringContainsString('Conferma che la foto è tua', $bad->body);
        self::assertStringContainsString('massimo 150 caratteri', $bad->body);
        self::assertMatchesRegularExpression('/id="f-alt_it"[^>]*aria-describedby="[^"]*err-alt_it/', $bad->body);
        self::assertStringContainsString('value="IMG_1234"', $bad->body);
        self::assertSame([], $this->rows());
    }

    public function testADescriptionWithHtmlIsShownAsText(): void
    {
        $client = $this->loggedInClient();
        $this->upload($client, $this->fx->jpeg(), ['alt_it' => '<script>alert(1)</script> Veduta', 'credit' => '"><img src=x onerror=alert(1)>']);
        $page = $client->get('/admin/foto');
        self::assertStringNotContainsString('<script>alert', $page->body);
        self::assertStringNotContainsString('<img src=x', $page->body);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; Veduta', $page->body);
        $edit = $client->get('/admin/foto/' . $this->rows()[0]['id']);
        self::assertStringNotContainsString('<script>alert', $edit->body);
    }

    // === Size of the request ====================================================

    public function testAFileBetweenTheCeilingAndTheRouteLimitIsRefusedWithAMessage(): void
    {
        $client = $this->loggedInClient();
        $big = $this->fx->write('eleven.jpg', "\xFF\xD8\xFF" . str_repeat('A', 11 * 1024 * 1024));
        $response = $this->upload($client, $big);
        self::assertSame(422, $response->status);
        self::assertStringContainsString('troppo grande', $response->body);
        self::assertStringContainsString('10 MB', $response->body);
        self::assertSame([], $this->rows());
    }

    public function testARequestOverTheUploadRouteLimitIsRefusedWith413(): void
    {
        $client = $this->loggedInClient();
        $huge = $this->fx->write('huge.bin', str_repeat('A', 13 * 1024 * 1024));
        $token = $this->tokenFor($client, '/admin/foto');
        $response = $client->postMultipart('/admin/foto', ['_csrf' => $token, 'alt_it' => 'Una descrizione', 'provenance' => '1'], ['photo' => ['path' => $huge, 'filename' => 'huge.jpg']]);
        self::assertSame(413, $response->status);
        self::assertStringContainsString('troppo grande', $response->body);
        self::assertSame([], $this->rows());
    }

    public function testEveryOtherRouteStillRefusesMoreThanOneMegabyte(): void
    {
        $client = $this->loggedInClient();
        $token = $this->tokenFor($client, '/admin/account');
        self::assertSame(413, $client->post('/admin/account/password', ['_csrf' => $token, 'current_password' => str_repeat('a', 2 * 1024 * 1024)])->status);
        self::assertSame(413, $client->post('/admin/impostazioni', ['_csrf' => $token, 'company_name' => str_repeat('a', 2 * 1024 * 1024)])->status);
        self::assertSame(413, $this->client()->post('/richiedi-disponibilita', ['x' => str_repeat('a', 2 * 1024 * 1024)])->status);
        self::assertSame(413, $client->post('/admin/foto/1', ['_csrf' => $token, 'alt_it' => str_repeat('a', 2 * 1024 * 1024)])->status, 'only POST /admin/foto itself is larger');
    }

    public function testTooManyUploadsInAnHourAreRefused(): void
    {
        $client = $this->loggedInClient();
        $token = $this->tokenFor($client, '/admin/foto');
        $statuses = [];
        for ($i = 0; $i < 31; $i++) {
            $statuses[] = $client->post('/admin/foto', ['_csrf' => $token, 'alt_it' => 'Una descrizione vera', 'provenance' => '1'])->status;
        }
        self::assertSame(422, $statuses[29], 'the 30th attempt still gets the normal answer');
        self::assertSame(429, $statuses[30], 'the 31st is refused');
    }

    // === Editing ================================================================

    public function testADescriptionCanBeEditedAndTwoTabsAreHandled(): void
    {
        $client = $this->loggedInClient();
        $this->upload($client, $this->fx->jpeg());
        $id = (int) $this->rows()[0]['id'];

        $firstTab = $client->get('/admin/foto/' . $id);
        $secondTab = $client->get('/admin/foto/' . $id);
        self::assertSame(200, $firstTab->status);
        self::assertStringContainsString('name="_version" value="1"', $firstTab->body);
        self::assertStringContainsString('value="Soggiorno con camino acceso"', $firstTab->body);

        $saved = $client->post('/admin/foto/' . $id, ['alt_it' => 'Il camino del soggiorno', 'alt_en' => '', 'credit' => 'Mario Rossi'] + $this->hiddenFields($firstTab->body));
        self::assertSame(303, $saved->status);
        self::assertSame('Il camino del soggiorno', $this->rows()[0]['alt_it']);

        $refused = $client->post('/admin/foto/' . $id, ['alt_it' => 'Scritto nella seconda scheda', 'alt_en' => '', 'credit' => ''] + $this->hiddenFields($secondTab->body));
        self::assertSame(409, $refused->status);
        self::assertStringContainsString('Qualcun altro ha modificato questa foto', $refused->body);
        self::assertStringContainsString('value="Scritto nella seconda scheda"', $refused->body);
        self::assertSame('Il camino del soggiorno', $this->rows()[0]['alt_it'], 'the first save is kept');

        $generic = $client->post('/admin/foto/' . $id, ['alt_it' => 'foto', 'alt_en' => '', 'credit' => ''] + $this->hiddenFields($client->get('/admin/foto/' . $id)->body));
        self::assertSame(422, $generic->status);
        self::assertStringContainsString('non il nome del file', $generic->body);
    }

    public function testUnknownPhotosAreNotFound(): void
    {
        $client = $this->loggedInClient();
        $token = $this->tokenFor($client, '/admin/foto');
        foreach (['/admin/foto/999999', '/admin/foto/abc', '/admin/foto/0', '/admin/foto/999999/elimina'] as $path) {
            self::assertSame(404, $client->get($path)->status, "GET $path");
        }
        foreach (['/admin/foto/999999', '/admin/foto/999999/rigenera', '/admin/foto/999999/elimina', '/admin/foto/abc/elimina'] as $path) {
            self::assertSame(404, $client->post($path, ['_csrf' => $token])->status, "POST $path");
        }
    }

    // === Variants and deleting ==================================================

    public function testVariantsCanBeRebuiltFromThePage(): void
    {
        $client = $this->loggedInClient();
        $this->upload($client, $this->fx->jpeg(1000, 700));
        $row = $this->rows()[0];
        $files = MediaService::variantFiles($row);
        unlink($files[0]);
        self::assertFileDoesNotExist($files[0]);

        $token = $this->tokenFor($client, '/admin/foto');
        $response = $client->post('/admin/foto/' . $row['id'] . '/rigenera', ['_csrf' => $token]);
        self::assertSame(303, $response->status);
        self::assertFileExists($files[0]);
        self::assertStringContainsString('Versioni della foto rigenerate', $client->get('/admin/foto')->body);
    }

    public function testDeletingGoesThroughAConfirmationPage(): void
    {
        $client = $this->loggedInClient();
        $this->upload($client, $this->fx->jpeg(1000, 700));
        $row = $this->rows()[0];
        $files = [...MediaService::variantFiles($row), MediaPaths::master((string) $row['file_key'])];

        $confirm = $client->get('/admin/foto/' . $row['id'] . '/elimina');
        self::assertSame(200, $confirm->status);
        self::assertStringContainsString('Non si può annullare', $confirm->body);
        self::assertStringContainsString('Sì, elimina la foto', $confirm->body);
        self::assertCount(1, $this->rows(), 'looking at the page deletes nothing');

        $done = $client->post('/admin/foto/' . $row['id'] . '/elimina', $this->hiddenFields($confirm->body));
        self::assertSame(303, $done->status);
        self::assertSame([], $this->rows());
        foreach ($files as $file) {
            self::assertFileDoesNotExist($file);
        }
        self::assertStringContainsString('Foto eliminata', $client->get('/admin/foto')->body);
    }

    public function testEveryChangeIsInTheHistory(): void
    {
        $client = $this->loggedInClient();
        $this->upload($client, $this->fx->jpeg(1000, 700), ['credit' => 'Mario Rossi']);
        $row = $this->rows()[0];
        $token = $this->tokenFor($client, '/admin/foto');
        $client->post('/admin/foto/' . $row['id'] . '/elimina', ['_csrf' => $token]);

        $actions = $this->db->query("SELECT action FROM audit_log WHERE entity_type = 'media' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['created', 'deleted'], $actions);
        $all = (string) $this->scalar("SELECT GROUP_CONCAT(COALESCE(new_values, ''), COALESCE(old_values, '')) FROM audit_log WHERE entity_type = 'media'");
        self::assertStringNotContainsString('Mario Rossi', $all, 'the credit (maybe a person) is not copied into the history');
        self::assertStringNotContainsString('IMG_0001', $all);
        self::assertStringContainsString('Foto caricata', $client->get('/admin/storico')->body);
    }

    // === The web server never runs anything from the photo folder ===============

    public function testThePhotoFolderHtaccessIsCompatibleWithPhpFpm(): void
    {
        $htaccess = (string) file_get_contents(dirname(__DIR__, 2) . '/public/media/.htaccess');
        self::assertStringNotContainsString('php_flag', $htaccess);
        self::assertStringNotContainsString('php_admin_flag', $htaccess);
        self::assertStringNotContainsString('php_value', $htaccess);
        self::assertStringContainsString('Options -ExecCGI -Indexes', $htaccess);
        self::assertMatchesRegularExpression('/<FilesMatch "[^"]*php\\\\d\?[^"]*phtml[^"]*phar[^"]*cgi[^"]*pl[^"]*">/', $htaccess);
        self::assertStringContainsString('Require all denied', $htaccess);
        self::assertStringContainsString('Deny from all', $htaccess, 'the fallback for old Apache');
    }

    public function testApacheDoesNotRunAScriptPlacedInThePhotoFolder(): void
    {
        $socket = @fsockopen('127.0.0.1', 80, $errno, $error, 0.5);
        if ($socket === false) {
            self::markTestSkipped('Apache is not reachable on 127.0.0.1:80 (the tests are not running in the Docker container).');
        }
        fclose($socket);

        $dir = dirname(__DIR__, 2) . '/public/media/zz';
        @mkdir($dir, 0775, true);
        $files = [];
        foreach (['evil.php', 'evil.phtml', 'evil.php5', 'evil.phar', 'evil.PHP'] as $name) {
            file_put_contents($dir . '/' . $name, '<?php echo "EXECUTED-" . "MARKER";');
            $files[] = $dir . '/' . $name;
        }
        file_put_contents($dir . '/ok.jpg', 'image');
        $files[] = $dir . '/ok.jpg';
        try {
            $apache = new HttpClient('http://127.0.0.1');
            foreach (['evil.php', 'evil.phtml', 'evil.php5', 'evil.phar', 'evil.PHP'] as $name) {
                $response = $apache->get('/media/zz/' . $name);
                self::assertSame(403, $response->status, "$name must be refused");
                self::assertStringNotContainsString('EXECUTED-MARKER', $response->body);
            }
            self::assertSame(200, $apache->get('/media/zz/ok.jpg')->status, 'images are served');
            foreach (['/media/zz/', '/media/zz', '/media'] as $directory) {
                $listing = $apache->get($directory);
                self::assertNotSame(200, $listing->status, "no directory listing at $directory");
                self::assertStringNotContainsString('ok.jpg', $listing->body);
            }
        } finally {
            foreach ($files as $file) {
                @unlink($file);
            }
            @rmdir($dir);
        }
    }
}
