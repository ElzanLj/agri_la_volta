<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Domain\ValidationException;
use App\Service\PageAdminService;
use App\Site\PageContent;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ContentImport;
use Tests\Support\DatabaseTestCase;

/** Prompt 22: migration 0013 (texts of the code and of the old site into the page tables), against the test database. */
final class ContentImportTest extends DatabaseTestCase
{
    private const PAGES = ['home', 'farm', 'apartments', 'around', 'contact', 'privacy', 'cookies'];

    private PageAdminService $pages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pages = new PageAdminService($this->db);
    }

    /** @return array<string, array<string, mixed>> page => locale => the stored translation row */
    private function stored(): array
    {
        $rows = [];
        foreach ($this->db->query('SELECT * FROM page_translations')->fetchAll() as $row) {
            $rows[$row['page_key']][$row['locale']] = $row;
        }
        return $rows;
    }

    /** @return list<array<string, mixed>> the sections of a page in order, each with 'it' and 'en' => [title, body] */
    private function sectionsOf(string $page): array
    {
        $stmt = $this->db->prepare('SELECT id, sort_order, is_visible, media_id, link_url FROM page_sections WHERE page_key = ? ORDER BY sort_order, id');
        $stmt->execute([$page]);
        $out = [];
        foreach ($stmt->fetchAll() as $row) {
            $t = $this->db->prepare('SELECT locale, title, body, link_text FROM page_section_translations WHERE section_id = ?');
            $t->execute([$row['id']]);
            foreach ($t->fetchAll() as $tr) {
                $row[$tr['locale']] = $tr;
            }
            $out[] = $row;
        }
        return $out;
    }

    private function rows(string $table): int
    {
        return (int) $this->db->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    }

    /** @return array<string, int> row counts of the four tables */
    private function counts(): array
    {
        return [
            'pages' => $this->rows('pages'), 'page_translations' => $this->rows('page_translations'),
            'page_sections' => $this->rows('page_sections'), 'page_section_translations' => $this->rows('page_section_translations'),
        ];
    }

    /** @return array<string, string> */
    private function everything(): array
    {
        $dump = [];
        foreach (['page_translations' => 'page_key, locale', 'page_sections' => 'id', 'page_section_translations' => 'section_id, locale'] as $table => $order) {
            $dump[$table] = json_encode($this->db->query("SELECT * FROM $table ORDER BY $order")->fetchAll(), JSON_THROW_ON_ERROR);
        }
        return $dump;
    }

    // === The texts of the code ===================================================

    #[DataProvider('locales')]
    public function testEveryImportedTextIsByteForByteTheOneInTheCode(string $locale): void
    {
        ContentImport::run($this->db);
        $c = ContentImport::texts($locale);
        $stored = $this->stored();
        foreach (self::PAGES as $page) {
            $row = $stored[$page][$locale] ?? null;
            self::assertNotNull($row, "$page $locale has no row");
            self::assertSame($page === 'home' ? null : $c["$page.title"], $row['title'], "$page $locale title");
            self::assertSame($page === 'home' ? $c['home.lead'] : null, $row['intro'], "$page $locale intro");
            self::assertSame($c["$page.description"], $row['meta_description'], "$page $locale description");
            self::assertNull($row['meta_title'], "$page $locale: the title for search engines stays empty (the page title is used)");
        }
    }

    /** @return array<string, array{string}> */
    public static function locales(): array
    {
        return ['italian' => ['it'], 'english' => ['en']];
    }

    #[DataProvider('locales')]
    public function testThePrivacyAndCookieTextsBecomeVisibleSectionsIdenticalToTheCode(string $locale): void
    {
        ContentImport::run($this->db);
        foreach (ContentImport::legal($locale) as $page => $expected) {
            $sections = $this->sectionsOf($page);
            self::assertCount(count($expected), $sections, $page);
            foreach ($sections as $i => $section) {
                self::assertSame(1, (int) $section['is_visible'], "$page #$i visible");
                self::assertNull($section['media_id']);
                self::assertNull($section['link_url']);
                self::assertSame($expected[$i][0], $section[$locale]['title'], "$page #$i $locale title");
                self::assertSame($expected[$i][1], $section[$locale]['body'], "$page #$i $locale body");
                self::assertNull($section[$locale]['link_text']);
            }
        }
    }

    public function testTheDraftNoticeStaysOnForTheLegalPages(): void
    {
        ContentImport::run($this->db);
        foreach (['privacy', 'cookies'] as $page) {
            self::assertTrue($this->content($page, 'it')['draft'], $page);
        }
    }

    /** @return array<string, mixed> */
    private function content(string $page, string $locale): array
    {
        return (new PageContent($this->db))->load($page, $locale);
    }

    public function testTheTodoListOfThePrivacyPageIsStillAList(): void
    {
        ContentImport::run($this->db);
        foreach (['it', 'en'] as $locale) {
            $sections = $this->content('privacy', $locale)['sections'];
            self::assertCount(4, $sections);
            $todo = $sections[3];
            self::assertSame('ul', $todo['blocks'][0]['type']);
            self::assertCount(5, $todo['blocks'][0]['lines']);
            self::assertSame(ContentImport::texts($locale)['privacy.todo.controller'], $todo['blocks'][0]['lines'][0]);
        }
    }

    public function testTheLineEndingsOfTheCheckoutCannotChangeAnImportedText(): void
    {
        // A Windows checkout turns the file into CRLF: the list of the privacy page (line breaks inside a text) must come out the same.
        $crlf = str_replace("\n", "\r\n", str_replace("\r\n", "\n", (string) file_get_contents(ContentImport::FILE)));
        ContentImport::run($this->db, $crlf);
        $todo = $this->sectionsOf('privacy')[3];
        self::assertSame(ContentImport::legal('it')['privacy'][3][1], $todo['it']['body']);
        self::assertStringNotContainsString("\r", $todo['it']['body']);
    }

    // === The texts of the old site and the places to fill =========================

    public function testTheProposalsAreHiddenItalianOnlyAndIdenticalToTheFixture(): void
    {
        ContentImport::run($this->db);
        foreach (ContentImport::proposals() as $page => $expected) {
            $sections = $this->sectionsOf($page);
            self::assertCount(count($expected), $sections, $page);
            foreach ($sections as $i => $section) {
                self::assertSame(0, (int) $section['is_visible'], "$page #$i must be hidden");
                self::assertSame($expected[$i]['title'], $section['it']['title'], "$page #$i title");
                self::assertSame($expected[$i]['body'], $section['it']['body'], "$page #$i body");
                self::assertArrayNotHasKey('en', $section, "$page #$i: nothing is translated or invented");
                self::assertNull($section['media_id'], "$page #$i: no photograph of the old site");
                self::assertMatchesRegularExpression('/^\[DA (VERIFICARE|SCRIVERE)\] /', $section['it']['title']);
                self::assertTrue(PageAdminService::isProposal($section['it']['title']));
            }
        }
    }

    public function testTheOldSiteTextsAreCopiedWordForWordFromTheOldSource(): void
    {
        // The old source is no longer on disk (git show ae3129e^:legacy/src/components/DoveSiamo/DoveSiamo.jsx): these are its sentences.
        $around = ContentImport::proposals()['around'];
        $bodies = array_column($around, 'body');
        foreach ([
            'Esplora il Parco dello Stirone, un\'area protetta ideale per passeggiate nella natura, birdwatching e scoprire la flora e la fauna locali.',
            'Visita la città natale di Giuseppe Verdi, dove potrai ammirare il teatro a lui dedicato, la casa natale, Rocca Pallavicino e molte altre attrazioni legate al grande compositore.',
            'Come ad esempio il castello di Tabiano, il castello di Vigoleno, Torrechiara...',
        ] as $needle) {
            self::assertTrue(count(array_filter($bodies, static fn (string $b): bool => str_contains($b, $needle))) === 1, $needle);
        }
        self::assertSame("[DA VERIFICARE] Un agriturismo con piscina immerso nel verde", ContentImport::proposals()['home'][0]['title']);
    }

    public function testNoProposalAndNoHiddenSectionIsEverRead(): void
    {
        ContentImport::run($this->db);
        foreach (self::PAGES as $page) {
            foreach (['it', 'en'] as $locale) {
                foreach ($this->content($page, $locale)['sections'] as $section) {
                    self::assertFalse(PageAdminService::isProposal((string) $section['title']), "$page $locale");
                    self::assertStringNotContainsString('DA VERIFICARE', (string) json_encode($section));
                    self::assertStringNotContainsString('DA SCRIVERE', (string) json_encode($section));
                }
            }
        }
        foreach (['home', 'farm', 'around'] as $page) {
            self::assertSame([], $this->content($page, 'it')['sections'], "$page shows no section");
            self::assertFalse($this->content($page, 'it')['pending'], "$page is not 'in preparation': it has no visible section at all");
        }
    }

    // === Repeating the import, and the owner's work ===============================

    public function testRunningTheImportAgainChangesNothing(): void
    {
        ContentImport::run($this->db);
        $counts = $this->counts();
        $dump = $this->everything();
        ContentImport::run($this->db);
        ContentImport::run($this->db);
        self::assertSame($counts, $this->counts());
        self::assertSame($dump, $this->everything(), 'ids, texts and order are exactly the same');
        self::assertSame(20, $counts['page_sections']);
        self::assertSame(14, $counts['page_translations']);
    }

    public function testTheOwnersTextsAreNeverOverwritten(): void
    {
        // The owner has already written the title of the farm and left a row of the cookie page with an empty title.
        $this->db->prepare("INSERT INTO page_translations (page_key, locale, title, intro) VALUES ('farm', 'it', 'La nostra fattoria', 'Benvenuti')")->execute();
        $this->db->prepare("INSERT INTO page_translations (page_key, locale, title) VALUES ('cookies', 'en', NULL)")->execute();
        ContentImport::run($this->db);
        $stored = $this->stored();
        self::assertSame('La nostra fattoria', $stored['farm']['it']['title']);
        self::assertSame('Benvenuti', $stored['farm']['it']['intro']);
        self::assertNull($stored['farm']['it']['meta_description'], 'the existing row is left whole, not completed');
        self::assertNull($stored['cookies']['en']['title']);
        self::assertSame(ContentImport::texts('en')['farm.title'], $stored['farm']['en']['title'], 'the other language is still imported');
    }

    public function testAPageThatAlreadyHasSectionsGetsNone(): void
    {
        $mine = $this->pages->addSection('privacy', ['title_it' => 'La mia informativa', 'body_it' => 'Testo del consulente.', 'is_visible' => '1']);
        ContentImport::run($this->db);
        $privacy = $this->sectionsOf('privacy');
        self::assertCount(1, $privacy);
        self::assertSame($mine, (int) $privacy[0]['id']);
        self::assertSame('Testo del consulente.', $privacy[0]['it']['body']);
        self::assertCount(3, $this->sectionsOf('cookies'), 'the other pages are imported');
        self::assertCount(8, $this->sectionsOf('around'));
    }

    public function testASectionTheOwnerDeletedIsNotBroughtBackByAnotherPageImport(): void
    {
        ContentImport::run($this->db);
        $around = $this->sectionsOf('around');
        $this->pages->deleteSection('around', (int) $around[0]['id']);
        $before = $this->everything();
        ContentImport::run($this->db);
        self::assertSame($before, $this->everything());
        self::assertCount(7, $this->sectionsOf('around'));
    }

    // === A proposal never goes public by a forgotten click =========================

    public function testAProposalCannotBeShown(): void
    {
        ContentImport::run($this->db);
        foreach (ContentImport::proposals() as $page => $list) {
            foreach ($this->sectionsOf($page) as $section) {
                try {
                    $this->pages->setVisible($page, (int) $section['id'], true);
                    self::fail("{$section['it']['title']} was shown");
                } catch (ValidationException $e) {
                    self::assertSame(['title_it' => 'section_proposal'], $e->errors());
                }
                self::assertSame(0, (int) $this->pages->section($page, (int) $section['id'])['is_visible']);
            }
        }
    }

    public function testAProposalCannotBeSavedAsVisibleEitherAndTheMarkerIsMatchedInAnyCase(): void
    {
        ContentImport::run($this->db);
        $section = $this->sectionsOf('around')[2];
        $values = $this->pages->section('around', (int) $section['id']);
        foreach (['[DA VERIFICARE] Terme', '[da verificare] Terme', 'Terme [Da Scrivere]'] as $title) {
            try {
                $this->pages->updateSection('around', (int) $section['id'], ['title_it' => $title, 'body_it' => 'Testo.', 'is_visible' => '1'], (int) $values['row_version']);
                self::fail("$title saved as visible");
            } catch (ValidationException $e) {
                self::assertSame('section_proposal', $e->errors()['title_it'] ?? null, $title);
            }
        }
        // A new visible section with a marker is refused too.
        $this->expectException(ValidationException::class);
        $this->pages->addSection('farm', ['title_it' => '[DA SCRIVERE] Prodotti', 'body_it' => 'Formaggi.', 'is_visible' => '1']);
    }

    public function testWritingTheRealTitleRemovesTheBlockAndThenItCanBeShown(): void
    {
        ContentImport::run($this->db);
        $section = $this->sectionsOf('around')[2]; // Terme Berzieri
        $id = (int) $section['id'];
        $version = (int) $this->pages->section('around', $id)['row_version'];
        $this->pages->updateSection('around', $id, ['title_it' => 'Le Terme Berzieri', 'body_it' => 'Testo controllato dal titolare.', 'is_visible' => '1'], $version);
        $shown = $this->content('around', 'it')['sections'];
        self::assertCount(1, $shown);
        self::assertSame('Le Terme Berzieri', $shown[0]['title']);
        self::assertSame(1, (int) $this->pages->section('around', $id)['is_visible']);
    }

    public function testAHiddenProposalCanBeEditedAndKeptHidden(): void
    {
        ContentImport::run($this->db);
        $id = (int) $this->sectionsOf('farm')[0]['id'];
        $version = (int) $this->pages->section('farm', $id)['row_version'];
        $this->pages->updateSection('farm', $id, ['title_it' => '[DA SCRIVERE] La storia', 'body_it' => 'Bozza di lavoro.', 'is_visible' => '0'], $version);
        self::assertSame('Bozza di lavoro.', $this->sectionsOf('farm')[0]['it']['body']);
        self::assertSame([], $this->content('farm', 'it')['sections']);
    }

    // === The reminder (D5) =========================================================

    public function testTheProposalsAreCountedAndTurnRedAfterThirtyDaysWithoutDeletingAnything(): void
    {
        self::assertSame(['count' => 0, 'oldest_days' => 0, 'overdue' => false], $this->pages->proposals());
        ContentImport::run($this->db);
        $fresh = $this->pages->proposals();
        self::assertSame(13, $fresh['count'], '2 + 3 + 8 proposals');
        self::assertFalse($fresh['overdue']);

        $this->db->exec("UPDATE page_sections SET updated_at = NOW() - INTERVAL 29 DAY WHERE page_key = 'farm'");
        self::assertFalse($this->pages->proposals()['overdue'], '29 days');
        $this->db->exec("UPDATE page_sections SET updated_at = NOW() - INTERVAL 31 DAY WHERE page_key = 'farm'");
        $late = $this->pages->proposals();
        self::assertTrue($late['overdue']);
        self::assertSame(31, $late['oldest_days']);
        self::assertSame(13, $late['count']);
        self::assertSame(20, $this->rows('page_sections'), 'nothing is deleted by the age');
    }

    public function testTheLegalSectionsAreNotProposals(): void
    {
        ContentImport::run($this->db);
        $this->db->exec("DELETE FROM page_sections WHERE is_visible = 0");
        self::assertSame(0, $this->pages->proposals()['count'], 'the text "[da completare]" of the legal drafts is not a marker');
    }

    // === The file itself ==========================================================

    public function testTheMigrationIsTheLastOneThatWritesContent(): void
    {
        $sql = (string) file_get_contents(ContentImport::FILE);
        self::assertStringContainsString('LAST MIGRATION ALLOWED TO WRITE CONTENT', $sql);
        self::assertStringContainsString("INSERT IGNORE INTO schema_migrations (version) VALUES ('0013_content_import');", $sql);
        self::assertDoesNotMatchRegularExpression('/\b(UPDATE|DELETE|DROP|TRUNCATE|ALTER)\b/i', preg_replace("/'(?:[^']|'')*'/", "''", (string) preg_replace('/^--.*$/m', '', $sql)), 'it only inserts');
        // No literal line break inside a text: a checkout with CRLF (Windows) must not be able to change one. Breaks are CHAR(10).
        foreach (\App\Database\Migrator::splitStatements($sql) as $statement) {
            preg_match_all("/'(?:[^']|'')*'/", $statement, $texts);
            foreach ($texts[0] as $text) {
                self::assertDoesNotMatchRegularExpression('/[\r\n]/', $text, 'a text in the file contains a real line break');
            }
        }
    }
}
