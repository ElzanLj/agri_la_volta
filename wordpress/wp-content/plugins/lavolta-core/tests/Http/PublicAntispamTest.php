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

    /** @return array<string, string> fields of a valid summary-step POST, apart from the token */
    private function stepThreeFields(): array
    {
        [$in, $out] = $this->stay();
        return $this->searchParams($in, $out) + ['apartment' => 'margherita'] + self::CUSTOMER;
    }

    public function testSubmittingTheCustomerFormTooFastIsRefusedAndAfterTheDelayItPasses(): void
    {
        $this->prepare();
        $client = $this->client();

        $fast = $client->post(self::path('request.summary'), $this->stepThreeFields() + ['_form' => self::formToken(0)]);
        self::assertSame(422, $fast->status);
        self::assertStringContainsString('inviato troppo in fretta', $fast->body);
        self::assertStringContainsString('value="Mario"', $fast->body, 'what was typed is kept');

        $slow = $client->post(self::path('request.summary'), $this->stepThreeFields() + ['_form' => self::formToken(3)]);
        self::assertSame(200, $slow->status, 'after the minimum time the same data is accepted');
    }

    public function testTheSummaryAndSendStepsRejectMissingTamperedForeignAndOtherPurposeTokens(): void
    {
        $this->prepare();
        $client = $this->client();
        $fields = $this->stepThreeFields() + ['privacy_accepted' => '1'];
        $before = $this->snapshot();

        $bad = [
            'missing' => [],
            'empty' => ['_form' => ''],
            'garbage' => ['_form' => 'not-a-token'],
            'wrong secret' => ['_form' => self::formToken(100, 'another secret')],
            'tampered time' => ['_form' => (time() - 50) . '.' . explode('.', self::formToken(100))[1]],
            'admin nonce style' => ['_wpnonce' => bin2hex(random_bytes(5))],
            'array' => ['_form' => [self::formToken()]],
        ];
        foreach (['request.summary', 'request.submit'] as $step) {
            foreach ($bad as $name => $extra) {
                $response = $client->post(self::path($step), $fields + $extra);

                self::assertSame(403, $response->status, "$step / $name");
                self::assertStringContainsString('Richiesta non consentita', $response->body, "$step / $name");
                self::assertStringNotContainsString('mario.rossi', $response->body, "$step / $name");
            }
            // The token is never read from the query string.
            $viaQuery = $client->post(self::path($step) . '?_form=' . urlencode(self::formToken()), $fields);
            self::assertSame(403, $viaQuery->status, "$step / token in the query string");
        }
        $this->assertDatabaseUnchanged($before, 'a refused form must change nothing and is not counted as a send');
        self::assertSame([], $client->cookies, 'no cookie even on refusal');
    }

    public function testAValidTokenIsAccepted(): void
    {
        $this->prepare();
        $client = $this->client();

        $summary = $client->post(self::path('request.summary'), $this->stepThreeFields() + ['_form' => self::formToken()]);
        self::assertSame(200, $summary->status);

        $sent = $this->sendFromSummary($client, $summary);
        self::assertSame(303, $sent->status);
        self::assertSame(1, $this->requestCount());
    }

    public function testAnExpiredTokenAsksToSendTheFormAgainKeepingTheData(): void
    {
        $this->prepare();
        $client = $this->client();

        foreach (['request.summary', 'request.submit'] as $step) {
            $response = $client->post(self::path($step), $this->stepThreeFields() + ['privacy_accepted' => '1', '_form' => self::formToken(7300)]);

            self::assertSame(422, $response->status, $step);
            self::assertStringContainsString('Il modulo è scaduto', $response->body, $step);
            self::assertStringContainsString('value="Mario"', $response->body, $step);
            self::assertStringContainsString('name="_form"', $response->body, "$step: a fresh token is offered");
        }
        self::assertSame(0, $this->requestCount());

        // With a choice that no longer holds, step 1 with the dates.
        [$in] = $this->stay();
        $gone = $client->post(self::path('request.summary'), ['apartment' => 'nessuno', '_form' => self::formToken(7300)] + $this->stepThreeFields());
        self::assertSame(422, $gone->status);
        self::assertStringContainsString('<h1>Richiedi disponibilità</h1>', $gone->body);
        self::assertStringContainsString('value="' . $in . '"', $gone->body);
    }

    public function testPostsFromAnotherSiteAreRefusedEvenWithAValidToken(): void
    {
        $this->prepare();
        $client = $this->client();
        $fields = $this->stepThreeFields() + ['privacy_accepted' => '1', '_form' => self::formToken()];

        foreach ([['Origin' => 'http://evil.example'], ['Origin' => 'null'], ['Origin' => 'http://127.0.0.1:1'], ['Referer' => 'https://evil.example/form']] as $headers) {
            foreach (['request.summary', 'request.submit', 'request.details'] as $step) {
                $response = $client->post(self::path($step), $fields, $headers);
                self::assertSame(403, $response->status, $step . ' ' . json_encode($headers));
            }
        }
        self::assertSame(0, $this->requestCount());

        $own = $client->post(self::path('request.summary'), $fields, ['Origin' => self::BASE_URL]);
        self::assertSame(200, $own->status, 'the site itself is accepted');
    }

    public function testTheTrapFieldDropsTheRequestSilently(): void
    {
        $this->prepare();
        $client = $this->client();
        $before = $this->snapshot();

        $atSummary = $client->post(self::path('request.summary'), $this->stepThreeFields() + ['_form' => self::formToken(), 'contact_website' => 'http://spam.example']);
        self::assertSame(303, $atSummary->status, 'the bot is told nothing went wrong');
        self::assertSame(self::path('request.received'), $atSummary->location(), 'and receives no reference');

        $atSubmit = $client->post(self::path('request.submit'), $this->stepThreeFields() + ['privacy_accepted' => '1', '_form' => self::formToken(), 'contact_website' => 'x']);
        self::assertSame(303, $atSubmit->status);
        self::assertSame(self::path('request.received'), $atSubmit->location());

        $this->assertDatabaseUnchanged($before, 'nothing is stored nor counted');
    }

    public function testTheTrapFieldIsHiddenFromPeopleAndAssistiveTechnology(): void
    {
        [$in, $out] = $this->prepare();
        $summary = $this->toSummary($this->client(), 'margherita', $in, $out);

        self::assertMatchesRegularExpression('#<div class="hp" aria-hidden="true">.*?name="contact_website" value="" tabindex="-1" autocomplete="off">#s', $summary->body);
    }

    public function testTooManySendsFromOneClientAreRefusedWithoutStoringAnyIpAddress(): void
    {
        $this->prepare();
        $client = $this->client();
        $fields = $this->stepThreeFields() + ['_form' => self::formToken()]; // no privacy consent: every send fails validation but counts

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
        $fields = $this->stepThreeFields() + ['_form' => self::formToken()];
        for ($i = 0; $i < 7; $i++) {
            $client->post(self::path('request.submit'), $fields);
        }

        self::assertSame(200, $client->get(self::path('home'))->status);
        self::assertSame(200, $client->get(self::path('request'))->status);
        $this->loggedInClient(); // the admin can still sign in
    }
}
