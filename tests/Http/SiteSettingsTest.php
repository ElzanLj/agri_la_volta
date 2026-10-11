<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Service\SiteSettingsService;
use App\Site\SettingsCache;
use App\Site\SiteSettings;
use Tests\Support\HttpClient;
use Tests\Support\HttpResponse;
use Tests\Support\PublicSiteTestCase;
use Tests\Support\TestServer;

/**
 * Prompt 18, over real HTTP: the Impostazioni page, what the public site does with the settings (footer, Contacts,
 * notice, apartment pages), the cache and the "we will be back soon" page when the database does not answer.
 */
final class SiteSettingsTest extends PublicSiteTestCase
{
    protected function tearDown(): void
    {
        SettingsCache::delete();
        SiteSettings::forget();
    }

    /** @param array<string, string> $over */
    private function saveSettings(array $over): void
    {
        $service = new SiteSettingsService($this->db, '39');
        $service->save($over + array_fill_keys(SiteSettings::FIELDS, '') + ['notice_active' => '0'], $service->load()['version']);
    }

    /** Opens the form and sends it back with the given changes, like a browser. @param array<string, string> $over */
    private function submit(HttpClient $client, array $over = []): HttpResponse
    {
        $page = $client->get('/admin/impostazioni');
        self::assertSame(200, $page->status);
        return $client->post('/admin/impostazioni', $over + $this->hiddenFields($page->body) + array_fill_keys(SiteSettings::FIELDS, ''));
    }

    private function storedSettings(): array
    {
        return (new SiteSettingsService($this->db))->load();
    }

    // === Access =================================================================

    public function testAnonymousVisitorsCannotSeeOrChangeTheSettings(): void
    {
        $client = $this->client();
        $get = $client->get('/admin/impostazioni');
        self::assertSame(303, $get->status);
        self::assertStringContainsString('/admin/login', (string) $get->location());

        $post = $client->post('/admin/impostazioni', ['email' => 'hacker@example.test']);
        self::assertSame(401, $post->status);
        self::assertSame('', $this->storedSettings()['values']['email']);
    }

    public function testAPostWithoutTheCsrfTokenIsRefused(): void
    {
        $client = $this->loggedInClient();
        $response = $client->post('/admin/impostazioni', ['email' => 'info@example.test']);
        self::assertSame(403, $response->status);
        self::assertSame('', $this->storedSettings()['values']['email']);
        self::assertSame(1, $this->storedSettings()['version']);
    }

    public function testTheMenuLinksToTheSettings(): void
    {
        $page = $this->loggedInClient()->get('/admin');
        self::assertStringContainsString('href="/admin/impostazioni"', $page->body);
    }

    // === The form ===============================================================

    public function testTheFormShowsEveryFieldWithItsLimitAndWhatHappensWhenItIsEmpty(): void
    {
        $page = $this->loggedInClient()->get('/admin/impostazioni');
        self::assertSame(200, $page->status);

        foreach (SiteSettings::FIELDS as $field) {
            self::assertStringContainsString('name="' . $field . '"', $page->body, $field);
            self::assertMatchesRegularExpression('/<label for="f-' . $field . '">/', $page->body, "$field has a real label");
        }
        self::assertStringContainsString('name="_version" value="1"', $page->body);
        self::assertStringContainsString('name="_csrf"', $page->body);
        self::assertStringContainsString('Massimo 100 caratteri', $page->body);
        self::assertStringContainsString('Se lo lasci vuoto', $page->body);
        self::assertStringContainsString('aria-describedby="hint-company_name"', $page->body);
        self::assertStringNotContainsString('<script', $page->body, 'the admin area needs no JavaScript');
    }

    public function testTheFormShowsTheStoredValuesEscaped(): void
    {
        $this->saveSettings(['company_name' => '"><script>alert(1)</script>', 'email' => 'info@example.test']);
        $page = $this->loggedInClient()->get('/admin/impostazioni');
        self::assertStringContainsString('value="info@example.test"', $page->body);
        self::assertStringContainsString('value="&quot;&gt;&lt;script&gt;alert(1)&lt;/script&gt;"', $page->body);
        self::assertStringNotContainsString('<script>alert(1)', $page->body);
    }

    // === Saving =================================================================

    public function testSavingShowsTheDetailsEverywhereOnThePublicSite(): void
    {
        $client = $this->loggedInClient();
        $response = $this->submit($client, [
            'phone_landline' => '+39 0524 111111', 'phone_mobile' => '+39 333 1234567', 'email' => 'info@example.test',
            'address' => "Via Esempio 1\n43000 Parma", 'whatsapp' => '333 1234567',
            'phone_hours_it' => 'tutti i giorni 9–20', 'phone_hours_en' => 'every day 9–20',
            'company_name' => 'Società Agricola di Prova', 'vat_number' => '12345678903', 'rea_number' => 'PR-123456',
            'maps_url' => 'https://maps.app.goo.gl/abc123', 'tripadvisor_url' => 'https://www.tripadvisor.it/x',
            'google_reviews_url' => 'https://g.page/r/abc', 'instagram_url' => 'https://www.instagram.com/lavolta',
            'facebook_url' => 'https://www.facebook.com/lavolta',
        ]);
        self::assertSame(303, $response->status, $response->body);
        self::assertSame('/admin/impostazioni', parse_url((string) $response->location(), PHP_URL_PATH));
        self::assertStringContainsString('Impostazioni salvate', $client->get('/admin/impostazioni')->body);
        self::assertSame(2, $this->storedSettings()['version']);

        $public = $this->client();
        foreach (['it' => ['contact', 'Telefono', 'Cellulare', 'Orari del telefono'], 'en' => ['contact', 'Phone', 'Mobile', 'Phone hours']] as $locale => [$route, $phone, $mobile, $hours]) {
            $contact = $public->get(self::path($route, $locale));
            self::assertSame(200, $contact->status);
            foreach (['+39 0524 111111', '+39 333 1234567', 'info@example.test', 'Via Esempio 1', '43000 Parma'] as $text) {
                self::assertStringContainsString($text, $contact->body, "$locale contact page: $text");
            }
            self::assertStringContainsString('href="tel:+390524111111"', $contact->body);
            self::assertStringContainsString('href="tel:+393331234567"', $contact->body);
            self::assertStringContainsString('href="mailto:info@example.test"', $contact->body);
            self::assertStringContainsString('href="https://wa.me/393331234567', $contact->body);
            self::assertStringContainsString('href="https://maps.app.goo.gl/abc123"', $contact->body, 'the owner link wins');
            self::assertStringContainsString('https://www.tripadvisor.it/x', $contact->body);
            self::assertStringContainsString('https://www.instagram.com/lavolta', $contact->body);
            self::assertStringContainsString($locale === 'it' ? 'tutti i giorni 9–20' : 'every day 9–20', $contact->body);
            self::assertStringContainsString($mobile, $contact->body);

            // The footer of any page carries the company data and the links.
            $home = $public->get(self::path('privacy', $locale));
            self::assertStringContainsString('Società Agricola di Prova', $home->body);
            self::assertStringContainsString($locale === 'it' ? 'P.IVA 12345678903' : 'VAT no. 12345678903', $home->body);
            self::assertStringContainsString('REA PR-123456', $home->body);
            self::assertStringContainsString('https://www.facebook.com/lavolta', $home->body);
            self::assertStringContainsString('rel="noopener noreferrer"', $home->body);
        }
    }

    public function testStructuredDataOnTheHomePageUsesTheSettingsAndOnlyFilledInFields(): void
    {
        $this->saveSettings(['phone_mobile' => '+39 333 1234567', 'email' => 'info@example.test']);
        $home = $this->client()->get(self::path('home'));
        self::assertSame(200, $home->status);
        self::assertSame(1, preg_match('#<script type="application/ld\+json">(\{"@context":"https://schema.org","@type":"LodgingBusiness".*?)</script>#s', $home->body, $m));
        $data = json_decode($m[1], true);
        self::assertSame('+39 333 1234567', $data['telephone'], 'the mobile is used when there is no landline');
        self::assertSame('info@example.test', $data['email']);
        self::assertArrayNotHasKey('address', $data, 'an empty field is omitted');
    }

    public function testEmptyFieldsDisappearFromThePublicSiteWithoutPlaceholders(): void
    {
        $this->saveSettings([
            'phone_landline' => '+39 0524 111111', 'phone_mobile' => '+39 333 1234567', 'phone_hours_it' => 'tutti i giorni 9–20',
            'company_name' => 'Prova', 'vat_number' => '12345678903', 'tripadvisor_url' => 'https://www.tripadvisor.it/x',
        ]);
        $public = $this->client();
        self::assertStringContainsString('Cellulare', $public->get(self::path('contact'))->body);

        // The owner empties the fields.
        $client = $this->loggedInClient();
        $this->submit($client, ['phone_landline' => '+39 0524 111111']);

        foreach ([self::path('contact'), self::path('privacy')] as $path) {
            $body = $public->get($path)->body;
            self::assertStringContainsString('+39 0524 111111', $body);
            foreach (['Cellulare', 'Orari del telefono', 'P.IVA', 'REA', 'TripAdvisor', 'Prova'] as $gone) {
                self::assertStringNotContainsString($gone, $body, "$path should not mention '$gone' any more");
            }
        }
    }

    public function testAnEmptyFreshInstallationShowsNoContactDetailsAtAll(): void
    {
        $body = $this->client()->get(self::path('contact'))->body;
        self::assertStringContainsString('I recapiti saranno pubblicati', $body);
        self::assertStringNotContainsString('tel:', $body);
        self::assertStringNotContainsString('wa.me', $body);
        self::assertStringNotContainsString('class="site-notice"', $body);
    }

    public function testTextTypedByTheOwnerIsAlwaysEscaped(): void
    {
        $this->saveSettings([
            'company_name' => '<script>alert("c")</script>', 'address' => 'Via </script><script>alert(1)</script> 1',
            'phone_hours_it' => '<b>9–20</b>', 'phone_landline' => '+39 0524 111111', 'email' => 'info@example.test',
            'rea_number' => '"><img src=x onerror=alert(1)>',
        ]);
        foreach ([self::path('home'), self::path('contact'), self::path('privacy')] as $path) {
            $body = $this->client()->get($path)->body;
            self::assertStringNotContainsString('<script>alert', $body, $path);
            self::assertStringNotContainsString('<img src=x', $body, $path);
            self::assertStringNotContainsString('<b>9–20</b>', $body, $path);
            self::assertStringContainsString('&lt;script&gt;alert(&quot;c&quot;)&lt;/script&gt;', $body, $path);
        }
        // Inside the structured data the closing tag cannot end the script block.
        $home = $this->client()->get(self::path('home'))->body;
        self::assertSame(1, preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $home, $m));
        self::assertStringContainsString('\\u003C/script\\u003E', $m[1]);
        self::assertStringNotContainsString('</script', $m[1]);
    }

    // === Errors in the form =====================================================

    public function testAnInvalidFormIsNotSavedAndKeepsEverythingTyped(): void
    {
        $client = $this->loggedInClient();
        $response = $this->submit($client, [
            'email' => 'non-una-email', 'vat_number' => '12345678904', 'maps_url' => 'javascript:alert(1)',
            'company_name' => 'Nome che deve restare', 'phone_landline' => '+39 0524 111111',
        ]);

        self::assertSame(422, $response->status);
        self::assertSame(1, $this->storedSettings()['version'], 'nothing is saved');
        self::assertSame('', $this->storedSettings()['values']['company_name'], 'not even the valid fields');

        self::assertStringContainsString('Non salvato: 3 campi da correggere', $response->body);
        self::assertStringContainsString('role="alert"', $response->body);
        self::assertStringContainsString('Indirizzo email non valido', $response->body);
        self::assertStringContainsString('Controlla le cifre', $response->body);
        self::assertStringContainsString('deve iniziare con https://', $response->body);
        self::assertStringContainsString('aria-invalid="true"', $response->body);
        self::assertMatchesRegularExpression('/id="f-email"[^>]*aria-describedby="[^"]*err-email/', $response->body);
        self::assertStringContainsString('href="#f-email"', $response->body, 'the summary links to the field');
        // What was typed is still there.
        self::assertStringContainsString('value="non-una-email"', $response->body);
        self::assertStringContainsString('value="Nome che deve restare"', $response->body);
        self::assertStringContainsString('value="+39 0524 111111"', $response->body);
        // The javascript: address is never put in an attribute as a link.
        self::assertStringNotContainsString('href="javascript:', $response->body);
    }

    public function testAnActiveNoticeNeedsItsItalianText(): void
    {
        $response = $this->submit($this->loggedInClient(), ['notice_active' => '1']);
        self::assertSame(422, $response->status);
        self::assertStringContainsString('Scrivi il testo dell&#039;avviso in italiano', $response->body);
        self::assertStringContainsString('<input type="checkbox" id="f-notice_active" name="notice_active" value="1" checked>', $response->body, 'the switch stays on');
    }

    // === Two tabs ================================================================

    public function testASecondTabWithAnOldFormIsRefusedWithoutLosingWhatWasTyped(): void
    {
        $client = $this->loggedInClient();
        $firstTab = $client->get('/admin/impostazioni');
        $secondTab = $client->get('/admin/impostazioni');
        $blank = array_fill_keys(SiteSettings::FIELDS, '');

        $saved = $client->post('/admin/impostazioni', ['email' => 'prima@example.test'] + $this->hiddenFields($firstTab->body) + $blank);
        self::assertSame(303, $saved->status);

        $refused = $client->post('/admin/impostazioni', ['email' => 'seconda@example.test', 'company_name' => 'Scritto nella seconda scheda'] + $this->hiddenFields($secondTab->body) + $blank);
        self::assertSame(409, $refused->status);
        self::assertStringContainsString('Qualcun altro ha modificato queste impostazioni', $refused->body);
        self::assertStringContainsString('role="alert"', $refused->body);
        self::assertStringContainsString('value="seconda@example.test"', $refused->body, 'what was typed is kept');
        self::assertStringContainsString('value="Scritto nella seconda scheda"', $refused->body);
        self::assertStringContainsString('href="/admin/impostazioni"', $refused->body, 'a link to reload the current values');

        $stored = $this->storedSettings();
        self::assertSame('prima@example.test', $stored['values']['email'], 'the first save is untouched');
        self::assertSame('', $stored['values']['company_name']);
        self::assertSame(2, $stored['version']);

        // After reloading, the next save works normally.
        self::assertSame(303, $this->submit($client, ['email' => 'terza@example.test'])->status);
        self::assertSame('terza@example.test', $this->storedSettings()['values']['email']);
    }

    public function testAFormWithoutOrWithAForgedVersionIsRefused(): void
    {
        $client = $this->loggedInClient();
        $hidden = $this->hiddenFields($client->get('/admin/impostazioni')->body);
        $blank = array_fill_keys(SiteSettings::FIELDS, '');

        foreach (['', '0', 'abc', '999'] as $version) {
            $response = $client->post('/admin/impostazioni', ['_version' => $version, 'email' => 'x@example.test'] + $hidden + $blank);
            self::assertSame(409, $response->status, "version '$version'");
        }
        unset($hidden['_version']);
        self::assertSame(409, $client->post('/admin/impostazioni', ['email' => 'x@example.test'] + $hidden + $blank)->status);
        self::assertSame('', $this->storedSettings()['values']['email']);
    }

    // === History =================================================================

    public function testEverySaveIsInTheHistory(): void
    {
        $client = $this->loggedInClient();
        $this->submit($client, ['email' => 'info@example.test']);

        $row = $this->row("SELECT * FROM audit_log WHERE entity_type = 'site_settings'");
        self::assertNotFalse($row);
        self::assertSame('updated', $row['action']);
        self::assertSame('info@example.test', json_decode((string) $row['new_values'], true)['email']);

        $storico = $client->get('/admin/storico');
        self::assertSame(200, $storico->status);
        self::assertStringContainsString('Impostazioni del sito modificate', $storico->body);
    }

    // === The notice ==============================================================

    public function testTheNoticeAppearsOnEveryPageInTheRightLanguage(): void
    {
        $this->saveSettings(['notice_active' => '1', 'notice_text_it' => 'Chiusi dal 7 gennaio al 15 febbraio', 'notice_text_en' => 'Closed from 7 January to 15 February', 'notice_until' => date('Y-m-d', strtotime('+30 days'))]);
        $public = $this->client();

        foreach (['home', 'contact', 'privacy', 'apartments'] as $route) {
            $it = $public->get(self::path($route, 'it'))->body;
            self::assertStringContainsString('Chiusi dal 7 gennaio al 15 febbraio', $it, "it $route");
            self::assertStringNotContainsString('Closed from', $it);
            $en = $public->get(self::path($route, 'en'))->body;
            self::assertStringContainsString('Closed from 7 January to 15 February', $en, "en $route");
            self::assertStringNotContainsString('Chiusi dal', $en);
        }

        $it = $public->get(self::path('home', 'it'))->body;
        self::assertMatchesRegularExpression('/<div class="site-notice" role="region" aria-label="Avviso">/', $it);
        self::assertStringNotContainsString('role="alert"', $it, 'a notice repeated on every page must not be announced as an alert');
        self::assertStringContainsString('aria-label="Notice"', $public->get(self::path('home', 'en'))->body);
        // The notice sits above the header, outside the main content.
        self::assertLessThan(strpos($it, '<header'), strpos($it, 'site-notice'));
    }

    public function testTheNoticeDoesNotAppearOnEnglishPagesWithoutAnEnglishText(): void
    {
        $this->saveSettings(['notice_active' => '1', 'notice_text_it' => 'Solo in italiano']);
        self::assertStringContainsString('Solo in italiano', $this->client()->get(self::path('home', 'it'))->body);
        self::assertStringNotContainsString('site-notice', $this->client()->get(self::path('home', 'en'))->body);
    }

    public function testTheNoticeDisappearsByItselfAfterItsLastDayEvenWithTheCache(): void
    {
        // Saved "in the past" (the service is given an old date for today), as if the last day had gone by.
        $service = new SiteSettingsService($this->db, '39', static fn (): string => '2020-01-01');
        $service->save(['notice_active' => '1', 'notice_text_it' => 'Avviso scaduto', 'notice_until' => '2020-01-02'] + array_fill_keys(SiteSettings::FIELDS, ''), 1);
        self::assertNotNull(SettingsCache::read(), 'the cache holds the notice');

        $body = $this->client()->get(self::path('contact'))->body;
        self::assertStringNotContainsString('Avviso scaduto', $body);
        self::assertStringNotContainsString('site-notice', $body);
    }

    public function testTheNoticeTextIsShownAsTextAndTurnedOffWithTheSwitch(): void
    {
        $client = $this->loggedInClient();
        $this->submit($client, ['notice_active' => '1', 'notice_text_it' => '<a href="https://evil.example">Clicca</a> & <b>ora</b>']);
        $body = $this->client()->get(self::path('home'))->body;
        self::assertStringContainsString('&lt;a href=&quot;https://evil.example&quot;&gt;Clicca&lt;/a&gt; &amp; &lt;b&gt;ora&lt;/b&gt;', $body);
        self::assertStringNotContainsString('href="https://evil.example"', $body);

        $this->submit($client, ['notice_text_it' => 'Testo rimasto']); // the switch is off
        self::assertStringNotContainsString('site-notice', $this->client()->get(self::path('home'))->body);
    }

    // === Shared times and rules, apartment values win ===========================

    public function testApartmentsUseTheSharedTimesAndRulesUnlessTheyHaveTheirOwn(): void
    {
        $this->saveSettings([
            'default_check_in_from' => '15:00', 'default_check_in_until' => '19:00', 'default_check_out_until' => '10:00',
            'house_rules_it' => 'Regole comuni: silenzio dopo le 23', 'house_rules_en' => '',
        ]);
        $own = $this->apartmentId('margherita');
        $this->db->prepare("UPDATE apartments SET check_in_from = '16:30:00', check_out_until = '11:00:00' WHERE id = ?")->execute([$own]);
        $this->db->prepare("INSERT INTO apartment_translations (apartment_id, locale, rules) VALUES (?, 'it', 'Regole di questo appartamento')")->execute([$own]);

        $public = $this->client();
        $shared = $public->get(self::path('apartment', 'it', ['slug' => 'girasole']))->body;
        self::assertStringContainsString('Arrivo dalle 15:00 alle 19:00', $shared);
        self::assertStringContainsString('Partenza entro le 10:00', $shared);
        self::assertStringContainsString('Regole comuni: silenzio dopo le 23', $shared);

        $mine = $public->get(self::path('apartment', 'it', ['slug' => 'margherita']))->body;
        self::assertStringContainsString('Arrivo dalle 16:30 alle 19:00', $mine, 'its own time wins, the empty one is shared');
        self::assertStringContainsString('Partenza entro le 11:00', $mine);
        self::assertStringContainsString('Regole di questo appartamento', $mine);
        self::assertStringNotContainsString('Regole comuni', $mine);

        $english = $public->get(self::path('apartment', 'en', ['slug' => 'girasole']))->body;
        self::assertStringContainsString('15:00', $english);
        self::assertStringNotContainsString('Regole comuni', $english, 'shared rules are not shown in the wrong language');
        self::assertStringNotContainsString('apt-rules', $english);
    }

    public function testWithoutSharedValuesApartmentsShowNoTimesOrRules(): void
    {
        $body = $this->client()->get(self::path('apartment', 'it', ['slug' => 'rosa']))->body;
        self::assertStringNotContainsString('apt-times', $body);
        self::assertStringNotContainsString('apt-rules', $body);
    }

    // === The environment as a fallback ===========================================

    public function testTheEnvironmentIsUsedOnlyForWhatTheSettingsLeaveEmpty(): void
    {
        $server = TestServer::start(['PUBLIC_PHONE' => '+39 0521 999999', 'PUBLIC_EMAIL' => 'env@example.test']);
        try {
            $client = new HttpClient($server->baseUrl());
            $before = $client->get(self::path('contact'))->body;
            self::assertStringContainsString('+39 0521 999999', $before);
            self::assertStringContainsString('env@example.test', $before);

            $this->saveSettings(['email' => 'db@example.test']);
            $after = $client->get(self::path('contact'))->body;
            self::assertStringContainsString('db@example.test', $after, 'the setting wins');
            self::assertStringNotContainsString('env@example.test', $after);
            self::assertStringContainsString('+39 0521 999999', $after, 'an empty setting does not erase the environment value');

            $this->saveSettings(['phone_mobile' => '+39 333 1234567', 'email' => 'db@example.test']);
            $mobileOnly = $client->get(self::path('contact'))->body;
            self::assertStringNotContainsString('+39 0521 999999', $mobileOnly, 'once a phone is filled in the environment number is no longer shown');
            self::assertStringContainsString('+39 333 1234567', $mobileOnly);
        } finally {
            $server->stop();
        }
    }

    // === The database does not answer ===========================================

    public function testWhenTheDatabaseIsDownPagesUseTheCacheOrAShortUnavailablePage(): void
    {
        $this->saveSettings(['phone_landline' => '+39 0524 111111', 'email' => 'info@example.test', 'notice_active' => '1', 'notice_text_it' => 'Avviso di prova']);
        self::assertNotNull(SettingsCache::read());

        $server = TestServer::start(['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1']);
        try {
            $client = new HttpClient($server->baseUrl());

            // The contact page answers normally with the contacts from the cache and the texts of before (prompt 21: its title and
            // introduction are editable, but a phone number must stay reachable during an outage).
            $contact = $client->get(self::path('contact'));
            self::assertSame(200, $contact->status);
            self::assertStringContainsString('+39 0524 111111', $contact->body);
            self::assertStringContainsString('Avviso di prova', $contact->body);
            self::assertStringContainsString('<h1>Contatti</h1>', $contact->body);

            // The pages that may hold the owner's sections need the database (prompt 21): short 503 page, contacts from the cache.
            foreach (['farm', 'around', 'privacy', 'cookies'] as $route) {
                $page = $client->get(self::path($route));
                self::assertSame(503, $page->status, $route);
                self::assertStringContainsString('noindex', $page->body, $route);
                self::assertStringContainsString('+39 0524 111111', $page->body, $route);
                $this->assertNoTechnicalDetail($page->body);
            }
            self::assertStringContainsString('+39 0524 111111', $client->get(self::path('contact', 'en'))->body);

            // A page that needs the apartments answers 503, never 500 and never a technical message.
            foreach (['it', 'en'] as $locale) {
                $home = $client->get(self::path('home', $locale));
                self::assertSame(503, $home->status, $locale);
                self::assertSame('120', $home->header('Retry-After'));
                self::assertStringContainsString('noindex', $home->body);
                self::assertStringContainsString($locale === 'it' ? 'Torniamo presto' : 'We will be back soon', $home->body);
                self::assertStringContainsString('+39 0524 111111', $home->body, 'the contacts come from the cache');
                self::assertStringContainsString('info@example.test', $home->body);
                $this->assertNoTechnicalDetail($home->body);
            }
            self::assertSame(503, $client->get(self::path('apartments'))->status);
            self::assertSame(503, $client->get(self::path('apartment', 'it', ['slug' => 'rosa']))->status);

            // The admin area explains the problem clearly (the session cookie of a logged-in admin is reused).
            $client->cookies = $this->loggedInClient()->cookies;
            $admin = $client->get('/admin');
            self::assertSame(503, $admin->status);
            self::assertSame('120', $admin->header('Retry-After'));
            self::assertStringContainsString('Il database non risponde', $admin->body);
            $this->assertNoTechnicalDetail($admin->body);
        } finally {
            $server->stop();
        }
    }

    public function testWhenTheDatabaseIsDownAndThereIsNoCacheThePagesStillAnswerWithoutAnError(): void
    {
        SettingsCache::delete();
        $server = TestServer::start(['DB_HOST' => '127.0.0.1', 'DB_PORT' => '1', 'PUBLIC_PHONE' => '+39 0521 999999']);
        try {
            $client = new HttpClient($server->baseUrl());
            $contact = $client->get(self::path('contact'));
            self::assertSame(200, $contact->status);
            self::assertStringContainsString('+39 0521 999999', $contact->body, 'the environment is the last resort');

            $home = $client->get(self::path('home'));
            self::assertSame(503, $home->status);
            self::assertStringContainsString('+39 0521 999999', $home->body);
            $this->assertNoTechnicalDetail($home->body);
        } finally {
            $server->stop();
        }
    }

    private function assertNoTechnicalDetail(string $body): void
    {
        foreach (['SQLSTATE', 'PDOException', 'Connection refused', 'agriturismo_test', 'DB_HOST', 'DB_PORT', 'Stack trace', '/var/www'] as $leak) {
            self::assertStringNotContainsString($leak, $body, "the page must not reveal '$leak'");
        }
    }
}
