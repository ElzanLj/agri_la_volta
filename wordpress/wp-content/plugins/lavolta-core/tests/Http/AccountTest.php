<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpClient;
use LaVolta\Tests\Support\Http\HttpResponse;
use LaVolta\Tests\Support\Http\HttpTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The "Accesso" page (password, "close all devices", recent accesses), the "confirm your password" page and
 * the confirmation asked by the screens of WordPress.
 */
final class AccountTest extends HttpTestCase
{
    private const NEW_PASSWORD = 'Il-gatto-dorme-sul-divano-blu-77';

    /** @param array<string, string> $values */
    private function accessForm(HttpClient $client, string $form, array $values): HttpResponse
    {
        return $this->submit($client, $this->form($client, self::adminPath('lavolta-accesso'), 'lavolta_form', $form), $values);
    }

    private function change(HttpClient $client, string $current, string $new, ?string $repeat = null): HttpResponse
    {
        return $this->accessForm($client, 'password', ['current_password' => $current, 'new_password' => $new, 'new_password_confirm' => $repeat ?? $new]);
    }

    private function confirmPath(string $to): string
    {
        return self::adminPath('lavolta-conferma-password', '&to=' . rawurlencode($to));
    }

    private function confirm(HttpClient $client, string $password, string $to = 'admin.php?page=lavolta-accesso'): HttpResponse
    {
        // A fresh confirmation redirects instead of showing the form: read it from a page that always asks.
        $sessionsReauth = $this->session($client)['lavolta_reauth_at'] ?? null;
        if ($sessionsReauth !== null) {
            $this->alterSession($client, ['lavolta_reauth_at' => 0]);
        }
        $form = $this->form($client, $this->confirmPath($to), 'to');
        if ($sessionsReauth !== null) {
            $this->alterSession($client, ['lavolta_reauth_at' => $sessionsReauth]);
        }
        return $this->submit($client, $form, ['password' => $password]);
    }

    private function isConfirmed(HttpClient $client): bool
    {
        return $client->get($this->confirmPath('admin.php?page=lavolta-accesso'))->status === 303;
    }

    // === The page =============================================================

    public function testThePageShowsTheUserTheLastAccessAndTheFailedAttempts(): void
    {
        $first = $this->loggedInClient();
        $this->login($this->client(), $this->accounts['ADMIN_USER'], 'sbagliata-uno-xxxx');
        $this->login($this->client(), $this->accounts['ADMIN_USER'], 'sbagliata-due-xxxx');
        $second = $this->loggedInClient();

        $body = $second->get(self::adminPath('lavolta-accesso'))->body;

        self::assertStringContainsString($this->accounts['ADMIN_USER'], $body);
        self::assertStringContainsString('Ultimo accesso riuscito prima di questo', $body);
        self::assertStringNotContainsString('nessuno (è il primo accesso registrato)', $body, 'the first login is remembered');
        self::assertMatchesRegularExpression('#Tentativi di accesso falliti nelle ultime 24 ore</dt>\s*<dd>2</dd>#', $body);
        self::assertStringContainsString('Cambia la password', $body);
        self::assertStringContainsString('Esci da tutti i dispositivi', $body);
        self::assertSame(200, $first->get(self::adminPath('lavolta-accesso'))->status);
    }

    public function testTheVeryFirstAccessSaysThereIsNoPreviousOne(): void
    {
        $body = $this->loggedInClient()->get(self::adminPath('lavolta-accesso'))->body;

        self::assertStringContainsString('nessuno (è il primo accesso registrato)', $body);
    }

    // === Changing the password ================================================

    public function testAWrongCurrentPasswordChangesNothingAndIsCounted(): void
    {
        $client = $this->loggedInClient();

        $response = $this->change($client, 'questa-non-e-la-password', self::NEW_PASSWORD);

        self::assertSame(422, $response->status);
        self::assertStringContainsString('La password attuale non è corretta.', $response->body);
        self::assertStringContainsString('aria-invalid="true"', $response->body);
        self::assertSame(1, $this->countRows('rate_limit_hits', "bucket = 'admin_login_failed'"));
        self::assertSame(1, $this->countRows('rate_limit_hits', "bucket = 'admin_reauth'"));
        self::assertSame(0, $this->countRows('audit_log', "action = 'password_changed'"));
        self::assertTrue($this->canLogIn($this->accounts['ADMIN_PASSWORD']));
        self::assertFalse($this->canLogIn(self::NEW_PASSWORD));
    }

    /** @return array<string, array{string, ?string, string}> */
    public static function badNewPasswords(): array
    {
        return [
            'too short' => ['Corta1!', null, 'almeno 12 caratteri'],
            'empty' => ['', null, 'Scrivi la nuova password'],
            'different repeat' => [self::NEW_PASSWORD, self::NEW_PASSWORD . 'x', 'Le due password non coincidono'],
            'a common one' => ['Agriturismo2026!', null, 'nome dell&#039;agriturismo'],
            'common without the name' => ['Password123456', null, 'troppo comune o prevedibile'],
            'the user name' => ['xx-admin-test-Qk7z!9', null, 'non può contenere il nome utente'],
            'the same as now' => ['correct horse battery staple 42', null, 'uguale a quella attuale'],
        ];
    }

    #[DataProvider('badNewPasswords')]
    public function testAnUnacceptableNewPasswordChangesNothingAndSaysWhy(string $new, ?string $repeat, string $message): void
    {
        $client = $this->loggedInClient();

        $response = $this->change($client, $this->accounts['ADMIN_PASSWORD'], $new, $repeat);

        self::assertSame(422, $response->status);
        self::assertStringContainsString($message, $response->body);
        self::assertSame(0, $this->countRows('rate_limit_hits', "bucket = 'admin_reauth'"), 'an obvious mistake does not use up an attempt');
        self::assertSame(0, $this->countRows('audit_log', "action = 'password_changed'"));
        self::assertTrue($this->canLogIn($this->accounts['ADMIN_PASSWORD']), 'the old password still works');
    }

    public function testChangingThePasswordWorksAndClosesTheOtherSessionsButNotThisOne(): void
    {
        $here = $this->loggedInClient();
        $phone = $this->loggedInClient();
        $token = $here->sessionToken();
        $login = $this->session($here)['login'];
        $this->alterSession($here, ['login' => $login - 100]);

        $response = $this->change($here, $this->accounts['ADMIN_PASSWORD'], self::NEW_PASSWORD);

        self::assertSame(303, $response->status, $response->body);
        self::assertStringEndsWith('page=lavolta-accesso', (string) $response->location());
        self::assertNotSame($token, $here->sessionToken(), 'a new session is issued');
        self::assertSame($login - 100, $this->session($here)['login'], 'the twelve hours do not start again');
        self::assertStringContainsString('Password cambiata', $here->get((string) $response->location())->body);
        self::assertStringNotContainsString('Password cambiata', $here->get((string) $response->location())->body, 'the message is shown once');
        self::assertTrue($this->isSignedIn($here), 'this session stays valid');
        self::assertFalse($this->isSignedIn($phone), 'the other device has to log in again');
        self::assertCount(1, $this->sessions());
        self::assertSame(1, $this->countRows('audit_log', "action = 'password_changed'"));

        self::assertFalse($this->canLogIn($this->accounts['ADMIN_PASSWORD']), 'the old password is refused');
        self::assertTrue($this->canLogIn(self::NEW_PASSWORD), 'the new one works');
    }

    public function testAPasswordWithQuotesAndAccentsWorksInTheLoginForm(): void
    {
        $password = "L'orto \"di casa\" è verde da 77 anni";

        self::assertSame(303, $this->change($this->loggedInClient(), $this->accounts['ADMIN_PASSWORD'], $password)->status);

        self::assertTrue($this->canLogIn($password));
        $client = $this->loggedInClient($password);
        self::assertSame(303, $this->confirm($client, $password)->status, 'and in the confirmation');
    }

    public function testThePasswordIsNeverWrittenAnywhere(): void
    {
        $client = $this->loggedInClient();
        $this->change($client, $this->accounts['ADMIN_PASSWORD'], self::NEW_PASSWORD);
        $this->change($client, 'sbagliata-xxxxxxxx-1', 'Un-Altra-Frase-Lunga-e-Casuale-9');

        $history = $this->db->query("SELECT CONCAT_WS(' ', summary, old_values, new_values) AS t FROM {{audit_log}}")->fetchAll(\PDO::FETCH_COLUMN);
        self::assertCount(1, $history, 'only the change that happened');
        self::assertStringContainsString('Password cambiata', $history[0]);
        $log = self::pluginLog();
        self::assertStringContainsString('Admin password changed', $log);
        foreach ([$this->accounts['ADMIN_PASSWORD'], self::NEW_PASSWORD, 'sbagliata-xxxxxxxx-1', 'Un-Altra-Frase-Lunga-e-Casuale-9', '$wp$'] as $secret) {
            self::assertStringNotContainsString($secret, $history[0] . $log);
        }
    }

    public function testThePasswordCannotBeGuessedWithUnlimitedTries(): void
    {
        $client = $this->loggedInClient();

        $statuses = [];
        for ($i = 1; $i <= 7; $i++) {
            $statuses[] = $this->change($client, "sbagliata-$i-xxxxx", self::NEW_PASSWORD)->status;
        }
        self::assertSame([422, 422, 422, 422, 422, 429, 429], $statuses);

        self::assertSame(429, $this->change($client, $this->accounts['ADMIN_PASSWORD'], self::NEW_PASSWORD)->status);
        self::assertTrue($this->canLogIn($this->accounts['ADMIN_PASSWORD']), 'and nothing changed');
    }

    // === Close all devices ====================================================

    public function testClosingAllDevicesEndsTheOtherSessionsKeepsThisOneAndKeepsThePassword(): void
    {
        $here = $this->loggedInClient();
        $phone = $this->loggedInClient();
        $tablet = $this->loggedInClient();

        $response = $this->accessForm($here, 'close', ['close_current_password' => $this->accounts['ADMIN_PASSWORD']]);

        self::assertSame(303, $response->status, $response->body);
        self::assertStringContainsString('La password non è cambiata', $here->get((string) $response->location())->body);
        self::assertTrue($this->isSignedIn($here), 'this session stays valid');
        self::assertFalse($this->isSignedIn($phone));
        self::assertFalse($this->isSignedIn($tablet));
        self::assertTrue($this->canLogIn($this->accounts['ADMIN_PASSWORD']), 'the password did not change');
        self::assertSame(1, $this->countRows('audit_log', "action = 'sessions_closed'"));

        $later = $this->loggedInClient();
        self::assertTrue($this->isSignedIn($later), 'a session opened afterwards works');
    }

    public function testClosingAllDevicesNeedsTheCurrentPassword(): void
    {
        $here = $this->loggedInClient();
        $phone = $this->loggedInClient();

        $wrong = $this->accessForm($here, 'close', ['close_current_password' => 'sbagliata-xxxxxxx']);
        $empty = $this->accessForm($here, 'close', ['close_current_password' => '']);

        self::assertSame(422, $wrong->status);
        self::assertStringContainsString('La password attuale non è corretta.', $wrong->body);
        self::assertSame(422, $empty->status);
        self::assertTrue($this->isSignedIn($phone), 'nobody was disconnected');
        self::assertSame(0, $this->countRows('audit_log', "action = 'sessions_closed'"));
    }

    // === Confirm the password for a sensitive action ==========================

    public function testTheConfirmationPageAsksForThePasswordAndRemembersWhereToGo(): void
    {
        $page = $this->loggedInClient()->get($this->confirmPath('admin.php?page=lavolta-accesso'));

        self::assertSame(200, $page->status);
        self::assertStringContainsString('Conferma la tua password', $page->body);
        self::assertStringContainsString('<title>Conferma la tua password</title>', $page->body);
        self::assertStringContainsString('name="to" value="admin.php?page=lavolta-accesso"', $page->body);
        self::assertStringContainsString('vale 5 minuti', $page->body);
    }

    /** @return array<string, array{string}> */
    public static function hostileTargets(): array
    {
        return [
            'another site' => ['https://evil.example/wp-admin/'],
            'protocol relative' => ['//evil.example'],
            'parent directory' => ['../wp-login.php'],
            'another page of WordPress' => ['users.php?action=delete'],
            'javascript' => ['javascript:alert(1)'],
        ];
    }

    #[DataProvider('hostileTargets')]
    public function testAHostileReturnAddressIsReplacedByTheHomeOfThePlugin(string $target): void
    {
        $client = $this->loggedInClient();
        $form = $this->form($client, $this->confirmPath($target), 'to');
        self::assertSame('admin.php?page=lavolta', $form->fields['to']);

        $response = $this->submit($client, $form, ['password' => $this->accounts['ADMIN_PASSWORD'], 'to' => $target]);

        self::assertSame(303, $response->status);
        self::assertSame(self::BASE_URL . '/wp-admin/admin.php?page=lavolta', $response->location(), 'never sent anywhere else');
    }

    public function testAWrongPasswordConfirmsNothingAndIsCounted(): void
    {
        $client = $this->loggedInClient();

        $wrong = $this->confirm($client, 'sbagliata-xxxxxxx');

        self::assertSame(422, $wrong->status);
        self::assertStringContainsString('La password non è corretta.', $wrong->body);
        self::assertStringContainsString('name="to" value="admin.php?page=lavolta-accesso"', $wrong->body, 'the destination is kept');
        self::assertFalse($this->isConfirmed($client));
        self::assertSame(1, $this->countRows('rate_limit_hits', "bucket = 'admin_reauth'"));
        self::assertSame(1, $this->countRows('rate_limit_hits', "bucket = 'admin_login_failed'"));
        self::assertSame(422, $this->confirm($client, '')->status);
    }

    public function testARightPasswordConfirmsForFiveMinutesInThisSessionOnly(): void
    {
        $client = $this->loggedInClient();
        $other = $this->loggedInClient();

        $ok = $this->confirm($client, $this->accounts['ADMIN_PASSWORD']);

        self::assertSame(303, $ok->status);
        self::assertSame(self::BASE_URL . '/wp-admin/admin.php?page=lavolta-accesso', $ok->location());
        self::assertTrue($this->isConfirmed($client), 'no new question while the confirmation is valid');
        self::assertFalse($this->isConfirmed($other), 'the other browser still has to confirm');

        $this->alterSession($client, ['lavolta_reauth_at' => time() - 290]);
        self::assertTrue($this->isConfirmed($client), 'after 4 minutes 50 seconds');
        $this->alterSession($client, ['lavolta_reauth_at' => time() - 310]);
        self::assertFalse($this->isConfirmed($client), 'after 5 minutes 10 seconds the question comes back');
    }

    public function testChangingThePasswordOrClosingAllDevicesClearsTheConfirmation(): void
    {
        $client = $this->loggedInClient();
        $this->confirm($client, $this->accounts['ADMIN_PASSWORD']);
        $this->change($client, $this->accounts['ADMIN_PASSWORD'], self::NEW_PASSWORD);
        self::assertFalse($this->isConfirmed($client), 'not kept after the password change');

        $this->confirm($client, self::NEW_PASSWORD);
        $this->accessForm($client, 'close', ['close_current_password' => self::NEW_PASSWORD]);
        self::assertFalse($this->isConfirmed($client), 'not kept after closing the other devices');
    }

    public function testTheConfirmationHasItsOwnLimitOfAttempts(): void
    {
        $client = $this->loggedInClient();

        $statuses = [];
        for ($i = 1; $i <= 6; $i++) {
            $statuses[] = $this->confirm($client, "sbagliata-$i-xxxxx")->status;
        }
        self::assertSame([422, 422, 422, 422, 422, 429], $statuses);
        self::assertSame(429, $this->confirm($client, $this->accounts['ADMIN_PASSWORD'])->status, 'refused while the limit is active');
        self::assertFalse($this->isConfirmed($client));
    }

    // === The screens of WordPress =============================================

    /** @param array<string, string> $values */
    private function saveProfile(HttpClient $client, array $values): HttpResponse
    {
        return $this->submit($client, $this->form($client, '/wp-admin/profile.php', 'pass1'), $values + ['action' => 'update']);
    }

    public function testChangingPasswordOrEmailInTheProfileAsksForTheConfirmationFirst(): void
    {
        $client = $this->loggedInClient();
        $before = $this->snapshot();

        foreach ([['pass1' => self::NEW_PASSWORD, 'pass2' => self::NEW_PASSWORD], ['email' => 'altro@lavolta.test']] as $values) {
            $response = $this->saveProfile($client, $values);
            self::assertSame(303, $response->status);
            self::assertStringContainsString('page=lavolta-conferma-password&to=profile.php', (string) $response->location());
        }
        $this->assertDatabaseUnchanged($before, 'nothing changed');
        self::assertNull($this->scalar("SELECT meta_value FROM {{_}}usermeta WHERE meta_key = '_new_email'"), 'no e-mail to the new address');

        $byUserEdit = $client->post('/wp-admin/user-edit.php?user_id=' . $this->userId($this->accounts['ADMIN_USER']), ['pass1' => self::NEW_PASSWORD, 'pass2' => self::NEW_PASSWORD]);
        self::assertStringContainsString('page=lavolta-conferma-password', (string) $byUserEdit->location(), 'the other address of the same form');
    }

    /** WordPress takes user_id from the body too, over the one in the address: the confirmation must not depend on it. */
    public function testNoUserIdInTheBodyAvoidsTheConfirmation(): void
    {
        $client = $this->loggedInClient();
        $me = $this->userId($this->accounts['ADMIN_USER']);
        $editor = $this->userId($this->accounts['EDITOR_USER']);
        $mine = $this->form($client, '/wp-admin/profile.php', 'pass1')->fields;
        $editors = $this->form($client, "/wp-admin/user-edit.php?user_id=$editor", 'pass1')->fields;
        $before = $this->snapshot();

        $changes = [
            'password' => ['pass1' => self::NEW_PASSWORD, 'pass2' => self::NEW_PASSWORD],
            'email' => ['email' => 'altro@lavolta.test'],
        ];
        foreach (['empty' => [$mine, ''], 'zero' => [$mine, '0'], 'the editor' => [$editors, (string) $editor]] as $case => [$fields, $userId]) {
            foreach (['/wp-admin/profile.php', "/wp-admin/user-edit.php?user_id=$me"] as $path) {
                foreach ($changes as $what => $values) {
                    $response = $client->post($path, $values + ['user_id' => $userId, 'action' => 'update'] + $fields);
                    self::assertSame(303, $response->status, "$case, $what, $path");
                    self::assertStringContainsString('page=lavolta-conferma-password', (string) $response->location(), "$case, $what, $path");
                }
            }
        }

        $this->assertDatabaseUnchanged($before, 'no password and no e-mail changed');
        self::assertNull($this->scalar("SELECT meta_value FROM {{_}}usermeta WHERE meta_key = '_new_email'"), 'no e-mail to the new address');
    }

    public function testAfterTheConfirmationTheProfileAppliesTheRulesOfThePassword(): void
    {
        $client = $this->loggedInClient();
        $this->confirm($client, $this->accounts['ADMIN_PASSWORD'], 'profile.php');

        $weak = $this->saveProfile($client, ['pass1' => 'Password123456', 'pass2' => 'Password123456']);
        self::assertStringContainsString('troppo comune o prevedibile', $weak->body);
        self::assertTrue($this->canLogIn($this->accounts['ADMIN_PASSWORD']));

        $good = $this->saveProfile($client, ['pass1' => self::NEW_PASSWORD, 'pass2' => self::NEW_PASSWORD]);
        self::assertSame(302, $good->status, $good->body);
        self::assertTrue($this->canLogIn(self::NEW_PASSWORD));
    }

    public function testTheRestApiDoesNotBypassTheConfirmationOrTheRules(): void
    {
        $client = $this->loggedInClient();
        $nonce = $this->restNonce($client);
        $post = fn (array $fields): HttpResponse => $client->post('/wp-json/wp/v2/users/me', $fields, ['X-WP-Nonce' => $nonce]);

        self::assertSame(403, $post(['password' => self::NEW_PASSWORD])->status);
        self::assertSame(403, $post(['email' => 'altro@lavolta.test'])->status);
        self::assertSame(200, $post(['nickname' => 'Il titolare'])->status, 'other fields need no confirmation');
        self::assertTrue($this->canLogIn($this->accounts['ADMIN_PASSWORD']));

        $this->confirm($client, $this->accounts['ADMIN_PASSWORD']);
        self::assertSame(400, $post(['password' => 'Password123456'])->status);
        self::assertTrue($this->canLogIn($this->accounts['ADMIN_PASSWORD']));
    }

    public function testEndingTheOtherSessionsFromTheProfileAsksForTheConfirmation(): void
    {
        $client = $this->loggedInClient();
        $phone = $this->loggedInClient();
        $body = $client->get('/wp-admin/profile.php')->body;
        self::assertSame(1, preg_match('/id="destroy-sessions"/', $body), 'the button of WordPress');
        $form = $this->form($client, '/wp-admin/profile.php', 'pass1');
        $request = [
            'action' => 'destroy-sessions',
            'nonce' => $form->fields['_wpnonce'],
            'user_id' => (string) $this->userId($this->accounts['ADMIN_USER']),
        ];

        $refused = $client->post('/wp-admin/admin-ajax.php', $request);
        self::assertStringContainsString('"success":false', $refused->body);
        self::assertTrue($this->isSignedIn($phone));

        $this->confirm($client, $this->accounts['ADMIN_PASSWORD']);
        $client->post('/wp-admin/admin-ajax.php', $request);
        self::assertFalse($this->isSignedIn($phone), 'after the confirmation WordPress does it');
    }
}
