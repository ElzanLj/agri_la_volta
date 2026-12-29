<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\RequestFlowHttpTestCase;

/** Hostile text in the form of the request, and what ends up in the logs (from SecurityTest of the old site). */
final class RequestFlowSecurityTest extends RequestFlowHttpTestCase
{
    public function testHostileInputInTheFormFieldsIsStoredAsTextAndNeverExecuted(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $payload = "'); DROP TABLE booking_requests; -- <script>alert(1)</script>";
        $client = $this->client();

        $customer = ['first_name' => $payload, 'last_name' => '"><b>x</b>', 'message' => $payload] + self::CUSTOMER;
        $refused = $this->send($client, 'margherita', $in, $out, $customer, 'it', []); // no consent: the form is shown again
        self::assertSame(422, $refused->status);
        self::assertStringNotContainsString('<script>alert(1)</script>', $refused->body);
        self::assertStringNotContainsString('<b>x</b>', $refused->body);
        $sent = $this->send($client, 'margherita', $in, $out, $customer);

        self::assertSame(303, $sent->status);
        self::assertSame($payload, $this->row('SELECT first_name FROM {{booking_requests}}')['first_name']);
        self::assertSame(1, $this->requestCount(), 'the table still exists and holds exactly the new request');
        $admin = $this->loggedInClient()->get(self::adminPath('lavolta-richieste'));
        self::assertStringNotContainsString('<script>alert(1)</script>', $admin->body, 'the admin area escapes it too');
    }

    public function testNoPersonalDataOrTokenReachesTheLogs(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $pluginBefore = strlen(self::pluginLog());
        $customer = ['first_name' => 'ZxqNome', 'last_name' => 'ZxqCognome', 'email' => 'zxq.cliente@example.test', 'phone' => '+39 333 7770001', 'message' => 'ZxqNota riservata'] + self::CUSTOMER;
        $client = $this->client();

        // A validation error, then a complete request.
        $this->send($this->client(), 'margherita', $in, $out, ['email' => 'ZxqMailSbagliata'] + $customer);
        self::assertSame(303, $this->send($client, 'margherita', $in, $out, $customer)->status);

        // Things that go wrong: bad token, foreign origin, trap field, rate limit.
        $fields = ['privacy_accepted' => '1'] + $this->enquiryFields('margherita', $in, $out, $customer);
        $token = $fields['_form'];
        $this->client()->post(self::path('request.submit'), ['_form' => 'ZxqTokenFalso'] + $fields);
        $this->client()->post(self::path('request.submit'), $fields, ['Origin' => 'https://zxqorigine.example']);
        $this->client()->post(self::path('request.submit'), ['contact_website' => 'ZxqSpam'] + $fields);
        for ($i = 0; $i < 8; $i++) {
            $this->client()->post(self::path('request.submit'), ['privacy_accepted' => '0'] + $fields);
        }

        clearstatcache();
        $log = substr(self::pluginLog(), $pluginBefore) . self::debugLog();
        foreach (['invalid token', 'foreign origin', 'honeypot', 'rate limited'] as $event) {
            self::assertStringContainsString($event, $log, 'the scenario should have produced this line');
        }
        foreach (['ZxqNome', 'ZxqCognome', 'zxq.cliente', '7770001', 'ZxqNota', 'ZxqMailSbagliata', 'ZxqTokenFalso', 'ZxqSpam', 'zxqorigine', $token, self::TEST_SECRET] as $secret) {
            self::assertStringNotContainsString($secret, $log, "the log contains: $secret");
        }
    }
}
