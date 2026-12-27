<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpTestCase;

/** One address for the site, seen from outside (from the tests of phase 15 of the old site). */
final class ExistingFixesTest extends HttpTestCase
{
    public function testAnotherHostNameIsSentToTheConfiguredAddressKeepingPathAndQuery(): void
    {
        $response = $this->client()->get('/appartamenti?x=1', ['Host' => 'www.altro.example.test']);

        self::assertSame(301, $response->status);
        self::assertSame(self::BASE_URL . '/appartamenti?x=1', $response->location());
        self::assertSame('', $response->body);
        self::assertSame(301, $this->client()->head('/', ['Host' => 'altro.example.test'])->status);
    }

    public function testTheTargetNeverFollowsAHostileHostHeaderOrAddress(): void
    {
        foreach (['evil.example', 'evil.example:8080', 'user@evil.example'] as $host) {
            $response = $this->client()->get('/', ['Host' => $host]);
            // Apache may refuse a host it cannot read (400); whatever answers, it never sends the visitor there.
            self::assertStringNotContainsString('evil.example', (string) $response->location(), $host);
            if ($response->status !== 400) {
                self::assertSame(self::BASE_URL . '/', $response->location(), $host);
            }
        }
        self::assertSame(self::BASE_URL . '/', $this->client()->get('//evil.example/x', ['Host' => 'altro.example.test'])->location());
    }

    public function testTheConfiguredHostIsServedAndFormsAreNotRedirected(): void
    {
        $client = $this->client();

        self::assertSame(200, $client->get('/')->status);
        self::assertSame(200, $client->get('/', ['Host' => '127.0.0.1:8082'])->status);

        $post = $client->post('/wp-login.php', ['log' => 'x', 'pwd' => 'y'], ['Host' => 'altro.example.test']);
        self::assertNotSame(301, $post->status, 'a POST is never turned into a redirect');
        self::assertNotSame(301, $client->post('/contatti', ['a' => 'b'], ['Host' => 'altro.example.test'])->status);
    }

    public function testBehindAProxyThatSendsTheOriginalHostNothingIsRedirected(): void
    {
        $response = $this->client()->get('/', ['Host' => 'interno.local', 'X-Forwarded-Host' => 'www.sito.example']);

        self::assertSame(200, $response->status);
    }
}
