<?php

declare(strict_types=1);

namespace Tests\Http;

use Tests\Support\ContentImport;
use Tests\Support\PublicSiteTestCase;

/** Prompt 22, over real HTTP: the pages before and after the import, the old address, and the admin reminder. */
final class ContentImportHttpTest extends PublicSiteTestCase
{
    private const PAGES = [
        'home' => ['/', '/en'], 'farm' => ['/agriturismo', '/en/the-farm'], 'apartments' => ['/appartamenti', '/en/apartments'],
        'around' => ['/dintorni', '/en/around-us'], 'contact' => ['/contatti', '/en/contact'], 'privacy' => ['/privacy', '/en/privacy'], 'cookies' => ['/cookie', '/en/cookies'],
    ];

    /** The whole page with the white space squeezed (what the byte-for-byte comparison is made on). */
    private function page(string $path): string
    {
        $response = $this->client()->get($path);
        self::assertSame(200, $response->status, $path);
        return trim((string) preg_replace('/\s+/', ' ', $response->body));
    }

    /** The only difference allowed on the legal pages: the wrapper element and the heading ids that the section partial adds. */
    private function withoutSectionWrappers(string $html): string
    {
        return (string) preg_replace(['#<section class="page-section" aria-labelledby="sec-\d+"> ?#', '# ?</section>#', '# id="sec-\d+"#'], '', $html);
    }

    /** @return array<string, string> path => squeezed HTML */
    private function allPages(): array
    {
        $pages = [];
        foreach (self::PAGES as $paths) {
            foreach ($paths as $path) {
                $pages[$path] = $this->page($path);
            }
        }
        return $pages;
    }

    // === The pages do not change =================================================

    public function testAfterTheImportEveryPageInBothLanguagesIsTheSameAsBefore(): void
    {
        $before = $this->allPages();
        self::assertCount(14, $before);
        ContentImport::run($this->db);
        $after = $this->allPages();
        foreach ($before as $path => $html) {
            $legal = in_array($path, ['/privacy', '/en/privacy', '/cookie', '/en/cookies'], true);
            if ($legal) {
                self::assertNotSame($html, $after[$path], "$path now has its sections");
                self::assertStringContainsString('class="page-section"', $after[$path], $path);
                self::assertSame($html, $this->withoutSectionWrappers($after[$path]), "$path: the text, the headings and the list are identical");
            } else {
                self::assertSame($html, $after[$path], $path);
            }
        }
    }

    public function testTheLegalPagesStillShowTheDraftNoticeAndTheirText(): void
    {
        ContentImport::run($this->db);
        foreach (['it' => ['/privacy', '/cookie'], 'en' => ['/en/privacy', '/en/cookies']] as $locale => $paths) {
            foreach ($paths as $path) {
                $body = $this->client()->get($path)->body;
                self::assertStringContainsString(htmlspecialchars(ContentImport::texts($locale)['legal.draft'], ENT_QUOTES), $body, $path);
            }
        }
        $privacy = $this->client()->get('/privacy')->body;
        foreach (ContentImport::legal('it')['privacy'] as [$title, $body]) {
            self::assertStringContainsString('>' . htmlspecialchars($title, ENT_QUOTES) . '</h2>', $privacy);
        }
        self::assertStringContainsString('<li>' . htmlspecialchars(ContentImport::texts('it')['privacy.todo.rights'], ENT_QUOTES) . '</li>', $privacy);
    }

    // === Hidden sections and proposals are never public ============================

    public function testNoProposalAppearsAnywhereOnThePublicSite(): void
    {
        ContentImport::run($this->db);
        $pages = $this->allPages();
        $pages['/sitemap.xml'] = $this->client()->get('/sitemap.xml')->body;
        foreach ($pages as $path => $html) {
            self::assertStringNotContainsString('DA VERIFICARE', $html, $path);
            self::assertStringNotContainsString('DA SCRIVERE', $html, $path);
            foreach (['Terme Berzieri', 'Rocca Pallavicino', 'Stirone', 'Come arrivare', 'Idee di soggiorno', "La storia dell'azienda", 'con piscina immerso nel verde'] as $needle) {
                self::assertStringNotContainsString($needle, $html, "$path shows '$needle'");
            }
        }
        // The pages that only have hidden sections keep their "text will be added" notice.
        self::assertStringContainsString('I testi di questa pagina saranno inseriti', $pages['/dintorni']);
        self::assertStringContainsString('I testi di questa pagina saranno inseriti', $pages['/agriturismo']);
    }

    // === The old address ==========================================================

    public function testTheOldAddressGoesToTheNewPageInOneStep(): void
    {
        $client = $this->client();
        foreach (['/dovesiamo', '/dovesiamo/', '/DoveSiamo', '/dovesiamo?utm_source=vecchio'] as $path) {
            $response = $client->get($path);
            self::assertSame(301, $response->status, $path);
            self::assertSame('/dintorni', parse_url((string) $response->location(), PHP_URL_PATH), "$path goes straight to the page, no chain");
        }
        $target = $client->get('/dintorni');
        self::assertSame(200, $target->status, 'the target answers: it is not another redirect');
        self::assertNull($target->location());
    }

    public function testOnlyTheOldAddressIsRedirected(): void
    {
        $client = $this->client();
        self::assertSame(200, $client->get('/')->status, 'the other address of the old router is still the home page');
        self::assertSame(404, $client->get('/dovesiamo/altro')->status);
        self::assertSame(404, $client->get('/en/dovesiamo')->status);
        self::assertSame(404, $client->get('/dove-siamo')->status);
        self::assertNotSame(301, $client->post('/dovesiamo', [])->status, 'only a visit (GET) is redirected');
    }

    // === The reminder in the admin ================================================

    public function testPagineListsTheProposalsAndTurnsRedAfterThirtyDays(): void
    {
        ContentImport::run($this->db);
        $client = $this->loggedInClient();
        $body = $client->get('/admin/pagine')->body;
        self::assertStringContainsString('13 sezioni da verificare o da scrivere', $body);
        self::assertStringNotContainsString('alert-error', $body);

        $this->db->exec("UPDATE page_sections SET updated_at = NOW() - INTERVAL 31 DAY WHERE page_key = 'home'");
        $late = $client->get('/admin/pagine')->body;
        self::assertStringContainsString('alert alert-error', $late);
        self::assertStringContainsString('31 giorni', $late);
        self::assertStringContainsString('Nessuna sezione viene cancellata da sola', $late);
    }

    public function testThePagineListHasNoReminderWhenThereIsNoProposal(): void
    {
        self::assertStringNotContainsString('da verificare o da scrivere', $this->loggedInClient()->get('/admin/pagine')->body);
    }

    public function testShowingAProposalFromTheAdminIsRefusedWithAClearMessage(): void
    {
        ContentImport::run($this->db);
        $id = (int) $this->db->query("SELECT s.id FROM page_sections s JOIN page_section_translations t ON t.section_id = s.id AND t.locale = 'it' WHERE t.title LIKE '%Terme Berzieri%'")->fetchColumn();
        self::assertGreaterThan(0, $id);
        $client = $this->loggedInClient();
        $token = $this->tokenFor($client, '/admin/pagine/around');
        self::assertSame(303, $client->post("/admin/pagine/around/sezioni/$id/mostra", ['_csrf' => $token])->status);
        $page = $client->get('/admin/pagine/around')->body;
        self::assertStringContainsString('La sezione non può essere mostrata', $page);
        self::assertStringContainsString('Il titolo contiene ancora', $page);
        self::assertSame(0, (int) $this->db->query("SELECT is_visible FROM page_sections WHERE id = $id")->fetchColumn());
        self::assertStringNotContainsString('Terme Berzieri', $this->client()->get('/dintorni')->body);
    }
}
