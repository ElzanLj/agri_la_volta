<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpClient;
use LaVolta\Tests\Support\Http\HttpTestCase;

/** Session lifecycle: logout, expiry, heartbeat, duration, "remember me", credential changes, cookie flags. */
final class AdminSessionTest extends HttpTestCase
{
    public function testLogoutEndsTheSessionEvenIfTheOldCookieIsReplayed(): void
    {
        $client = $this->loggedInClient();
        $stolen = $client->cookies;
        $home = $client->get(self::adminPath('lavolta'))->body;
        self::assertSame(1, preg_match('#href=["\']([^"\']*action=logout[^"\']*)["\']#', $home, $m), 'no logout link');

        $client->get(html_entity_decode($m[1]));

        self::assertFalse($this->isSignedIn($client), 'logged out');
        $attacker = $this->client();
        $attacker->cookies = $stolen;
        self::assertFalse($this->isSignedIn($attacker), 'the old cookie must be useless after logout');
    }

    public function testAnIdPlantedBeforeLoginIsNotAuthenticated(): void
    {
        $client = $this->client();
        $client->cookies['wordpress_logged_in_x /'] = ['name' => 'wordpress_logged_in_x', 'value' => 'admin-test%7C9999999999%7Cplantedtoken%7Cabc', 'path' => '/'];

        self::assertFalse($this->isSignedIn($client));
        $this->login($client, $this->accounts['ADMIN_USER'], $this->accounts['ADMIN_PASSWORD']);
        unset($client->cookies['wordpress_logged_in_x /']);
        self::assertNotSame('plantedtoken', $client->sessionToken(), 'the server chooses the token at login');
    }

    public function testSessionsExpireAfterBeingIdle(): void
    {
        $client = $this->loggedInClient();
        self::assertTrue($this->isSignedIn($client));

        $this->alterSession($client, ['lavolta_seen' => time() - 7300]);

        self::assertFalse($this->isSignedIn($client), 'idle for more than 2 hours: logged out');
        self::assertNull($this->session($client), 'and the session is destroyed');
    }

    public function testSessionsExpireAfterTheAbsoluteLifetime(): void
    {
        $client = $this->loggedInClient();

        $this->alterSession($client, ['login' => time() - 43300, 'lavolta_seen' => time()]);

        self::assertFalse($this->isSignedIn($client), 'older than 12 hours: logged out even if active');
    }

    public function testAnExpiredSessionCannotPostEitherNotEvenWithTheAuthCookieAlone(): void
    {
        $client = $this->loggedInClient();
        $form = $this->form($client, self::adminPath('lavolta-accesso'), 'lavolta_form', 'close');
        $this->alterSession($client, ['lavolta_seen' => time() - 7300]);
        foreach (array_keys($client->cookies) as $key) {
            if (str_starts_with($key, 'wordpress_logged_in_')) {
                unset($client->cookies[$key]);
            }
        }

        $response = $this->submit($client, $form, ['close_current_password' => $this->accounts['ADMIN_PASSWORD']]);

        self::assertSame(302, $response->status);
        self::assertStringContainsString('/wp-login.php', (string) $response->location());
    }

    public function testActivityKeepsTheSessionAliveAndIsWrittenAtMostOnceAMinute(): void
    {
        $client = $this->loggedInClient();

        $this->alterSession($client, ['lavolta_seen' => time() - 3600]);
        self::assertTrue($this->isSignedIn($client), 'one hour idle is still fine');
        self::assertGreaterThan(time() - 60, $this->session($client)['lavolta_seen'], 'activity renews the idle timer');

        $recent = time() - 30;
        $this->alterSession($client, ['lavolta_seen' => $recent]);
        self::assertTrue($this->isSignedIn($client));
        self::assertSame($recent, $this->session($client)['lavolta_seen']);
    }

    private function heartbeat(HttpClient $client): void
    {
        $client->post('/wp-admin/admin-ajax.php', ['action' => 'heartbeat', '_nonce' => 'x', 'interval' => '60', 'screen_id' => 'dashboard']);
    }

    public function testTheHeartbeatDoesNotKeepASessionAlive(): void
    {
        $client = $this->loggedInClient();
        $old = time() - 3600;
        $this->alterSession($client, ['lavolta_seen' => $old]);

        $this->heartbeat($client);

        self::assertSame($old, $this->session($client)['lavolta_seen']);
        $this->alterSession($client, ['lavolta_seen' => time() - 7300]);
        $this->heartbeat($client);
        self::assertNull($this->session($client), 'and it ends one that is over');
    }

    public function testARequestToTheRestApiDoesNotKeepASessionAlive(): void
    {
        $client = $this->loggedInClient();
        $nonce = $this->restNonce($client);
        $old = time() - 3600;
        $this->alterSession($client, ['lavolta_seen' => $old]);

        foreach (['/wp-json/wp/v2/users/me', '/?rest_route=/wp/v2/users/me'] as $path) {
            self::assertSame(200, $client->get($path, ['X-WP-Nonce' => $nonce])->status, "$path is authenticated");
            self::assertSame($old, $this->session($client)['lavolta_seen'], $path);
        }
    }

    public function testAMessageWrittenWhileTheSessionIsBeingClosedDoesNotBringItBack(): void
    {
        $owner = $this->loggedInClient();
        $stolen = $this->loggedInClient();

        // A request of the second session: "close all the others" runs between its read and its write.
        $output = $this->wp(
            'eval-file',
            '/var/www/html/wp-content/plugins/lavolta-core/tests/Support/Http/late-flash.php',
            (string) $stolen->cookie('wordpress_logged_in_'),
            (string) $this->userId($this->accounts['ADMIN_USER']),
            (string) $owner->sessionToken(),
        );

        self::assertStringContainsString('closed while writing', $output);
        self::assertNull($this->session($stolen), 'the closed session is not written back');
        self::assertCount(1, $this->sessions());
        self::assertFalse($this->isSignedIn($stolen));
        self::assertTrue($this->isSignedIn($owner));

        // What that write left behind goes away at the next login.
        $this->loggedInClient();
        self::assertSame([], $this->pluginData($stolen));
    }

    public function testASessionLastsTwelveHoursAtMost(): void
    {
        $client = $this->loggedInClient();

        $expiration = $this->session($client)['expiration'];
        self::assertEqualsWithDelta(time() + 43200, $expiration, 30);
        self::assertSame((string) $expiration, explode('|', urldecode((string) $client->cookie('wordpress_logged_in_')))[1]);
    }

    public function testRememberMeIsGone(): void
    {
        $client = $this->client();

        self::assertStringContainsString('.login form .forgetmenot{display:none}', $client->get('/wp-login.php')->body);
        $response = $this->login($client, $this->accounts['ADMIN_USER'], $this->accounts['ADMIN_PASSWORD'], ['rememberme' => 'forever']);

        self::assertSame(302, $response->status);
        $auth = preg_grep('/^wordpress_(?!test)/', $response->setCookies());
        self::assertNotEmpty($auth);
        foreach ($auth as $cookie) {
            self::assertDoesNotMatchRegularExpression('/;\s*(expires|max-age)=/i', $cookie, 'the cookie ends with the browser');
        }
        self::assertEqualsWithDelta(time() + 43200, $this->session($client)['expiration'], 30);
    }

    public function testAfterThePlainLoginTheManagerLandsOnTheHomeOfThePlugin(): void
    {
        $client = $this->client();
        $default = $this->login($client, $this->accounts['ADMIN_USER'], $this->accounts['ADMIN_PASSWORD'], ['redirect_to' => self::BASE_URL . '/wp-admin/']);
        self::assertSame(302, $default->status);
        self::assertStringEndsWith('/wp-admin/admin.php?page=lavolta', (string) $default->header('location'));

        $other = $this->client();
        $precise = $this->login($other, $this->accounts['ADMIN_USER'], $this->accounts['ADMIN_PASSWORD'], ['redirect_to' => self::BASE_URL . '/wp-admin/admin.php?page=lavolta-accesso']);
        self::assertStringEndsWith('page=lavolta-accesso', (string) $precise->header('location'), 'a precise destination is kept');
    }

    public function testChangingThePasswordFromTheCommandLineEndsEverySession(): void
    {
        $first = $this->loggedInClient();
        $second = $this->loggedInClient();

        $this->wp('user', 'update', $this->accounts['ADMIN_USER'], '--user_pass=another long password 12345', '--skip-email');

        self::assertFalse($this->isSignedIn($first), 'the old session must end when the password changes');
        self::assertFalse($this->isSignedIn($second));
        self::assertFalse($this->canLogIn($this->accounts['ADMIN_PASSWORD']));
        self::assertTrue($this->canLogIn('another long password 12345'));
    }

    public function testDeletingTheAccountEndsTheSession(): void
    {
        $this->wp('user', 'create', 'temporaneo', 'temporaneo@lavolta.test', '--role=administrator', '--user_pass=temporaneo password 12345');
        try {
            $client = $this->client();
            self::assertSame(302, $this->login($client, 'temporaneo', 'temporaneo password 12345')->status);
            self::assertTrue($this->isSignedIn($client));

            $this->wp('user', 'delete', 'temporaneo', '--yes');

            self::assertFalse($this->isSignedIn($client));
        } finally {
            if ($this->userId('temporaneo') > 0) {
                $this->wp('user', 'delete', 'temporaneo', '--yes');
            }
        }
    }

    public function testSessionCookieFlagsAndTheTokenIsNotPrinted(): void
    {
        $client = $this->client();
        $response = $this->login($client, $this->accounts['ADMIN_USER'], $this->accounts['ADMIN_PASSWORD']);

        foreach (preg_grep('/^wordpress_(?!test)/', $response->setCookies()) as $cookie) {
            self::assertMatchesRegularExpression('/;\s*httponly\b/i', $cookie);
            self::assertDoesNotMatchRegularExpression('/;\s*secure\b/i', $cookie, 'plain HTTP on the test site');
        }
        self::assertStringNotContainsString((string) $client->sessionToken(), $client->get(self::adminPath('lavolta'))->body);
    }
}
