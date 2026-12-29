<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpClient;
use LaVolta\Tests\Support\Http\HttpTestCase;

/**
 * Strumenti > Esporta / Cancella dati personali of WordPress on the data of the plugin (SPEC §32): the eraser
 * anonymises, never deletes, and keeps what is still needed.
 */
final class PrivacyToolsTest extends HttpTestCase
{
    private const EMAIL = 'mario.rossi@example.test';

    protected function tearDown(): void
    {
        $this->db->exec("DELETE FROM {{_}}posts WHERE post_type = 'user_request'");
        // WordPress keeps the folder of its export files: the other tests expect an empty "uploads".
        $exports = '/var/www/html/wp-content/uploads/wp-personal-data-exports';
        if (is_dir($exports)) {
            array_map('unlink', glob($exports . '/*') ?: []);
            rmdir($exports);
        }
        parent::tearDown();
    }

    /** One old stay from the website (request + booking + e-mail), one request still to answer. */
    private function seed(): void
    {
        $apartment = (int) $this->scalar("SELECT id FROM {{apartments}} WHERE slug = 'rosa'");
        $request = $this->db->prepare('INSERT INTO {{booking_requests}} (reference, apartment_id, check_in, check_out, adults, first_name, last_name, email, phone, notes, locale, status, privacy_accepted_at, decided_at)
            VALUES (?, ?, ?, ?, 2, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), ?)');
        $request->execute(['TEST-OLD1', $apartment, '2020-06-10', '2020-06-15', 'Mario', 'Rossi', self::EMAIL, '3331112222', 'Allergia <b>noci</b>', 'it', 'confirmed', '2020-05-01 10:00:00']);
        $old = (int) $this->db->lastInsertId();
        $this->db->prepare("INSERT INTO {{bookings}} (booking_request_id, apartment_id, origin, status, check_in, check_out, adults, guest_name, email, phone) VALUES (?, ?, 'website', 'confirmed', '2020-06-10', '2020-06-15', 2, 'Mario Rossi', ?, '3331112222')")
            ->execute([$old, $apartment, self::EMAIL]);
        $this->db->prepare("INSERT INTO {{email_outbox}} (type, booking_request_id, subject, body) VALUES ('request_confirmed', ?, 'Oggetto', 'Gentile Mario Rossi')")->execute([$old]);
        $request->execute(['TEST-NEW1', $apartment, '2027-06-10', '2027-06-15', 'Mario', 'Rossi', self::EMAIL, '3331112222', null, 'it', 'pending', null]);
    }

    /** @return array{int, string} id of the request of WordPress and the nonce of its row on the screen */
    private function userRequest(HttpClient $client, string $action, string $screen): array
    {
        $this->wp('eval', "wp_create_user_request('" . self::EMAIL . "', '$action', [], 'confirmed');");
        $id = (int) $this->scalar("SELECT ID FROM {{_}}posts WHERE post_type = 'user_request' AND post_name = ?", [$action]);
        $body = $client->get('/wp-admin/' . $screen)->body;
        self::assertSame(1, preg_match('/data-request-id="' . $id . '"\s+data-nonce="([a-f0-9]+)"/', preg_replace('/\s+/', ' ', $body), $m), 'the row of the request on ' . $screen);
        return [$id, $m[1]];
    }

    /**
     * Calls every exporter or eraser as the script of the screen does.
     *
     * @return list<array<string, mixed>> what each one answered
     */
    private function run_(HttpClient $client, string $kind, string $field, int $id, string $nonce): array
    {
        $count = (int) $this->wp('eval', 'echo count(apply_filters("wp_privacy_personal_data_' . ($kind === 'export' ? 'exporters' : 'erasers') . '", []));');
        $answers = [];
        for ($i = 1; $i <= $count; $i++) {
            $response = $client->post('/wp-admin/admin-ajax.php', [
                'action' => "wp-privacy-$kind-personal-data", 'id' => (string) $id, 'security' => $nonce, $field => (string) $i, 'page' => '1', 'sendAsEmail' => 'false',
            ]);
            $json = json_decode($response->body, true);
            self::assertTrue($json['success'] ?? false, $response->body);
            $answers[] = (array) $json['data'];
        }
        return $answers;
    }

    public function testTheExportListsEverythingHeldAboutTheAddress(): void
    {
        $this->seed();
        $output = $this->wp('eval', 'echo "JSON:", wp_json_encode(LaVolta\Wp\Privacy::export("' . strtoupper(self::EMAIL) . '"));', '--user=' . $this->accounts['ADMIN_USER']);
        $export = json_decode(substr($output, (int) strpos($output, 'JSON:') + 5), true, 512, JSON_THROW_ON_ERROR);

        self::assertTrue($export['done']);
        self::assertSame(['lavolta-requests' => 2, 'lavolta-bookings' => 1, 'lavolta-emails' => 1], array_count_values(array_column($export['data'], 'group_id')));
        $text = json_encode($export['data'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        foreach (['TEST-OLD1', 'TEST-NEW1', '10/06/2020', 'Rosa', '3331112222', 'Gentile Mario Rossi'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
        self::assertStringContainsString('Allergia &lt;b&gt;noci&lt;/b&gt;', $text, 'what a visitor typed is escaped');
    }

    public function testTheExportOfTheScreenRunsTheExporterOfThePlugin(): void
    {
        $this->seed();
        $client = $this->loggedInClient();
        [$id, $nonce] = $this->userRequest($client, 'export_personal_data', 'export-personal-data.php');

        $answers = $this->run_($client, 'export', 'exporter', $id, $nonce);

        self::assertNotSame([], $answers);
        $file = $this->scalar("SELECT meta_value FROM {{_}}postmeta WHERE post_id = ? AND meta_key = '_export_file_name'", [$id]);
        self::assertNotNull($file, 'the archive was made');
        $zip = new \ZipArchive();
        self::assertTrue($zip->open('/var/www/html/wp-content/uploads/wp-personal-data-exports/' . $file));
        $json = (string) $zip->getFromName('export.json');
        $zip->close();
        self::assertStringContainsString('TEST-OLD1', $json);
        @unlink('/var/www/html/wp-content/uploads/wp-personal-data-exports/' . $file);
    }

    public function testTheEraserAnonymisesAndKeepsWhatIsStillNeeded(): void
    {
        $this->seed();
        $rows = fn (): array => [$this->countRows('booking_requests'), $this->countRows('bookings'), $this->countRows('email_outbox')];
        $before = $rows();
        $client = $this->loggedInClient();
        [$id, $nonce] = $this->userRequest($client, 'remove_personal_data', 'erase-personal-data.php');

        $answers = $this->run_($client, 'erase', 'eraser', $id, $nonce);

        $messages = implode(' ', array_merge([], ...array_column($answers, 'messages')));
        self::assertStringContainsString('TEST-NEW1', $messages);
        self::assertStringContainsString('ancora in attesa di risposta', $messages);
        self::assertSame($before, $rows(), 'nothing is deleted');
        self::assertSame('[eliminato]', $this->scalar("SELECT first_name FROM {{booking_requests}} WHERE reference = 'TEST-OLD1'"));
        self::assertSame('Mario', $this->scalar("SELECT first_name FROM {{booking_requests}} WHERE reference = 'TEST-NEW1'"), 'still to be answered');
        self::assertSame('[eliminato]', $this->scalar('SELECT guest_name FROM {{bookings}}'));
        self::assertSame('confirmed', $this->scalar('SELECT status FROM {{bookings}}'), 'the dates stay occupied');
        self::assertNull($this->scalar('SELECT body FROM {{email_outbox}}'));
        $history = (string) json_encode($this->db->query('SELECT * FROM {{audit_log}}')->fetchAll());
        self::assertStringContainsString('anonymized', $history);
        foreach (['Mario', 'Rossi', 'example.test', '3331112222'] as $personal) {
            self::assertStringNotContainsString($personal, $history);
        }
    }

    public function testAStayNotOverIsRetained(): void
    {
        $apartment = (int) $this->scalar("SELECT id FROM {{apartments}} WHERE slug = 'rosa'");
        $this->db->prepare("INSERT INTO {{bookings}} (apartment_id, origin, status, check_in, check_out, adults, guest_name, email) VALUES (?, 'phone', 'confirmed', '2035-06-10', '2035-06-15', 2, 'Mario Rossi', ?)")
            ->execute([$apartment, self::EMAIL]);

        $output = $this->wp('eval', 'echo "JSON:", wp_json_encode(LaVolta\Wp\Privacy::erase("' . self::EMAIL . '"));', '--user=' . $this->accounts['ADMIN_USER']);
        $answer = json_decode(substr($output, (int) strpos($output, 'JSON:') + 5), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame([false, true, true], [$answer['items_removed'], $answer['items_retained'], $answer['done']]);
        self::assertStringContainsString('non è ancora finito', $answer['messages'][0]);
        self::assertSame('Mario Rossi', $this->scalar('SELECT guest_name FROM {{bookings}}'));
    }

    public function testSomebodyWhoIsNotTheManagerGetsAndErasesNothing(): void
    {
        $this->seed();
        $snapshot = $this->snapshot();

        $output = $this->wp('eval', 'echo count(LaVolta\Wp\Privacy::export("' . self::EMAIL . '")["data"]), "/", (int) LaVolta\Wp\Privacy::erase("' . self::EMAIL . '")["items_removed"];', '--user=' . $this->accounts['EDITOR_USER']);
        self::assertStringEndsWith('0/0', trim($output));

        $editor = $this->editorClient();
        self::assertSame(403, $editor->get('/wp-admin/erase-personal-data.php')->status);
        $refused = $editor->post('/wp-admin/admin-ajax.php', ['action' => 'wp-privacy-erase-personal-data', 'id' => '1', 'eraser' => '1', 'page' => '1', 'security' => 'x']);
        self::assertStringNotContainsString('"success":true', $refused->body);
        $this->assertDatabaseUnchanged($snapshot, 'an editor');
    }

    public function testThePrivacyPageOfWordPressIsTheItalianOne(): void
    {
        $italian = (int) $this->scalar("SELECT k.post_id FROM {{_}}postmeta k JOIN {{_}}postmeta l ON l.post_id = k.post_id AND l.meta_key = '_lavolta_locale' AND l.meta_value = 'it'
            WHERE k.meta_key = '_lavolta_page_key' AND k.meta_value = 'privacy'");
        $option = fn (): int => (int) $this->scalar("SELECT option_value FROM {{_}}options WHERE option_name = 'wp_page_for_privacy_policy'");
        self::assertSame($italian, $option());

        $this->wp('eval', 'update_option("wp_page_for_privacy_policy", 0);');

        self::assertSame($italian, $option());
    }
}
