<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpClient;
use LaVolta\Tests\Support\Http\PageEditingHttpTestCase;
use LaVolta\Tests\Support\SeededContent;

/**
 * The fixed pages written in the editor (saved through the REST API, as the editor does) and what the public site
 * shows of them. Ported from PageContentHttpTest of prompt 21 (Admin > Pagine).
 */
final class PageContentHttpTest extends PageEditingHttpTestCase
{
    private const DRAFT = 'Bozza: questo testo deve essere verificato e completato dal titolare o da un consulente prima della pubblicazione.';

    // === The site with nothing written ==========================================

    public function testWithTheSitesPagesEmptyThePagesUseTheTextsOfTheSite(): void
    {
        $this->emptyPages();
        foreach (['it', 'en'] as $locale) {
            $texts = SeededContent::texts($locale);
            $escaped = static fn (string $key): string => htmlspecialchars($texts[$key], ENT_QUOTES);
            foreach (['farm' => ['/agriturismo', '/en/the-farm'], 'around' => ['/dintorni', '/en/around-us'], 'privacy' => ['/privacy', '/en/privacy'], 'cookies' => ['/cookie', '/en/cookies']] as $key => $paths) {
                $body = $this->visit($paths[$locale === 'it' ? 0 : 1]);
                self::assertStringContainsString('<title>' . $escaped("$key.title") . ' – Agriturismo La Volta</title>', $body);
                self::assertStringContainsString('<meta name="description" content="' . $escaped("$key.description") . '">', $body);
                self::assertStringContainsString('<h1>' . $escaped("$key.title") . '</h1>', $body);
                self::assertStringNotContainsString('page-section', $body);
                if ($key === 'farm' || $key === 'around') {
                    self::assertStringContainsString($escaped('page.pending'), $body);
                } else {
                    self::assertStringContainsString('<h2>', $body, "$key keeps the draft text of the site");
                }
            }
        }
        $home = $this->visit('/');
        self::assertStringContainsString('<span class="name">Agriturismo La Volta</span></h1>', $home);
        self::assertStringContainsString('<p>Appartamenti per il vostro soggiorno in agriturismo.</p>', $home);
        self::assertStringContainsString('class="photo-placeholder cover photo-hero"', $home);
        self::assertStringNotContainsString('og:image', $home);
        self::assertStringContainsString('<title>Agriturismo La Volta</title>', $home);
    }

    // === Who may save ===========================================================

    public function testSavingAPageNeedsTheManagerAndTheNonce(): void
    {
        $path = '/wp-json/wp/v2/pages/' . $this->pageId('around');
        $before = $this->snapshot();

        self::assertSame(401, $this->client()->post($path, ['title' => 'Intruso'])->status, 'anonymous');
        self::assertSame(401, $this->admin->post($path, ['title' => 'Intruso'])->status, 'no nonce: WordPress treats it as anonymous');
        self::assertSame(403, $this->admin->post($path, ['title' => 'Intruso'], ['X-WP-Nonce' => 'abcdef1234'])->status, 'wrong nonce');
        $editor = $this->editorClient();
        self::assertSame(403, $this->savePage('around', ['title' => 'Intruso'], 'it', $editor)->status, 'an editor of WordPress is not the manager');
        $edit = $editor->get('/wp-admin/post.php?action=edit&post=' . $this->pageId('around'));
        self::assertSame(403, $edit->status);

        $this->assertDatabaseUnchanged($before, 'nothing was saved');
        self::assertSame(200, $this->savePage('around', ['title' => 'Cosa vedere'])->status);
    }

    // === Texts ==================================================================

    public function testSavingAPageShowsItsTextsOnTheSiteInBothLanguages(): void
    {
        self::assertSame(200, $this->savePage('around', ['title' => 'Cosa vedere', 'excerpt' => 'Terme e castelli a pochi minuti.'])->status);
        self::assertSame(200, $this->savePage('around', ['title' => 'What to see', 'excerpt' => 'Spas and castles nearby.'], 'en')->status);
        $this->saveMetaBox('around', ['_lavolta_meta_title' => 'Dintorni per Google', '_lavolta_meta_description' => 'Descrizione scritta per Google.']);

        $it = $this->visit('/dintorni');
        self::assertStringContainsString('<title>Dintorni per Google – Agriturismo La Volta</title>', $it);
        self::assertStringContainsString('<meta name="description" content="Descrizione scritta per Google.">', $it);
        self::assertStringContainsString('<h1>Cosa vedere</h1>', $it);
        self::assertStringContainsString('<p class="lead">Terme e castelli a pochi minuti.</p>', $it);
        self::assertStringContainsString('<li><span aria-current="page">Cosa vedere</span></li>', $it);

        $en = $this->visit('/en/around-us');
        self::assertStringContainsString('<title>What to see – Agriturismo La Volta</title>', $en);
        self::assertStringContainsString('<h1>What to see</h1>', $en);
        self::assertStringContainsString('<p class="lead">Spas and castles nearby.</p>', $en);
        self::assertStringNotContainsString('noindex', $en);
        self::assertStringNotContainsString('Cosa vedere', $en);
    }

    public function testTheEnglishPageIsOnItsOwnAndNeverShowsItalian(): void
    {
        $this->emptyPages();
        $this->savePage('around', ['title' => 'Cosa vedere', 'excerpt' => 'Solo in italiano.']);
        $en = $this->visit('/en/around-us');
        self::assertStringContainsString('<h1>Around us</h1>', $en);
        self::assertStringNotContainsString('Solo in italiano', $en);
        self::assertStringNotContainsString('<p class="lead">', $en);
    }

    public function testTheIntroductionAndTheTitleOfTheContactAndApartmentsPagesAreEditable(): void
    {
        $this->savePage('contact', ['title' => 'Dove siamo', 'excerpt' => 'Scrivici o chiamaci.']);
        $this->savePage('apartments', ['title' => 'Le nostre case', 'excerpt' => 'Scegli la tua.']);
        $this->savePage('apartments', ['title' => 'Our homes'], 'en');
        $contact = $this->visit('/contatti');
        self::assertStringContainsString('<h1>Dove siamo</h1>', $contact);
        self::assertStringContainsString('<p class="lead">Scrivici o chiamaci.</p>', $contact);
        $apartments = $this->visit('/appartamenti');
        self::assertStringContainsString('<h1>Le nostre case</h1>', $apartments);
        self::assertStringContainsString('<p class="lead">Scegli la tua.</p>', $apartments);
        self::assertStringContainsString('<h1>Our homes</h1>', $this->visit('/en/apartments'));
    }

    public function testTheHomeKeepsItsSentenceUnlessAHeadingIsWritten(): void
    {
        $this->savePage('home', ['title' => 'Un titolo di WordPress']);
        $empty = $this->visit('/');
        self::assertStringContainsString('<span class="name">Agriturismo La Volta</span></h1>', $empty, 'the WordPress title of the home page is not shown');
        self::assertStringNotContainsString('Un titolo di WordPress', $empty);

        $this->savePage('home', ['excerpt' => 'Il nostro casale.']);
        $this->saveMetaBox('home', ['_lavolta_heading' => 'Benvenuti <b>']);
        $home = $this->visit('/');
        self::assertStringContainsString('<span class="name">Benvenuti &lt;b&gt;</span></h1>', $home);
        self::assertStringContainsString('<p>Il nostro casale.</p>', $home);
        self::assertStringContainsString('<title>Benvenuti &lt;b&gt; – Agriturismo La Volta</title>', $home);
    }

    // === Sections ===============================================================

    public function testASectionIsAddedEditedMovedHiddenAndRemoved(): void
    {
        $spa = self::sectionBlock('Le terme', ['body' => ['Acque calde.']]);
        $castles = self::sectionBlock('I castelli', ['body' => ['Rocche antiche.']]);
        self::assertSame(200, $this->savePage('around', ['content' => $spa . $castles])->status);
        $body = $this->visit('/dintorni');
        self::assertLessThan(strpos($body, 'I castelli'), strpos($body, 'Le terme'));

        self::assertSame(200, $this->savePage('around', ['content' => $castles . $spa])->status);
        $body = $this->visit('/dintorni');
        self::assertGreaterThan(strpos($body, 'I castelli'), strpos($body, 'Le terme'));

        $hidden = self::sectionBlock('I castelli', ['body' => ['Rocche antiche.'], 'hidden' => true]);
        self::assertSame(200, $this->savePage('around', ['content' => $hidden . $spa])->status);
        self::assertStringNotContainsString('castelli', $this->visit('/dintorni'));

        self::assertSame(200, $this->savePage('around', ['content' => $spa])->status);
        self::assertSame(4, $this->countRows('audit_log', "entity_type = 'page' AND action = 'updated' AND summary = 'Pagina Dintorni modificata'"));
    }

    public function testVisibleSectionsAppearInOrderAndHiddenOnesNowhere(): void
    {
        $this->savePage('around', ['content' => self::sectionBlock('Le terme', ['body' => ['Acque calde.', "Seconda riga\na capo"], 'list' => ['bagni', 'fanghi']])
            . self::sectionBlock('Segreta riservata', ['body' => ['Testo riservato che non deve uscire'], 'link' => ['https://segreto.example.test', 'Link segreto'], 'hidden' => true])
            . self::sectionBlock('I castelli', ['body' => ['Rocche antiche.']])]);
        $this->savePage('around', ['content' => self::sectionBlock('The spa', ['body' => ['Warm water.']]) . self::sectionBlock('Secret reserved', ['body' => ['Reserved text'], 'hidden' => true])
            . self::sectionBlock('The castles', ['body' => ['Old fortresses.']])], 'en');

        $it = $this->visit('/dintorni');
        self::assertSame(1, preg_match('#<section class="page-section" aria-labelledby="sec-1">\s*<h2 id="sec-1">Le terme</h2>\s*<p>Acque calde\.</p>\s*<p>Seconda riga<br>a capo</p>\s*<ul>\s*<li>bagni</li>\s*<li>fanghi</li>\s*</ul>\s*</section>#', $it));
        self::assertStringNotContainsString('class="notice"', $this->mainOfPage('/dintorni'), 'the placeholder is gone once there is a section');
        foreach (['/dintorni', '/en/around-us', '/sitemap.xml'] as $path) {
            $body = $this->visit($path);
            foreach (['Segreta', 'riservato', 'Secret', 'Reserved', 'segreto'] as $secret) {
                self::assertStringNotContainsString($secret, $body, "$path: $secret");
            }
        }
        $en = $this->visit('/en/around-us');
        self::assertStringContainsString('<h2 id="sec-1">The spa</h2>', $en);
        self::assertStringContainsString('<h2 id="sec-2">The castles</h2>', $en);
    }

    public function testAHiddenSectionIsNotInTheMetaDescriptionTheOpenGraphOrTheStructuredData(): void
    {
        $this->emptyPages();
        $this->savePage('home', ['content' => self::sectionBlock('Offerta nascosta di primavera', ['body' => ['Sconto segreto del 50 per cento'], 'hidden' => true])]);
        foreach (['/', '/en', '/appartamenti', '/sitemap.xml'] as $path) {
            $body = $this->visit($path);
            self::assertStringNotContainsString('nascosta', $body, $path);
            self::assertStringNotContainsString('segreto', $body, $path);
        }
    }

    public function testEnglishWaitsForItsOwnSections(): void
    {
        $this->emptyPages();
        $this->savePage('around', ['content' => self::sectionBlock('Solo italiano', ['body' => ['Testo']])]);
        $en = $this->visit('/en/around-us');
        self::assertStringContainsString('The text of this page is being prepared.', $en);
        self::assertStringNotContainsString('Solo italiano', $en);
        self::assertStringNotContainsString('noindex', $en);
        self::assertStringNotContainsString('è in preparazione', $this->visit('/dintorni'));

        $this->savePage('around', ['content' => self::sectionBlock('Complete', ['body' => ['Text']])], 'en');
        $en = $this->visit('/en/around-us');
        self::assertStringContainsString('<h2 id="sec-1">Complete</h2>', $en);
        self::assertStringNotContainsString('being prepared', $en);
    }

    public function testPagesWithoutVisibleSectionsKeepTheirPlaceholder(): void
    {
        $this->emptyPages();
        $this->savePage('around', ['content' => self::sectionBlock('Nascosta', ['body' => ['x'], 'hidden' => true])]);
        self::assertStringContainsString('I testi di questa pagina saranno inseriti a cura del titolare.', $this->visit('/dintorni'));
        self::assertStringContainsString('The text of this page will be added by the owner.', $this->visit('/en/around-us'));
    }

    public function testAVeryLongTextAndAnExternalLinkKeepTheLayoutIntact(): void
    {
        $long = str_repeat('x', 5000);
        self::assertSame(200, $this->savePage('around', ['content' => self::sectionBlock(str_repeat('y', 120), ['body' => [$long], 'link' => ['https://example.test/' . str_repeat('a', 400), str_repeat('z', 60)]])])->status);
        $body = $this->visit('/dintorni');
        self::assertStringContainsString($long, $body);
        self::assertSame(1, substr_count($body, '</main>'));
        self::assertSame(1, substr_count($body, '</html>'));
        $css = (string) file_get_contents(dirname(__DIR__, 4) . '/themes/lavolta/assets/site.css');
        self::assertMatchesRegularExpression('/\.page-section,\s*\.lead\s*\{\s*overflow-wrap:\s*anywhere;/', $css);
    }

    public function testEverySectionLinkIsHttpsAndOpensSafely(): void
    {
        $this->savePage('around', ['content' => self::sectionBlock('Le terme', ['body' => ['x'], 'link' => ['https://www.example.test/terme?a=1&b=2', 'Sito delle terme']])]);
        $main = $this->mainOfPage('/dintorni');
        self::assertStringContainsString('<a href="https://www.example.test/terme?a=1&amp;b=2" target="_blank" rel="noopener noreferrer">Sito delle terme</a>', $main);
        preg_match_all('#<a href="([^"]+)"#', $main, $links);
        foreach ($links[1] as $href) {
            self::assertMatchesRegularExpression('#^(/|https://)#', $href);
        }
        // A bad address written straight into the database is not printed.
        $this->setPage('around', 'it', ['post_content' => self::sectionBlock('Le terme', ['body' => ['x'], 'link' => ['javascript:alert(1)', 'Clicca']])]);
        $body = $this->visit('/dintorni');
        self::assertStringNotContainsString('javascript:', $body);
        self::assertStringNotContainsString('Clicca', $body);
    }

    public function testALegalPageWithSectionsShowsThemInsteadOfTheTextOfBefore(): void
    {
        $this->emptyPages();
        $this->savePage('privacy', ['content' => self::sectionBlock('Titolare del trattamento', ['body' => ['Agriturismo La Volta, via Esempio 1.']])]);
        $body = $this->visit('/privacy');
        self::assertStringContainsString('<h2 id="sec-1">Titolare del trattamento</h2>', $body);
        self::assertStringNotContainsString('Da completare a cura del titolare', $body);
        self::assertStringContainsString('Bozza: questo testo', $body, 'the notice follows the flag, not the sections');
        // The English page has no section of its own: it keeps the text of before (a legal page is never empty).
        $en = $this->visit('/en/privacy');
        self::assertStringNotContainsString('Titolare del trattamento', $en);
        self::assertStringContainsString('<h2>', $en);
    }

    public function testTheDraftNoticeFollowsTheFlag(): void
    {
        foreach (['/privacy' => 'privacy', '/cookie' => 'cookies'] as $path => $key) {
            self::assertStringContainsString(self::DRAFT, $this->visit($path), "$path starts as a draft");
            $this->saveMetaBox($key, ['_lavolta_draft' => null]);
            $body = $this->visit($path);
            self::assertStringNotContainsString(self::DRAFT, $body, "$path: notice gone");
            self::assertStringContainsString('<h2', $body, "$path: the text is still shown");
            $this->saveMetaBox($key, ['_lavolta_draft' => '1']);
            self::assertStringContainsString(self::DRAFT, $this->visit($path), "$path: back to draft");
        }
    }

    // === Photographs ============================================================

    public function testPhotosOfSectionsAndTheHome(): void
    {
        $hero = $this->pagePhoto('Il cortile al mattino', 'The courtyard in the morning', 1600, 1000);
        $first = $this->pagePhoto('Colline al tramonto');
        $second = $this->pagePhoto('Il castello');
        self::assertSame(200, $this->savePage('home', ['featured_media' => $hero, 'content' => self::sectionBlock('Benvenuti', ['body' => ['Ciao'], 'image' => $first])])->status);
        self::assertSame(200, $this->savePage('around', ['content' => self::sectionBlock('Colline', ['body' => ['Ciao'], 'image' => $first])
            . self::sectionBlock('Castello', ['image' => $second])])->status);

        $home = $this->visit('/');
        self::assertStringContainsString('alt="Il cortile al mattino"', $home);
        self::assertStringNotContainsString('photo-placeholder cover photo-hero', $home);
        self::assertSame(1, substr_count($home, 'fetchpriority="high"'), 'only the first picture of the page has high priority');
        self::assertMatchesRegularExpression('#<meta property="og:image" content="http://127\.0\.0\.1:8082/wp-content/uploads/lavolta/[0-9a-f]{2}/[0-9a-f]{32}-\d+\.jpg">#', $home);
        self::assertStringContainsString('summary_large_image', $home);
        self::assertStringContainsString('alt="Colline al tramonto"', $home);
        self::assertStringNotContainsString('Alt scritto nel blocco', $home, 'the description is the one of the library');
        self::assertStringContainsString('alt="The courtyard in the morning"', $this->visit('/en'), 'the English home shows the same photograph');

        $around = $this->visit('/dintorni');
        self::assertSame(1, substr_count($around, 'fetchpriority="high"'));
        self::assertSame(1, substr_count($around, 'loading="lazy"'));
        preg_match_all('#<img [^>]*width="\d+" height="\d+"#', $around, $sized);
        self::assertCount(2, $sized[0], 'every picture has explicit width and height');
        self::assertStringNotContainsString('og:image', $around, 'only the home page has a social image');
    }

    public function testAHomeWithoutAPhotoOrWithMissingFilesKeepsThePlaceholderAndNoSocialImage(): void
    {
        $hero = $this->pagePhoto('Foto che sparisce');
        self::assertSame(200, $this->savePage('home', ['featured_media' => $hero])->status);
        foreach ($this->publicFiles() as $file) {
            unlink(self::PUBLIC_DIR . '/' . $file);
        }
        $home = $this->visit('/');
        self::assertStringContainsString('photo-placeholder cover photo-hero', $home);
        self::assertStringNotContainsString('og:image', $home);
    }

    public function testThePhotosInUseCannotBeDeletedFromThePhotoPage(): void
    {
        $this->pagePhoto('Foto principale in uso');
        $hero = $this->photos()[0];
        $this->pagePhoto('Foto di sezione in uso');
        $inSection = $this->photos()[0];
        // The confirmations read while the photographs were free, sent after the pages use them.
        $forms = [(int) $hero['id'] => $this->deleteForm((int) $hero['id']), (int) $inSection['id'] => $this->deleteForm((int) $inSection['id'])];
        $this->savePage('home', ['featured_media' => (int) $hero['attachment_id']]);
        $this->savePage('around', ['content' => self::sectionBlock('Le colline', ['image' => (int) $inSection['attachment_id']])]);

        self::assertStringContainsString('Pagina Home (foto principale)', $this->photoPage('&id=' . $hero['id'] . '&view=elimina')->body);
        self::assertStringContainsString('Pagina Dintorni', $this->photoPage('&id=' . $inSection['id'] . '&view=elimina')->body);
        foreach ([$hero, $inSection] as $row) {
            $this->submit($this->admin, $forms[(int) $row['id']], []);
            self::assertSame(1, $this->countRows('media', 'id = ' . (int) $row['id']));
        }
    }

    public function testThePagesWithPhotosStayLightAndCostNoQueryPerSection(): void
    {
        $alt = mb_substr(str_pad('Veduta delle colline con il castello sullo sfondo ', 150, 'e cielo sereno '), 0, 150);
        $photos = [];
        for ($i = 0; $i < 8; $i++) {
            $photos[] = $this->pagePhoto($alt, $alt, 1700, 1100);
        }
        $section = fn (int $i): string => self::sectionBlock("Sezione $i", ['body' => ['Testo della sezione.'], 'list' => ['uno', 'due'], 'image' => $photos[$i], 'link' => ['https://example.test/x', 'Sito']]);

        $this->savePage('around', ['content' => $section(0)]);
        $one = $this->queriesOf('/dintorni');
        $this->savePage('around', ['content' => implode('', array_map($section, range(0, 7)))]);
        self::assertSame($one, $this->queriesOf('/dintorni'), 'no query per section or photograph');

        $body = $this->visit('/dintorni');
        self::assertSame(8, substr_count($body, '<picture'));
        self::assertLessThan((20 + 8) * 1024, strlen($body), 'too heavy: ' . strlen($body));
    }

    // === Everything else stays as it was ========================================

    public function testTheSitemapHreflangAndCanonicalsDoNotChangeWhenPagesAreWritten(): void
    {
        $before = ['sitemap' => $this->visit('/sitemap.xml'), 'robots' => $this->visit('/robots.txt')];
        foreach (['farm', 'around', 'contact', 'apartments', 'privacy', 'cookies'] as $key) {
            $this->savePage($key, ['title' => "Titolo $key", 'excerpt' => 'Intro']);
            $this->savePage($key, ['title' => "Title $key"], 'en');
        }
        $this->savePage('home', ['excerpt' => 'Intro']);
        self::assertSame($before['sitemap'], $this->visit('/sitemap.xml'));
        self::assertSame($before['robots'], $this->visit('/robots.txt'));

        $titles = [];
        foreach (self::publicPagePaths() as $path) {
            $body = $this->visit($path);
            self::assertSame(1, preg_match('#<title>(.*?)</title>#', $body, $t), $path);
            $titles[] = $t[1];
            self::assertStringContainsString('<link rel="canonical" href="', $body, $path);
            self::assertStringContainsString('hreflang="x-default"', $body, $path);
            self::assertSame(1, substr_count($body, 'rel="alternate" hreflang="it"'), $path);
            self::assertSame(1, substr_count($body, 'rel="alternate" hreflang="en"'), $path);
            self::assertStringNotContainsString('noindex', $body, $path);
        }
        // The two home pages are both just the name of the farm; every other page has a title of its own.
        $others = array_values(array_filter($titles, static fn (string $t): bool => $t !== 'Agriturismo La Volta'));
        self::assertCount(12, $others);
        self::assertSame(array_unique($others), $others, 'every page keeps a title of its own');
    }

    private function queriesOf(string $path): int
    {
        $total = fn (): int => (int) $this->db->query("SHOW GLOBAL STATUS LIKE 'Questions'")->fetch(\PDO::FETCH_NUM)[1];
        $this->visit($path);
        $counts = [];
        for ($i = 0; $i < 7; $i++) {
            $before = $total();
            $this->visit($path);
            $counts[] = $total() - $before;
        }
        return min($counts);
    }
}
