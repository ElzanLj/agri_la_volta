<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpClient;
use LaVolta\Tests\Support\Http\HttpResponse;
use LaVolta\Tests\Support\Http\HttpTestCase;

/**
 * The limit of login attempts when the plugin's connection to the database is refused (the option that does it
 * works on a test site only): the count goes on over the connection of WordPress.
 */
final class LoginLimitFallbackTest extends HttpTestCase
{
    private const TOO_MANY = 'Troppi tentativi non riusciti';

    private function refuseThePluginConnection(): void
    {
        $this->db->exec("INSERT INTO {{_}}options (option_name, option_value, autoload) VALUES ('lavolta_test_refuse_db', '1', 'off')");
    }

    private function attempt(HttpClient $client, ?string $password = null): HttpResponse
    {
        return $this->login($client, $this->accounts['ADMIN_USER'], $password ?? $this->accounts['ADMIN_PASSWORD']);
    }

    private function failureNoted(): bool
    {
        return $this->scalar("SELECT option_value FROM {{_}}options WHERE option_name = 'lavolta_login_limit_failure'") !== null;
    }

    public function testTheLimitStaysOnOverTheConnectionOfWordPress(): void
    {
        $this->refuseThePluginConnection();
        $client = $this->client();
        for ($i = 1; $i <= 5; $i++) {
            self::assertStringNotContainsString(self::TOO_MANY, $this->attempt($client, "sbagliata-$i-xxxxx")->body);
        }

        $sixth = $this->attempt($client);

        self::assertSame(200, $sixth->status, 'even the right password is refused');
        self::assertStringContainsString(self::TOO_MANY, $sixth->body);
        self::assertSame(5, $this->countRows('rate_limit_hits', "bucket = 'admin_login'"), 'a refused attempt is not kept');
        self::assertSame(5, $this->countRows('rate_limit_hits', "bucket = 'admin_login_failed'"));
        self::assertSame(5, $this->countRows('rate_limit_hits', "bucket = 'admin_login' AND ABS(TIMESTAMPDIFF(SECOND, created_at, UTC_TIMESTAMP())) < 60"), 'in UTC, like the others');
        self::assertTrue($this->failureNoted(), 'Site Health says so');
        self::assertStringContainsString('Login limit not available', self::pluginLog());
    }

    public function testASuccessfulLoginClearsTheCountOverTheConnectionOfWordPress(): void
    {
        $this->refuseThePluginConnection();
        $client = $this->client();
        $this->attempt($client, 'sbagliata-xxxxxxx');

        self::assertSame(302, $this->attempt($client)->status);
        self::assertSame(0, $this->countRows('rate_limit_hits', "bucket = 'admin_login'"));
    }

    public function testThePasswordRecoveryStaysLimitedToo(): void
    {
        $this->refuseThePluginConnection();
        $client = $this->client();
        $ask = static fn (): HttpResponse => $client->post('/wp-login.php?action=lostpassword', ['user_login' => 'nessuno@example.com']);
        for ($i = 1; $i <= 5; $i++) {
            self::assertSame(302, $ask()->status);
        }

        self::assertStringContainsString('Troppe richieste', $ask()->body);
    }

    public function testTheLimitOpensOnlyWhenTheTableOfTheAttemptsIsMissing(): void
    {
        $this->db->exec('RENAME TABLE {{rate_limit_hits}} TO {{_}}lavolta_hits_aside');
        try {
            $client = $this->client();
            for ($i = 1; $i <= 6; $i++) {
                self::assertStringNotContainsString(self::TOO_MANY, $this->attempt($client, "sbagliata-$i-xxxxx")->body);
            }

            self::assertSame(302, $this->attempt($client)->status, 'the owner is not locked out');
            self::assertTrue($this->failureNoted());
        } finally {
            $this->db->exec('RENAME TABLE {{_}}lavolta_hits_aside TO {{rate_limit_hits}}');
        }
    }

    public function testAnyOtherFailureOfTheCountKeepsTheDoorClosed(): void
    {
        // The table is there but refuses every new row, on both connections.
        $this->db->exec("ALTER TABLE {{rate_limit_hits}} ADD CONSTRAINT lavolta_test_full CHECK (bucket = 'nessuno')");
        try {
            $response = $this->attempt($this->client());

            self::assertSame(200, $response->status);
            self::assertStringContainsString(self::TOO_MANY, $response->body);
            self::assertTrue($this->failureNoted());
        } finally {
            $this->db->exec('ALTER TABLE {{rate_limit_hits}} DROP CONSTRAINT lavolta_test_full');
        }
    }
}
