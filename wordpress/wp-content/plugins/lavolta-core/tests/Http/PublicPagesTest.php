<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpResponse;
use LaVolta\Tests\Support\Http\PublicSiteHttpTestCase;

/** The pages of the public site in Italian and English: what they show and what they never do. */
final class PublicPagesTest extends PublicSiteHttpTestCase
{
    /** @return list<array{string, string}> route key, locale */
    private function infoPages(): array
    {
        $pages = [];
        foreach (['it', 'en'] as $locale) {
            foreach (self::INFO_PAGES as $key) {
                $pages[] = [$key, $locale];
            }
        }
        return $pages;
    }

    private function assertNoRawTextKeys(HttpResponse $response, string $where): void
    {
        $visible = strip_tags(preg_replace('#<(script|style)\b.*?</\1>#s', '', $response->body) ?? '');
        self::assertSame(0, preg_match('/\b(?:nav|flow|err|form|unit|fact|apartment|apartments|contact|summary|page|photo|legal|privacy|cookies|home|farm|around|request|footer|a11y)\.[a-z_]+\b/', $visible, $m), "$where shows a raw text key: " . ($m[0] ?? ''));
    }

    public function testEveryInformationalPageAnswers200WithItsLanguageAndOneHeading(): void
    {
        foreach ($this->infoPages() as [$key, $locale]) {
            $path = self::path($key, $locale);
            $response = $this->client()->get($path);

            self::assertSame(200, $response->status, $path);
            self::assertStringContainsString('<html lang="' . $locale . '">', $response->body, $path);
            self::assertSame(1, substr_count($response->body, '<h1'), "$path: exactly one main heading");
            self::assertStringContainsString('<main id="main" tabindex="-1">', $response->body, "$path has no main landmark");
            self::assertStringContainsString('<a class="skip-link" href="#main">', $response->body, $path);
            self::assertStringContainsString('<meta name="viewport"', $response->body, $path);
            $this->assertNoRawTextKeys($response, $path);
        }
    }

    public function testEveryApartmentHasItsOwnPageInBothLanguages(): void
    {
        foreach (self::SLUGS as $slug) {
            foreach (['it', 'en'] as $locale) {
                $path = self::path('apartment', $locale, ['slug' => $slug]);
                $response = $this->client()->get($path);

                self::assertSame(200, $response->status, $path);
                self::assertStringContainsString('<h1>' . ucfirst($slug) . '</h1>', $response->body, $path);
                $this->assertNoRawTextKeys($response, $path);
            }
        }
    }

    public function testTitlesAreUniqueAndEachPageHasCanonicalAndHreflang(): void
    {
        $titles = [];
        foreach ($this->infoPages() as [$key, $locale]) {
            if ($key === 'request') {
                continue; // noindex (checked below)
            }
            $path = self::path($key, $locale);
            $body = $this->body($path);

            self::assertSame(1, preg_match_all('#<title>([^<]+)</title>#', $body, $m), $path);
            $titles[$locale . ':' . $key] = $m[1][0];
            self::assertStringContainsString('<link rel="canonical" href="' . self::BASE_URL . $path . '">', $body, $path);
            foreach (['it' => self::path($key, 'it'), 'en' => self::path($key, 'en'), 'x-default' => self::path($key, 'it')] as $language => $target) {
                self::assertStringContainsString('<link rel="alternate" hreflang="' . $language . '" href="' . self::BASE_URL . $target . '">', $body, $path);
            }
            self::assertMatchesRegularExpression('#<meta name="description" content="[^"]+">#', $body, "$path has no description");
            self::assertStringNotContainsString('noindex', $body, $path);
        }
        foreach (['it', 'en'] as $locale) {
            $ofLanguage = array_filter($titles, static fn (string $key): bool => str_starts_with($key, $locale . ':'), ARRAY_FILTER_USE_KEY);
            self::assertSame(count($ofLanguage), count(array_unique($ofLanguage)), "titles must be unique ($locale): " . json_encode($ofLanguage));
        }
        self::assertSame('Agriturismo La Volta', $titles['it:home']);
        self::assertSame('Contatti – Agriturismo La Volta', $titles['it:contact']);
        self::assertSame('Contact – Agriturismo La Volta', $titles['en:contact']);
    }

    public function testAnApartmentInAnotherLetterCaseHasTheLowercaseCanonical(): void
    {
        $body = $this->body('/appartamenti/ROSA');

        self::assertStringContainsString('<link rel="canonical" href="' . self::BASE_URL . '/appartamenti/rosa">', $body);
    }

    public function testTheLanguageSwitchLeadsToTheEquivalentPage(): void
    {
        foreach (self::INFO_PAGES as $key) {
            $it = $this->body(self::path($key, 'it'));
            $en = $this->body(self::path($key, 'en'));

            self::assertStringContainsString('<a href="' . self::path($key, 'en') . '" lang="en" hreflang="en">English</a>', $it, $key);
            self::assertStringContainsString('<a href="' . self::path($key, 'it') . '" lang="it" hreflang="it">Italiano</a>', $en, $key);
        }
        self::assertStringContainsString('href="/en/apartments/rosa" lang="en"', $this->body('/appartamenti/rosa'));
        self::assertStringContainsString('<a href="/en" lang="en"', $this->client()->get('/non-esiste')->body);
    }

    public function testTheMenuMarksTheCurrentPage(): void
    {
        self::assertStringContainsString('<a href="/agriturismo" aria-current="page">', $this->body('/agriturismo'));
        self::assertStringContainsString('<a href="/en/contact" aria-current="page">', $this->body('/en/contact'));
        self::assertStringContainsString('<a href="/appartamenti" aria-current="true">', $this->body('/appartamenti/rosa'));
        self::assertStringContainsString('<nav class="site-nav" aria-label="Navigazione principale">', $this->body('/'));
        self::assertStringContainsString('<nav class="breadcrumb wrap" aria-label="Percorso">', $this->body('/appartamenti/rosa'));
        self::assertStringNotContainsString('class="breadcrumb', $this->body('/'));
    }

    public function testPublicPagesNeverSetACookieAndNeverLinkToTheAdminArea(): void
    {
        $client = $this->client();
        $paths = ['/appartamenti/viola', '/richiedi-disponibilita?check_in=2027-06-10&check_out=2027-06-14', '/pagina-che-non-esiste'];
        foreach ($this->infoPages() as [$key, $locale]) {
            $paths[] = self::path($key, $locale);
        }
        foreach ($paths as $path) {
            $response = $client->get($path);

            self::assertSame([], $response->setCookies(), "$path must not set a cookie");
            self::assertStringNotContainsString('wp-admin', $response->body, "$path links to the admin area");
            self::assertStringNotContainsString('wp-login', $response->body, "$path links to the sign-in");
        }
        self::assertSame([], $client->cookies);
    }

    public function testPagesCarryNoScriptNoInlineStyleAndNoExternalResourcesAndStaySmall(): void
    {
        $paths = ['/appartamenti/viola', '/non-esiste'];
        foreach ($this->infoPages() as [$key, $locale]) {
            $paths[] = self::path($key, $locale);
        }
        foreach ($paths as $path) {
            $body = $this->client()->get($path)->body;

            // The only scripts are the JSON-LD blocks: data, never run.
            self::assertDoesNotMatchRegularExpression('#<script(?! type="application/ld\+json">)|<style|\sstyle=|\son[a-z]+=|javascript:#i', $body, $path);
            self::assertStringNotContainsString('<img', $body, "$path: no photograph until its origin is verified");
            self::assertDoesNotMatchRegularExpression('#(?:src|href|action)=["\'](?:https?:)?//(?!wa\.me|127\.0\.0\.1)#', $body, "$path loads something from another site");
            self::assertLessThan(20 * 1024, strlen($body), "$path is too heavy");
        }
    }

    public function testTheStylesAndImagesOfTheThemeAreServed(): void
    {
        $body = $this->body('/');
        self::assertSame(1, preg_match("#<link rel='stylesheet' id='lavolta-css' href='" . preg_quote(self::BASE_URL, '#') . "(/wp-content/themes/lavolta/assets/site\.css\?ver=\d+)'#", $body, $css));
        self::assertSame(1, preg_match("#<link rel=\"icon\" href=\"(/wp-content/themes/lavolta/assets/favicon\.svg\?v=\d+)\"#", $body, $icon));
        foreach ([$css[1], $icon[1], '/wp-content/themes/lavolta/assets/art/hills.svg', '/wp-content/themes/lavolta/assets/art/rosa.svg'] as $path) {
            self::assertSame(200, $this->client()->get($path)->status, $path);
        }
    }

    public function testPhotographsAreMarkedPlaceholders(): void
    {
        $body = $this->body('/appartamenti');

        self::assertStringContainsString('class="photo-placeholder', $body);
        self::assertStringContainsString('role="img" aria-label="Fotografia di Rosa: segnaposto', $body);
        self::assertStringContainsString('Fotografia in arrivo', $body);
    }

    public function testUnknownUrlsGetAProper404InTheRightLanguage(): void
    {
        $client = $this->client();

        $it = $client->get('/pagina-che-non-esiste');
        self::assertSame(404, $it->status);
        self::assertStringContainsString('<html lang="it">', $it->body);
        self::assertStringContainsString('<title>Pagina non trovata – Agriturismo La Volta</title>', $it->body);
        self::assertStringContainsString('<h1>Pagina non trovata</h1>', $it->body);

        $en = $client->get('/en/no-such-page');
        self::assertSame(404, $en->status);
        self::assertStringContainsString('<html lang="en">', $en->body);
        self::assertStringContainsString('<title>Page not found – Agriturismo La Volta</title>', $en->body);
        self::assertStringContainsString('Back to the home page', $en->body);
        foreach ([$it, $en] as $response) {
            self::assertStringContainsString('noindex', $response->body);
            self::assertStringNotContainsString('rel="canonical"', $response->body);
            self::assertStringNotContainsString('hreflang="x-default"', $response->body);
        }

        foreach (['/appartamenti/non-esiste', '/en/apartments/does-not-exist', '/appartamenti/ro%20sa', '/appartamenti/..%2Fadmin'] as $path) {
            self::assertSame(404, $client->get($path)->status, $path);
        }
    }

    public function testInactiveApartmentsAreNotPublic(): void
    {
        $this->db->exec("UPDATE {{apartments}} SET is_active = 0 WHERE slug = 'rosa'");

        self::assertSame(404, $this->client()->get('/appartamenti/rosa')->status);
        self::assertStringNotContainsString('Rosa', $this->body('/appartamenti'));
        self::assertStringNotContainsString('Rosa', $this->body('/'));
        self::assertStringContainsString('Margherita', $this->body('/appartamenti'));
    }

    public function testPagesRefuseWritingMethodsAndAcceptHead(): void
    {
        $client = $this->client();
        $before = $this->snapshot();

        foreach (['home', 'apartments', 'contact', 'privacy'] as $key) {
            $response = $client->post(self::path($key), ['x' => 'y']);
            self::assertSame(405, $response->status, $key);
            self::assertStringContainsString('GET', (string) $response->header('Allow'));
            self::assertStringContainsString('<h1>Metodo non consentito</h1>', $response->body, $key);
        }
        self::assertSame(200, $client->head('/appartamenti')->status);
        $this->assertDatabaseUnchanged($before, 'static pages must not write anything');
    }

    public function testApartmentPageShowsOnlyWhatTheAdminFilledIn(): void
    {
        $id = $this->apartmentId('rosa');

        $empty = $this->body('/appartamenti/rosa');
        foreach (['Descrizione', 'Orari', 'Regole della casa', 'Servizi', 'Fino a', 'camer', 'Da €', 'posti letto', 'class="facts"'] as $label) {
            self::assertStringNotContainsString($label, $empty, "an empty field must not render: $label");
        }

        $this->db->prepare("UPDATE {{apartments}} SET max_guests = 5, bedrooms = 2, beds = 4, check_in_from = '15:00', check_in_until = '19:30', check_out_until = '10:00', indicative_price_cents = 9000 WHERE id = ?")->execute([$id]);
        $this->db->prepare("INSERT INTO {{apartment_translations}} (apartment_id, locale, description, rules, meta_title, meta_description) VALUES (?, 'it', 'Testo italiano', 'Regole italiane', 'Titolo SEO', 'Descrizione SEO')")->execute([$id]);
        $this->db->prepare("INSERT INTO {{apartment_translations}} (apartment_id, locale, description) VALUES (?, 'en', 'English text')")->execute([$id]);

        $it = $this->body('/appartamenti/rosa');
        foreach (['Fino a 5 ospiti', '2 camere da letto', '4 posti letto', 'Testo italiano', 'Regole italiane', 'Arrivo dalle 15:00 alle 19:30', 'Partenza entro le 10:00', '90,00',
            '<title>Titolo SEO – Agriturismo La Volta</title>', '<meta name="description" content="Descrizione SEO">'] as $expected) {
            self::assertStringContainsString($expected, $it);
        }

        $en = $this->body('/en/apartments/rosa');
        self::assertStringContainsString('English text', $en);
        self::assertStringNotContainsString('Testo italiano', $en, 'each language shows its own text');
        self::assertStringNotContainsString('House rules', $en, 'the English rules are empty, so the section is omitted');
    }

    public function testAdminTextIsEscapedOnPublicPages(): void
    {
        $id = $this->apartmentId('viola');
        $payload = '<script>alert(1)</script><img src=x onerror=alert(2)>';
        $this->db->prepare('UPDATE {{apartments}} SET name = ? WHERE id = ?')->execute([$payload, $id]);
        $this->db->prepare("INSERT INTO {{apartment_translations}} (apartment_id, locale, description, rules, meta_title, meta_description) VALUES (?, 'it', ?, ?, ?, ?)")
            ->execute([$id, $payload, $payload, $payload, $payload]);

        foreach (['/appartamenti/viola', '/appartamenti', '/'] as $path) {
            $body = $this->body($path);
            self::assertStringNotContainsString('<script>alert', $body, $path);
            self::assertStringNotContainsString('<img src=x', $body, $path);
            self::assertStringContainsString('&lt;script&gt;', $body, $path);
        }
    }

    public function testATextThatAlreadyContainsEntitiesIsShownAsItWasTyped(): void
    {
        $typed = "Rossi &amp; O'Brien <b>";
        $shown = 'Rossi &amp;amp; O&#039;Brien &lt;b&gt;';
        $id = $this->apartmentId('rosa');
        $this->db->prepare('UPDATE {{apartments}} SET name = ? WHERE id = ?')->execute([$typed, $id]);
        $this->db->prepare("INSERT INTO {{apartment_translations}} (apartment_id, locale, meta_description) VALUES (?, 'it', ?)")->execute([$id, $typed]);
        $this->saveSettings(['company_name' => $typed, 'notice_active' => '1', 'notice_text_it' => $typed]);

        $body = $this->body('/appartamenti/rosa');
        self::assertStringContainsString('<h1>' . $shown . '</h1>', $body);
        self::assertStringContainsString('<title>' . $shown . ' – Agriturismo La Volta</title>', $body);
        self::assertStringContainsString('<meta name="description" content="' . $shown . '">', $body);
        self::assertGreaterThanOrEqual(5, substr_count($body, $shown), 'heading, title, description, notice and footer');
    }

    public function testContactDetailsAreOmittedUntilConfiguredAndNoWhatsAppButtonWithoutNumber(): void
    {
        foreach (['home', 'contact', 'apartments', 'request'] as $key) {
            $body = $this->body(self::path($key));

            self::assertStringNotContainsString('wa.me', $body, $key);
            self::assertStringNotContainsString('tel:', $body, $key);
            self::assertStringNotContainsString('mailto:', $body, $key);
        }
        self::assertStringContainsString('saranno pubblicati', $this->body('/contatti'));
    }

    public function testConfiguredContactDetailsAppearWithSafeLinks(): void
    {
        $this->saveSettings([
            'phone_landline' => '+39 0521 123456', 'email' => 'info@example.test',
            'address' => "Via Esempio 1\n43000 Parma", 'whatsapp' => '393331234567',
        ]);
        $contact = $this->body('/contatti');

        self::assertStringContainsString('href="tel:+390521123456"', $contact);
        self::assertStringContainsString('href="mailto:info@example.test"', $contact);
        self::assertStringContainsString('Via Esempio 1<br />', $contact);
        self::assertStringContainsString('href="https://wa.me/393331234567?text=Buongiorno%2C%20vorrei%20informazioni', $contact);
        self::assertStringContainsString('rel="noopener noreferrer"', $contact);
        self::assertStringContainsString('sull%27appartamento%20Mimosa', $this->body('/appartamenti/mimosa'), 'the apartment page pre-fills the apartment name');
        self::assertStringContainsString('Hello%2C%20I%20would%20like%20some%20information', $this->body('/en/contact'));
        self::assertStringContainsString('href="tel:+390521123456"', $this->body('/'), 'phone and email are reachable from every page');
        self::assertStringContainsString('<dl class="details">', $this->body('/richiedi-disponibilita'), 'and from the request page');
    }

    public function testTheRequestPageIsNoindexAndNotCacheable(): void
    {
        foreach (['/richiedi-disponibilita', '/en/request-availability', '/richiedi-disponibilita?check_in=2027-06-10&check_out=2027-06-14'] as $path) {
            $response = $this->client()->get($path);

            self::assertSame(200, $response->status, $path);
            self::assertMatchesRegularExpression("#<meta name='robots' content='[^']*noindex[^']*' />#", $response->body, $path);
            self::assertStringNotContainsString('rel="canonical"', $response->body, $path);
            self::assertStringContainsString('no-store', $response->headerLine('Cache-Control'), $path);
            self::assertStringContainsString('[FASE 5]', $response->body, $path);
        }
    }

    public function testTheHomeHasASearchFormThatSendsDatesAndGuestsToTheRequestPage(): void
    {
        foreach (['it' => ['/', '/richiedi-disponibilita', 'Cerca'], 'en' => ['/en', '/en/request-availability', 'Search']] as [$home, $action, $button]) {
            $body = $this->body($home);
            self::assertSame(1, preg_match('#<form class="search" method="get" action="([^"]+)"[^>]*>(.*?)</form>#s', $body, $form), $home);
            self::assertSame($action, $form[1]);
            preg_match_all('#<(?:input|select)[^>]* id="([^"]+)" name="([^"]+)"#', $form[2], $fields, PREG_SET_ORDER);
            self::assertSame(['check_in', 'check_out', 'adults', 'children'], array_column($fields, 2), $home);
            foreach ($fields as $field) {
                self::assertStringContainsString('<label for="' . $field[1] . '">', $form[2], "$home: {$field[2]} has a label");
            }
            self::assertStringContainsString('type="submit">' . $button . '</button>', $form[2]);
        }
    }

    public function testTheRequestPageSumsUpTheValidDatesReceivedAndIgnoresTheRest(): void
    {
        $before = $this->snapshot();
        $query = static fn (array $over = []): string => '?' . http_build_query($over + ['check_in' => '2027-06-10', 'check_out' => '2027-06-14', 'adults' => '2', 'children' => '1']);

        self::assertStringContainsString('Dal 10/06/2027 al 14/06/2027 (4 notti) · 2 adulti, 1 bambino.', $this->body('/richiedi-disponibilita' . $query()));
        self::assertStringContainsString('From 10 June 2027 to 14 June 2027 (4 nights) · 2 adults, 1 child.', $this->body('/en/request-availability' . $query()));

        // Guests that are not valid: only the dates.
        $dates = $this->mainOf('/richiedi-disponibilita' . $query(['adults' => '0']));
        self::assertStringContainsString('Dal 10/06/2027 al 14/06/2027', $dates);
        self::assertStringNotContainsString('adult', $dates);

        // Dates that are not valid: no summary at all, and nothing of what was sent comes back.
        foreach ([
            ['check_in' => '2027-02-30'], ['check_in' => '2027-06-14'], ['check_out' => '2027-06-01'], ['check_in' => '2020-01-01'],
            ['check_in' => '<script>alert(1)</script>'], ['check_in' => ['2027-06-10']], ['check_in' => ''], ['check_out' => '2027-12-31'],
        ] as $over) {
            $main = $this->mainOf('/richiedi-disponibilita' . $query($over));
            self::assertStringNotContainsString('search-summary', $main, json_encode($over));
            self::assertStringNotContainsString('alert(1)', $main);
            self::assertStringContainsString('<h1>Richiedi disponibilità</h1>', $main);
        }
        $this->assertDatabaseUnchanged($before, 'the search only reads');
    }

    public function testNoPublicPageWritesToTheDatabase(): void
    {
        $this->seedRequest();
        $before = $this->snapshot();

        foreach ($this->infoPages() as [$key, $locale]) {
            $this->client()->get(self::path($key, $locale));
        }
        $this->client()->get('/richiedi-disponibilita?check_in=2027-06-10&check_out=2027-06-14&adults=2');
        $this->client()->get('/appartamenti/rosa');

        $this->assertDatabaseUnchanged($before, 'GET requests on public pages must never write');
        self::assertSame(1, $this->countRows('booking_requests'));
    }

    public function testWithoutTheDatabaseOfThePluginEveryPageButTheContactsSaysToComeBack(): void
    {
        $this->saveSettings(['phone_landline' => '+39 0524 111111', 'email' => 'info@example.test', 'notice_active' => '1', 'notice_text_it' => 'Avviso di prova']);
        $this->refuseTheDatabaseOfThePlugin();

        $contact = $this->client()->get('/contatti');
        self::assertSame(200, $contact->status);
        self::assertStringContainsString('<h1>Contatti</h1>', $contact->body);
        self::assertStringContainsString('+39 0524 111111', $contact->body);
        self::assertStringContainsString('Avviso di prova', $contact->body);
        self::assertSame(200, $this->client()->get('/en/contact')->status);

        foreach (['home', 'farm', 'apartments', 'around', 'privacy', 'cookies', 'request', 'apartment'] as $key) {
            foreach (['it' => 'Torniamo presto', 'en' => 'We will be back soon'] as $locale => $heading) {
                $path = self::path($key, $locale, ['slug' => 'rosa']);
                $response = $this->client()->get($path);

                self::assertSame(503, $response->status, $path);
                self::assertSame('120', $response->header('Retry-After'), $path);
                self::assertStringContainsString('no-store', $response->headerLine('Cache-Control'), $path);
                self::assertSame('noindex', $response->header('X-Robots-Tag'), $path);
                self::assertStringContainsString('<h1>' . $heading . '</h1>', $response->body, $path);
                self::assertStringContainsString('<title>' . $heading . ' – Agriturismo La Volta</title>', $response->body, $path);
                self::assertStringContainsString('+39 0524 111111', $response->body, 'the contacts come from the cache');
                self::assertStringContainsString('info@example.test', $response->body);
                self::assertStringNotContainsString('rel="canonical"', $response->body, $path);
                foreach (['SQLSTATE', 'PDOException', 'Connection refused', 'agriturismo_wp', 'Stack trace', '/var/www'] as $leak) {
                    self::assertStringNotContainsString($leak, $response->body, "$path must not reveal $leak");
                }
            }
        }
        self::assertSame(404, $this->client()->get('/non-esiste')->status);
    }

    public function testWithoutTheDatabaseAndWithoutACacheThePagesStillAnswerWithoutAnError(): void
    {
        $this->refuseTheDatabaseOfThePlugin();

        $contact = $this->client()->get('/contatti');
        self::assertSame(200, $contact->status);
        self::assertStringContainsString('saranno pubblicati', $contact->body);
        self::assertSame(503, $this->client()->get('/')->status);
    }
}
