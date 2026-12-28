<?php

declare(strict_types=1);

namespace LaVolta\Tests\Support\Http;

/**
 * Saving a page as the editor of WordPress does: the REST API with the manager's session and its nonce. Also
 * photographs uploaded from Sito > Foto, removed again after each test.
 */
abstract class PageEditingHttpTestCase extends MediaHttpTestCase
{
    use PageFixtures;

    private ?string $nonce = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->nonce = null;
        $this->keepPages();
    }

    protected function tearDown(): void
    {
        $this->restorePages();
        parent::tearDown();
    }

    /** @param array<string, mixed> $fields title, excerpt, content, featured_media */
    protected function savePage(string $key, array $fields, string $locale = 'it', ?HttpClient $client = null): HttpResponse
    {
        $client ??= $this->admin;
        $nonce = $client === $this->admin ? ($this->nonce ??= $this->restNonce($client)) : $this->restNonce($client);
        return $client->post('/wp-json/wp/v2/pages/' . $this->pageId($key, $locale), $fields, ['X-WP-Nonce' => $nonce]);
    }

    /**
     * The meta box under the editor, sent as the editor sends it (a POST of its own to post.php).
     *
     * @param array<string, ?string> $values null removes a field (a box left unticked)
     * @param array<string, string> $headers
     */
    protected function saveMetaBox(string $key, array $values, string $locale = 'it', array $headers = []): HttpResponse
    {
        $id = $this->pageId($key, $locale);
        $screen = $this->admin->get("/wp-admin/post.php?post=$id&action=edit");
        self::assertSame(200, $screen->status);
        $base = Form::find($screen->body, 'post_ID');
        $form = Form::find($screen->body, 'lavolta_page_nonce');
        self::assertNotNull($base);
        self::assertNotNull($form, 'the meta box is not on the edit screen');
        // The editor merges its own form with the ones of the meta boxes.
        $fields = array_filter($values + $form->fields + $base->fields, static fn (mixed $v): bool => $v !== null);
        $response = $this->admin->post('/wp-admin/post.php', $fields, $headers);
        self::assertContains($response->status, [200, 302], $response->body);
        return $response;
    }

    /** The content as stored. */
    protected function content(string $key, string $locale = 'it'): string
    {
        return (string) $this->scalar('SELECT post_content FROM {{_}}posts WHERE ID = ?', [$this->pageId($key, $locale)]);
    }

    /** The message of a refused save. */
    protected function refusal(HttpResponse $response): string
    {
        self::assertSame(400, $response->status, $response->body);
        $data = json_decode($response->body, true);
        self::assertSame('lavolta_content', $data['code'] ?? null, $response->body);
        return (string) $data['message'];
    }

    protected function visit(string $path): string
    {
        $response = $this->client()->get($path);
        self::assertSame(200, $response->status, $path);
        return $response->body;
    }

    protected function mainOfPage(string $path): string
    {
        self::assertSame(1, preg_match('#<main.*</main>#s', $this->visit($path), $m), $path);
        return $m[0];
    }

    /** A photograph of the library; returns its attachment. */
    protected function pagePhoto(string $alt, string $altEn = '', int $width = 900, int $height = 600): int
    {
        $response = $this->upload($this->fx->jpeg($width + count($this->photos()), $height), ['alt_it' => $alt, 'alt_en' => $altEn]);
        self::assertSame(303, $response->status, $response->body);
        return (int) $this->photos()[0]['attachment_id'];
    }
}
