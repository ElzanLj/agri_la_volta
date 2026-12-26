<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpTestCase;

/** XML-RPC, application passwords and the ways of finding out who the users are. */
final class HardeningTest extends HttpTestCase
{
    public function testXmlRpcIsRefused(): void
    {
        $client = $this->client();
        $call = '<?xml version="1.0"?><methodCall><methodName>system.listMethods</methodName></methodCall>';

        self::assertSame(403, $client->get('/xmlrpc.php')->status);
        self::assertSame(403, $client->send('POST', '/xmlrpc.php', $call, ['Content-Type' => 'text/xml'])->status);
        self::assertNull($client->get('/')->header('X-Pingback'));
    }

    public function testAnonymousVisitorsCannotListUsersThroughTheRestApi(): void
    {
        $client = $this->client();

        foreach (['/wp-json/wp/v2/users', '/wp-json/wp/v2/users/1', '/wp-json/wp/v2/Users', '/?rest_route=/wp/v2/users', '/?rest_route=/wp/v2/users/1', '/wp-json/wp/v2/users/me'] as $path) {
            $response = $client->get($path);
            self::assertSame(404, $response->status, $path);
            self::assertStringNotContainsString($this->accounts['ADMIN_USER'], $response->body, $path);
        }
        self::assertSame(200, $client->get('/wp-json/')->status, 'the rest of the API is there');
    }

    public function testAnEditorCannotListUsersButTheAdminCan(): void
    {
        foreach ([[$this->editorClient(), 404], [$this->loggedInClient(), 200]] as [$client, $expected]) {
            self::assertSame($expected, $client->get('/wp-json/wp/v2/users', ['X-WP-Nonce' => $this->restNonce($client)])->status);
        }
    }

    public function testAuthorAddressesAndTheUserSitemapAreNotFound(): void
    {
        $client = $this->client();
        $id = $this->userId($this->accounts['ADMIN_USER']);

        foreach (["/?author=$id", '/?author=999', '/author/' . $this->accounts['ADMIN_USER'], '/wp-sitemap-users-1.xml'] as $path) {
            $response = $client->get($path);
            self::assertSame(404, $response->status, $path);
            self::assertStringNotContainsString('/author/', (string) $response->location(), $path);
        }
        self::assertStringNotContainsString('sitemap-users', $client->get('/wp-sitemap.xml')->body);
    }

    public function testTheFeedsDoNotPrintTheNameUsedToSignIn(): void
    {
        $login = $this->accounts['ADMIN_USER'];
        // Even when the public name of the account is still the user name, as WordPress creates it.
        $this->wp('user', 'update', $login, "--display_name=$login", '--skip-email');
        $post = trim($this->wp('post', 'create', '--post_title=Notizia di prova', '--post_status=publish', '--post_author=' . $this->userId($login), '--porcelain'));
        try {
            foreach (['/feed', '/feed/atom', '/feed/rdf'] as $path) {
                $response = $this->client()->get($path);
                self::assertSame(200, $response->status, $path);
                self::assertStringContainsString('Notizia di prova', $response->body, $path);
                self::assertStringContainsString('La Volta test', $response->body, $path);
                self::assertStringNotContainsString($login, $response->body, $path);
            }
        } finally {
            $this->wp('post', 'delete', $post, '--force');
            $this->wp('user', 'update', $login, '--display_name=Titolare di prova', '--skip-email');
        }
    }

    public function testApplicationPasswordsAreOff(): void
    {
        $client = $this->loggedInClient();

        self::assertStringNotContainsString('new_application_password_name', $client->get('/wp-admin/profile.php')->body);
        self::assertStringContainsString('"authentication":[]', $this->client()->get('/wp-json/')->body);
    }
}
