<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Media\MediaPaths;
use LaVolta\Service\MediaService;
use LaVolta\Tests\Support\Http\MediaHttpTestCase;

/** Sito > Foto over real HTTP: the page, the upload and the files that end up on the web. */
final class MediaAdminTest extends MediaHttpTestCase
{
    /** The part of an admin page written by the plugin. */
    private static function screen(string $body): string
    {
        $start = strpos($body, 'class="wrap lavolta-admin"');
        self::assertNotFalse($start);
        return substr($body, $start, (int) strpos($body, 'id="wpfooter"') - $start);
    }

    // === Access =================================================================

    public function testAnonymousVisitorsAndEditorsCannotSeeOrUploadPhotos(): void
    {
        $file = ['photo' => ['path' => $this->fx->jpeg(), 'filename' => 'a.jpg']];
        $client = $this->client();

        self::assertSame(302, $client->get(self::adminPath(self::PHOTOS))->status);
        $post = $client->postMultipart(self::adminPath(self::PHOTOS), ['lavolta_form' => 'media_upload', 'alt_it' => 'Una descrizione'], $file);
        self::assertSame(302, $post->status);
        self::assertStringContainsString('/wp-login.php', (string) $post->location());
        self::assertSame(403, $this->editorClient()->postMultipart(self::adminPath(self::PHOTOS), ['lavolta_form' => 'media_upload'], $file)->status);
        self::assertSame([], $this->photos());
        self::assertSame([], $this->masterFiles());
    }

    public function testAnUploadWithoutItsNonceOrFromAnotherSiteIsRefused(): void
    {
        $file = ['photo' => ['path' => $this->fx->jpeg(), 'filename' => 'a.jpg']];
        $fields = ['lavolta_form' => 'media_upload', 'alt_it' => 'Una descrizione', 'provenance' => '1'];
        $form = $this->form($this->admin, self::adminPath(self::PHOTOS), 'lavolta_form', 'media_upload');

        self::assertSame(403, $this->admin->postMultipart($form->action, $fields, $file)->status, 'no nonce');
        self::assertSame(403, $this->admin->postMultipart($form->action . '&_lavolta_nonce=' . $form->fields['_lavolta_nonce'], $fields, $file)->status, 'nonce in the address');
        self::assertSame(403, $this->admin->postMultipart($form->action, $fields + $form->fields, $file, ['Origin' => 'https://altrove.example'])->status);
        self::assertSame([], $this->photos());
        self::assertSame([], $this->publicFiles());
    }

    public function testEveryPhotoActionNeedsLoginAndANonce(): void
    {
        $id = (int) $this->uploadedPhoto()['id'];
        $before = $this->snapshot();

        foreach (['media_update', 'media_regenerate', 'media_delete'] as $action) {
            $path = self::adminPath(self::PHOTOS, "&id=$id");
            self::assertSame(403, $this->admin->post($path, ['lavolta_form' => $action, 'alt_it' => 'Un altro testo'])->status, "$action without nonce");
            self::assertSame(302, $this->client()->post($path, ['lavolta_form' => $action])->status, "$action anonymous");
        }
        $this->assertDatabaseUnchanged($before, 'nothing was changed');
    }

    public function testTheMenuLinksToThePhotoLibrary(): void
    {
        self::assertStringContainsString("admin.php?page=lavolta-foto'", $this->admin->get(self::adminPath('lavolta'))->body);
    }

    // === The page ===============================================================

    public function testThePageShowsTheLimitsOfThisServerAndTheSpaceUsed(): void
    {
        $page = $this->photoPage();
        self::assertSame(200, $page->status);
        $body = self::screen($page->body);

        self::assertStringContainsString('enctype="multipart/form-data"', $body);
        self::assertStringContainsString('name="_lavolta_nonce"', $body);
        self::assertStringContainsString('<label for="f-photo">', $body);
        self::assertStringContainsString('accept="image/jpeg,image/png,image/webp"', $body);
        self::assertStringContainsString('Spazio usato dalle foto', $body);
        self::assertStringContainsString('su 1,5 GB', $body);
        self::assertStringContainsString('Peso massimo di una foto', $body);
        self::assertStringContainsString('il server consente 12M per file e 13M per invio', $body);
        self::assertMatchesRegularExpression('/memoria del server: \d+M/', $body);
        self::assertMatchesRegularExpression('/[\d,]+ megapixel/', $body);
        self::assertStringContainsString('Il file originale non viene conservato', $body);
        self::assertStringContainsString('Più compatibile', $body, 'tells iPhone users what to do');
        self::assertStringContainsString('Non c&#039;è ancora nessuna foto', $body);
        self::assertStringNotContainsString('<script', $body);
        foreach (['alt_it', 'alt_en', 'credit', 'provenance'] as $field) {
            self::assertStringContainsString('name="' . $field . '"', $body);
        }
        self::assertStringContainsString('Se lo lasci vuoto', $body);
    }

    // === Uploading ==============================================================

    public function testAPhotoIsUploadedListedAndServed(): void
    {
        $response = $this->upload($this->fx->jpegWithExif(1, 'GPSLatitude=45.12 Model=iPhone', 2000, 1500), [], '../IMG_0001.jpg');

        self::assertSame(303, $response->status, $response->body);
        self::assertStringContainsString('page=lavolta-foto', (string) $response->location());

        $rows = $this->photos();
        self::assertCount(1, $rows);
        $key = (string) $rows[0]['file_key'];
        self::assertFileExists(MediaPaths::master($key));
        self::assertFileExists(MediaPaths::variant($key, 800, 'jpg'));
        self::assertSame(self::PUBLIC_DIR . '/' . substr($key, 0, 2) . "/$key-800.jpg", MediaPaths::variant($key, 800, 'jpg'));

        $page = $this->photoPage();
        self::assertStringContainsString('Foto caricata (2000×1500 pixel)', $page->body);
        self::assertStringContainsString('Soggiorno con camino acceso', $page->body);
        self::assertStringContainsString('2000×1500 px', $page->body);
        self::assertMatchesRegularExpression('#<img src="' . self::PUBLIC_URL . '/' . substr($key, 0, 2) . '/' . $key . '-1600\.jpg\?v=\d+"#', $page->body);
        self::assertStringContainsString('type="image/webp"', $page->body);
        self::assertStringContainsString('alt="Soggiorno con camino acceso"', $page->body);
        self::assertStringContainsString('width="1600" height="1200"', $page->body, 'the size is declared: no layout shift');
        self::assertStringNotContainsString('IMG_0001', self::screen($page->body), 'the file name is never shown');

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
        self::assertSame(403, $this->client()->get("/wp-content/lavolta-storage/media/$key.jpg")->status);
        self::assertNotSame(200, $this->client()->get(self::PUBLIC_URL . '/' . substr($key, 0, 2) . "/$key.jpg")->status);

        // And there is one attachment, the mirror of the row: the largest variant, no sub-sizes of WordPress.
        self::assertSame(1, $this->attachments());
        $attachment = (int) $rows[0]['attachment_id'];
        self::assertSame('Soggiorno con camino acceso', $this->scalar('SELECT post_title FROM {{_}}posts WHERE ID = ?', [$attachment]));
        self::assertSame('lavolta/' . substr($key, 0, 2) . "/$key-1600.jpg", $this->scalar("SELECT meta_value FROM {{_}}postmeta WHERE post_id = ? AND meta_key = '_wp_attached_file'", [$attachment]));
        self::assertCount(8, $this->publicFiles(), '4 widths in two formats and nothing else');
    }

    public function testADuplicateIsAllowedButFlagged(): void
    {
        $path = $this->fx->jpeg(900, 600);
        $this->upload($path);
        self::assertSame(303, $this->upload($path)->status);

        self::assertStringContainsString('questa foto è già presente nella libreria', $this->photoPage()->body);
        self::assertCount(2, $this->photos());
    }

    public function testUnusableFilesShowAMessageAndKeepWhatWasTyped(): void
    {
        $heic = $this->upload($this->fx->heic(), ['alt_it' => 'Foto della piscina al tramonto'], 'IMG_9999.HEIC', 'image/heic');
        self::assertSame(422, $heic->status);
        self::assertStringContainsString('Impostazioni › Fotocamera › Formati', $heic->body);
        self::assertStringContainsString('role="alert"', $heic->body);
        self::assertStringContainsString('value="Foto della piscina al tramonto"', $heic->body, 'the description is kept');
        self::assertStringContainsString('aria-invalid="true"', $heic->body);
        self::assertStringContainsString('href="#f-photo"', $heic->body);
        self::assertStringNotContainsString('IMG_9999', $heic->body, 'the file name is not repeated');

        $php = $this->upload($this->fx->phpPretendingToBeAJpeg(), [], 'shell.jpg');
        self::assertSame(422, $php->status);
        self::assertStringContainsString('non è una fotografia', $php->body);

        $bomb = $this->upload($this->fx->pngBomb(), [], 'big.png', 'image/png');
        self::assertSame(422, $bomb->status);
        self::assertStringContainsString('megapixel', $bomb->body);

        foreach ([$heic, $php, $bomb] as $response) {
            foreach (['SQLSTATE', 'Stack trace', '/var/www', '.php on line', 'Fatal error', 'Warning:'] as $leak) {
                self::assertStringNotContainsString($leak, self::screen($response->body));
            }
        }
        self::assertSame([], $this->photos());
        self::assertSame([], $this->masterFiles());
        self::assertSame(0, $this->attachments());
    }

    public function testWithoutAFileOrWithBadDescriptionsTheErrorsAreNextToTheFields(): void
    {
        $form = $this->form($this->admin, self::adminPath(self::PHOTOS), 'lavolta_form', 'media_upload');
        $none = $this->submit($this->admin, $form, ['alt_it' => 'Una descrizione vera', 'provenance' => '1']);
        self::assertSame(422, $none->status);
        self::assertStringContainsString('Scegli una fotografia', $none->body);

        $bad = $this->upload($this->fx->jpeg(), ['alt_it' => 'IMG_1234', 'alt_en' => 'x', 'provenance' => '', 'credit' => str_repeat('a', 151)]);
        self::assertSame(422, $bad->status);
        self::assertStringContainsString('Foto non caricata', $bad->body);
        self::assertStringContainsString('non il nome del file', $bad->body);
        self::assertStringContainsString('da 5 a 150 caratteri', $bad->body);
        self::assertStringContainsString('Conferma che la foto è tua', $bad->body);
        self::assertStringContainsString('massimo 150 caratteri', $bad->body);
        self::assertMatchesRegularExpression('/id="f-alt_it"[^>]*aria-describedby="[^"]*err-alt_it/', $bad->body);
        self::assertStringContainsString('value="IMG_1234"', $bad->body);
        self::assertSame([], $this->photos());
    }

    public function testADescriptionWithHtmlIsShownAsText(): void
    {
        self::assertSame(303, $this->upload($this->fx->jpeg(), ['alt_it' => '<script>alert(1)</script> Veduta', 'credit' => '"><img src=x onerror=alert(1)>'])->status);
        $page = $this->photoPage();
        self::assertStringNotContainsString('<script>alert', $page->body);
        self::assertStringNotContainsString('<img src=x', $page->body);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt; Veduta', $page->body);
        self::assertStringNotContainsString('<script>alert', $this->photoPage('&id=' . $this->photos()[0]['id'])->body);
    }

    // === Size of the request ====================================================

    public function testAFileBetweenTheCeilingAndTheServerLimitIsRefusedWithAMessage(): void
    {
        $big = $this->fx->write('eleven.jpg', "\xFF\xD8\xFF" . str_repeat('A', 11 * 1024 * 1024));
        $response = $this->upload($big);
        self::assertSame(422, $response->status);
        self::assertStringContainsString('troppo grande', $response->body);
        self::assertStringContainsString('10 MB', $response->body);
        self::assertSame([], $this->photos());
    }

    public function testARequestOverPostMaxSizeSaysTheLimitInsteadOfRefusingTheNonce(): void
    {
        $response = $this->upload($this->fx->write('huge.bin', str_repeat('A', 14 * 1024 * 1024)), [], 'huge.jpg');

        self::assertSame(413, $response->status);
        self::assertStringContainsString('più grande di quanto questo server accetti (massimo 10 MB)', $response->body);
        self::assertStringNotContainsString('Richiesta non accettata', $response->body);
        self::assertSame([], $this->photos());
    }

    public function testTooManyUploadsInAnHourAreRefused(): void
    {
        $form = $this->form($this->admin, self::adminPath(self::PHOTOS), 'lavolta_form', 'media_upload');
        $statuses = [];
        for ($i = 0; $i < 31; $i++) {
            $statuses[] = $this->submit($this->admin, $form, ['alt_it' => 'Una descrizione vera', 'provenance' => '1'])->status;
        }
        self::assertSame(422, $statuses[29], 'the 30th attempt still gets the normal answer');
        self::assertSame(429, $statuses[30], 'the 31st is refused');
    }

    // === Editing ================================================================

    public function testADescriptionCanBeEditedAndTwoTabsAreHandled(): void
    {
        $row = $this->uploadedPhoto();
        $id = (int) $row['id'];
        $path = self::adminPath(self::PHOTOS, "&id=$id");

        $firstTab = $this->form($this->admin, $path, 'lavolta_form', 'media_update');
        $secondTab = $this->form($this->admin, $path, 'lavolta_form', 'media_update');
        self::assertSame('1', $firstTab->fields['_version']);
        self::assertSame('Soggiorno con camino acceso', $firstTab->fields['alt_it']);

        $saved = $this->submit($this->admin, $firstTab, ['alt_it' => 'Il camino del soggiorno', 'alt_en' => '', 'credit' => 'Mario Rossi']);
        self::assertSame(303, $saved->status);
        self::assertSame('Il camino del soggiorno', $this->photos()[0]['alt_it']);
        self::assertSame('Il camino del soggiorno', $this->scalar('SELECT post_title FROM {{_}}posts WHERE ID = ?', [$row['attachment_id']]), 'the attachment follows');

        $refused = $this->submit($this->admin, $secondTab, ['alt_it' => 'Scritto nella seconda scheda', 'alt_en' => '', 'credit' => '']);
        self::assertSame(409, $refused->status);
        self::assertStringContainsString('Qualcun altro ha modificato questa foto', $refused->body);
        self::assertStringContainsString('value="Scritto nella seconda scheda"', $refused->body);
        self::assertSame('Il camino del soggiorno', $this->photos()[0]['alt_it'], 'the first save is kept');

        $generic = $this->submit($this->admin, $this->form($this->admin, $path, 'lavolta_form', 'media_update'), ['alt_it' => 'foto', 'alt_en' => '', 'credit' => '']);
        self::assertSame(422, $generic->status);
        self::assertStringContainsString('non il nome del file', $generic->body);
    }

    public function testUnknownPhotosAreNotFound(): void
    {
        foreach (['&id=999999', '&id=abc', '&id=0', '&id=999999&view=elimina'] as $query) {
            self::assertSame(404, $this->photoPage($query)->status, "GET $query");
        }
        // Forms opened before the photograph was deleted elsewhere.
        $id = (int) $this->uploadedPhoto()['id'];
        $path = self::adminPath(self::PHOTOS, "&id=$id");
        $forms = [
            $this->form($this->admin, $path, 'lavolta_form', 'media_update'),
            $this->form($this->admin, self::adminPath(self::PHOTOS), 'lavolta_form', 'media_regenerate'),
            $this->deleteForm($id),
        ];
        self::assertSame(303, $this->submit($this->admin, $this->deleteForm($id), [])->status);
        foreach ($forms as $form) {
            self::assertSame(404, $this->submit($this->admin, $form, [])->status, $form->fields['lavolta_form']);
        }
    }

    // === Variants and deleting ==================================================

    public function testVariantsCanBeRebuiltFromThePage(): void
    {
        $files = MediaService::variantFiles($this->uploadedPhoto());
        unlink($files[0]);
        self::assertFileDoesNotExist($files[0]);

        $form = $this->form($this->admin, self::adminPath(self::PHOTOS), 'lavolta_form', 'media_regenerate');
        self::assertSame(303, $this->submit($this->admin, $form, [])->status);
        self::assertFileExists($files[0]);
        self::assertStringContainsString('Versioni della foto rigenerate', $this->photoPage()->body);
    }

    public function testDeletingGoesThroughAConfirmationPage(): void
    {
        $row = $this->uploadedPhoto();
        $files = [...MediaService::variantFiles($row), MediaPaths::master((string) $row['file_key'])];

        $confirm = $this->photoPage('&id=' . $row['id'] . '&view=elimina');
        self::assertSame(200, $confirm->status);
        self::assertStringContainsString('Non si può annullare', $confirm->body);
        self::assertStringContainsString('Sì, elimina la foto', $confirm->body);
        self::assertCount(1, $this->photos(), 'looking at the page deletes nothing');

        self::assertSame(303, $this->submit($this->admin, $this->deleteForm((int) $row['id']), [])->status);
        self::assertSame([], $this->photos());
        self::assertSame(0, $this->attachments(), 'the attachment goes with the photograph');
        clearstatcache();
        foreach ($files as $file) {
            self::assertFileDoesNotExist($file);
        }
        self::assertStringContainsString('Foto eliminata', $this->photoPage()->body);
    }

    public function testEveryChangeIsInTheHistory(): void
    {
        $this->upload($this->fx->jpeg(1000, 700), ['credit' => 'Mario Rossi']);
        self::assertSame(303, $this->submit($this->admin, $this->deleteForm((int) $this->photos()[0]['id']), [])->status);

        $actions = $this->db->query("SELECT action FROM {{audit_log}} WHERE entity_type = 'media' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertSame(['created', 'deleted'], $actions);
        $all = (string) $this->scalar("SELECT GROUP_CONCAT(COALESCE(new_values, ''), COALESCE(old_values, '')) FROM {{audit_log}} WHERE entity_type = 'media'");
        self::assertStringNotContainsString('Mario Rossi', $all, 'the credit (maybe a person) is not copied into the history');
        self::assertStringNotContainsString('IMG_0001', $all);
        self::assertStringContainsString('Foto caricata', $this->admin->get(self::adminPath('lavolta-storico'))->body);
    }
}
