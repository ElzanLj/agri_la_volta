<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpTestCase;

/**
 * Who may reach the pages of the plugin: anonymous visitors and users without "lavolta_manage" get nothing.
 * Also the login form of WordPress as the plugin restricts it.
 */
final class AdminAccessTest extends HttpTestCase
{
    /**
     * Every page class of the plugin, reviewed one by one: all of them extend Page (headers, capability,
     * verifyPost) and are exercised by the tests below. A new page must be added here and to PLUGIN_PAGES.
     */
    private const REVIEWED_PAGES = [
        'AccessPage' => 'lavolta-accesso', 'AmenitiesPage' => 'lavolta-servizi', 'ApartmentsPage' => 'lavolta-appartamenti', 'AuditPage' => 'lavolta-storico', 'BlocksPage' => 'lavolta-blocchi',
        'BookingsPage' => 'lavolta-prenotazioni', 'CalendarPage' => 'lavolta-calendario', 'ConfirmPasswordPage' => 'lavolta-conferma-password',
        'EmailPage' => 'lavolta-email', 'ExportPage' => 'lavolta-export', 'HomePage' => 'lavolta', 'MediaPage' => 'lavolta-foto', 'MessagesPage' => 'lavolta-messaggi', 'PagesOverviewPage' => 'lavolta-pagine', 'PricingPage' => 'lavolta-listino',
        'RequestsPage' => 'lavolta-richieste', 'SettingsPage' => 'lavolta-impostazioni', 'SimulatorPage' => 'lavolta-simulatore', 'WordPressPage' => 'lavolta-wordpress',
    ];

    public function testEveryPageOfThePluginIsInTheReviewedList(): void
    {
        $classes = array_map(static fn (string $f): string => basename($f, '.php'), glob(dirname(__DIR__, 2) . '/src/Wp/Admin/Pages/*.php') ?: []);
        sort($classes);

        self::assertSame(array_keys(self::REVIEWED_PAGES), $classes);
        self::assertEqualsCanonicalizing(array_values(self::REVIEWED_PAGES), self::PLUGIN_PAGES);
    }

    public function testAnonymousGetIsSentToTheLoginPageWithoutAnyContent(): void
    {
        $this->seedRequest();
        $client = $this->client();

        foreach (self::PLUGIN_PAGES as $page) {
            $response = $client->get(self::adminPath($page));

            self::assertSame(302, $response->status, $page);
            self::assertStringContainsString('/wp-login.php', (string) $response->location(), $page);
            self::assertStringNotContainsString('Segretissimo', $response->body);
            self::assertStringNotContainsString('lavolta-admin', $response->body);
        }
    }

    public function testAnonymousPostChangesNothing(): void
    {
        $this->seedRequest();
        $before = $this->snapshot();
        $client = $this->client();

        foreach (self::PLUGIN_PAGES as $page) {
            foreach ([[], ['lavolta_form' => 'password', 'current_password' => $this->accounts['ADMIN_PASSWORD'], 'new_password' => 'Intruso-password-lunghissima-9', 'new_password_confirm' => 'Intruso-password-lunghissima-9'], ['lavolta_form' => 'close', 'close_current_password' => $this->accounts['ADMIN_PASSWORD']], ['password' => $this->accounts['ADMIN_PASSWORD']]] as $payload) {
                $response = $client->post(self::adminPath($page), $payload);
                self::assertSame(302, $response->status, "POST $page");
                self::assertStringContainsString('/wp-login.php', (string) $response->location());
            }
        }

        $this->assertDatabaseUnchanged($before, 'an anonymous POST must not change the database');
        self::assertSame(0, $this->countRows('rate_limit_hits'), 'and no password was even checked');
    }

    public function testUnknownAdminUrlsAndOtherMethodsRevealNothing(): void
    {
        $client = $this->client();

        foreach ([self::adminPath('lavolta-non-esiste'), '/wp-admin/admin.php', '/wp-admin/'] as $path) {
            $response = $client->get($path);
            self::assertSame(302, $response->status, $path);
            self::assertStringContainsString('/wp-login.php', (string) $response->location(), $path);
        }
        foreach (['PUT', 'DELETE', 'OPTIONS'] as $method) {
            $response = $client->send($method, self::adminPath('lavolta-accesso'));
            self::assertSame(302, $response->status, $method);
        }
    }

    public function testAnEditorGets403EverywhereAndSeesNoMenu(): void
    {
        $this->seedRequest();
        $editor = $this->editorClient();
        $before = $this->snapshot();

        foreach (self::PLUGIN_PAGES as $page) {
            $get = $editor->get(self::adminPath($page));
            self::assertSame(403, $get->status, "GET $page");
            self::assertStringNotContainsString('lavolta-admin', $get->body);
            foreach ([['lavolta_form' => 'close', 'close_current_password' => $this->accounts['EDITOR_PASSWORD']], ['password' => $this->accounts['EDITOR_PASSWORD']]] as $payload) {
                self::assertSame(403, $editor->post(self::adminPath($page), $payload)->status, "POST $page");
            }
        }
        self::assertStringNotContainsString('page=lavolta', $editor->get('/wp-admin/index.php')->body);
        $this->assertDatabaseUnchanged($before, 'an editor must not change anything');
        self::assertSame(0, $this->countRows('rate_limit_hits', "bucket = 'admin_reauth'"));
    }

    public function testTheAdministratorHasTheCapabilityAndTheEditorDoesNot(): void
    {
        $roles = unserialize((string) $this->scalar("SELECT option_value FROM {{_}}options WHERE option_name = 'wph_user_roles'"), ['allowed_classes' => false]);

        self::assertTrue($roles['administrator']['capabilities']['lavolta_manage'] ?? false);
        foreach ($roles as $name => $role) {
            if ($name !== 'administrator') {
                self::assertArrayNotHasKey('lavolta_manage', $role['capabilities'], $name);
            }
        }
    }

    public function testRemovingThePluginTakesAwayTheCapabilityAndKeepsTheData(): void
    {
        $this->seedRequest();
        $can = fn (): bool => str_contains((string) $this->scalar("SELECT option_value FROM {{_}}options WHERE option_name = 'wph_user_roles'"), 'lavolta_manage');
        $run = static function (string ...$arguments): void {
            $process = proc_open(['wp', '--path=/var/www/html', ...$arguments], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
            self::assertSame(0, proc_close($process), $output);
        };
        try {
            $run('--skip-plugins', 'eval', 'define("WP_UNINSTALL_PLUGIN", "lavolta-core/lavolta-core.php"); require WP_PLUGIN_DIR . "/lavolta-core/uninstall.php";');

            self::assertFalse($can());
            self::assertSame(1, $this->countRows('booking_requests'), 'bookings stay');
        } finally {
            $run('plugin', 'deactivate', 'lavolta-core');
            $run('plugin', 'activate', 'lavolta-core');
        }
        self::assertTrue($can(), 'activation gives it back');
    }

    public function testEveryPageOfThePluginIsPrivate(): void
    {
        $client = $this->loggedInClient();

        foreach (self::PLUGIN_PAGES as $page) {
            $response = $client->get(self::adminPath($page));
            self::assertSame(200, $response->status, $page);
            self::assertStringContainsString('no-store', $response->headerLine('Cache-Control'), $page);
            self::assertStringContainsString('noindex, nofollow', $response->headerLine('X-Robots-Tag'), $page);
            self::assertStringContainsString('same-origin', $response->headerLine('Referrer-Policy'), $page);
            self::assertStringContainsString("frame-ancestors 'self'", $response->headerLine('Content-Security-Policy'), $page);
        }
    }

    public function testTheShortAddressAdminLeadsToTheDashboardOfWordPress(): void
    {
        $anonymous = $this->client()->get('/admin');
        self::assertSame(302, $anonymous->status);
        self::assertSame(self::BASE_URL . '/wp-admin/', $anonymous->location());

        $logged = $this->loggedInClient()->get('/admin');
        self::assertSame(self::BASE_URL . '/wp-admin/', $logged->location());
    }

    public function testUrlsThatMerelyStartWithAdminAreNotTheAdminArea(): void
    {
        $client = $this->client();

        foreach (['/administrator', '/adminx', '/admin-panel'] as $path) {
            $response = $client->get($path);
            self::assertSame(404, $response->status, $path);
            self::assertStringNotContainsString('/wp-admin', (string) $response->location());
        }
    }

    public function testAnonymousTrafficCreatesNoCookieAndThePublicSiteDoesNotLinkTheAdminPages(): void
    {
        $client = $this->client();

        foreach (['/', '/wp-admin/admin.php?page=lavolta', '/admin'] as $path) {
            self::assertSame([], $client->get($path)->setCookies(), $path);
        }
        self::assertStringNotContainsString('page=lavolta', $client->get('/')->body);
    }

    public function testThereIsNoPublicWayToCreateAnAccount(): void
    {
        $client = $this->client();
        $users = $this->scalar('SELECT COUNT(*) FROM {{_}}users');
        $this->db->exec("UPDATE {{_}}options SET option_value = '1' WHERE option_name = 'users_can_register'");
        try {
            $login = $client->get('/wp-login.php');
            self::assertSame(200, $login->status);
            self::assertStringContainsString('type="password"', $login->body);
            self::assertStringNotContainsString('action=register', $login->body);

            $response = $client->post('/wp-login.php?action=register', ['user_login' => 'evil', 'user_email' => 'evil@example.com']);
            self::assertStringContainsString('registration=disabled', (string) $response->location());
            self::assertContains($client->post('/wp-json/wp/v2/users', ['username' => 'evil', 'email' => 'evil@example.com', 'password' => 'evil-password-123'])->status, [401, 404]);
        } finally {
            $this->db->exec("UPDATE {{_}}options SET option_value = '0' WHERE option_name = 'users_can_register'");
        }
        self::assertSame($users, $this->scalar('SELECT COUNT(*) FROM {{_}}users'));
    }

    // === Login ================================================================

    private static function loginError(string $body): string
    {
        return preg_match('#<div[^>]*id="login_error"[^>]*>(.*?)</div>#s', $body, $m) === 1 ? trim(strip_tags($m[1])) : '';
    }

    public function testWrongCredentialsGetOneGenericMessage(): void
    {
        $wrong = $this->login($this->client(), $this->accounts['ADMIN_USER'], 'sbagliata-xxxx');
        $unknown = $this->login($this->client(), 'nessuno-con-questo-nome', 'sbagliata-xxxx');
        $byEmail = $this->login($this->client(), $this->accounts['ADMIN_EMAIL'], 'sbagliata-xxxx');
        $unknownEmail = $this->login($this->client(), 'nessuno@example.com', 'sbagliata-xxxx');

        foreach ([$wrong, $unknown, $byEmail, $unknownEmail] as $response) {
            self::assertSame(200, $response->status);
            self::assertSame('Nome utente o password non corretti.', self::loginError($response->body));
        }
        $strip = static fn (string $body): string => (string) preg_replace('/value="[^"]*"/', '', $body);
        self::assertSame($strip($wrong->body), $strip($unknown->body), 'unknown user and wrong password must look identical');
    }

    public function testLoginIsRateLimitedAfterFiveFailures(): void
    {
        $client = $this->client();

        $messages = [];
        for ($i = 1; $i <= 7; $i++) {
            $messages[] = str_contains(self::loginError($this->login($client, $this->accounts['ADMIN_USER'], "sbagliata-$i")->body), 'Troppi tentativi') ? 'limited' : 'refused';
        }
        self::assertSame(['refused', 'refused', 'refused', 'refused', 'refused', 'limited', 'limited'], $messages);

        $correct = $this->login($client, $this->accounts['ADMIN_USER'], $this->accounts['ADMIN_PASSWORD']);
        self::assertSame(200, $correct->status, 'the right password is also refused while the limit is active');
        self::assertStringContainsString('Troppi tentativi', self::loginError($correct->body));
        self::assertFalse($this->isSignedIn($client));
        self::assertSame(5, $this->countRows('rate_limit_hits', "bucket = 'admin_login'"));
        self::assertSame(5, $this->countRows('rate_limit_hits', "bucket = 'admin_login_failed'"));
    }

    public function testASuccessForgetsThePreviousMistakesAndEmptyFormsDoNotCount(): void
    {
        $client = $this->client();
        for ($i = 0; $i < 4; $i++) {
            $this->login($client, $this->accounts['ADMIN_USER'], "sbagliata-$i");
        }
        for ($i = 0; $i < 8; $i++) {
            $this->login($client, $this->accounts['ADMIN_USER'], '');
            $this->login($client, '', 'x');
        }
        self::assertSame(4, $this->countRows('rate_limit_hits', "bucket = 'admin_login'"));

        $this->loggedInClient();

        self::assertSame(0, $this->countRows('rate_limit_hits', "bucket = 'admin_login'"));
    }

    public function testTwentyAttemptsAtTheSameTimeDoNotGetPastTheLimit(): void
    {
        $multi = curl_multi_init();
        $handles = [];
        for ($i = 0; $i < 20; $i++) {
            $curl = curl_init(self::BASE_URL . '/wp-login.php');
            curl_setopt_array($curl, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POSTFIELDS => http_build_query(['log' => $this->accounts['ADMIN_USER'], 'pwd' => "sbagliata-$i"]),
                CURLOPT_CONNECT_TO => ['127.0.0.1:8082:wordpress-test:80'],
                CURLOPT_TIMEOUT => 120,
            ]);
            curl_multi_add_handle($multi, $curl);
            $handles[] = $curl;
        }
        do {
            curl_multi_exec($multi, $running);
            curl_multi_select($multi, 0.1);
        } while ($running > 0);

        $messages = array_map(static fn ($curl): string => self::loginError((string) curl_multi_getcontent($curl)), $handles);
        $checked = count(array_keys($messages, 'Nome utente o password non corretti.', true));
        $limited = count(preg_grep('/Troppi tentativi/', $messages));

        self::assertSame(20, $checked + $limited, 'every request got one of the two answers');
        self::assertLessThanOrEqual(5, $checked);
        self::assertLessThanOrEqual(5, $this->countRows('rate_limit_hits', "bucket = 'admin_login'"));
    }

    public function testWithoutTheTableOfTheLimitTheOwnerCanStillLogInAndItIsRecorded(): void
    {
        $this->db->exec('RENAME TABLE {{rate_limit_hits}} TO {{_}}rate_limit_hits_away');
        try {
            $client = $this->client();
            self::assertSame(302, $this->login($client, $this->accounts['ADMIN_USER'], $this->accounts['ADMIN_PASSWORD'])->status);
        } finally {
            $this->db->exec('RENAME TABLE {{_}}rate_limit_hits_away TO {{rate_limit_hits}}');
        }
        self::assertStringContainsString('Login limit not available', self::pluginLog());
        self::assertNotNull($this->scalar("SELECT option_value FROM {{_}}options WHERE option_name = 'lavolta_login_limit_failure'"));
    }

    public function testTheMenusOfThePluginAreInTheirOrder(): void
    {
        // The Dashboard of WordPress now leads to Gestione › Oggi (Simplify): the menu is read there.
        $body = $this->loggedInClient()->get(self::adminPath('lavolta'))->body;

        $positions = [];
        foreach (['lavolta', 'lavolta-listino', 'lavolta-appartamenti', 'lavolta-email'] as $menu) {
            $position = strpos($body, 'id="toplevel_page_' . $menu . '"');
            self::assertNotFalse($position, "no menu $menu");
            $positions[$menu] = $position;
        }
        $sorted = $positions;
        asort($sorted);
        self::assertSame(array_keys($positions), array_keys($sorted), 'Gestione, Listino, Sito, Sistema');

        // Inside Gestione (Oggi first: its entry is the menu itself), Listino, Sito and Sistema (WordPress last).
        $gestione = (string) strstr(substr($body, (int) strpos($body, 'id="toplevel_page_lavolta"')), '</ul>', true);
        self::assertStringContainsString("href='admin.php?page=lavolta'", $gestione, 'Oggi');
        self::assertStringContainsString('>Oggi<', $gestione);
        self::assertStringNotContainsString('page=lavolta-blocchi', $gestione, 'the closed dates open from the calendar');
        self::assertStringNotContainsString('page=lavolta-conferma-password', $gestione);
        $sistema = (string) strstr(substr($body, (int) strpos($body, 'id="toplevel_page_lavolta-email"')), '</ul>', true);
        self::assertSame(1, preg_match_all("#admin\.php\?page=lavolta-wordpress'#", $sistema));
        self::assertSame(strrpos($sistema, "admin.php?page=lavolta-"), strpos($sistema, "admin.php?page=lavolta-wordpress'"), 'WordPress is the last entry of Sistema');
        foreach ([['lavolta', 'lavolta-calendario', 'lavolta-richieste', 'lavolta-messaggi', 'lavolta-prenotazioni'], ['lavolta-listino', 'lavolta-simulatore'], ['lavolta-appartamenti', 'lavolta-servizi', 'lavolta-foto', 'lavolta-impostazioni'], ['lavolta-email', 'lavolta-storico', 'lavolta-export', 'lavolta-accesso', 'lavolta-wordpress']] as $pages) {
            $start = (int) strpos($body, 'id="toplevel_page_' . $pages[0] . '"');
            $last = $start;
            foreach ($pages as $page) {
                $position = strpos($body, "admin.php?page=$page'", $last);
                self::assertNotFalse($position, "$page is not after the previous entry");
                $last = $position;
            }
        }
    }

    public function testTheStylesheetIsLoadedOnThePluginPagesOnly(): void
    {
        $client = $this->loggedInClient();

        foreach (self::PLUGIN_PAGES as $page) {
            self::assertStringContainsString('lavolta-core/assets/admin.css', $client->get(self::adminPath($page))->body, $page);
        }
        foreach (['/wp-admin/upload.php', '/wp-admin/profile.php', '/wp-admin/edit.php'] as $path) { // index.php now leads to a page of the plugin
            self::assertStringNotContainsString('lavolta-core/assets/admin.css', $client->get($path)->body, $path);
        }
        self::assertSame(200, $client->get('/wp-content/plugins/lavolta-core/assets/admin.css')->status);
        self::assertSame(403, $client->get('/wp-content/plugins/lavolta-core/templates/admin/dashboard.php')->status);
    }

    public function testTheDashboardShowsTheFiguresAndLinksOnlyToExistingPages(): void
    {
        $this->seedRequest();

        $client = $this->loggedInClient();
        $body = $client->get(self::adminPath('lavolta'))->body;

        // Fase WP 9, block B: «Oggi» lists what to do instead of six figures; every link goes to an existing page.
        self::assertMatchesRegularExpression('#<a class="a-row-link" href="[^"]*page=lavolta-richieste&\#038;id=\d+">Mario Segretissimo</a>#', $body, 'the request links to its page');
        self::assertMatchesRegularExpression('#<a href="[^"]*page=lavolta-richieste">Vedi tutte le richieste da gestire \(1\)</a>#', $body);
        self::assertStringContainsString('Accessi falliti nelle ultime 24 ore', $body);
        foreach (['lavolta-prenotazioni&#038;view=nuova', 'lavolta-blocchi', 'lavolta-calendario', 'lavolta-messaggi', 'lavolta-simulatore'] as $link) {
            self::assertStringContainsString('page=' . $link, $body, $link);
        }
        preg_match_all('#href="[^"]*page=(lavolta[a-z-]*)#', $body, $links);
        foreach (array_unique($links[1]) as $slug) {
            self::assertSame(200, $client->get(self::adminPath($slug))->status, "$slug is an existing page");
        }
        self::assertStringNotContainsString('page=lavolta-conferma-password', $body, 'the confirmation is not in the menu');
        self::assertStringContainsString('page=lavolta-accesso', $body);
    }
}
