<?php

declare(strict_types=1);

namespace LaVolta\Tests\Support\Http;

use LaVolta\Database\PrefixedPdo;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Base class of the tests that use the WordPress test site over HTTP. Every test starts with no sessions, no
 * attempt counted, empty history and the two accounts of tests/Http/accounts.env as prepare.sh left them.
 */
abstract class HttpTestCase extends TestCase
{
    protected const BASE_URL = 'http://127.0.0.1:8082';
    private const CONNECT_HOST = 'wordpress-test';
    private const DEBUG_LOG = '/var/www/html/wp-content/lavolta-storage/debug.log';
    protected const PLUGIN_LOGS = '/var/www/html/wp-content/lavolta-storage/logs';

    /** Tables whose content must not change when a request is refused. */
    private const WATCHED = [
        'apartments', 'apartment_translations', 'booking_requests', 'bookings', 'availability_blocks',
        'seasonal_rates', 'pricing_rules', 'audit_log', 'amenities', 'apartment_amenities',
        'site_settings', 'pages', 'page_translations', 'page_sections', 'page_section_translations',
        'email_outbox', 'rate_limit_hits', 'media', 'apartment_photos', 'videos',
    ];

    protected const PLUGIN_PAGES = [
        'lavolta', 'lavolta-richieste', 'lavolta-messaggi', 'lavolta-prenotazioni', 'lavolta-calendario', 'lavolta-blocchi', 'lavolta-listino',
        'lavolta-simulatore', 'lavolta-appartamenti', 'lavolta-servizi', 'lavolta-foto', 'lavolta-pagine', 'lavolta-impostazioni', 'lavolta-email', 'lavolta-storico', 'lavolta-export', 'lavolta-accesso', 'lavolta-conferma-password', 'lavolta-wordpress',
    ];

    protected PDO $db;

    /** @var array<string, string> */
    protected array $accounts = [];

    /** @var ?array<int, array{user_pass: string, user_email: string}> the accounts as prepared, read once */
    private static ?array $users = null;

    protected function setUp(): void
    {
        // The same file prepare.sh reads as shell variables.
        preg_match_all('/^([A-Z_]+)="?([^"\r\n]*)"?/m', (string) file_get_contents(__DIR__ . '/../../Http/accounts.env'), $m);
        $this->accounts = array_combine($m[1], $m[2]);

        $this->db = new PrefixedPdo(
            'wph_',
            sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', getenv('WORDPRESS_DB_HOST'), getenv('WORDPRESS_DB_NAME')),
            (string) getenv('WORDPRESS_DB_USER'),
            (string) getenv('WORDPRESS_DB_PASSWORD'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC],
        );
        $this->db->exec("SET time_zone = '+00:00'");
        self::assertSame(self::BASE_URL, $this->scalar("SELECT option_value FROM {{_}}options WHERE option_name = 'siteurl'"), 'not the test site');

        self::$users ??= array_column(
            $this->db->query('SELECT ID, user_pass, user_email FROM {{_}}users')->fetchAll(),
            null,
            'ID',
        );
        $this->reset();
    }

    protected function tearDown(): void
    {
        $this->reset();

        // No PHP notice, warning or error in the site while the test ran.
        // Except one: WordPress itself warns when it cannot reach wordpress.org, and the test site blocks every
        // outgoing request on purpose (WP_HTTP_BLOCK_EXTERNAL).
        $problems = preg_grep('/PHP (Notice|Warning|Deprecated|Fatal|Parse)/', explode("\n", self::debugLog()));
        $problems = preg_grep('/Something may be wrong with WordPress\.org/', $problems, PREG_GREP_INVERT);
        if (is_file(self::DEBUG_LOG)) {
            file_put_contents(self::DEBUG_LOG, '');
        }
        self::assertSame([], array_values($problems), 'PHP messages in debug.log');
    }

    private function reset(): void
    {
        foreach (['rate_limit_hits', 'audit_log', 'email_outbox', 'contact_messages', 'bookings', 'booking_requests', 'availability_blocks'] as $table) {
            $this->db->exec("DELETE FROM {{{$table}}}");
        }
        $this->db->exec("DELETE FROM {{_}}usermeta WHERE meta_key IN ('session_tokens', 'lavolta_last_login', '_new_email', 'lavolta_wp_full')");
        $this->db->exec("DELETE FROM {{_}}usermeta WHERE meta_key LIKE 'lavolta\\_sess\\_%'");
        $this->db->exec("DELETE FROM {{_}}options WHERE option_name = 'lavolta_test_refuse_db'");
        $this->db->exec("DELETE FROM {{_}}options WHERE option_name = 'lavolta_test_read_tables'");
        $this->db->exec("DELETE FROM {{_}}options WHERE option_name = 'lavolta_login_limit_failure'");
        foreach (self::$users ?? [] as $id => $user) {
            $this->db->prepare("UPDATE {{_}}users SET user_pass = ?, user_email = ?, user_activation_key = '' WHERE ID = ?")
                ->execute([$user['user_pass'], $user['user_email'], $id]);
        }
    }

    // === Clients ================================================================

    protected function client(): HttpClient
    {
        return new HttpClient(self::BASE_URL, self::CONNECT_HOST);
    }

    /**
     * The login form of WordPress, as a browser uses it: first the page (it sets the test cookie), then the POST.
     *
     * @param array<string, string> $extra
     */
    protected function login(HttpClient $client, string $user, string $password, array $extra = []): HttpResponse
    {
        $client->get('/wp-login.php');
        return $client->post('/wp-login.php', $extra + [
            'log' => $user,
            'pwd' => $password,
            'testcookie' => '1',
            'wp-submit' => 'Log In',
            'redirect_to' => self::BASE_URL . '/wp-admin/admin.php?page=lavolta',
        ]);
    }

    protected function loggedInClient(?string $password = null): HttpClient
    {
        $client = $this->client();
        $response = $this->login($client, $this->accounts['ADMIN_USER'], $password ?? $this->accounts['ADMIN_PASSWORD']);
        self::assertSame(302, $response->status, 'login failed');
        return $client;
    }

    protected function editorClient(): HttpClient
    {
        $client = $this->client();
        self::assertSame(302, $this->login($client, $this->accounts['EDITOR_USER'], $this->accounts['EDITOR_PASSWORD'])->status);
        return $client;
    }

    protected function canLogIn(string $password): bool
    {
        $ok = $this->login($this->client(), $this->accounts['ADMIN_USER'], $password)->status === 302;
        $this->db->exec('DELETE FROM {{rate_limit_hits}}'); // a probe, not an attempt of the test
        return $ok;
    }

    /** The nonce of the REST API for the client's session, from the address WordPress has for it. */
    protected function restNonce(HttpClient $client): string
    {
        $response = $client->get('/wp-admin/admin-ajax.php?action=rest-nonce');
        self::assertMatchesRegularExpression('/^[a-f0-9]{10}$/', $response->body);
        return $response->body;
    }

    protected static function adminPath(string $page, string $query = ''): string
    {
        return '/wp-admin/admin.php?page=' . $page . $query;
    }

    /** True when the answer is a page of the admin, not the way to the login form. */
    protected function isSignedIn(HttpClient $client): bool
    {
        return $client->get(self::adminPath('lavolta'))->status === 200;
    }

    /** The form of a page, read with the client's session. */
    protected function form(HttpClient $client, string $path, string $field, ?string $value = null): Form
    {
        $response = $client->get($path);
        $form = Form::find($response->body, $field, $value);
        self::assertNotNull($form, "no form with $field on $path (status {$response->status})");
        return $form;
    }

    /**
     * Fills and sends a form of a page of the plugin, as a browser does.
     *
     * @param array<string, string> $values
     * @param array<string, string> $headers
     */
    protected function submit(HttpClient $client, Form $form, array $values, array $headers = []): HttpResponse
    {
        return $client->post($form->action, $values + $form->fields, $headers);
    }

    // === Sessions, database =====================================================

    protected function userId(string $login): int
    {
        return (int) $this->scalar('SELECT ID FROM {{_}}users WHERE user_login = ?', [$login]);
    }

    /** @return array<string, array<string, mixed>> the stored sessions of the admin */
    protected function sessions(): array
    {
        $value = $this->scalar("SELECT meta_value FROM {{_}}usermeta WHERE user_id = ? AND meta_key = 'session_tokens'", [$this->userId($this->accounts['ADMIN_USER'])]);
        return $value === null ? [] : unserialize((string) $value, ['allowed_classes' => false]);
    }

    /** @return array<string, mixed>|null the session WordPress stores, with the data the plugin keeps for it */
    protected function session(HttpClient $client): ?array
    {
        $session = $this->sessions()[hash('sha256', (string) $client->sessionToken())] ?? null;
        return $session === null ? null : $this->pluginData($client) + $session;
    }

    /** @return array<string, mixed> what the plugin keeps for the client's session, even if it is closed */
    protected function pluginData(HttpClient $client): array
    {
        $value = $this->scalar('SELECT meta_value FROM {{_}}usermeta WHERE user_id = ? AND meta_key = ?', [
            $this->userId($this->accounts['ADMIN_USER']), self::pluginKey($client),
        ]);
        return $value === null ? [] : unserialize((string) $value, ['allowed_classes' => false]);
    }

    protected static function pluginKey(HttpClient $client): string
    {
        return 'lavolta_sess_' . hash('sha256', (string) $client->sessionToken());
    }

    /**
     * Changes the data of the client's session, as time passing would: "login" belongs to WordPress, the
     * "lavolta_" keys to the plugin.
     *
     * @param array<string, int> $values
     */
    protected function alterSession(HttpClient $client, array $values): void
    {
        $sessions = $this->sessions();
        $key = hash('sha256', (string) $client->sessionToken());
        self::assertArrayHasKey($key, $sessions, 'the client has no session');
        $admin = $this->userId($this->accounts['ADMIN_USER']);

        $own = array_filter($values, static fn (string $name): bool => str_starts_with($name, 'lavolta_'), ARRAY_FILTER_USE_KEY);
        if ($own !== []) {
            $data = $own + $this->pluginData($client);
            $this->db->prepare('DELETE FROM {{_}}usermeta WHERE user_id = ? AND meta_key = ?')->execute([$admin, self::pluginKey($client)]);
            $this->db->prepare('INSERT INTO {{_}}usermeta (user_id, meta_key, meta_value) VALUES (?, ?, ?)')
                ->execute([$admin, self::pluginKey($client), serialize($data)]);
        }
        $core = array_diff_key($values, $own);
        if ($core !== []) {
            $sessions[$key] = $core + $sessions[$key];
            $this->db->prepare("UPDATE {{_}}usermeta SET meta_value = ? WHERE user_id = ? AND meta_key = 'session_tokens'")
                ->execute([serialize($sessions), $admin]);
        }
    }

    /** WP-CLI on the test site, inside the container that runs the tests. */
    protected function wp(string ...$arguments): string
    {
        $process = proc_open(
            ['wp', '--path=/var/www/html', ...$arguments],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        self::assertSame(0, proc_close($process), $output);
        return $output;
    }

    /** @param list<mixed> $params */
    protected function scalar(string $sql, array $params = []): mixed
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);
        $value = $statement->fetchColumn();
        return $value === false ? null : $value;
    }

    protected function countRows(string $table, string $where = '1=1'): int
    {
        return (int) $this->scalar("SELECT COUNT(*) FROM {{{$table}}} WHERE {$where}");
    }

    /** @return array<string, string> checksums of the watched tables, plus accounts */
    protected function snapshot(): array
    {
        $result = [];
        foreach (self::WATCHED as $table) {
            $row = $this->db->query("CHECKSUM TABLE {{{$table}}}")->fetch();
            $result[$table] = (string) $row['Checksum'];
        }
        $result['wp_pages'] = serialize($this->db->query("SELECT p.ID, p.post_name, p.post_parent, p.post_status, p.post_title, p.post_excerpt, p.post_content, m.meta_key, m.meta_value FROM {{_}}posts p
            JOIN {{_}}postmeta m ON m.post_id = p.ID AND m.meta_key IN ('_lavolta_page_key', '_lavolta_locale') ORDER BY p.ID, m.meta_key")->fetchAll());
        $result['users'] = serialize($this->db->query('SELECT ID, user_login, user_pass, user_email FROM {{_}}users ORDER BY ID')->fetchAll());
        return $result;
    }

    /** @param array<string, string> $before */
    protected function assertDatabaseUnchanged(array $before, string $message): void
    {
        self::assertSame($before, $this->snapshot(), $message);
    }

    /** A pending request, so that there is something to protect. */
    protected function seedRequest(): void
    {
        $apartment = (int) $this->scalar("SELECT id FROM {{apartments}} WHERE slug = 'margherita'");
        $this->db->prepare(
            'INSERT INTO {{booking_requests}} (reference, apartment_id, check_in, check_out, adults, first_name, last_name, email, phone, locale, status, privacy_accepted_at)
             VALUES (?, ?, ?, ?, 2, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())'
        )->execute(['TEST-0001', $apartment, '2027-06-10', '2027-06-15', 'Mario', 'Segretissimo', 'mario@example.com', '123', 'it', 'pending']);
    }

    protected static function debugLog(): string
    {
        return is_file(self::DEBUG_LOG) ? (string) file_get_contents(self::DEBUG_LOG) : '';
    }

    protected static function pluginLog(): string
    {
        $text = '';
        foreach (glob(self::PLUGIN_LOGS . '/app-*.log') ?: [] as $file) {
            $text .= (string) file_get_contents($file);
        }
        return $text;
    }
}
