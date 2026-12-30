<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Database\Migrator;
use LaVolta\Tests\Support\Http\HttpClient;
use LaVolta\Tests\Support\Http\HttpTestCase;

/**
 * The simpler WordPress of phase WP 9 (Simplify): menus, bar and notices hidden for the owner, never a capability
 * or a screen; the switch of Sistema › WordPress brings the full menu back.
 */
final class AdminSimplifyTest extends HttpTestCase
{
    private const WORDPRESS = 'lavolta-wordpress';

    /** Menus of WordPress hidden from the owner, by the id WordPress gives their entry. */
    private const HIDDEN_MENUS = ['menu-dashboard', 'menu-pages', 'menu-media', 'menu-appearance', 'menu-plugins', 'menu-users', 'menu-tools', 'menu-settings'];

    private function fullMenu(): ?string
    {
        $value = $this->scalar("SELECT meta_value FROM {{_}}usermeta WHERE user_id = ? AND meta_key = 'lavolta_wp_full'", [$this->userId($this->accounts['ADMIN_USER'])]);
        return $value === null ? null : (string) $value;
    }

    private function switchMenu(HttpClient $client, string $value): void
    {
        $form = $this->form($client, self::adminPath(self::WORDPRESS), 'wp_full', $value);
        $response = $this->submit($client, $form, []);
        self::assertSame(303, $response->status);
        self::assertStringEndsWith('page=' . self::WORDPRESS, (string) $response->location());
    }

    public function testTheDashboardOfWordPressLeadsToToday(): void
    {
        $client = $this->loggedInClient();

        foreach (['/wp-admin/', '/wp-admin/index.php'] as $path) {
            $response = $client->get($path);
            self::assertSame(302, $response->status, $path);
            self::assertSame(self::BASE_URL . '/wp-admin/admin.php?page=lavolta', $response->location(), $path);
        }
        self::assertSame(200, $this->editorClient()->get('/wp-admin/index.php')->status, 'an editor keeps the Dashboard');
    }

    public function testTheMenusOfWordPressAreHiddenAndComeBackWithTheSwitch(): void
    {
        $client = $this->loggedInClient();

        $simple = $client->get(self::adminPath('lavolta'))->body;
        foreach (self::HIDDEN_MENUS as $menu) {
            self::assertStringNotContainsString('id="' . $menu . '"', $simple, $menu);
        }
        self::assertStringContainsString('id="toplevel_page_lavolta-email"', $simple);
        self::assertStringContainsString("admin.php?page=lavolta-wordpress'", $simple);

        $this->switchMenu($client, '1');
        self::assertSame('1', $this->fullMenu());
        $page = $client->get(self::adminPath(self::WORDPRESS));
        self::assertStringContainsString('ora a sinistra c&#039;è il menu completo', $page->body, 'the message after the switch');
        foreach (self::HIDDEN_MENUS as $menu) {
            self::assertStringContainsString('id="' . $menu . '"', $page->body, $menu);
        }
        self::assertSame(200, $client->get('/wp-admin/index.php')->status, 'the Dashboard opens again');
        self::assertStringContainsString('Torna al menu semplice', $page->body);

        $this->switchMenu($client, '0');
        self::assertNull($this->fullMenu());
        self::assertStringNotContainsString('id="menu-dashboard"', $client->get(self::adminPath('lavolta'))->body);
    }

    public function testTheScreensOfWordPressStillOpenFromTheirAddress(): void
    {
        $client = $this->loggedInClient();
        $page = $client->get(self::adminPath(self::WORDPRESS));
        self::assertSame(200, $page->status);
        self::assertStringContainsString('Di solito non serve: lo fa il tecnico.', $page->body);

        preg_match_all('#<h3><a href="' . preg_quote(self::BASE_URL, '#') . '/wp-admin/([a-z-]+\.php)">#', $page->body, $m);
        self::assertContains('plugins.php', $m[1]);
        self::assertContains('options-general.php', $m[1]);
        self::assertContains('site-health.php', $m[1]);
        $screens = array_merge($m[1], ['edit.php?post_type=page', 'upload.php', 'media-new.php', 'profile.php', 'export-personal-data.php', 'erase-personal-data.php']);
        foreach ($screens as $screen) {
            self::assertSame(200, $client->get('/wp-admin/' . $screen)->status, $screen);
        }
    }

    public function testAddingAPageLeadsToSitoPagineAndCreatesNothing(): void
    {
        $client = $this->loggedInClient();
        $posts = (int) $this->scalar('SELECT COUNT(*) FROM {{_}}posts');

        $response = $client->get('/wp-admin/post-new.php?post_type=page');

        self::assertSame(302, $response->status);
        self::assertStringEndsWith('/wp-admin/admin.php?page=lavolta-pagine', (string) $response->location());
        self::assertSame($posts, (int) $this->scalar('SELECT COUNT(*) FROM {{_}}posts'), 'no draft was created');
        self::assertStringContainsString('Le pagine del sito sono fisse', $client->get(self::adminPath('lavolta-pagine'))->body);
    }

    public function testTheListOfPagesOnlyOpensThePages(): void
    {
        $client = $this->loggedInClient();

        $body = $client->get('/wp-admin/edit.php?post_type=page')->body;

        self::assertStringContainsString('action=edit', $body, 'every page opens in the editor');
        self::assertStringNotContainsString('post-new.php?post_type=page', $body, 'no "Add"');
        self::assertStringNotContainsString('editinline', $body, 'no quick edit');
        self::assertStringNotContainsString('bulk-action-selector-top', $body, 'no bulk actions');
        self::assertStringNotContainsString('class="subsubsub"', $body, 'no views');
        self::assertMatchesRegularExpression('#class="notice notice-info"><p>[^<]*<a href="[^"]*page=lavolta-pagine">Sito › Pagine</a>#u', $body);

        self::assertStringContainsString('page=lavolta-foto', $client->get('/wp-admin/upload.php')->body, 'the library points to Sito › Foto');
        self::assertStringNotContainsString('color-picker', $client->get('/wp-admin/profile.php')->body, 'no choice of colours');
    }

    public function testTheBarAtTheTopKeepsTheSiteAndTheAccountAndCountsTheRequests(): void
    {
        $client = $this->loggedInClient();

        $empty = $client->get(self::adminPath('lavolta'))->body;
        foreach (['wp-admin-bar-wp-logo', 'wp-admin-bar-new-content', 'wp-admin-bar-comments', 'wp-admin-bar-updates'] as $item) {
            self::assertDoesNotMatchRegularExpression('#id=["\']' . $item . '["\']#', $empty, $item);
        }
        // WordPress writes the ids of the bar between single quotes.
        self::assertMatchesRegularExpression('#id=["\']wp-admin-bar-site-name["\']#', $empty);
        self::assertMatchesRegularExpression('#id=["\']wp-admin-bar-my-account["\']#', $empty);
        self::assertStringNotContainsString('wp-admin-bar-lavolta-requests', $empty, 'nothing waiting, no item');
        self::assertStringNotContainsString('awaiting-mod', $empty);

        $this->seedRequest();
        $this->db->exec("INSERT INTO {{contact_messages}} (reference, first_name, last_name, email, phone, adults, privacy_accepted_at) VALUES ('MS-TEST0001', 'Anna', 'Neri', 'anna@example.com', '123', 2, UTC_TIMESTAMP())");
        // An expired request (arrival passed) is not something to answer any more: it does not count.
        $this->db->exec("INSERT INTO {{booking_requests}} (reference, apartment_id, check_in, check_out, adults, first_name, last_name, email, phone, locale, status, privacy_accepted_at)
            SELECT 'TEST-OLD1', id, '2020-06-10', '2020-06-15', 2, 'Vecchia', 'Richiesta', 'v@example.com', '123', 'it', 'pending', UTC_TIMESTAMP() FROM {{apartments}} WHERE slug = 'margherita'");

        $body = $client->get('/wp-admin/profile.php')->body;
        self::assertMatchesRegularExpression('#id=["\']wp-admin-bar-lavolta-requests["\'][^>]*><a [^>]*href=["\'][^"\']*page=lavolta-richieste["\'][^>]*>Richieste da gestire: 1</a>#', $body);
        self::assertMatchesRegularExpression("#page=lavolta-richieste'[^>]*>Richieste <span class=\"awaiting-mod count-1\"><span class=\"pending-count\" aria-hidden=\"true\">1</span><span class=\"screen-reader-text\">1 da gestire</span>#", $body);
        self::assertMatchesRegularExpression("#page=lavolta-messaggi'[^>]*>Messaggi <span class=\"awaiting-mod count-1\">#", $body);
    }

    public function testWithoutTheDatabaseOfThePluginThereIsNoCounterAndNoError(): void
    {
        $this->seedRequest();
        $client = $this->loggedInClient();
        $this->db->exec("INSERT INTO {{_}}options (option_name, option_value, autoload) VALUES ('lavolta_test_refuse_db', '1', 'no')");

        $response = $client->get('/wp-admin/profile.php');

        self::assertSame(200, $response->status);
        self::assertStringNotContainsString('awaiting-mod', $response->body);
        self::assertStringNotContainsString('wp-admin-bar-lavolta-requests', $response->body);
        self::assertStringNotContainsString('SQLSTATE', $response->body);
        // tearDown: no PHP message in debug.log.
    }

    public function testOnThePagesOfThePluginTheFooterIsEmptyAndTheFailedUpgradeIsStillSaid(): void
    {
        $client = $this->loggedInClient();
        self::assertStringContainsString('id="footer-thankyou"', $client->get('/wp-admin/profile.php')->body, 'WordPress keeps its own footer');
        $plugin = $client->get(self::adminPath('lavolta'))->body;
        self::assertStringNotContainsString('id="footer-thankyou"', $plugin);
        self::assertDoesNotMatchRegularExpression('#id="footer-upgrade"[^>]*>\s*[^<\s]#', $plugin);

        // The upgrade of the database fails: another run holds the lock of the migrations.
        $version = $this->scalar("SELECT option_value FROM {{_}}options WHERE option_name = 'lavolta_db_version'");
        $this->db->prepare('SELECT GET_LOCK(?, 0)')->execute([Migrator::LOCK_NAME]);
        try {
            $this->db->exec("UPDATE {{_}}options SET option_value = '0000_prima' WHERE option_name = 'lavolta_db_version'");
            $page = $client->get(self::adminPath('lavolta'));
        } finally {
            $this->db->prepare('UPDATE {{_}}options SET option_value = ? WHERE option_name = \'lavolta_db_version\'')->execute([$version]);
            $this->db->prepare('SELECT RELEASE_LOCK(?)')->execute([Migrator::LOCK_NAME]);
        }
        self::assertSame(200, $page->status);
        self::assertStringContainsString('La Volta: l&#039;aggiornamento del database non è riuscito.', $page->body);
    }

    public function testTheSwitchNeedsTheNonceAndTheCapabilityAndAGetChangesNothing(): void
    {
        $client = $this->loggedInClient();
        $path = self::adminPath(self::WORDPRESS);

        self::assertSame(403, $client->post($path, ['wp_full' => '1'])->status, 'no nonce');
        self::assertSame(403, $client->post($path, ['wp_full' => '1', '_lavolta_nonce' => 'abcdef1234'])->status, 'a wrong nonce');
        $other = $this->form($client, self::adminPath('lavolta-accesso'), 'lavolta_form', 'close');
        self::assertSame(403, $client->post($path, ['wp_full' => '1', '_lavolta_nonce' => $other->fields['_lavolta_nonce']])->status, 'the nonce of another form');
        $form = $this->form($client, $path, 'wp_full', '1');
        self::assertSame(403, $this->submit($client, $form, [], ['Origin' => 'https://evil.example'])->status, 'another origin');
        self::assertSame(200, $client->get($path . '&wp_full=1&_lavolta_nonce=' . $form->fields['_lavolta_nonce'])->status);
        self::assertSame(403, $this->editorClient()->post($path, $form->fields)->status, 'an editor');
        self::assertSame(302, $this->client()->post($path, $form->fields)->status, 'anonymous');
        self::assertNull($this->fullMenu(), 'nothing changed');

        $this->switchMenu($client, '1');
        self::assertSame('1', $this->fullMenu());
    }

    public function testTheLoginFormIsTheFarms(): void
    {
        $body = $this->client()->get('/wp-login.php')->body;
        $name = (string) $this->scalar("SELECT option_value FROM {{_}}options WHERE option_name = 'blogname'");

        self::assertMatchesRegularExpression('#class="wp-login-logo"><a href="' . preg_quote(self::BASE_URL, '#') . '/">' . preg_quote(htmlspecialchars($name, ENT_QUOTES, 'UTF-8', false), '#') . '</a>#', $body);
        self::assertStringNotContainsString('language-switcher', $body);
    }

    public function testTheExportAndAccessPagesPointToTheToolsOfWordPress(): void
    {
        $client = $this->loggedInClient();

        $export = $client->get(self::adminPath('lavolta-export'))->body;
        self::assertStringContainsString('Un ospite chiede i suoi dati', $export);
        self::assertStringContainsString('/wp-admin/export-personal-data.php"', $export);
        self::assertStringContainsString('/wp-admin/erase-personal-data.php"', $export);
        self::assertStringContainsString('/wp-admin/profile.php"', $client->get(self::adminPath('lavolta-accesso'))->body);
    }
}
