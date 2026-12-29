<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\RequestFlowHttpTestCase;

/**
 * Protection of the public form: signed token (no session cookie), Origin check, "too fast" check, trap field and
 * rate limit. The test site keeps the real minimum filling time of 3 seconds: tokens are forged as old as needed.
 */
final class PublicAntispamTest extends RequestFlowHttpTestCase
{
    /** @return array{string, string} */
    private function prepare(): array
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        return [$in, $out];
    }

    /** @return array<string, string> fields of a valid POST of the form, apart from the token and the consent */
    private function formFields(): array
    {
        [$in, $out] = $this->stay();
        $fields = $this->enquiryFields('margherita', $in, $out);
        unset($fields['_form']);
        return $fields;
    }

    public function testSubmittingTheFormTooFastIsRefusedAndAfterTheDelayItPasses(): void
    {
        $this->prepare();
        $client = $this->client();
        $fields = $this->formFields() + ['privacy_accepted' => '1'];

        $fast = $client->post(self::path('request.submit'), $fields + ['_form' => self::formToken(0)]);
        self::assertSame(422, $fast->status);
        self::assertStringContainsString('inviato troppo in fretta', $fast->body);
        self::assertStringContainsString('value="Mario"', $fast->body, 'what was typed is kept');
        self::assertSame(0, $this->requestCount());

        $slow = $client->post(self::path('request.submit'), $fields + ['_form' => self::formToken(3)]);
        self::assertSame(303, $slow->status, 'after the minimum time the same data is accepted');
        self::assertSame(1, $this->requestCount());
    }

    public function testBothSendingsRejectMissingTamperedForeignAndOtherPurposeTokens(): void
    {
        $this->prepare();
        $client = $this->client();
        $fields = $this->formFields() + ['privacy_accepted' => '1'];
        $before = $this->snapshot();

        $time = (string) (time() - 100);
        $bad = [
            'missing' => [],
            'empty' => ['_form' => ''],
            'garbage' => ['_form' => 'not-a-token'],
            'wrong secret' => ['_form' => self::formToken(100, 'another secret')],
            'tampered time' => ['_form' => (time() - 50) . '.' . explode('.', self::formToken(100))[1]],
            'other purpose' => ['_form' => $time . '.' . hash_hmac('sha256', 'public-request|' . $time, self::TEST_SECRET)],
            'admin nonce style' => ['_wpnonce' => bin2hex(random_bytes(5))],
            'array' => ['_form' => [self::formToken()]],
        ];
        foreach (['request.submit', 'contact.submit'] as $route) {
            foreach ($bad as $name => $extra) {
                $response = $client->post(self::path($route), $fields + $extra);

                self::assertSame(403, $response->status, "$route / $name");
                self::assertStringContainsString('Richiesta non consentita', $response->body, "$route / $name");
                self::assertStringNotContainsString('mario.rossi', $response->body, "$route / $name");
            }
            // The token is never read from the query string.
            $viaQuery = $client->post(self::path($route) . '?_form=' . urlencode(self::formToken()), $fields);
            self::assertSame(403, $viaQuery->status, "$route / token in the query string");
        }
        $this->assertDatabaseUnchanged($before, 'a refused form must change nothing and is not counted as a send');
        self::assertSame([], $client->cookies, 'no cookie even on refusal');
    }

    public function testAnExpiredTokenAsksToSendTheFormAgainKeepingTheData(): void
    {
        $this->prepare();
        $client = $this->client();

        foreach (['request.submit', 'contact.submit'] as $route) {
            $response = $client->post(self::path($route), $this->formFields() + ['privacy_accepted' => '1', '_form' => self::formToken(7300)]);

            self::assertSame(422, $response->status, $route);
            self::assertStringContainsString('Il modulo è scaduto', $response->body, $route);
            self::assertStringContainsString('value="Mario"', $response->body, $route);
            self::assertStringContainsString('name="_form"', $response->body, "$route: a fresh token is offered");
        }
        self::assertSame(0, $this->requestCount());

        // A message without dates: the form alone.
        $alone = $client->post(self::path('contact.submit'), ['check_in' => '', 'check_out' => '', 'message' => 'Buongiorno', '_form' => self::formToken(7300)] + $this->formFields());
        self::assertSame(422, $alone->status);
        self::assertStringContainsString('<h1>Scriveteci</h1>', $alone->body);
        self::assertStringContainsString('Buongiorno</textarea>', $alone->body);
    }

    public function testPostsFromAnotherSiteAreRefusedEvenWithAValidToken(): void
    {
        $this->prepare();
        $client = $this->client();
        $fields = $this->formFields() + ['privacy_accepted' => '1', '_form' => self::formToken()];

        foreach ([['Origin' => 'http://evil.example'], ['Origin' => 'null'], ['Origin' => 'http://127.0.0.1:1'], ['Referer' => 'https://evil.example/form']] as $headers) {
            foreach (['request.submit', 'contact.submit'] as $route) {
                $response = $client->post(self::path($route), $fields, $headers);
                self::assertSame(403, $response->status, $route . ' ' . json_encode($headers));
            }
        }
        self::assertSame(0, $this->requestCount());
        self::assertSame(0, $this->countRows('contact_messages'));

        $own = $client->post(self::path('request.submit'), $fields, ['Origin' => self::BASE_URL]);
        self::assertSame(303, $own->status, 'the site itself is accepted');
    }

    public function testTheTrapFieldDropsTheSendingSilently(): void
    {
        $this->prepare();
        $client = $this->client();
        $before = $this->snapshot();

        foreach (['request.submit' => 'request.received', 'contact.submit' => 'contact.received'] as $route => $received) {
            $response = $client->post(self::path($route), ['privacy_accepted' => '1', '_form' => self::formToken(), 'contact_website' => 'http://spam.example'] + $this->formFields());
            self::assertSame(303, $response->status, 'the bot is told nothing went wrong');
            self::assertSame(self::path($received), $response->location(), 'and receives no reference');
        }

        $this->assertDatabaseUnchanged($before, 'nothing is stored nor counted');
    }

    public function testTheTrapFieldIsHiddenFromPeopleAndAssistiveTechnology(): void
    {
        [$in, $out] = $this->prepare();
        $page = $this->requestPage($this->searchParams($in, $out) + ['apartment' => 'margherita']);

        self::assertMatchesRegularExpression('#<div class="hp" aria-hidden="true">.*?name="contact_website" value="" tabindex="-1" autocomplete="off">#s', $page->body);
    }

    public function testTooManySendsFromOneClientAreRefusedWithoutStoringAnyIpAddress(): void
    {
        $this->prepare();
        $client = $this->client();
        $fields = $this->formFields() + ['_form' => self::formToken()]; // no privacy consent: every send fails validation but counts

        for ($i = 1; $i <= 6; $i++) {
            self::assertSame(422, $client->post(self::path('request.submit'), $fields)->status, "attempt $i");
        }
        $seventh = $client->post(self::path('request.submit'), $fields + ['privacy_accepted' => '1']);

        self::assertSame(429, $seventh->status);
        self::assertStringContainsString('troppe richieste', $seventh->body);
        self::assertSame(0, $this->requestCount(), 'a rate-limited send stores nothing even when valid');

        $stored = $this->db->query("SELECT key_hash FROM {{rate_limit_hits}} WHERE bucket = 'public_request'")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertCount(6, $stored);
        foreach ($stored as $hash) {
            self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $hash);
        }
    }

    public function testTheRateLimitDoesNotAffectBrowsingOrTheAdminLogin(): void
    {
        $this->prepare();
        $client = $this->client();
        $fields = $this->formFields() + ['_form' => self::formToken()];
        for ($i = 0; $i < 7; $i++) {
            $client->post(self::path('request.submit'), $fields);
        }

        self::assertSame(200, $client->get(self::path('home'))->status);
        self::assertSame(200, $client->get(self::path('request'))->status);
        $this->loggedInClient(); // the admin can still sign in
    }
}
