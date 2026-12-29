<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpTestCase;

/** WordPress is up but the connection of the plugin is refused: its pages say so, instead of the generic error. */
final class AdminDatabaseDownTest extends HttpTestCase
{
    private const MESSAGE = 'Il database non risponde in questo momento';

    public function testEveryPageOfThePluginSaysThatTheDatabaseDoesNotAnswer(): void
    {
        $client = $this->loggedInClient();
        $this->db->exec("INSERT INTO {{_}}options (option_name, option_value, autoload) VALUES ('lavolta_test_refuse_db', '1', 'no')");

        foreach (self::PLUGIN_PAGES as $page) {
            $response = $client->get(self::adminPath($page));
            self::assertSame(503, $response->status, $page);
            self::assertStringContainsString(self::MESSAGE, $response->body, $page);
            self::assertStringNotContainsString('SQLSTATE', $response->body, $page);
        }
        $post = $client->post(self::adminPath('lavolta-blocchi'), ['lavolta_form' => 'block']);
        self::assertSame(503, $post->status);
        self::assertStringContainsString('non è stata salvata nessuna modifica', $post->body);
    }

    public function testSomebodyWithoutTheCapabilityIsStillRefused(): void
    {
        $client = $this->editorClient();
        $this->db->exec("INSERT INTO {{_}}options (option_name, option_value, autoload) VALUES ('lavolta_test_refuse_db', '1', 'no')");

        $response = $client->get(self::adminPath('lavolta'));

        self::assertSame(403, $response->status);
        self::assertStringNotContainsString(self::MESSAGE, $response->body);
    }
}
