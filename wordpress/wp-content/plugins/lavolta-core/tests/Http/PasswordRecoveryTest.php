<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\FakeSmtpServer;
use LaVolta\Tests\Support\Http\HttpClient;
use LaVolta\Tests\Support\Http\HttpResponse;
use LaVolta\Tests\Support\Http\HttpTestCase;

/** "Password dimenticata?": generic answer, limit, SMTP of the plugin, link valid one hour, rules of the new password. */
final class PasswordRecoveryTest extends HttpTestCase
{
    private const NEW_PASSWORD = 'Il-gatto-dorme-sul-divano-blu-77';

    private ?FakeSmtpServer $smtp = null;

    protected function tearDown(): void
    {
        $this->smtp?->stop();
        $this->smtp = null;
        parent::tearDown();
    }

    private function startSmtp(): FakeSmtpServer
    {
        return $this->smtp = FakeSmtpServer::start('ok', 2525, '0.0.0.0');
    }

    private function ask(HttpClient $client, string $who): HttpResponse
    {
        return $client->post('/wp-login.php?action=lostpassword', ['user_login' => $who, 'redirect_to' => '', 'wp-submit' => 'x']);
    }

    private function resetLink(): string
    {
        $messages = $this->smtp->messages();
        self::assertNotEmpty($messages, 'no e-mail arrived');
        $body = $messages[count($messages) - 1]['data'];
        if (stripos($body, 'Content-Transfer-Encoding: quoted-printable') !== false) {
            $body = quoted_printable_decode($body);
        }
        self::assertSame(1, preg_match('#http://127\.0\.0\.1:8082(/wp-login\.php\?\S*action=rp\S*)#', $body, $m), $body);
        return $m[1];
    }

    /** Follows the link as a browser would and returns the page with the form. */
    private function openLink(HttpClient $client, string $link): HttpResponse
    {
        $first = $client->get($link);
        return $first->status === 302 ? $client->get((string) $first->location()) : $first;
    }

    private function choose(HttpClient $client, string $password): HttpResponse
    {
        $form = $this->form($client, '/wp-login.php?action=rp', 'rp_key');
        return $client->post('/wp-login.php?action=resetpass', ['pass1' => $password, 'pass2' => $password] + $form->fields);
    }

    public function testKnownAndUnknownAccountsGetTheSameAnswer(): void
    {
        $this->startSmtp();

        $answers = [];
        foreach ([$this->accounts['ADMIN_USER'], $this->accounts['ADMIN_EMAIL'], 'nessuno', 'nessuno@example.com'] as $who) {
            $response = $this->ask($this->client(), $who);
            $answers[] = [$response->status, $response->location(), $response->body];
        }

        self::assertCount(1, array_unique(array_map('serialize', $answers)));
        self::assertSame(302, $answers[0][0]);
        self::assertStringContainsString('checkemail=confirm', (string) $answers[0][1]);
        self::assertCount(2, $this->smtp->messages(), 'only the existing account gets mail');
        self::assertSame(['admin@lavolta.test'], $this->smtp->messages()[0]['rcpt_to']);
        self::assertSame('sito@lavolta.test', $this->smtp->messages()[0]['mail_from']);
    }

    public function testRequestsAreLimited(): void
    {
        $this->startSmtp();
        $client = $this->client();

        for ($i = 0; $i < 5; $i++) {
            self::assertSame(302, $this->ask($client, $this->accounts['ADMIN_USER'])->status, "request $i");
        }
        foreach ([$this->accounts['ADMIN_USER'], 'nessuno'] as $who) {
            $refused = $this->ask($client, $who);
            self::assertSame(200, $refused->status);
            self::assertStringContainsString('Troppe richieste', $refused->body);
        }
        self::assertCount(5, $this->smtp->messages());
    }

    public function testAMailServerThatDoesNotAnswerDoesNotRevealTheAccount(): void
    {
        $known = $this->ask($this->client(), $this->accounts['ADMIN_USER']);
        $unknown = $this->ask($this->client(), 'nessuno');

        self::assertSame([302, $unknown->location()], [$known->status, $known->location()]);
        self::assertStringContainsString('Password recovery e-mail could not be sent', self::pluginLog());
    }

    public function testARecoveryMailThatFailedIsSentWhenAskedAgainWithTheServerBack(): void
    {
        $this->ask($this->client(), $this->accounts['ADMIN_USER']); // the server is off
        self::assertStringContainsString('A WordPress e-mail could not be sent', self::pluginLog());

        $smtp = $this->startSmtp();
        $this->ask($this->client(), $this->accounts['ADMIN_USER']);

        self::assertCount(1, $smtp->messages(), 'PHPMailer of WordPress, through the server of the plugin');
        self::assertSame('smtp-user', $smtp->messages()[0]['auth_user']);
        self::assertStringContainsString('From: "La Volta (test)" <sito@lavolta.test>', $smtp->messages()[0]['data']);
        self::assertSame(200, $this->openLink($this->client(), $this->resetLink())->status);
    }

    public function testTheLinkSetsANewPasswordThatFollowsTheRulesAndEndsTheSessions(): void
    {
        $this->startSmtp();
        $logged = $this->loggedInClient();
        $original = (string) $this->scalar('SELECT user_pass FROM {{_}}users WHERE user_login = ?', [$this->accounts['ADMIN_USER']]);
        $visitor = $this->client();
        $this->ask($visitor, $this->accounts['ADMIN_USER']);
        self::assertSame(200, $this->openLink($visitor, $this->resetLink())->status);

        $weak = $this->choose($visitor, 'Password123456');
        self::assertStringContainsString('troppo comune o prevedibile', $weak->body);
        // Read from the database: a successful login would cancel the recovery link.
        $hash = fn (): string => (string) $this->scalar('SELECT user_pass FROM {{_}}users WHERE user_login = ?', [$this->accounts['ADMIN_USER']]);
        self::assertSame($original, $hash(), 'the weak password was not saved');

        $this->choose($visitor, self::NEW_PASSWORD);
        self::assertNotSame($original, $hash());

        self::assertTrue($this->canLogIn(self::NEW_PASSWORD));
        self::assertFalse($this->canLogIn($this->accounts['ADMIN_PASSWORD']));
        self::assertFalse($this->isSignedIn($logged));
    }

    public function testTheLinkIsValidForOneHour(): void
    {
        $this->startSmtp();
        $visitor = $this->client();
        $this->ask($visitor, $this->accounts['ADMIN_USER']);
        $link = $this->resetLink();
        [, $hash] = explode(':', (string) $this->scalar('SELECT user_activation_key FROM {{_}}users WHERE user_login = ?', [$this->accounts['ADMIN_USER']]), 2);
        $age = fn (int $seconds) => $this->db->prepare('UPDATE {{_}}users SET user_activation_key = ? WHERE user_login = ?')
            ->execute([(time() - $seconds) . ':' . $hash, $this->accounts['ADMIN_USER']]);

        $age(3500);
        self::assertStringContainsString('rp_key', $this->openLink($this->client(), $link)->body, 'after 58 minutes');

        $age(3700);
        $late = $this->client()->get($link);
        $page = $late->status === 302 ? $this->client()->get((string) $late->location()) : $late;
        self::assertStringNotContainsString('name="rp_key"', $page->body, 'after 62 minutes');
    }
}
