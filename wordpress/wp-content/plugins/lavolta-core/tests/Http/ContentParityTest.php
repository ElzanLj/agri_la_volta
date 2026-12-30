<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\PageEditingHttpTestCase;
use LaVolta\Tests\Support\SeededContent;

/**
 * The conversion of the tables into blocks changes nothing for the visitor: the 14 public pages are the same, byte
 * for byte, read from the tables and read from the converted pages.
 */
final class ContentParityTest extends PageEditingHttpTestCase
{
    private const TABLES = ['pages', 'page_translations', 'page_sections', 'page_section_translations'];

    /** @var array<string, list<array<string, mixed>>> */
    private array $tables = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::TABLES as $table) {
            $this->tables[$table] = $this->db->query("SELECT * FROM {{{$table}}}")->fetchAll();
        }
    }

    protected function tearDown(): void
    {
        $this->db->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($this->tables as $table => $rows) {
            $this->db->exec("DELETE FROM {{{$table}}}");
            foreach ($rows as $row) {
                $this->db->prepare("INSERT INTO {{{$table}}} (" . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
            }
        }
        $this->db->exec('SET FOREIGN_KEY_CHECKS = 1');
        parent::tearDown();
    }

    public function testThePagesAreTheSameBeforeAndAfterTheConversionOfTheSeed(): void
    {
        $this->compare();
    }

    public function testThePagesAreTheSameBeforeAndAfterTheConversionOfRichTexts(): void
    {
        $this->pagePhoto('Il cortile', 'The courtyard', 1600, 1000);
        $hero = (int) $this->photos()[0]['id'];
        $this->pagePhoto('Le colline', 'The hills');
        $photo = (int) $this->photos()[0]['id'];

        $this->db->exec("UPDATE {{pages}} SET hero_media_id = $hero WHERE page_key = 'home'");
        $this->db->exec("UPDATE {{pages}} SET is_draft = 0 WHERE page_key = 'cookies'");
        $page = $this->db->prepare('UPDATE {{page_translations}} SET title = ?, intro = ?, meta_title = ?, meta_description = ? WHERE page_key = ? AND locale = ?');
        $page->execute(['Cosa & vedere "qui"', "Terme <e> castelli\na pochi minuti.", 'Titolo & Google', 'Descrizione "lunga" < corta', 'around', 'it']);
        $page->execute(['What & to see', 'Spas and castles.', 'Google title', 'Google description', 'around', 'en']);
        $page->execute(['Benvenuti al casale', 'Il nostro casale.', null, null, 'home', 'it']);
        $page->execute([null, null, null, null, 'home', 'en']);
        $page->execute(['Dove siamo', 'Scrivici.', null, null, 'contact', 'it']);
        $page->execute(['Le case', 'Scegli.', null, null, 'apartments', 'it']);

        $body = "Prima riga & \"virgolette\"\nseconda <riga> --> <!-- wp:html -->\n\n- bagni\n- fanghi {\"a\":1}\n\n  Terzo   paragrafo. &amp; <script>x</script>\n\n- non un elenco\nperché la seconda riga è testo";
        $link = 'https://www.example.test/terme?a=1&b=2';
        $this->tableSection('around', 100, true, $photo, $link, ['Le terme & <i>', $body, 'Sito "ufficiale" & co'], ['The spa', "Warm.\n\n- baths", 'Official site']);
        $this->tableSection('around', 110, true, null, null, ['Solo italiano', 'Testo'], null);
        $this->tableSection('around', 120, true, null, null, ['Inglese incompleto', 'Testo'], ['Incomplete', '', '']);
        $this->tableSection('around', 130, false, null, null, ['Nascosta', 'Segreta'], ['Hidden', 'Secret', '']);
        $this->tableSection('around', 140, true, $photo, null, ['Solo una foto', ''], ['Only a photo', '']);
        $this->tableSection('farm', 100, true, $photo, null, ['La piscina', 'Fresca.'], ['The pool', 'Cool.']);
        $this->tableSection('home', 100, true, $photo, $link, ['Benvenuti', 'Ciao', 'Vai'], ['Welcome', 'Hello', 'Go']);
        $this->tableSection('privacy', 100, true, null, null, ['Titolare', 'Noi.'], null);

        $this->compare();
    }

    /** The pages copied before the mark "lv-hidden": "blockVisibility" becomes the mark, once, and nothing else changes. */
    public function testSectionsHiddenWithBlockVisibilityGetTheMarkAtTheNextVisitOfTheControlPanel(): void
    {
        $old = self::sectionBlock('[DA VERIFICARE] Terme & "bagni"', ['body' => ['Testo { } --> \\u0026'], 'wpHidden' => true]) . "\n\n" . self::sectionBlock('In vista', ['body' => ['x']]);
        $this->setPage('around', 'it', ['post_content' => $old]);
        $modified = $this->scalar('SELECT post_modified FROM {{_}}posts WHERE ID = ?', [$this->pageId('around')]);
        $public = $this->visit('/dintorni');
        $this->db->exec("DELETE FROM {{_}}options WHERE option_name = 'lavolta_sections_hidden_mark'");

        self::assertSame(200, $this->admin->get(self::adminPath('lavolta'))->status);
        $expected = str_replace(
            ['"className":"lv-section","metadata":{"blockVisibility":false}} --><div class="wp-block-group lv-section">'],
            ['"className":"lv-section lv-hidden"} --><div class="wp-block-group lv-section lv-hidden">'],
            $old,
        );
        self::assertSame($expected, $this->content('around'));
        self::assertSame($modified, $this->scalar('SELECT post_modified FROM {{_}}posts WHERE ID = ?', [$this->pageId('around')]));
        self::assertSame($public, $this->visit('/dintorni'));
        self::assertSame(1, $this->countRows('audit_log', "entity_type = 'page' AND summary LIKE 'Sezioni nascoste delle pagine%'"));

        $snapshot = $this->snapshot();
        $this->admin->get(self::adminPath('lavolta'));
        $this->assertDatabaseUnchanged($snapshot, 'once');
    }

    /**
     * @param array{0: string, 1: string, 2?: string} $it title, body, link text
     * @param array{0: string, 1: string, 2?: string}|null $en
     */
    private function tableSection(string $key, int $order, bool $visible, ?int $media, ?string $url, array $it, ?array $en): void
    {
        $this->db->prepare('INSERT INTO {{page_sections}} (page_key, sort_order, is_visible, media_id, link_url) VALUES (?, ?, ?, ?, ?)')
            ->execute([$key, $order, (int) $visible, $media, $url]);
        $id = (int) $this->db->query('SELECT LAST_INSERT_ID()')->fetchColumn();
        foreach (array_filter(['it' => $it, 'en' => $en]) as $locale => $texts) {
            $this->db->prepare('INSERT INTO {{page_section_translations}} (section_id, locale, title, body, link_text) VALUES (?, ?, ?, ?, ?)')
                ->execute([$id, $locale, $texts[0], $texts[1], $texts[2] ?? null]);
        }
    }

    private function compare(): void
    {
        $this->unconvertPages();
        $this->db->exec("INSERT INTO {{_}}options (option_name, option_value, autoload) VALUES ('lavolta_test_read_tables', '1', 'no')");
        $before = $this->allPages();
        $this->db->exec("DELETE FROM {{_}}options WHERE option_name = 'lavolta_test_read_tables'");

        // The conversion runs as on the real site: at the manager's next visit to the control panel.
        self::assertSame(200, $this->admin->get(self::adminPath('lavolta'))->status);
        self::assertSame('1', $this->scalar("SELECT option_value FROM {{_}}options WHERE option_name = 'lavolta_content_converted'"));
        foreach ($this->allPages() as $path => $html) {
            self::assertSame($before[$path], $html, $path);
        }

        // Once only: a second visit writes nothing more.
        $snapshot = $this->snapshot();
        $this->admin->get(self::adminPath('lavolta'));
        $this->assertDatabaseUnchanged($snapshot, 'the conversion runs once');
    }

    /** @return array<string, string> path => HTML */
    private function allPages(): array
    {
        $pages = [];
        foreach (self::publicPagePaths() as $path) {
            // The token of the form "Scriveteci" carries the time it was made.
            $pages[$path] = (string) preg_replace('#(name="_form" value=")[^"]+#', '$1', $this->visit($path));
        }
        return $pages;
    }
}
