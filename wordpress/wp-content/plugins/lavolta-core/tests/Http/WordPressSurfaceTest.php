<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpTestCase;

/** What WordPress offers and the site does not use: nothing of it answers or shows up in the pages. */
final class WordPressSurfaceTest extends HttpTestCase
{
    private const FOREIGN_SCRIPT = '#<script(?! type="application/ld\+json">)(?![^>]*/themes/lavolta/assets/site\.js\?ver=)#i';

    /** @var list<string> posts created by a test */
    private array $created = [];

    protected function tearDown(): void
    {
        foreach ($this->created as $id) {
            $this->wp('post', 'delete', $id, '--force');
        }
        $this->created = [];
        parent::tearDown();
    }

    private function createPost(string ...$arguments): string
    {
        return $this->created[] = trim($this->wp('post', 'create', '--post_status=publish', '--porcelain', ...$arguments));
    }

    public function testTheAddressesOfWordPressAreNotFound(): void
    {
        $this->createPost('--post_title=Notizia di prova', '--post_name=notizia-di-prova');
        $page = $this->createPost('--post_type=page', '--post_title=Pagina senza chiave', '--post_name=pagina-senza-chiave');
        $paths = [
            '/notizia-di-prova', '/pagina-senza-chiave', "/?page_id=$page", '/feed', '/comments/feed', '/contatti/feed', '/?s=volta', '/search/volta',
            '/?author=1', '/2026', '/2026/12', '/?m=202612', '/category/uncategorized', '/?cat=1', '/contatti/embed', '/?embed=1&p=1',
            '/contatti/trackback', '/wp-sitemap.xml', '/wp-sitemap-posts-post-1.xml', '/favicon.ico', '/sconosciuto',
        ];
        foreach ($paths as $path) {
            $response = $this->client()->get($path);
            self::assertSame(404, $response->status, $path);
            self::assertNull($response->location(), $path);
            self::assertSame('noindex', $response->header('X-Robots-Tag'), $path);
            self::assertStringContainsString('text/html', $response->headerLine('Content-Type'), $path);
            self::assertStringNotContainsString('Notizia di prova', $response->body, $path);
            self::assertStringNotContainsString('Pagina senza chiave', $response->body, $path);
        }
    }

    public function testCommentsAreRefused(): void
    {
        $post = $this->createPost('--post_title=Notizia di prova', '--comment_status=open');
        $count = fn (): int => (int) $this->scalar('SELECT COUNT(*) FROM {{_}}comments');
        $before = $count();

        $response = $this->client()->post('/wp-comments-post.php', ['comment_post_ID' => $post, 'author' => 'x', 'email' => 'x@example.com', 'comment' => 'ciao']);

        self::assertSame(403, $response->status);
        self::assertSame($before, $count());
    }

    public function testThePagesCarryNothingOfWordPressThatIsNotUsed(): void
    {
        foreach (['/', '/en', '/contatti', '/appartamenti/rosa', '/richiedi-disponibilita', '/sconosciuto'] as $path) {
            $response = $this->client()->get($path);
            // The only scripts: the one of the theme and the JSON-LD blocks of the plugin (data, never run).
            self::assertDoesNotMatchRegularExpression(self::FOREIGN_SCRIPT, $response->body, $path);
            foreach (['/feed', 'generator', 'wp-json', 'api.w.org', 'emoji', 'speculationrules', 'oembed', 'xmlrpc', 'shortlink', 'dns-prefetch', 'wpadminbar'] as $needle) {
                self::assertStringNotContainsStringIgnoringCase($needle, $response->body, "$needle on $path");
            }
            self::assertNull($response->header('Link'), $path);
            self::assertNull($response->header('X-Pingback'), $path);
        }
    }

    public function testTheRestApiIsClosedToVisitorsAndOpenToUsers(): void
    {
        foreach (['/wp-json/', '/wp-json/wp/v2/posts', '/wp-json/wp/v2/pages', '/?rest_route=/wp/v2/pages', '/wp-json/oembed/1.0/embed?url=' . rawurlencode(self::BASE_URL . '/')] as $path) {
            $response = $this->client()->get($path);
            self::assertSame(401, $response->status, $path);
            self::assertStringContainsString('rest_not_logged_in', $response->body, $path);
        }
        self::assertSame(401, $this->client()->post('/wp-json/batch/v1', ['requests' => []])->status);

        foreach ([$this->loggedInClient(), $this->editorClient()] as $client) {
            $headers = ['X-WP-Nonce' => $this->restNonce($client)];
            self::assertSame(200, $client->get('/wp-json/wp/v2/pages', $headers)->status);
            // What the block editor and Site Health ask for.
            self::assertSame(200, $client->get('/wp-json/wp/v2/types/post?context=edit', $headers)->status);
            self::assertSame(404, $client->get('/wp-json/oembed/1.0/embed?url=' . rawurlencode(self::BASE_URL . '/'), $headers)->status);
        }
        // A cookie alone is not enough: without the nonce WordPress treats the request as anonymous.
        self::assertSame(401, $this->loggedInClient()->get('/wp-json/wp/v2/pages')->status);
    }

    public function testASignedInAdministratorSeesTheSiteWithoutToolbarAndHasNoCustomizer(): void
    {
        $admin = $this->loggedInClient();
        $home = $admin->get('/');

        self::assertSame(200, $home->status);
        self::assertStringNotContainsString('wpadminbar', $home->body);
        self::assertDoesNotMatchRegularExpression(self::FOREIGN_SCRIPT, $home->body);
        self::assertSame($this->client()->get('/')->header('Content-Security-Policy'), $home->header('Content-Security-Policy'));
        self::assertSame(403, $admin->get('/wp-admin/customize.php')->status);
    }

    public function testThePostsAndCommentsMenusAreHidden(): void
    {
        // The Dashboard leads to Gestione › Oggi; the pages are reached from Sito › Pagine (Simplify, AdminSimplifyTest).
        $body = $this->loggedInClient()->get(self::adminPath('lavolta'))->body;

        self::assertStringContainsString('page=lavolta-pagine', $body);
        self::assertStringNotContainsString('id="menu-posts"', $body);
        self::assertStringNotContainsString('id="menu-comments"', $body);
    }
}
