<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\RequestFlowHttpTestCase;

/**
 * Fixes of phase 15 of the old site, seen from outside: one address for the site, a form sent twice, client
 * addresses that cannot be forged, invisible characters. (The "received" page is in PublicRequestFlowTest.)
 */
final class ExistingFixesTest extends RequestFlowHttpTestCase
{
    /** @return array{string, string} */
    private function prepare(): array
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        return [$in, $out];
    }

    // === A form sent twice ======================================================

    public function testTheSameFormSentTwiceIsOneRequestWithTheSameReferenceAndOneEmail(): void
    {
        [$in, $out] = $this->prepare();
        $client = $this->client();
        $fields = ['privacy_accepted' => '1'] + $this->enquiryFields('margherita', $in, $out);

        $first = $client->post(self::path('request.submit'), $fields);
        $second = $client->post(self::path('request.submit'), $fields); // double click, or a reload of the page

        self::assertSame(303, $first->status);
        self::assertSame(303, $second->status);
        self::assertSame($first->location(), $second->location(), 'the same "received" page, with the same reference');
        self::assertSame(1, $this->requestCount());
        self::assertSame(1, $this->countRows('email_outbox', "type = 'new_request_admin'"));
        self::assertSame(1, $this->countRows('audit_log', "entity_type = 'booking_request' AND action = 'created'"));
    }

    public function testAFreshFormWithTheSameDataIsAGenuinelyNewRequest(): void
    {
        [$in, $out] = $this->prepare();
        $client = $this->client();

        $this->send($client, 'margherita', $in, $out);
        // The token carries the time in seconds: a page loaded again within the same second would get the
        // same token. A person cannot do that, so the test waits one second like a person would.
        sleep(1);
        $this->send($client, 'margherita', $in, $out); // new page load, new token

        self::assertSame(2, $this->requestCount());
        self::assertSame(2, $this->countRows('email_outbox', "type = 'new_request_admin'"));
    }

    public function testChangingTheDataOfTheSameFormIsANewRequestNotAReplay(): void
    {
        [$in, $out] = $this->prepare();
        $client = $this->client();
        $fields = ['privacy_accepted' => '1'] + $this->enquiryFields('margherita', $in, $out);

        $client->post(self::path('request.submit'), $fields);
        $client->post(self::path('request.submit'), ['message' => 'Un messaggio diverso'] + $fields);

        self::assertSame(2, $this->requestCount(), 'the key covers the data: different data is not "the same form sent twice"');
    }

    public function testAnInvalidSecondSendDoesNotReplaceTheStoredRequest(): void
    {
        [$in, $out] = $this->prepare();
        $client = $this->client();
        $fields = ['privacy_accepted' => '1'] + $this->enquiryFields('margherita', $in, $out);
        $client->post(self::path('request.submit'), $fields);

        $withoutConsent = $client->post(self::path('request.submit'), array_diff_key($fields, ['privacy_accepted' => 0]));

        self::assertSame(422, $withoutConsent->status);
        self::assertSame(1, $this->requestCount());
    }

    // === Client addresses cannot be forged ======================================

    public function testForgedForwardingHeadersDoNotHelpToGetAroundThePublicLimit(): void
    {
        [$in, $out] = $this->prepare();
        $client = $this->client();
        $fields = $this->enquiryFields('margherita', $in, $out); // no consent: each send fails but counts

        $statuses = [];
        for ($i = 1; $i <= 7; $i++) {
            $statuses[] = $client->post(self::path('request.submit'), $fields, [
                'X-Forwarded-For' => "198.51.100.$i", 'CF-Connecting-IP' => "198.51.100.1$i", 'X-Real-IP' => "198.51.100.2$i", 'Forwarded' => "for=198.51.100.3$i",
            ])->status;
        }

        self::assertSame([422, 422, 422, 422, 422, 422, 429], $statuses);
    }

    // === Invisible characters ===================================================

    public function testInvisibleAndDirectionCharactersInANameDoNotReachTheDatabase(): void
    {
        [$in, $out] = $this->prepare();
        $client = $this->client();
        $customer = ['first_name' => "Ma\u{202E}rio\u{200B}", 'last_name' => "\u{FEFF}Ro\u{2066}ssi", 'message' => "ciao\u{200F}"] + self::CUSTOMER;

        $this->send($client, 'margherita', $in, $out, $customer);

        self::assertSame(['first_name' => 'Mario', 'last_name' => 'Rossi', 'notes' => 'ciao'], $this->row('SELECT first_name, last_name, notes FROM {{booking_requests}}'));
    }

    // === One address for the site ===============================================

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
