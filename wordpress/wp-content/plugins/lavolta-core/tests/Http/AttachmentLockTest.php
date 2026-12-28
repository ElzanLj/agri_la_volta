<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\MediaHttpTestCase;

/** WordPress never edits, crops or resizes the attachments of the library. */
final class AttachmentLockTest extends MediaHttpTestCase
{
    public function testTheAttachmentCannotBeEditedOrCroppedFromWordPress(): void
    {
        $row = $this->uploadedPhoto();
        $id = (int) $row['attachment_id'];
        $files = $this->publicFiles();
        $headers = ['X-WP-Nonce' => $this->restNonce($this->admin)];

        $rename = $this->admin->post("/wp-json/wp/v2/media/$id", ['title' => 'Cambiato'], $headers);
        self::assertSame(403, $rename->status, $rename->body);
        $url = json_decode($this->admin->get("/wp-json/wp/v2/media/$id", $headers)->body, true)['source_url'];
        $rotate = $this->admin->post("/wp-json/wp/v2/media/$id/edit", ['src' => $url, 'rotation' => '90'], $headers);
        self::assertContains($rotate->status, [401, 403], $rotate->body);
        self::assertNotSame(200, $this->admin->get("/wp-admin/post.php?post=$id&action=edit")->status);

        self::assertSame('Soggiorno con camino acceso', $this->scalar('SELECT post_title FROM {{_}}posts WHERE ID = ?', [$id]));
        self::assertSame(1, $this->attachments());
        clearstatcache();
        self::assertSame($files, $this->publicFiles());
    }

    public function testWordPressMakesNoSubSizesAndOnlyEditingIsDenied(): void
    {
        $id = (int) $this->uploadedPhoto(1700, 1100)['attachment_id'];
        $files = $this->publicFiles();

        $output = $this->wp('eval', 'require_once ABSPATH . "wp-admin/includes/image.php";
            $data = wp_generate_attachment_metadata(' . $id . ', get_attached_file(' . $id . '));
            echo "sizes=", count($data["sizes"]), " edit=", var_export(current_user_can("edit_post", ' . $id . '), true),
                " delete=", var_export(current_user_can("delete_post", ' . $id . '), true);', '--user=' . $this->accounts['ADMIN_USER']);

        self::assertSame('sizes=0 edit=false delete=true', trim($output));
        clearstatcache();
        self::assertSame($files, $this->publicFiles(), 'no file made by WordPress');
    }
}
