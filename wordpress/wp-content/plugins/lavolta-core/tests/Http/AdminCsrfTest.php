<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\Form;
use LaVolta\Tests\Support\Http\HttpClient;
use LaVolta\Tests\Support\Http\HttpTestCase;

/**
 * A logged-in admin whose browser is tricked (or a script that is not the admin's page): every state-changing
 * request must carry the nonce of this session, in the body, and come from this site.
 */
final class AdminCsrfTest extends HttpTestCase
{
    /** @return array<string, array{Form, array<string, string>}> every form of the plugin, with values that would really act */
    private function forms(HttpClient $client): array
    {
        $password = $this->accounts['ADMIN_PASSWORD'];
        $new = 'Il-gatto-dorme-sul-divano-blu-77';
        return [
            'change password' => [
                $this->form($client, self::adminPath('lavolta-accesso'), 'lavolta_form', 'password'),
                ['current_password' => $password, 'new_password' => $new, 'new_password_confirm' => $new],
            ],
            'close sessions' => [
                $this->form($client, self::adminPath('lavolta-accesso'), 'lavolta_form', 'close'),
                ['close_current_password' => $password],
            ],
            'confirm password' => [
                $this->form($client, self::adminPath('lavolta-conferma-password'), 'to'),
                ['password' => $password],
            ],
        ];
    }

    public function testEveryPostWithoutAValidNonceIsForbiddenAndChangesNothing(): void
    {
        $client = $this->loggedInClient();
        $foreign = $this->forms($this->loggedInClient()); // valid nonces, but of another session
        $before = $this->snapshot();
        $sessions = count($this->sessions());

        foreach ($this->forms($client) as $name => [$form, $values]) {
            $fields = $values + $form->fields;
            unset($fields['_lavolta_nonce']);
            $variants = [
                'no nonce' => [],
                'empty nonce' => ['_lavolta_nonce' => ''],
                'wrong nonce' => ['_lavolta_nonce' => 'abcdef0123'],
                'nonce of another session' => ['_lavolta_nonce' => $foreign[$name][0]->fields['_lavolta_nonce']],
                'nonce as an array' => ['_lavolta_nonce' => ['x']],
                'nonce of another action' => ['_lavolta_nonce' => $this->forms($client)[$name === 'change password' ? 'close sessions' : 'change password'][0]->fields['_lavolta_nonce']],
            ];
            foreach ($variants as $variant => $nonce) {
                $response = $client->post($form->action, $fields + $nonce);
                self::assertSame(403, $response->status, "$name with $variant");
            }
        }

        $this->assertDatabaseUnchanged($before, 'a request without a valid nonce must not change the database');
        self::assertCount($sessions, $this->sessions(), 'and no session was closed');
        self::assertSame(0, $this->countRows('rate_limit_hits', "bucket = 'admin_reauth'"), 'and no password was checked');
    }

    public function testTheNonceInTheQueryStringIsIgnored(): void
    {
        $client = $this->loggedInClient();
        $before = $this->snapshot();

        foreach ($this->forms($client) as $name => [$form, $values]) {
            $fields = $values + $form->fields;
            $nonce = $fields['_lavolta_nonce'];
            unset($fields['_lavolta_nonce']);

            $response = $client->post($form->action . '&_lavolta_nonce=' . $nonce . '&_wpnonce=' . $nonce, $fields);

            self::assertSame(403, $response->status, $name);
        }
        $this->assertDatabaseUnchanged($before, 'a nonce in the URL must not authorise a change');
    }

    public function testRequestsFromAnotherSiteAreForbiddenEvenWithAValidNonce(): void
    {
        $client = $this->loggedInClient();
        $other = $this->loggedInClient();
        $before = $this->snapshot();
        [$form, $values] = $this->forms($client)['close sessions'];

        foreach ([
            ['Origin' => 'https://evil.example'],
            ['Origin' => 'null'],
            ['Origin' => 'http://127.0.0.1.evil.example:8082'],
            ['Origin' => 'https://127.0.0.1:8082'], // right host, wrong scheme
            ['Origin' => 'http://127.0.0.1:1'],     // right host, wrong port
            ['Referer' => 'https://evil.example/page'],
        ] as $headers) {
            self::assertSame(403, $this->submit($client, $form, $values, $headers)->status, json_encode($headers));
        }

        $this->assertDatabaseUnchanged($before, 'cross-origin requests must not change the database');
        self::assertTrue($this->isSignedIn($other), 'the other session was not closed');
    }

    public function testTheSameSiteOriginOrNoBrowserHintReachesTheHandler(): void
    {
        $client = $this->loggedInClient();
        [$form, $values] = $this->forms($client)['close sessions'];

        foreach ([['Origin' => self::BASE_URL], ['Referer' => self::BASE_URL . '/wp-admin/admin.php?page=lavolta-accesso'], []] as $headers) {
            self::assertSame(303, $this->submit($client, $form, $values, $headers)->status, json_encode($headers));
        }
    }

    public function testAValidNonceReachesTheHandlerOfEveryForm(): void
    {
        foreach (['change password', 'close sessions', 'confirm password'] as $name) {
            $client = $this->loggedInClient();
            [$form, $values] = $this->forms($client)[$name];
            self::assertSame(303, $this->submit($client, $form, $values)->status, $name);
            $this->tearDown();
            $this->setUp();
        }
    }

    public function testGetAndOtherMethodsNeverChangeTheDatabase(): void
    {
        $client = $this->loggedInClient();
        $other = $this->loggedInClient();
        $before = $this->snapshot();
        [$form, $values] = $this->forms($client)['close sessions'];
        $query = http_build_query($values + $form->fields);

        foreach (self::PLUGIN_PAGES as $page) {
            self::assertLessThan(500, $client->get(self::adminPath($page, '&' . $query))->status, $page);
        }
        $client->send('PUT', $form->action, $query, ['Content-Type' => 'application/x-www-form-urlencoded']);
        $client->get($form->action . '&_method=POST&' . $query);

        $this->assertDatabaseUnchanged($before, 'only a POST writes');
        self::assertTrue($this->isSignedIn($other));
    }

    public function testTheNonceRotatesWithANewLogin(): void
    {
        $client = $this->loggedInClient();
        $before = $this->forms($client)['close sessions'][0];
        $token = $client->sessionToken();

        $this->login($client, $this->accounts['ADMIN_USER'], $this->accounts['ADMIN_PASSWORD']);

        self::assertNotSame($token, $client->sessionToken(), 'the session changes at login');
        self::assertSame(403, $this->submit($client, $before, ['close_current_password' => $this->accounts['ADMIN_PASSWORD']])->status, 'the nonce issued before is no longer valid');
    }

    public function testRefusedRequestsAreLoggedWithoutSecrets(): void
    {
        $client = $this->loggedInClient();
        $client->post(self::adminPath('lavolta-accesso'), ['_lavolta_nonce' => 'secret-looking-token-value', 'lavolta_form' => 'close', 'close_current_password' => 'password-segreta-123']);

        $log = self::pluginLog();
        self::assertStringContainsString('CSRF check failed', $log);
        self::assertStringNotContainsString('secret-looking-token-value', $log);
        self::assertStringNotContainsString('password-segreta-123', $log);
        self::assertStringNotContainsString($this->accounts['ADMIN_PASSWORD'], $log);
    }
}
