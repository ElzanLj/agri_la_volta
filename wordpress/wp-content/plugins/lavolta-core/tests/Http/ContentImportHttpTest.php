<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\PublicSiteHttpTestCase;
use LaVolta\Tests\Support\SeededContent;

/**
 * The page texts of the seed (migration 0002), copied into the WordPress pages, on the public site: visible ones show,
 * proposals never do.
 */
final class ContentImportHttpTest extends PublicSiteHttpTestCase
{
    private const PAGES = [
        '/', '/en', '/agriturismo', '/en/the-farm', '/appartamenti', '/en/apartments', '/dintorni', '/en/around-us',
        '/contatti', '/en/contact', '/privacy', '/en/privacy', '/cookie', '/en/cookies',
    ];

    /** @return array<string, string> path => squeezed HTML */
    private function allPages(): array
    {
        $pages = [];
        foreach (self::PAGES as $path) {
            // The form "Scriveteci" carries a token that changes every second.
            $html = (string) preg_replace('/name="_form" value="[^"]*"/', 'name="_form"', $this->body($path));
            $pages[$path] = trim((string) preg_replace('/\s+/', ' ', $html));
        }
        return $pages;
    }

    /** The only difference allowed on the legal pages: the wrapper element and the heading ids of the sections. */
    private function withoutSectionWrappers(string $html): string
    {
        return (string) preg_replace(['#<section class="page-section" aria-labelledby="sec-\d+"> ?#', '# ?</section>#', '# id="sec-\d+"#'], '', $html);
    }

    public function testWithTheSeededTextsEveryPageInBothLanguagesIsTheSameAsWithNone(): void
    {
        // prepare.sh has copied the seed into the pages, and every test puts them back.
        $this->emptyPages();
        $before = $this->allPages();
        $this->restorePages();
        $after = $this->allPages();

        foreach ($before as $path => $html) {
            if (in_array($path, ['/privacy', '/en/privacy', '/cookie', '/en/cookies'], true)) {
                self::assertStringContainsString('class="page-section"', $after[$path], $path);
                self::assertSame($html, $this->withoutSectionWrappers($after[$path]), "$path: the text, the headings and the list are identical");
            } else {
                self::assertSame($html, $after[$path], $path);
            }
        }
    }

    public function testTheLegalPagesShowTheDraftNoticeAndTheirText(): void
    {
        foreach (['it' => ['/privacy', '/cookie'], 'en' => ['/en/privacy', '/en/cookies']] as $locale => $paths) {
            foreach ($paths as $path) {
                self::assertStringContainsString(htmlspecialchars(SeededContent::texts($locale)['legal.draft'], ENT_QUOTES), $this->body($path), $path);
            }
        }
        $privacy = $this->body('/privacy');
        foreach (['privacy.data.h', 'privacy.purpose.h', 'privacy.security.h'] as $key) {
            self::assertStringContainsString('>' . htmlspecialchars(SeededContent::texts('it')[$key], ENT_QUOTES) . '</h2>', $privacy);
        }
        self::assertStringContainsString('<li>' . htmlspecialchars(SeededContent::texts('it')['privacy.todo.rights'], ENT_QUOTES) . '</li>', $privacy);
    }

    public function testNoProposalAppearsAnywhereOnThePublicSite(): void
    {
        self::assertStringContainsString('DA VERIFICARE', (string) $this->db->query('SELECT post_content FROM {{_}}posts WHERE ID = ' . $this->pageId('around'))->fetchColumn(), 'the proposals are in the pages, hidden');
        $pages = $this->allPages();
        $pages['/sitemap.xml'] = $this->body('/sitemap.xml');
        foreach ($pages as $path => $html) {
            foreach (['DA VERIFICARE', 'DA SCRIVERE', 'Terme Berzieri', 'Rocca Pallavicino', 'Stirone', 'Come arrivare', 'Idee di soggiorno', "La storia dell'azienda", 'La storia dell&#039;azienda', 'con piscina immerso nel verde'] as $needle) {
                self::assertStringNotContainsString($needle, $html, "$path shows '$needle'");
            }
        }
        self::assertStringContainsString('I testi di questa pagina saranno inseriti', $pages['/dintorni']);
        self::assertStringContainsString('I testi di questa pagina saranno inseriti', $pages['/agriturismo']);
    }

    public function testTheOldAddressGoesToTheNewPageInOneStep(): void
    {
        foreach (['/dovesiamo', '/dovesiamo/', '/DoveSiamo', '/dovesiamo?utm_source=vecchio'] as $path) {
            $response = $this->client()->get($path);
            self::assertSame(301, $response->status, $path);
            self::assertSame('/dintorni', parse_url((string) $response->location(), PHP_URL_PATH), "$path goes straight to the page, no chain");
        }
        $target = $this->client()->get('/dintorni');
        self::assertSame(200, $target->status, 'the target answers: it is not another redirect');
        self::assertNull($target->location());
    }

    public function testOnlyTheOldAddressIsRedirected(): void
    {
        self::assertSame(200, $this->client()->get('/')->status, 'the other address of the old router is still the home page');
        self::assertSame(404, $this->client()->get('/dovesiamo/altro')->status);
        self::assertSame(404, $this->client()->get('/en/dovesiamo')->status);
        self::assertSame(404, $this->client()->get('/dove-siamo')->status);
        self::assertNotSame(301, $this->client()->post('/dovesiamo', [])->status, 'only a visit (GET) is redirected');
    }
}
