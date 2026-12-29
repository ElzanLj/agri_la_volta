<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\PageEditingHttpTestCase;

/** The initial content of the mock-up: written once, only where nobody has written, and accepted by the editor. */
final class ContentSeederTest extends PageEditingHttpTestCase
{
    /** @var list<array<string, mixed>> */
    private array $translations = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->translations = $this->db->query('SELECT * FROM {{apartment_translations}}')->fetchAll();
        $this->db->exec('DELETE FROM {{apartment_translations}}');
        $this->emptyPages();
    }

    protected function tearDown(): void
    {
        $this->db->exec('DELETE FROM {{apartment_translations}}');
        foreach ($this->translations as $row) {
            $columns = array_keys($row);
            $this->db->prepare('INSERT INTO {{apartment_translations}} (`' . implode('`, `', $columns) . '`) VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')')
                ->execute(array_values($row));
        }
        parent::tearDown();
    }

    public function testADryRunWritesNothing(): void
    {
        $output = $this->wp('lavolta', 'content', 'mockup', '--dry-run');
        self::assertStringContainsString('home|it: da scrivere.', $output);
        self::assertSame('', $this->content('home'));
        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM {{apartment_translations}}'));
    }

    public function testThePagesShowTheContentAndTheEditorAcceptsItAsItIs(): void
    {
        $this->wp('lavolta', 'content', 'mockup');

        foreach (['home' => 7, 'farm' => 4, 'around' => 1, 'contact' => 1] as $key => $sections) {
            foreach (['it', 'en'] as $locale) {
                $content = $this->content($key, $locale);
                self::assertSame($sections, substr_count($content, 'wp-block-group lv-section'), "$key $locale");
                $response = $this->savePage($key, ['content' => $content . "\n"], $locale);
                self::assertSame(200, $response->status, "$key $locale: " . $response->body);
            }
        }
        $home = $this->visit('/');
        foreach (['class="eroe"', 'id="servizi"', 'class="parla"', 'class="mosaic anchor"', 'href="/#servizi"', '<form class="search" method="get" action="/richiedi-disponibilita"'] as $piece) {
            self::assertStringContainsString($piece, $home);
        }
        self::assertStringNotContainsString('<!-- wp:', $home);
        self::assertStringContainsString('class="gita row"', $this->visit('/dintorni'));
        self::assertStringContainsString('class="where anchor"', $this->visit('/contatti'));
        self::assertSame(12, (int) $this->scalar('SELECT COUNT(*) FROM {{apartment_translations}} WHERE short_description <> \'\''));
    }

    public function testThePagesWorkWithoutTheScript(): void
    {
        $this->wp('lavolta', 'content', 'mockup');
        $home = $this->visit('/');

        self::assertSame(1, preg_match('#<div class="menu" id="menu">(.*?)</nav>#s', $home, $menu));
        foreach (['/#appartamenti', '/#servizi', '/agriturismo', '/dintorni', '/richiedi-disponibilita', '/contatti'] as $href) {
            self::assertStringContainsString('href="' . $href . '"', $menu[1]);
        }
        self::assertStringContainsString('href="#menu"', $home);
        self::assertStringNotContainsString(' style=', $home);
        self::assertDoesNotMatchRegularExpression('/\son[a-z]+=/', $home);
        preg_match_all('#<script\b([^>]*)>#', $home, $scripts);
        foreach ($scripts[1] as $attributes) {
            self::assertMatchesRegularExpression('#application/ld\+json|/themes/lavolta/assets/site\.js#', $attributes);
        }
        self::assertStringContainsString('defer', implode('', $scripts[1]));
        // What only the script can do stays hidden without it.
        preg_match_all('#<button[^>]*data-(?:prev|next|pause)[^>]*>#', $home, $buttons);
        foreach ($buttons[0] as $button) {
            self::assertStringContainsString(' hidden', $button);
        }
    }

    public function testAPageSomeoneWroteStaysAndASecondRunChangesNothing(): void
    {
        $mine = self::sectionBlock('Scritta da me', ['body' => ['Il mio testo.']]);
        $this->setPage('farm', 'it', ['post_content' => $mine]);

        $output = $this->wp('lavolta', 'content', 'mockup');
        self::assertStringContainsString('farm|it: è stata modificata', $output);
        self::assertSame($mine, $this->content('farm'));

        $home = $this->content('home');
        $output = $this->wp('lavolta', 'content', 'mockup');
        self::assertStringNotContainsString('scritta.', $output);
        self::assertSame($home, $this->content('home'));

        // Changed afterwards: no longer ours.
        $this->setPage('home', 'it', ['post_content' => $mine]);
        self::assertStringContainsString('home|it: è stata modificata', $this->wp('lavolta', 'content', 'mockup'));
        self::assertSame($mine, $this->content('home'));
    }

    public function testOnlyAPageNamedWithReplaceIsWrittenOverAndItsTextStaysAsARevision(): void
    {
        $mine = self::sectionBlock('Scritta da me', ['body' => ['Il mio testo.']]);
        // Saved as the editor does, so WordPress keeps it among the revisions.
        self::assertSame(200, $this->savePage('farm', ['content' => $mine], 'it')->status);
        $this->setPage('farm', 'en', ['post_content' => $mine]);

        $output = $this->wp('lavolta', 'content', 'mockup', '--replace=farm|it');
        self::assertStringContainsString('farm|it: scritta.', $output);
        self::assertStringContainsString('farm|en: è stata modificata', $output);
        self::assertStringContainsString('wp-block-group lv-section', $this->content('farm'));
        self::assertSame($mine, $this->content('farm', 'en'));

        $id = (int) $this->scalar("SELECT ID FROM {{_}}posts WHERE post_type = 'page' AND post_content LIKE '%Il mio testo.%' AND post_status = 'publish'");
        self::assertGreaterThan(0, $id, 'the English page still holds its own text');
        self::assertGreaterThan(0, (int) $this->scalar("SELECT COUNT(*) FROM {{_}}posts WHERE post_type = 'revision' AND post_content LIKE '%Il mio testo.%' AND post_parent = ?", [$this->pageId('farm', 'it')]), 'the text written over is kept as a revision');
    }

    /** @return array<string, array{string, string, string}> */
    public static function refusedKinds(): array
    {
        return [
            'a gallery in the story page' => ['farm', 'gallery', 'non'],
            'the apartments twice' => ['home', 'apartments2', 'una volta'],
            'a link to the telephone' => ['home', 'tel', 'https://'],
            'a service name too long' => ['home', 'service', '60'],
        ];
    }

    /** @dataProvider refusedKinds */
    public function testASectionThatBreaksTheRulesOfItsKindIsRefused(string $page, string $case, string $expected): void
    {
        $group = static fn (string $kind, string $inner): string => '<!-- wp:group {"templateLock":"contentOnly","className":"lv-section lv-kind-' . $kind . '"} -->'
            . '<div class="wp-block-group lv-section lv-kind-' . $kind . '"><!-- wp:heading --><h2 class="wp-block-heading">Titolo</h2><!-- /wp:heading -->' . $inner . '</div><!-- /wp:group -->';
        $text = '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->';
        $content = match ($case) {
            'gallery' => $group('gallery', '<!-- wp:lavolta/photos /-->'),
            'apartments2' => $group('apartments', $text) . $group('apartments', $text),
            'tel' => $group('band', $text . '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link" href="tel:+39000">Chiama</a></div><!-- /wp:button --></div><!-- /wp:buttons -->'),
            'service' => $group('services', '<!-- wp:lavolta/services {"items":[{"name":"' . str_repeat('a', 61) . '","text":""}]} /-->'),
        };
        $before = $this->snapshot();
        self::assertStringContainsString($expected, $this->refusal($this->savePage($page, ['content' => $content])));
        $this->assertDatabaseUnchanged($before, 'nothing was saved');
    }
}
