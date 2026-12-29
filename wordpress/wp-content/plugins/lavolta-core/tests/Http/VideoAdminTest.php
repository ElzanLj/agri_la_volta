<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpClient;
use LaVolta\Tests\Support\Http\HttpResponse;
use LaVolta\Tests\Support\Http\PageEditingHttpTestCase;
use LaVolta\Tests\Support\Mp4Fixtures;

/** Videos from Sito > Foto: only the cleaned copy, served as a video, shown on the home page when chosen. */
final class VideoAdminTest extends PageEditingHttpTestCase
{
    /** @var list<string> */
    private array $temporary = [];

    protected function tearDown(): void
    {
        $this->db->exec("DELETE FROM {{_}}postmeta WHERE meta_key IN ('_lavolta_video_bg', '_lavolta_video_full')");
        $this->db->exec('DELETE FROM {{videos}}');
        array_map('unlink', $this->temporary);
        parent::tearDown(); // removes the folders of the public files
    }

    /** @param array<string, string> $over */
    private function uploadVideo(string $bytes, array $over = [], ?HttpClient $client = null): HttpResponse
    {
        $client ??= $this->admin;
        $file = (string) tempnam(sys_get_temp_dir(), 'mp4');
        file_put_contents($file, $bytes);
        $this->temporary[] = $file;
        $form = $this->form($client, self::adminPath(self::PHOTOS), 'lavolta_form', 'video_upload');
        return $client->postMultipart(
            $form->action,
            $over + ['label_it' => 'La casa dall’alto', 'label_en' => 'The house from above', 'credit' => '', 'provenance' => '1'] + $form->fields,
            ['video' => ['path' => $file, 'filename' => 'DJI_0001.mp4', 'type' => 'video/mp4']],
        );
    }

    /** @return array<string, mixed> */
    private function video(): array
    {
        return $this->db->query('SELECT * FROM {{videos}} ORDER BY id DESC LIMIT 1')->fetch() ?: [];
    }

    public function testOnlyTheCopyWithoutPositionIsKeptAndItIsServedAsAVideo(): void
    {
        $poster = $this->uploadedPhoto();
        $response = $this->uploadVideo(Mp4Fixtures::make(['position' => true]), ['poster_media_id' => (string) $poster['id']]);
        self::assertSame(303, $response->status, $response->body);

        $video = $this->video();
        self::assertSame('verified', $video['rights_status']);
        $files = array_values(array_filter($this->publicFiles(), static fn (string $f): bool => str_ends_with($f, '.mp4')));
        self::assertSame([substr($video['file_key'], 0, 2) . '/' . $video['file_key'] . '.mp4'], $files);
        $stored = (string) file_get_contents(self::PUBLIC_DIR . '/' . $files[0]);
        self::assertStringNotContainsString(Mp4Fixtures::POSITION, $stored);

        $served = $this->client()->get(self::PUBLIC_URL . '/' . $files[0]);
        self::assertSame(200, $served->status);
        self::assertSame('video/mp4', $served->headerLine('Content-Type'));
        self::assertStringContainsString('X-Content-Type-Options "nosniff"', (string) file_get_contents(self::PUBLIC_DIR . '/.htaccess'), 'sent wherever the server has mod_headers');

        // The photograph shown before the video cannot be deleted.
        $confirm = $this->photoPage('&id=' . $poster['id'] . '&view=elimina');
        self::assertStringContainsString('Video «La casa dall’alto»', html_entity_decode($confirm->body));
    }

    public function testWhatCannotBePublishedIsRefusedAndNothingIsKept(): void
    {
        $poster = $this->uploadedPhoto();
        $before = $this->publicFiles();
        foreach ([
            [Mp4Fixtures::make(['codec' => 'hvc1']), [], 'H.264'],
            [Mp4Fixtures::make(['brand' => 'qt  ']), [], '.mov'],
            [Mp4Fixtures::make(), ['provenance' => ''], 'permesso'],
            [Mp4Fixtures::make(), ['poster_media_id' => '999999'], 'non trovata'],
        ] as [$bytes, $over, $message]) {
            $response = $this->uploadVideo($bytes, $over + ['poster_media_id' => (string) $poster['id']]);
            self::assertSame(422, $response->status, $message);
            self::assertStringContainsString($message, html_entity_decode($response->body));
        }
        self::assertSame([], $this->video());
        self::assertSame($before, $this->publicFiles());
    }

    public function testWithoutNonceOrRightNothingIsUploaded(): void
    {
        $this->uploadedPhoto();
        $response = $this->admin->post(self::adminPath(self::PHOTOS), ['lavolta_form' => 'video_upload', 'label_it' => 'Senza nonce']);
        self::assertContains($response->status, [400, 403]);
        self::assertContains($this->editorClient()->get(self::adminPath(self::PHOTOS))->status, [403]);
        self::assertSame([], $this->video());
    }

    public function testTheChosenVideosAppearOnTheHomePageAndUnverifiedOnesAreReported(): void
    {
        $poster = $this->uploadedPhoto();
        self::assertSame(303, $this->uploadVideo(Mp4Fixtures::make(), ['poster_media_id' => (string) $poster['id']])->status);
        $id = (int) $this->video()['id'];
        self::assertStringNotContainsString('<video', $this->visit('/'));

        $this->saveMetaBox('home', ['_lavolta_video_bg' => (string) $id, '_lavolta_video_full' => (string) $id]);
        $home = $this->visit('/');
        self::assertMatchesRegularExpression('#<video data-background="[^"]+\.mp4" poster="[^"]+" muted loop playsinline preload="none"#', $home);
        self::assertStringNotContainsString('<video src=', $home, 'the file is asked for only by the script');
        self::assertStringContainsString('Guarda il video', $home);

        $this->db->exec("UPDATE {{videos}} SET rights_status = 'to_verify'");
        [$code, $output] = $this->wpResult('lavolta', 'doctor');
        self::assertSame(1, $code, $output);
        self::assertStringContainsString('da verificare', $output);

        $form = $this->form($this->admin, self::adminPath(self::PHOTOS, "&video=$id"), 'lavolta_form', 'video_verify');
        $unticked = array_diff_key($form->fields, ['provenance' => 0]);
        self::assertSame(422, $this->admin->post($form->action, $unticked)->status, 'the box must be ticked');
        self::assertSame(303, $this->admin->post($form->action, ['provenance' => '1'] + $form->fields)->status);
        self::assertSame('verified', $this->video()['rights_status']);
        [$code, $output] = $this->wpResult('lavolta', 'doctor');
        self::assertSame(0, $code, $output);
    }

    public function testAVideoInUseIsNotDeleted(): void
    {
        $poster = $this->uploadedPhoto();
        $this->uploadVideo(Mp4Fixtures::make(), ['poster_media_id' => (string) $poster['id']]);
        $id = (int) $this->video()['id'];
        $this->saveMetaBox('home', ['_lavolta_video_full' => (string) $id]);
        self::assertStringContainsString('in uso', $this->photoPage("&video=$id&view=elimina")->body);

        $this->saveMetaBox('home', ['_lavolta_video_full' => '']);
        $form = $this->form($this->admin, self::adminPath(self::PHOTOS, "&video=$id&view=elimina"), 'lavolta_form', 'video_delete');
        self::assertSame(303, $this->admin->post($form->action, $form->fields)->status);
        self::assertSame([], $this->video());
        self::assertSame([], array_filter($this->publicFiles(), static fn (string $f): bool => str_ends_with($f, '.mp4')));
    }

    public function testTheLoaderOfTheMockupRefusesASiteThatIsNotForDevelopment(): void
    {
        [$code, $output] = $this->wpResult('lavolta', 'dev', 'load-mockup', '--from=/tmp', '--dry-run');
        self::assertSame(1, $code, $output);
        self::assertStringContainsString('Solo su un sito di sviluppo', $output);
    }
}
