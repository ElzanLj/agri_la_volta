<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\PublicSiteHttpTestCase;
use LaVolta\Tests\Support\SeededContent;

/** What the public pages show while the owner has written nothing, and the flags of the pages. */
final class PageContentHttpTest extends PublicSiteHttpTestCase
{
    private function emptyTheTexts(): void
    {
        foreach (['page_section_translations', 'page_sections', 'page_translations', 'pages'] as $table) {
            $this->db->exec("DELETE FROM {{{$table}}}");
        }
    }

    public function testWithTheTablesEmptyThePagesUseTheTextsOfTheSite(): void
    {
        $this->emptyTheTexts();
        foreach (['it', 'en'] as $locale) {
            $texts = SeededContent::texts($locale);
            $escaped = static fn (string $key): string => htmlspecialchars($texts[$key], ENT_QUOTES);
            foreach (['farm', 'around', 'privacy', 'cookies'] as $key) {
                $body = $this->body(self::path($key, $locale));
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
    }

    public function testWithTheTablesEmptyTheHomeAndTheListShowTheTextsOfTheSite(): void
    {
        $this->emptyTheTexts();
        $home = $this->body('/');

        self::assertStringContainsString('<h1>Appartamenti per il vostro soggiorno in agriturismo.</h1>', $home);
        self::assertStringNotContainsString('class="lead"', $home, 'the sentence is not printed twice');
        self::assertStringContainsString('class="photo-placeholder photo-hero"', $home);
        self::assertStringNotContainsString('og:image', $home);
        self::assertStringContainsString('<title>Agriturismo La Volta</title>', $home);
        self::assertStringContainsString('<meta name="description" content="Agriturismo La Volta: appartamenti per il tuo soggiorno. Richiedi la disponibilità online.">', $home);
        self::assertStringNotContainsString('page-section', $home);
        foreach (['Disponibilità online', 'Nessun account', 'Risposta dal gestore', 'Vedi quali appartamenti sono liberi nelle tue date, senza telefonare.',
            'Basta compilare la richiesta: non serve registrarsi.', 'Ogni richiesta è valutata di persona. Nessun pagamento online.',
            'Scegli le date e gli ospiti: ti mostriamo subito gli appartamenti disponibili e il prezzo.'] as $approved) {
            self::assertStringContainsString($approved, $home);
        }
        self::assertStringContainsString('<h1>Appartamenti</h1>', $this->body('/appartamenti'));
        self::assertStringContainsString('<h1>Contatti</h1>', $this->body('/contatti'));
        self::assertStringContainsString('<h1>Apartments</h1>', $this->body('/en/apartments'));
    }

    public function testATitleAndAnIntroductionWrittenByTheOwnerLeadTheHome(): void
    {
        $this->db->exec("UPDATE {{page_translations}} SET title = 'Benvenuti <b>', intro = 'Il nostro casale.' WHERE page_key = 'home' AND locale = 'it'");
        $home = $this->body('/');

        self::assertStringContainsString('<h1>Benvenuti &lt;b&gt;</h1>', $home);
        self::assertStringContainsString('<p class="lead">Il nostro casale.</p>', $home);
        self::assertStringContainsString('<title>Benvenuti &lt;b&gt; – Agriturismo La Volta</title>', $home);
    }

    public function testPagesWithoutVisibleSectionsKeepTheirPlaceholder(): void
    {
        self::assertStringContainsString('I testi di questa pagina saranno inseriti a cura del titolare.', $this->body('/dintorni'));
        self::assertStringContainsString('The text of this page will be added by the owner.', $this->body('/en/around-us'));
    }

    public function testAVisibleSectionShowsAsTextAndEnglishWaitsForItsTranslation(): void
    {
        $this->db->exec("INSERT INTO {{page_sections}} (page_key, sort_order, is_visible, link_url) VALUES ('around', 1, 1, 'https://www.example.test/terme')");
        $id = (int) $this->db->lastInsertId();
        $this->db->prepare("INSERT INTO {{page_section_translations}} (section_id, locale, title, body, link_text) VALUES (?, 'it', ?, ?, ?)")
            ->execute([$id, "Terme d'estate <i>", "Acque & calde.\n\n- una\n- due", 'Sito delle terme']);

        $it = $this->body('/dintorni');
        self::assertStringContainsString('<h2 id="sec-1">Terme d&#039;estate &lt;i&gt;</h2>', $it);
        self::assertStringContainsString('<p>Acque &amp; calde.</p>', $it);
        self::assertStringContainsString('<li>una</li>', $it);
        self::assertStringContainsString('<a href="https://www.example.test/terme" target="_blank" rel="noopener noreferrer">Sito delle terme</a>', $it);
        self::assertStringContainsString('being prepared', $this->body('/en/around-us'));
    }

    public function testTheDraftNoticeFollowsTheFlag(): void
    {
        $notice = 'Bozza: questo testo deve essere verificato e completato dal titolare o da un consulente prima della pubblicazione.';
        foreach (['/privacy' => 'privacy', '/cookie' => 'cookies'] as $path => $key) {
            self::assertStringContainsString($notice, $this->body($path), "$path starts as a draft");
            $this->db->exec("UPDATE {{pages}} SET is_draft = 0 WHERE page_key = '$key'");
            $body = $this->body($path);
            self::assertStringNotContainsString($notice, $body, "$path: notice gone");
            self::assertStringContainsString('<h2', $body, "$path: the text is still shown");
        }
        self::assertStringNotContainsString('Draft:', $this->body('/en/privacy'));
    }
}
