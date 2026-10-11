<?php

declare(strict_types=1);

namespace Tests\Http;

use App\Service\MediaService;
use App\Service\PageAdminService;
use Tests\Support\HttpClient;
use Tests\Support\HttpResponse;
use Tests\Support\ImageFixtures;
use Tests\Support\PublicSiteTestCase;

/** Prompt 21, over real HTTP: Admin > Pagine and what the public pages show. */
final class PageContentHttpTest extends PublicSiteTestCase
{
    private ImageFixtures $fx;

    private const PUBLIC_PATHS = [
        'home' => ['/', '/en'], 'farm' => ['/agriturismo', '/en/the-farm'], 'apartments' => ['/appartamenti', '/en/apartments'],
        'around' => ['/dintorni', '/en/around-us'], 'contact' => ['/contatti', '/en/contact'], 'privacy' => ['/privacy', '/en/privacy'], 'cookies' => ['/cookie', '/en/cookies'],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->fx = new ImageFixtures();
    }

    // === Helpers ================================================================

    private function service(): PageAdminService
    {
        return new PageAdminService($this->db);
    }

    private function photo(string $alt = 'Colline al tramonto', string $altEn = ''): int
    {
        static $n = 0;
        $n++;
        return (new MediaService($this->db))->upload(
            ['name' => 'p.jpg', 'tmp_name' => $this->fx->jpeg(800 + $n, 600, "pg{$n}.jpg"), 'error' => 0, 'size' => 1],
            ['alt_it' => $alt, 'alt_en' => $altEn, 'credit' => '', 'provenance' => '1'],
        )['id'];
    }

    /** The <main> block of a page, as the fixtures store it. */
    private function mainBlock(string $body): string
    {
        self::assertSame(1, preg_match('#[ ]*<main.*?</main>#s', str_replace("\r", '', $body), $m));
        return $m[0];
    }

    /** The page as a browser sends it back, with changes. @param array<string, string> $over @return array<string, string> */
    private function pageFields(HttpClient $client, string $key, array $over = []): array
    {
        $page = $client->get("/admin/pagine/$key");
        self::assertSame(200, $page->status);
        $fields = $this->hiddenFields($page->body);
        $text = [];
        foreach (['it', 'en'] as $l) {
            foreach (['title', 'intro', 'meta_title', 'meta_description'] as $f) {
                $text["{$f}_{$l}"] = $this->fieldValue($page->body, "{$f}_{$l}");
            }
        }
        return $over + $text + $fields;
    }

    private function fieldValue(string $html, string $name): string
    {
        if (preg_match('/<input type="text" id="f-' . $name . '" name="' . $name . '" value="([^"]*)"/', $html, $m) === 1) {
            return html_entity_decode($m[1], ENT_QUOTES);
        }
        if (preg_match('#<textarea id="f-' . $name . '" name="' . $name . '"[^>]*>(.*?)</textarea>#s', $html, $m) === 1) {
            return html_entity_decode($m[1], ENT_QUOTES);
        }
        return '';
    }

    /** @param array<string, string> $over */
    private function savePage(HttpClient $client, string $key, array $over): HttpResponse
    {
        return $client->post("/admin/pagine/$key", $this->pageFields($client, $key, $over));
    }

    /** @param array<string, string> $over */
    private function addSection(HttpClient $client, string $key, array $over): HttpResponse
    {
        $token = $this->tokenFor($client, "/admin/pagine/$key/sezioni/nuova");
        return $client->post("/admin/pagine/$key/sezioni", $over + ['_csrf' => $token, 'is_visible' => '1']);
    }

    /** @param array<string, string> $over @return int the new section id */
    private function section(string $page, array $over = []): int
    {
        return $this->service()->addSection($page, $over + ['title_it' => 'Le terme', 'body_it' => 'Acque calde.', 'is_visible' => '1']);
    }

    private function publicClient(): HttpClient
    {
        return $this->client();
    }

    // === Access =================================================================

    public function testEveryPagesActionNeedsLoginAndAToken(): void
    {
        $id = $this->section('around');
        $client = $this->loggedInClient();
        $posts = ['/admin/pagine/around', '/admin/pagine/around/sezioni', "/admin/pagine/around/sezioni/$id", "/admin/pagine/around/sezioni/$id/su", "/admin/pagine/around/sezioni/$id/giu",
            "/admin/pagine/around/sezioni/$id/mostra", "/admin/pagine/around/sezioni/$id/nascondi", "/admin/pagine/around/sezioni/$id/elimina"];
        foreach ($posts as $path) {
            self::assertSame(401, $this->client()->post($path, ['title_it' => 'Intruso'])->status, "$path anonymous");
            self::assertSame(403, $client->post($path, ['title_it' => 'Intruso'])->status, "$path without token");
        }
        foreach (['/admin/pagine', '/admin/pagine/around', '/admin/pagine/around/sezioni/nuova', "/admin/pagine/around/sezioni/$id", "/admin/pagine/around/sezioni/$id/elimina"] as $path) {
            self::assertSame(303, $this->client()->get($path)->status, "$path anonymous");
        }
        self::assertSame(1, $this->countRows('page_sections'));
        self::assertSame('Le terme', $this->service()->section('around', $id)['values']['title_it']);
        self::assertStringContainsString('href="/admin/pagine"', $client->get('/admin')->body);
    }

    // === The site with nothing written ==========================================

    /** The comparison recorded in the test report: these pages are byte for byte what they were before the prompt. */
    public function testWithTheTablesEmptyThePagesAreTheOnesTheSiteAlwaysHad(): void
    {
        $dir = dirname(__DIR__) . '/fixtures/pages_before_prompt21';
        $client = $this->publicClient();
        foreach (['farm' => ['/agriturismo', '/en/the-farm'], 'around' => ['/dintorni', '/en/around-us'], 'privacy' => ['/privacy', '/en/privacy'], 'cookies' => ['/cookie', '/en/cookies']] as $name => $paths) {
            foreach ($paths as $i => $path) {
                $locale = $i === 0 ? 'it' : 'en';
                $response = $client->get($path);
                self::assertSame(200, $response->status, $path);
                preg_match('#<title>.*?</title>#', $response->body, $title);
                preg_match('#<meta name="description"[^>]*>#', $response->body, $description);
                $actual = '    ' . $title[0] . "\n    " . $description[0] . "\n" . $this->mainBlock($response->body) . "\n";
                self::assertSame(str_replace("\r", '', (string) file_get_contents("$dir/$name.$locale.html")), $actual, "$name $locale");
            }
        }
    }

    public function testWithTheTablesEmptyTheHomeAndTheListAreUnchanged(): void
    {
        $client = $this->publicClient();
        $home = $client->get('/')->body;
        self::assertStringContainsString('<h1>Agriturismo La Volta</h1>', $home);
        self::assertStringContainsString('<p class="lead">Appartamenti per il vostro soggiorno in agriturismo.</p>', $home);
        self::assertStringContainsString('class="photo-placeholder photo-hero"', $home);
        self::assertStringNotContainsString('og:image', $home);
        self::assertStringContainsString('<title>Agriturismo La Volta</title>', $home);
        self::assertStringContainsString('<meta name="description" content="Agriturismo La Volta: appartamenti per il tuo soggiorno. Richiedi la disponibilità online.">', $home);
        self::assertStringNotContainsString('page-section', $home);
        self::assertStringContainsString('<h1>Appartamenti</h1>', $client->get('/appartamenti')->body);
        self::assertStringContainsString('<h1>Contatti</h1>', $client->get('/contatti')->body);
        self::assertStringContainsString('<h1>Apartments</h1>', $client->get('/en/apartments')->body);
    }

    // === The page form ==========================================================

    public function testThePagesAreListedAndTheirFormsOpen(): void
    {
        $client = $this->loggedInClient();
        $list = $client->get('/admin/pagine');
        self::assertSame(200, $list->status);
        foreach (['Home', 'L\'agriturismo', 'Appartamenti', 'Dintorni', 'Contatti', 'Privacy', 'Cookie'] as $label) {
            self::assertStringContainsString(htmlspecialchars($label, ENT_QUOTES), $list->body);
        }
        self::assertStringContainsString('testo di prima', $list->body);
        self::assertStringContainsString('<span class="tag">bozza</span>', $list->body);
        foreach (array_keys(self::PUBLIC_PATHS) as $key) {
            $page = $client->get("/admin/pagine/$key");
            self::assertSame(200, $page->status, $key);
            self::assertStringContainsString('name="_version"', $page->body);
            self::assertStringContainsString('Se lo lasci vuoto, il sito usa il titolo di prima.', $page->body);
        }
        self::assertStringContainsString('Foto principale della home', $client->get('/admin/pagine/home')->body);
        self::assertStringNotContainsString('Foto principale della home', $client->get('/admin/pagine/farm')->body);
        self::assertStringContainsString('Aggiungi una sezione', $client->get('/admin/pagine/around')->body);
        self::assertStringContainsString('Questa pagina non ha sezioni', $client->get('/admin/pagine/contact')->body);
        self::assertStringContainsString('Questa pagina non ha sezioni', $client->get('/admin/pagine/apartments')->body);
        self::assertStringContainsString('La cookie policy deve descrivere ciò che il sito fa davvero', $client->get('/admin/pagine/cookies')->body);
        self::assertStringContainsString('Bozza', $client->get('/admin/pagine/privacy')->body);
        self::assertStringNotContainsString('name="is_draft"', $client->get('/admin/pagine/farm')->body);
    }

    public function testUnknownPagesAndBadIdsAreNotFound(): void
    {
        $client = $this->loggedInClient();
        $token = $this->tokenFor($client, '/admin/pagine/around');
        foreach (['/admin/pagine/blog', '/admin/pagine/blog/sezioni/nuova', '/admin/pagine/around/sezioni/999999', '/admin/pagine/around/sezioni/abc', '/admin/pagine/around/sezioni/0/elimina',
            '/admin/pagine/contact/sezioni/nuova', '/admin/pagine/apartments/sezioni/nuova'] as $path) {
            self::assertSame(404, $client->get($path)->status, "GET $path");
        }
        foreach (['/admin/pagine/blog', '/admin/pagine/blog/sezioni', '/admin/pagine/contact/sezioni', '/admin/pagine/apartments/sezioni', '/admin/pagine/around/sezioni/999999',
            '/admin/pagine/around/sezioni/999999/su', '/admin/pagine/around/sezioni/999999/nascondi', '/admin/pagine/around/sezioni/999999/elimina'] as $path) {
            self::assertSame(404, $client->post($path, ['_csrf' => $token, 'title_it' => 'x'])->status, "POST $path");
        }
        self::assertSame(0, $this->countRows('page_sections'));
    }

    public function testSavingAPageShowsItsTextsOnTheSiteInBothLanguages(): void
    {
        $client = $this->loggedInClient();
        $response = $this->savePage($client, 'around', [
            'title_it' => 'Cosa vedere', 'intro_it' => 'Terme e castelli a pochi minuti.', 'meta_title_it' => 'Dintorni per Google', 'meta_description_it' => 'Descrizione scritta per Google.',
            'title_en' => 'What to see', 'intro_en' => 'Spas and castles nearby.',
        ]);
        self::assertSame(303, $response->status);
        self::assertStringContainsString('Pagina salvata.', $client->get('/admin/pagine/around')->body);

        $it = $this->publicClient()->get('/dintorni')->body;
        self::assertStringContainsString('<title>Dintorni per Google – Agriturismo La Volta</title>', $it);
        self::assertStringContainsString('<meta name="description" content="Descrizione scritta per Google.">', $it);
        self::assertStringContainsString('<h1>Cosa vedere</h1>', $it);
        self::assertStringContainsString('<p class="lead">Terme e castelli a pochi minuti.</p>', $it);
        self::assertStringContainsString('<li><span aria-current="page">Cosa vedere</span></li>', $it);

        $en = $this->publicClient()->get('/en/around-us')->body;
        self::assertStringContainsString('<title>What to see – Agriturismo La Volta</title>', $en);
        self::assertStringContainsString('<meta name="description" content="Spas and castles nearby.">', $en, 'no English description: the start of the introduction');
        self::assertStringContainsString('<h1>What to see</h1>', $en);
        self::assertStringContainsString('<p class="lead">Spas and castles nearby.</p>', $en);
        self::assertStringNotContainsString('noindex', $en);
        self::assertStringContainsString('<link rel="canonical" href="', $en);
    }

    public function testWithoutAnEnglishTextThePageKeepsTheEnglishTextOfBeforeAndNeverShowsItalian(): void
    {
        $client = $this->loggedInClient();
        $this->savePage($client, 'around', ['title_it' => 'Cosa vedere', 'intro_it' => 'Solo in italiano.', 'meta_description_it' => 'Solo italiano per Google.']);
        $en = $this->publicClient()->get('/en/around-us')->body;
        self::assertStringContainsString('<h1>Around us</h1>', $en);
        self::assertStringContainsString('<meta name="description" content="What to see around the agriturismo La Volta.">', $en);
        self::assertStringNotContainsString('Solo in italiano', $en);
        self::assertStringNotContainsString('Cosa vedere', $en);
        self::assertStringNotContainsString('<p class="lead">', $en);
    }

    public function testTheIntroductionAndTheTitleOfTheContactAndApartmentsPagesAreEditable(): void
    {
        $client = $this->loggedInClient();
        $this->savePage($client, 'contact', ['title_it' => 'Dove siamo', 'intro_it' => 'Scrivici o chiamaci.']);
        $this->savePage($client, 'apartments', ['title_it' => 'Le nostre case', 'intro_it' => 'Scegli la tua.', 'title_en' => 'Our homes']);
        $contact = $this->publicClient()->get('/contatti')->body;
        self::assertStringContainsString('<h1>Dove siamo</h1>', $contact);
        self::assertStringContainsString('<p class="lead">Scrivici o chiamaci.</p>', $contact);
        $apartments = $this->publicClient()->get('/appartamenti')->body;
        self::assertStringContainsString('<h1>Le nostre case</h1>', $apartments);
        self::assertStringContainsString('<p class="lead">Scegli la tua.</p>', $apartments);
        self::assertStringContainsString('<h1>Our homes</h1>', $this->publicClient()->get('/en/apartments')->body);
    }

    public function testPageErrorsAreShownNextToTheFieldWithEverythingKept(): void
    {
        $client = $this->loggedInClient();
        $version = $this->service()->page('farm')['row_version'];
        $response = $this->savePage($client, 'farm', ['title_it' => str_repeat('a', 121), 'intro_it' => str_repeat('b', 1001), 'meta_description_en' => str_repeat('c', 301), 'meta_title_it' => 'Resta così']);
        self::assertSame(422, $response->status);
        self::assertStringContainsString('Non salvato: controlla i campi evidenziati.', $response->body);
        self::assertStringContainsString('Il titolo può avere al massimo 120 caratteri.', $response->body);
        self::assertStringContainsString('L&#039;introduzione può avere al massimo 1000 caratteri.', $response->body);
        self::assertStringContainsString('La descrizione per Google può avere al massimo 300 caratteri.', $response->body);
        self::assertStringContainsString(str_repeat('a', 121), $response->body, 'what was typed is kept');
        self::assertStringContainsString('value="Resta così"', $response->body);
        self::assertSame($version, $this->service()->page('farm')['row_version'], 'nothing was saved');
    }

    public function testTwoTabsOnTheSamePageTheSecondIsWarned(): void
    {
        $client = $this->loggedInClient();
        $fields = $this->pageFields($client, 'farm');
        self::assertSame(303, $client->post('/admin/pagine/farm', ['title_it' => 'Primo'] + $fields)->status);
        $second = $client->post('/admin/pagine/farm', ['title_it' => 'Secondo'] + $fields);
        self::assertSame(409, $second->status);
        self::assertStringContainsString('Qualcun altro ha modificato questa pagina', $second->body);
        self::assertStringContainsString('value="Secondo"', $second->body, 'what the second person typed is kept');
        self::assertSame('Primo', $this->service()->page('farm')['values']['title_it']);
        $noVersion = $fields;
        unset($noVersion['_version']);
        self::assertSame(409, $client->post('/admin/pagine/farm', ['title_it' => 'Terzo'] + $noVersion)->status);
    }

    // === XSS ====================================================================

    public function testMarkupInEveryFieldIsShownAsTextEverywhere(): void
    {
        $attack = '<b>x</b><script>alert(1)</script>"\'&';
        $client = $this->loggedInClient();
        $this->savePage($client, 'around', [
            'title_it' => $attack, 'intro_it' => $attack, 'meta_title_it' => $attack, 'meta_description_it' => $attack,
            'title_en' => $attack, 'intro_en' => $attack, 'meta_title_en' => $attack, 'meta_description_en' => $attack,
        ]);
        $this->addSection($client, 'around', ['title_it' => $attack, 'body_it' => $attack, 'link_text_it' => $attack, 'link_url' => 'https://example.test/?a=1&b=2',
            'title_en' => $attack, 'body_en' => $attack, 'link_text_en' => $attack]);
        $escaped = htmlspecialchars($attack, ENT_QUOTES);

        foreach (['/dintorni', '/en/around-us'] as $path) {
            $body = $this->publicClient()->get($path)->body;
            self::assertStringNotContainsString('<script>alert(1)', $body, $path);
            self::assertStringNotContainsString('<b>x</b>', $body, $path);
            self::assertSame(substr_count($body, '<script type="application/ld+json">'), substr_count($body, '<script'), "$path: only the structured data uses a script tag");
            self::assertStringContainsString('<title>' . $escaped . ' – Agriturismo La Volta</title>', $body, $path);
            self::assertStringContainsString('<meta name="description" content="' . $escaped . '">', $body, $path);
            self::assertStringContainsString('<meta property="og:title" content="' . $escaped . ' – Agriturismo La Volta">', $body, $path);
            self::assertStringContainsString('<h1>' . $escaped . '</h1>', $body, $path);
            self::assertStringContainsString('<h2 id="sec-1">' . $escaped . '</h2>', $body, $path);
            self::assertStringContainsString('<a href="https://example.test/?a=1&amp;b=2" target="_blank" rel="noopener noreferrer">' . $escaped . '</a>', $body, $path);
            foreach ($this->jsonLd($body) as $json) {
                self::assertStringNotContainsString('<script', $json);
                self::assertNotNull(json_decode($json, true), 'the structured data stays valid JSON');
            }
        }
        // And in the admin pages.
        $admin = $client->get('/admin/pagine/around')->body . $client->get('/admin/pagine')->body;
        self::assertStringNotContainsString('<script>alert(1)', $admin);
        self::assertStringNotContainsString('<b>x</b>', $admin);
    }

    /** @return list<string> */
    private function jsonLd(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        return $m[1];
    }

    // === Sections in the admin ==================================================

    public function testASectionIsAddedEditedMovedHiddenAndDeletedFromTheAdmin(): void
    {
        $client = $this->loggedInClient();
        $form = $client->get('/admin/pagine/around/sezioni/nuova');
        self::assertSame(200, $form->status);
        self::assertStringContainsString('Massimo 5000 caratteri', $form->body);
        self::assertStringContainsString('Al massimo una foto per sezione', $form->body);

        self::assertSame(303, $this->addSection($client, 'around', ['title_it' => 'Le terme', 'body_it' => 'Acque calde.'])->status);
        self::assertSame(303, $this->addSection($client, 'around', ['title_it' => 'I castelli', 'body_it' => 'Rocche antiche.'])->status);
        $ids = array_map(static fn (array $s): int => (int) $s['id'], $this->service()->sections('around'));
        self::assertCount(2, $ids);
        $page = $client->get('/admin/pagine/around');
        self::assertStringContainsString('Sezioni (2 di 30)', $page->body);
        self::assertStringContainsString('Le terme', $page->body);
        self::assertStringContainsString('manca EN', $page->body);

        $token = $this->tokenFor($client, '/admin/pagine/around');
        self::assertSame(303, $client->post("/admin/pagine/around/sezioni/{$ids[1]}/su", ['_csrf' => $token])->status);
        $titles = fn (): array => array_map(static fn (array $s): string => (string) $s['values']['title_it'], $this->service()->sections('around'));
        self::assertSame(['I castelli', 'Le terme'], $titles());
        self::assertSame(303, $client->post("/admin/pagine/around/sezioni/{$ids[1]}/giu", ['_csrf' => $token])->status);
        self::assertSame(['Le terme', 'I castelli'], $titles());

        $edit = $client->get("/admin/pagine/around/sezioni/{$ids[0]}");
        self::assertSame(200, $edit->status);
        $fields = ['title_it' => 'Le terme Berzieri', 'body_it' => "Acque calde.\n\n- bagni\n- fanghi", 'is_visible' => '1'] + $this->hiddenFields($edit->body);
        self::assertSame(303, $client->post("/admin/pagine/around/sezioni/{$ids[0]}", $fields)->status);
        self::assertStringContainsString('Sezione salvata.', $client->get('/admin/pagine/around')->body);

        self::assertSame(303, $client->post("/admin/pagine/around/sezioni/{$ids[0]}/nascondi", ['_csrf' => $token])->status);
        self::assertStringContainsString('<span class="tag">nascosta</span>', $client->get('/admin/pagine/around')->body);
        self::assertSame(303, $client->post("/admin/pagine/around/sezioni/{$ids[0]}/mostra", ['_csrf' => $token])->status);

        $confirm = $client->get("/admin/pagine/around/sezioni/{$ids[1]}/elimina");
        self::assertSame(200, $confirm->status);
        self::assertStringContainsString('Non si può annullare', $confirm->body);
        self::assertSame(2, $this->countRows('page_sections'), 'the confirmation page writes nothing');
        self::assertSame(303, $client->post("/admin/pagine/around/sezioni/{$ids[1]}/elimina", ['_csrf' => $token])->status);
        self::assertSame(['Le terme Berzieri'], $titles());
        self::assertSame(['created', 'created', 'moved', 'moved', 'updated', 'hidden', 'shown', 'deleted'], $this->db->query("SELECT action FROM audit_log WHERE entity_type = 'page_section' ORDER BY id")->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function testSectionErrorsAreShownNextToTheFieldWithEverythingKept(): void
    {
        $client = $this->loggedInClient();
        $response = $this->addSection($client, 'around', ['title_it' => '', 'body_it' => 'Testo che resta', 'link_text_it' => 'Sito senza indirizzo', 'link_url' => '']);
        self::assertSame(422, $response->status);
        self::assertStringContainsString('Una sezione visibile ha bisogno di un titolo in italiano', $response->body);
        self::assertStringContainsString('Il link ha bisogno sia del testo sia dell&#039;indirizzo', $response->body);
        self::assertStringContainsString('Testo che resta', $response->body);
        self::assertStringContainsString('value="Sito senza indirizzo"', $response->body);
        self::assertSame(0, $this->countRows('page_sections'));

        $bad = $this->addSection($client, 'around', ['title_it' => 'T', 'body_it' => 'B', 'link_text_it' => 'Sito', 'link_url' => 'javascript:alert(1)']);
        self::assertSame(422, $bad->status);
        self::assertStringContainsString('Indirizzo non valido: deve iniziare con https://', $bad->body);
        self::assertSame(0, $this->countRows('page_sections'));
    }

    public function testThirtyOneSectionsAreNotAccepted(): void
    {
        $client = $this->loggedInClient();
        for ($i = 1; $i <= 30; $i++) {
            $this->section('around', ['title_it' => "Sezione $i"]);
        }
        $page = $client->get('/admin/pagine/around');
        self::assertStringContainsString('Sezioni (30 di 30)', $page->body);
        self::assertStringContainsString('Questa pagina ha già 30 sezioni, il massimo', $page->body);
        self::assertStringNotContainsString('>Aggiungi una sezione<', $page->body);

        $response = $this->addSection($client, 'around', ['title_it' => 'La trentunesima', 'body_it' => 'No']);
        self::assertSame(422, $response->status);
        self::assertStringContainsString('Questa pagina ha già 30 sezioni, il massimo', $response->body);
        self::assertSame(30, $this->countRows('page_sections'));
    }

    public function testTwoTabsOnTheSameSectionTheSecondIsWarned(): void
    {
        $client = $this->loggedInClient();
        $id = $this->section('around');
        $fields = $this->hiddenFields($client->get("/admin/pagine/around/sezioni/$id")->body);
        self::assertSame(303, $client->post("/admin/pagine/around/sezioni/$id", ['title_it' => 'Primo', 'body_it' => 'x', 'is_visible' => '1'] + $fields)->status);
        $second = $client->post("/admin/pagine/around/sezioni/$id", ['title_it' => 'Secondo', 'body_it' => 'Testo della seconda scheda', 'is_visible' => '1'] + $fields);
        self::assertSame(409, $second->status);
        self::assertStringContainsString('Qualcun altro ha modificato questa sezione', $second->body);
        self::assertStringContainsString('Testo della seconda scheda', $second->body);
        self::assertSame('Primo', $this->service()->section('around', $id)['values']['title_it']);
        // A form opened before a hide is also out of date.
        $old = $this->hiddenFields($client->get("/admin/pagine/around/sezioni/$id")->body);
        $client->post("/admin/pagine/around/sezioni/$id/nascondi", ['_csrf' => $old['_csrf']]);
        self::assertSame(409, $client->post("/admin/pagine/around/sezioni/$id", ['title_it' => 'Dopo', 'body_it' => 'x', 'is_visible' => '1'] + $old)->status);
    }

    public function testChangingTheIdsInAnAddressCannotReachASectionOfAnotherPage(): void
    {
        $client = $this->loggedInClient();
        $farm = $this->section('farm', ['title_it' => 'Della fattoria']);
        $token = $this->tokenFor($client, '/admin/pagine/around');
        foreach (['', '/su', '/giu', '/mostra', '/nascondi', '/elimina'] as $suffix) {
            self::assertSame(404, $client->post("/admin/pagine/around/sezioni/$farm$suffix", ['_csrf' => $token, 'title_it' => 'Rubata', 'body_it' => 'x', 'is_visible' => '1'])->status, "POST $suffix");
        }
        foreach (['', '/elimina'] as $suffix) {
            self::assertSame(404, $client->get("/admin/pagine/around/sezioni/$farm$suffix")->status, "GET $suffix");
        }
        $section = $this->service()->section('farm', $farm);
        self::assertSame('Della fattoria', $section['values']['title_it']);
        self::assertSame(1, (int) $section['row_version']);
    }

    public function testASectionCannotBeShownWithoutATitleAndSomething(): void
    {
        $client = $this->loggedInClient();
        $id = $this->service()->addSection('around', ['title_it' => 'Solo titolo', 'is_visible' => '0']);
        $token = $this->tokenFor($client, '/admin/pagine/around');
        self::assertSame(303, $client->post("/admin/pagine/around/sezioni/$id/mostra", ['_csrf' => $token])->status);
        self::assertStringContainsString('La sezione non può essere mostrata', $client->get('/admin/pagine/around')->body);
        self::assertSame(0, (int) $this->service()->section('around', $id)['is_visible']);
    }

    // === Public pages with sections =============================================

    public function testVisibleSectionsAppearInOrderAndHiddenOnesNowhere(): void
    {
        $this->section('around', ['title_it' => 'Le terme', 'body_it' => "Acque calde.\n\nSeconda riga\na capo\n\n- bagni\n- fanghi", 'title_en' => 'The spa', 'body_en' => 'Warm water.']);
        $this->section('around', ['title_it' => 'Segreta riservata', 'body_it' => 'Testo riservato che non deve uscire', 'title_en' => 'Secret reserved', 'body_en' => 'Reserved text', 'is_visible' => '0',
            'link_text_it' => 'Link segreto', 'link_url' => 'https://segreto.example.test', 'link_text_en' => 'Secret link']);
        $this->section('around', ['title_it' => 'I castelli', 'body_it' => 'Rocche antiche.', 'title_en' => 'The castles', 'body_en' => 'Old fortresses.']);

        $it = $this->publicClient()->get('/dintorni')->body;
        self::assertSame(1, preg_match('#<section class="page-section" aria-labelledby="sec-1">\s*<h2 id="sec-1">Le terme</h2>\s*<p>Acque calde\.</p>\s*<p>Seconda riga<br>a capo</p>\s*<ul>\s*<li>bagni</li>\s*<li>fanghi</li>\s*</ul>\s*</section>#', $it));
        self::assertLessThan(strpos($it, 'I castelli'), strpos($it, 'Le terme'));
        self::assertStringNotContainsString('class="notice"', $this->mainBlock($it), 'the placeholder is gone once there is a section');

        $sitemap = $this->publicClient()->get('/sitemap.xml')->body;
        foreach (['/dintorni', '/en/around-us'] as $path) {
            $body = $this->publicClient()->get($path)->body;
            foreach (['Segreta', 'riservato', 'Secret', 'Reserved', 'segreto', 'Link segreto'] as $secret) {
                self::assertStringNotContainsString($secret, $body, "$path: $secret");
            }
        }
        foreach (['Segreta', 'riservato', 'segreto'] as $secret) {
            self::assertStringNotContainsString($secret, $sitemap);
        }
        $en = $this->publicClient()->get('/en/around-us')->body;
        self::assertStringContainsString('<h2 id="sec-1">The spa</h2>', $en);
        self::assertStringContainsString('<h2 id="sec-2">The castles</h2>', $en);
    }

    public function testAHiddenSectionIsNotInTheMetaDescriptionTheOpenGraphOrTheStructuredData(): void
    {
        $this->service()->updatePage('home', ['title_it' => '', 'intro_it' => '', 'meta_title_it' => '', 'meta_description_it' => '', 'title_en' => '', 'intro_en' => '', 'meta_title_en' => '', 'meta_description_en' => ''], 1);
        $this->section('home', ['title_it' => 'Offerta nascosta di primavera', 'body_it' => 'Sconto segreto del 50 per cento', 'title_en' => 'Hidden spring offer', 'body_en' => 'Secret 50 percent discount', 'is_visible' => '0']);
        foreach (['/', '/en', '/appartamenti', '/sitemap.xml'] as $path) {
            $body = $this->publicClient()->get($path)->body;
            foreach (['nascosta', 'segreto', 'Hidden spring', 'Secret 50'] as $secret) {
                self::assertStringNotContainsString($secret, $body, "$path: $secret");
            }
        }
        $head = substr($this->publicClient()->get('/')->body, 0, (int) strpos($this->publicClient()->get('/')->body, '</head>'));
        self::assertStringNotContainsString('Offerta', $head);
    }

    public function testEnglishLeavesOutIncompleteSectionsAndSaysTheTextIsBeingPrepared(): void
    {
        $this->section('around', ['title_it' => 'Solo italiano', 'body_it' => 'Testo']);
        $en = $this->publicClient()->get('/en/around-us');
        self::assertSame(200, $en->status);
        self::assertStringContainsString('The text of this page is being prepared.', $en->body);
        self::assertStringNotContainsString('The text of this page will be added by the owner.', $en->body);
        self::assertStringNotContainsString('Solo italiano', $en->body);
        self::assertStringNotContainsString('noindex', $en->body);
        self::assertStringContainsString('<h2 id="sec-1">Solo italiano</h2>', $this->publicClient()->get('/dintorni')->body);
        self::assertStringNotContainsString('è in preparazione', $this->publicClient()->get('/dintorni')->body);

        $this->section('around', ['title_it' => 'Completa', 'body_it' => 'Testo', 'title_en' => 'Complete', 'body_en' => 'Text']);
        $en = $this->publicClient()->get('/en/around-us')->body;
        self::assertStringContainsString('<h2 id="sec-1">Complete</h2>', $en);
        self::assertStringNotContainsString('being prepared', $en);
    }

    public function testPagesWithoutSectionsKeepTheirPlaceholder(): void
    {
        $this->section('around', ['is_visible' => '0']);
        self::assertStringContainsString('I testi di questa pagina saranno inseriti a cura del titolare.', $this->publicClient()->get('/dintorni')->body);
        self::assertStringContainsString('The text of this page will be added by the owner.', $this->publicClient()->get('/en/around-us')->body);
    }

    public function testAVeryLongTextAndAnExternalLinkKeepTheLayoutIntact(): void
    {
        $long = str_repeat('x', 5000);
        $this->section('around', ['title_it' => str_repeat('y', 120), 'body_it' => $long, 'link_text_it' => str_repeat('z', 60), 'link_url' => 'https://example.test/' . str_repeat('a', 400), 'title_en' => 'T', 'body_en' => $long, 'link_text_en' => 'L']);
        foreach (['/dintorni', '/en/around-us'] as $path) {
            $response = $this->publicClient()->get($path);
            self::assertSame(200, $response->status, $path);
            self::assertStringContainsString($long, $response->body);
            self::assertSame(1, substr_count($response->body, '</main>'));
            self::assertSame(1, substr_count($response->body, '</html>'));
        }
        $css = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/site.css');
        self::assertMatchesRegularExpression('/\.page-section,\s*\.lead\s*\{\s*overflow-wrap:\s*anywhere;/', $css);
        // The admin rules moved to admin.css in prompt 22b (same guarantee: a very long word never widens the table or the list).
        $adminCss = (string) file_get_contents(dirname(__DIR__, 2) . '/public/assets/css/admin.css');
        self::assertMatchesRegularExpression('/\ntd\s*\{\s*overflow-wrap:\s*anywhere;/', $adminCss);
        self::assertMatchesRegularExpression('/\.section-list li\s*\{[^}]*overflow-wrap:\s*anywhere;/', $adminCss);

        $client = $this->loggedInClient();
        self::assertSame(200, $client->get('/admin/pagine/around')->status);
        $edit = $client->get('/admin/pagine/around/sezioni/' . (int) $this->scalar('SELECT id FROM page_sections LIMIT 1'));
        self::assertStringContainsString($long, $edit->body);
        self::assertStringContainsString('</html>', $edit->body);
    }

    public function testEverySectionLinkIsHttpsAndOpensSafely(): void
    {
        $this->section('around', ['link_text_it' => 'Sito delle terme', 'link_url' => 'https://www.example.test/terme']);
        $body = $this->publicClient()->get('/dintorni')->body;
        self::assertSame(1, preg_match('#<a href="(https://www\.example\.test/terme)" target="_blank" rel="noopener noreferrer">Sito delle terme</a>#', $body));
        preg_match_all('#<main.*?</main>#s', $body, $main);
        preg_match_all('#<a href="([^"]+)"#', $main[0][0], $links);
        foreach ($links[1] as $href) {
            self::assertMatchesRegularExpression('#^(/|https://)#', $href);
        }
    }

    public function testPhotosOfSectionsAndTheHome(): void
    {
        $hero = $this->photo('Il cortile al mattino', 'The courtyard in the morning');
        $first = $this->photo('Colline al tramonto');
        $second = $this->photo('Il castello');
        $client = $this->loggedInClient();
        $this->savePage($client, 'home', ['hero_media_id' => (string) $hero]);
        $this->section('home', ['title_it' => 'Benvenuti', 'body_it' => 'Ciao', 'media_id' => (string) $first, 'title_en' => 'Welcome', 'body_en' => 'Hi']);
        $this->section('around', ['title_it' => 'Colline', 'body_it' => 'Ciao', 'media_id' => (string) $first]);
        $this->section('around', ['title_it' => 'Castello', 'body_it' => 'Ciao', 'media_id' => (string) $second]);

        $home = $this->publicClient()->get('/')->body;
        self::assertStringContainsString('alt="Il cortile al mattino"', $home);
        self::assertStringNotContainsString('photo-placeholder photo-hero', $home);
        self::assertSame(1, substr_count($home, 'fetchpriority="high"'), 'only the first picture of the page has high priority');
        self::assertMatchesRegularExpression('#<meta property="og:image" content="http://[^"]+/media/[0-9a-f]{2}/[0-9a-f]{32}-\d+\.jpg">#', $home);
        self::assertStringContainsString('summary_large_image', $home);
        self::assertStringContainsString('alt="Colline al tramonto"', $home);
        self::assertStringContainsString('alt="The courtyard in the morning"', $this->publicClient()->get('/en')->body);

        $around = $this->publicClient()->get('/dintorni')->body;
        self::assertSame(1, substr_count($around, 'fetchpriority="high"'));
        self::assertSame(1, substr_count($around, 'loading="lazy"'));
        preg_match_all('#<img [^>]*width="\d+" height="\d+"#', $around, $sized);
        self::assertCount(2, $sized[0], 'every picture has explicit width and height');
        self::assertStringNotContainsString('og:image', $around, 'only the home page has a social image');
    }

    public function testAHomeWithoutAPhotoOrWithMissingFilesKeepsThePlaceholderAndNoSocialImage(): void
    {
        $hero = $this->photo();
        $this->savePage($this->loggedInClient(), 'home', ['hero_media_id' => (string) $hero]);
        $row = $this->db->query("SELECT file_key FROM media WHERE id = {$hero}")->fetch();
        foreach (glob(\App\Media\MediaPaths::publicRoot() . '/*/' . $row['file_key'] . '*') ?: [] as $file) {
            unlink($file);
        }
        $home = $this->publicClient()->get('/');
        self::assertSame(200, $home->status);
        self::assertStringContainsString('photo-placeholder photo-hero', $home->body);
        self::assertStringNotContainsString('og:image', $home->body);
    }

    public function testThePhotosInUseCannotBeDeletedFromThePhotoPage(): void
    {
        $hero = $this->photo('Foto principale in uso');
        $sectionPhoto = $this->photo('Foto di sezione in uso');
        $client = $this->loggedInClient();
        $this->savePage($client, 'home', ['hero_media_id' => (string) $hero]);
        $this->section('around', ['title_it' => 'Le colline', 'media_id' => (string) $sectionPhoto]);

        self::assertStringContainsString('Pagina Home (foto principale)', $client->get("/admin/foto/$hero/elimina")->body);
        self::assertStringContainsString('Pagina Dintorni, sezione «Le colline»', $client->get("/admin/foto/$sectionPhoto/elimina")->body);
        $token = $this->tokenFor($client, '/admin/foto');
        foreach ([$hero, $sectionPhoto] as $id) {
            $client->post("/admin/foto/$id/elimina", ['_csrf' => $token]);
            self::assertSame(1, $this->countRows('media', "id = $id"));
        }
    }

    // === The draft notice =======================================================

    public function testTheDraftNoticeFollowsTheFlag(): void
    {
        $notice = 'Bozza: questo testo deve essere verificato e completato dal titolare o da un consulente prima della pubblicazione.';
        $client = $this->loggedInClient();
        foreach (['/privacy' => 'privacy', '/cookie' => 'cookies'] as $path => $key) {
            self::assertStringContainsString($notice, $this->publicClient()->get($path)->body, "$path starts as a draft");
            $this->savePage($client, $key, ['is_draft' => '0']);
            $body = $this->publicClient()->get($path)->body;
            self::assertStringNotContainsString($notice, $body, "$path: notice gone");
            self::assertStringContainsString('<h2>', $body, "$path: the text of before is still shown");
            $this->savePage($client, $key, ['is_draft' => '1']);
            self::assertStringContainsString($notice, $this->publicClient()->get($path)->body, "$path: back to draft");
        }
        $this->savePage($client, 'privacy', ['is_draft' => '0']);
        self::assertStringNotContainsString('Draft:', $this->publicClient()->get('/en/privacy')->body);
    }

    public function testALegalPageWithSectionsShowsThemInsteadOfTheTextOfBefore(): void
    {
        $this->section('privacy', ['title_it' => 'Titolare del trattamento', 'body_it' => 'Agriturismo La Volta, via Esempio 1.']);
        $body = $this->publicClient()->get('/privacy')->body;
        self::assertStringContainsString('<h2 id="sec-1">Titolare del trattamento</h2>', $body);
        self::assertStringNotContainsString('Da completare a cura del titolare', $body);
        self::assertStringContainsString('Bozza: questo testo', $body, 'the notice follows the flag, not the sections');
        // English: the section is not translated, so the English page keeps the text of before (a legal page is never empty).
        $en = $this->publicClient()->get('/en/privacy')->body;
        self::assertStringNotContainsString('Titolare del trattamento', $en);
        self::assertStringContainsString('<h2>', $en);
    }

    // === Everything else stays as it was ========================================

    public function testTheSitemapHreflangAndCanonicalsDoNotChangeWhenPagesAreWritten(): void
    {
        $before = ['sitemap' => $this->publicClient()->get('/sitemap.xml')->body, 'robots' => $this->publicClient()->get('/robots.txt')->body];
        $client = $this->loggedInClient();
        foreach (['home', 'farm', 'around', 'contact', 'apartments', 'privacy', 'cookies'] as $key) {
            $this->savePage($client, $key, ['title_it' => "Titolo $key", 'title_en' => "Title $key", 'intro_it' => 'Intro']);
        }
        $this->section('around');
        $this->section('farm', ['is_visible' => '0']);
        self::assertSame($before['sitemap'], $this->publicClient()->get('/sitemap.xml')->body);
        self::assertSame($before['robots'], $this->publicClient()->get('/robots.txt')->body);

        $titles = [];
        foreach (self::PUBLIC_PATHS as $key => [$it, $en]) {
            foreach ([$it, $en] as $path) {
                $body = $this->publicClient()->get($path)->body;
                self::assertSame(1, preg_match('#<title>(.*?)</title>#', $body, $t), $path);
                $titles[] = $t[1];
                self::assertStringContainsString('<link rel="canonical" href="', $body, $path);
                self::assertStringContainsString('hreflang="x-default"', $body, $path);
                self::assertSame(1, substr_count($body, 'rel="alternate" hreflang="it"'), $path);
                self::assertSame(1, substr_count($body, 'rel="alternate" hreflang="en"'), $path);
                self::assertStringNotContainsString('noindex', $body, $path);
            }
        }
        self::assertSame(array_unique($titles), $titles, 'every page keeps a title of its own');
    }
}
