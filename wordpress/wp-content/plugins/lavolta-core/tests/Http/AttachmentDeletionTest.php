<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Media\MediaPaths;
use LaVolta\Service\MediaService;
use LaVolta\Tests\Support\Http\HttpResponse;
use LaVolta\Tests\Support\Http\MediaHttpTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/** A photograph and its attachment live and die together, and a photograph in use stays. */
final class AttachmentDeletionTest extends MediaHttpTestCase
{
    /** "Delete permanently" of the media library, through the REST API. */
    private function deleteAttachment(int $attachment): HttpResponse
    {
        return $this->admin->send('DELETE', "/wp-json/wp/v2/media/$attachment?force=true", null, ['X-WP-Nonce' => $this->restNonce($this->admin)]);
    }

    /** @param array<string, mixed> $row */
    private function assertStillThere(array $row): void
    {
        clearstatcache();
        self::assertCount(1, $this->photos());
        self::assertSame(1, $this->attachments());
        self::assertFileExists(MediaPaths::master((string) $row['file_key']));
        foreach (MediaService::variantFiles($row) as $file) {
            self::assertFileExists($file);
        }
    }

    private function assertGone(): void
    {
        clearstatcache();
        self::assertSame([], $this->photos());
        self::assertSame(0, $this->attachments());
        self::assertSame([], $this->publicFiles());
        self::assertSame([], $this->masterFiles());
    }

    public function testAnUnusedPhotographDeletedFromTheMediaLibraryGoesCompletely(): void
    {
        $row = $this->uploadedPhoto();

        $response = $this->deleteAttachment((int) $row['attachment_id']);

        self::assertSame(200, $response->status, $response->body);
        $this->assertGone();
        self::assertSame(1, $this->audit('media', 'deleted'));
    }

    /** @return array<string, array{string, string}> */
    public static function uses(): array
    {
        return [
            'gallery of an apartment' => ['gallery', 'Appartamento Margherita'],
            'section of a page' => ['section', 'sezione'],
            'main photo of a page' => ['hero', 'Pagina Home (foto principale)'],
            'featured image' => ['featured', '(foto principale)'],
            'image block' => ['block', 'Pagina '],
        ];
    }

    #[DataProvider('uses')]
    public function testAPhotographInUseStaysWhereverItIsDeletedFrom(string $use, string $place): void
    {
        $row = $this->uploadedPhoto();
        $id = (int) $row['id'];
        $attachment = (int) $row['attachment_id'];
        $form = $this->deleteForm($id); // opened before the photograph was used
        $page = (int) $this->scalar("SELECT post_id FROM {{_}}postmeta WHERE meta_key = '_lavolta_page_key' AND meta_value = 'around' ORDER BY post_id LIMIT 1");
        $content = (string) $this->scalar('SELECT post_content FROM {{_}}posts WHERE ID = ?', [$page]);

        try {
            match ($use) {
                'gallery' => $this->db->prepare('INSERT INTO {{apartment_photos}} (apartment_id, media_id, sort_order) VALUES (?, ?, 10)')->execute([$this->apartmentId(), $id]),
                'section' => $this->db->exec("UPDATE {{page_sections}} SET media_id = $id ORDER BY id LIMIT 1"),
                'hero' => $this->db->exec("UPDATE {{pages}} SET hero_media_id = $id WHERE page_key = 'home'"),
                'featured' => $this->db->prepare("INSERT INTO {{_}}postmeta (post_id, meta_key, meta_value) VALUES (?, '_thumbnail_id', ?)")->execute([$page, $attachment]),
                'block' => $this->db->prepare('UPDATE {{_}}posts SET post_content = ? WHERE ID = ?')->execute([
                    "<!-- wp:group --><div class=\"wp-block-group\"><!-- wp:image {\"id\":$attachment} --><figure class=\"wp-block-image\"><img/></figure><!-- /wp:image --></div><!-- /wp:group -->", $page,
                ]),
            };

            $library = $this->deleteAttachment($attachment);
            self::assertGreaterThanOrEqual(400, $library->status, $library->body);
            $this->assertStillThere($row);

            $confirm = $this->photoPage("&id=$id&view=elimina")->body;
            self::assertStringContainsString('Questa foto è in uso (', $confirm);
            self::assertStringContainsString($place, $confirm);
            self::assertStringNotContainsString('Sì, elimina la foto', $confirm);

            self::assertSame(303, $this->submit($this->admin, $form, [])->status);
            self::assertStringContainsString('toglila da lì prima di eliminarla', $this->photoPage()->body);
            $this->assertStillThere($row);
        } finally {
            $this->db->exec("DELETE FROM {{_}}postmeta WHERE meta_key = '_thumbnail_id'");
            $this->db->prepare('UPDATE {{_}}posts SET post_content = ? WHERE ID = ?')->execute([$content, $page]);
        }
    }

    public function testDoctorReportsAPhotographWithoutAttachmentAndAnAttachmentWithoutPhotograph(): void
    {
        $row = $this->uploadedPhoto();
        [$code, $output] = $this->wpResult('lavolta', 'doctor');
        self::assertSame(0, $code, $output);

        $attachment = (int) $row['attachment_id'];
        $this->db->exec('UPDATE {{media}} SET attachment_id = NULL');

        [$code, $output] = $this->wpResult('lavolta', 'doctor');
        self::assertSame(1, $code, $output);
        self::assertStringContainsString('foto n. ' . $row['id'], $output);
        self::assertStringContainsString('allegato n. ' . $attachment, $output);
    }

    public function testAnUploadWhoseAttachmentCannotBeMadeLeavesNothingBehind(): void
    {
        $path = $this->fx->jpeg(900, 600);
        $code = 'add_filter("wp_insert_post_empty_content", "__return_true");
            try {
                (new LaVolta\Wp\Media\Library())->upload(
                    ["name" => "a.jpg", "tmp_name" => ' . var_export($path, true) . ', "error" => 0, "size" => 1],
                    ["alt_it" => "Una descrizione vera", "provenance" => "1"]
                );
                echo "uploaded";
            } catch (LaVolta\Media\MediaException $e) {
                echo "refused:", $e->reason();
            }';

        $output = $this->wp('eval', $code);

        self::assertStringContainsString('refused:write_failed', $output);
        $this->assertGone();
        self::assertStringContainsString('Attachment of a photograph not created', self::pluginLog());
    }
}
