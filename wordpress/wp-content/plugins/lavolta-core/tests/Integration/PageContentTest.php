<?php

declare(strict_types=1);

namespace LaVolta\Tests\Integration;

use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\StateException;
use LaVolta\Domain\ValidationException;
use LaVolta\Media\MediaException;
use LaVolta\Service\MediaService;
use LaVolta\Service\PageAdminService;
use LaVolta\Site\ContentText;
use LaVolta\Site\PageContent;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use LaVolta\Tests\Support\DatabaseTestCase;
use LaVolta\Tests\Support\ImageFixtures;

/** Prompt 21: the fixed pages and their text sections, against the test database. */
final class PageContentTest extends DatabaseTestCase
{
    private PageAdminService $pages;
    private PageContent $content;
    private ImageFixtures $fx;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pages = new PageAdminService($this->db);
        $this->content = new PageContent($this->db);
        $this->fx = new ImageFixtures();
    }

    // === Helpers ================================================================

    /** A media row without files (cheap): enough for the rules of the pages. */
    private function fakePhoto(int $n = 1): int
    {
        $this->db->prepare(
            "INSERT INTO {{media}} (file_key, width, height, source_type, variant_widths, has_webp, bytes_total, content_hash, alt_it, provenance_declared)
             VALUES (?, 100, 100, 'jpeg', '100', 0, 1, ?, 'Foto di prova per le pagine', 1)"
        )->execute([str_pad((string) $n, 32, 'a'), str_pad((string) $n, 64, 'b')]);
        return (int) $this->db->lastInsertId();
    }

    private function realPhoto(): int
    {
        static $n = 0;
        $n++;
        return (new MediaService($this->db))->upload(
            ['name' => 'p.jpg', 'tmp_name' => $this->fx->jpeg(900 + $n, 600, "pg{$n}.jpg"), 'error' => 0, 'size' => 1],
            ['alt_it' => 'Colline al tramonto', 'alt_en' => 'Hills at sunset', 'credit' => '', 'provenance' => '1'],
        )['id'];
    }

    /** @param array<string, mixed> $over */
    private function sectionInput(array $over = []): array
    {
        return $over + ['title_it' => 'Le terme', 'body_it' => 'Acque calde a pochi minuti.', 'is_visible' => '1'];
    }

    /** @param array<string, mixed> $over */
    private function addSection(string $page = 'around', array $over = []): int
    {
        return $this->pages->addSection($page, $this->sectionInput($over));
    }

    private function version(string $table, string $keyColumn, string|int $key): int
    {
        return (int) $this->scalar("SELECT row_version FROM {{{$table}}} WHERE {$keyColumn} = ?", [$key]);
    }

    /** @return array<string, string> the codes of the errors a call raises */
    private function errorsOf(callable $call): array
    {
        try {
            $call();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        self::fail('A ValidationException was expected.');
    }

    private function countRows(string $table, string $where = '1=1'): int
    {
        return (int) $this->scalar("SELECT COUNT(*) FROM {{{$table}}} WHERE {$where}");
    }

    private function questions(): int
    {
        return (int) $this->db->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch(PDO::FETCH_NUM)[1];
    }

    // === Schema =================================================================

    public function testTheMigrationInsertsOnlyTheSevenFixedPagesAndNoText(): void
    {
        $rows = $this->db->query('SELECT page_key, is_draft, hero_media_id, row_version FROM {{pages}} ORDER BY id')->fetchAll();
        self::assertSame(['home', 'farm', 'apartments', 'around', 'contact', 'privacy', 'cookies'], array_column($rows, 'page_key'));
        self::assertSame([0, 0, 0, 0, 0, 1, 1], array_map(static fn (array $r): int => (int) $r['is_draft'], $rows), 'the draft notice starts ON for the two legal pages');
        self::assertSame(0, $this->countRows('page_translations'));
        self::assertSame(0, $this->countRows('page_sections'));
        self::assertSame(0, $this->countRows('page_section_translations'));
    }

    #[DataProvider('forbiddenRows')]
    public function testTheDatabaseRefusesRowsThatBreakTheRules(string $sql): void
    {
        $this->expectException(PDOException::class);
        $this->db->exec($sql);
    }

    /** @return iterable<string, array{string}> */
    public static function forbiddenRows(): iterable
    {
        yield 'a page that is not one of the seven' => ["INSERT INTO {{pages}} (page_key, id) VALUES ('blog', 9)"];
        yield 'a draft notice on the home page' => ["UPDATE {{pages}} SET is_draft = 1 WHERE page_key = 'home'"];
        yield 'sections on the contact page' => ["INSERT INTO {{page_sections}} (page_key) VALUES ('contact')"];
        yield 'sections on the apartments page' => ["INSERT INTO {{page_sections}} (page_key) VALUES ('apartments')"];
        yield 'a translation in a third language' => ["INSERT INTO {{page_translations}} (page_key, locale, title) VALUES ('home', 'fr', 'Accueil')"];
    }

    public function testTheHeroPhotoIsOnlyForTheHomePageAndAPhotoInUseCannotBeDeleted(): void
    {
        $media = $this->fakePhoto();
        try {
            $this->db->exec("UPDATE {{pages}} SET hero_media_id = {$media} WHERE page_key = 'farm'");
            self::fail('A hero photo on another page must be refused by the database.');
        } catch (PDOException) {
            // expected
        }
        $this->db->exec("UPDATE {{pages}} SET hero_media_id = {$media} WHERE page_key = 'home'");
        try {
            $this->db->exec("DELETE FROM {{media}} WHERE id = {$media}");
            self::fail('The database must refuse to delete a photo used by a page.');
        } catch (PDOException) {
            // expected: ON DELETE RESTRICT
        }
        self::assertSame(1, $this->countRows('media', "id = {$media}"));
    }

    // === Page ===================================================================

    private function pageInput(array $over = []): array
    {
        return $over + [
            'title_it' => '', 'intro_it' => '', 'meta_title_it' => '', 'meta_description_it' => '',
            'title_en' => '', 'intro_en' => '', 'meta_title_en' => '', 'meta_description_en' => '',
        ];
    }

    public function testAPageIsSavedWithItsTextsAndTheChangeIsLogged(): void
    {
        $version = $this->version('pages', 'page_key', 'around');
        $changed = $this->pages->updatePage('around', $this->pageInput([
            'title_it' => 'Dintorni e dintorni', 'intro_it' => 'Terme e castelli.', 'meta_title_it' => 'Cosa vedere', 'meta_description_it' => 'Vicino alle terme.',
            'title_en' => 'Around us', 'intro_en' => 'Spas and castles.',
        ]), $version);

        self::assertTrue($changed);
        $page = $this->pages->page('around');
        self::assertSame('Dintorni e dintorni', $page['values']['title_it']);
        self::assertSame('Around us', $page['values']['title_en']);
        self::assertSame('', $page['values']['meta_title_en']);
        self::assertSame($version + 1, (int) $page['row_version']);
        $log = $this->db->query("SELECT * FROM {{audit_log}} WHERE entity_type = 'page' ORDER BY id DESC LIMIT 1")->fetch();
        self::assertSame('updated', $log['action']);
        self::assertSame((int) $page['id'], (int) $log['entity_id']);
        self::assertStringContainsString('Dintorni e dintorni', (string) $log['new_values']);
        self::assertStringContainsString('"title_it":""', (string) $log['old_values']);
    }

    public function testSavingAPageWithoutChangesChangesNothing(): void
    {
        $version = $this->version('pages', 'page_key', 'farm');
        self::assertFalse($this->pages->updatePage('farm', $this->pageInput(), $version));
        self::assertSame($version, $this->version('pages', 'page_key', 'farm'));
        self::assertSame(0, $this->countRows('audit_log', "entity_type = 'page'"));
        self::assertSame(0, $this->countRows('page_translations'), 'empty texts are not stored as rows');
    }

    #[DataProvider('pageFieldLimits')]
    public function testPageTextsHaveTheirLimits(string $field, int $max): void
    {
        $version = $this->version('pages', 'page_key', 'farm');
        $this->pages->updatePage('farm', $this->pageInput([$field => str_repeat('a', $max)]), $version); // exactly at the limit: accepted
        $errors = $this->errorsOf(fn () => $this->pages->updatePage('farm', $this->pageInput([$field => str_repeat('a', $max + 1)]), $version + 1));
        self::assertSame([$field => str_replace(['_it', '_en'], '', $field) . '_too_long'], $errors);
    }

    /** @return iterable<string, array{string, int}> */
    public static function pageFieldLimits(): iterable
    {
        foreach (['it', 'en'] as $locale) {
            yield "title $locale" => ["title_$locale", 120];
            yield "intro $locale" => ["intro_$locale", 1000];
            yield "meta title $locale" => ["meta_title_$locale", 120];
            yield "meta description $locale" => ["meta_description_$locale", 300];
        }
    }

    public function testSpacesOnlyCountAsEmptyAndHtmlIsKeptAsPlainText(): void
    {
        $version = $this->version('pages', 'page_key', 'farm');
        $this->pages->updatePage('farm', $this->pageInput(['title_it' => "   \t  ", 'intro_it' => '<b>Ciao</b> <script>alert(1)</script>']), $version);
        $values = $this->pages->page('farm')['values'];
        self::assertSame('', $values['title_it']);
        self::assertSame('<b>Ciao</b> <script>alert(1)</script>', $values['intro_it'], 'the text is stored as typed and escaped when shown');
    }

    public function testPageTextWithBrokenEncodingOrControlCharactersIsHandled(): void
    {
        $version = $this->version('pages', 'page_key', 'farm');
        $errors = $this->errorsOf(fn () => $this->pages->updatePage('farm', $this->pageInput(['title_it' => "Caf\xE9"]), $version));
        self::assertSame(['title_it' => 'invalid_text'], $errors);
        $this->pages->updatePage('farm', $this->pageInput(['title_it' => "Ti\x00to\x07lo"]), $version);
        self::assertSame('Titolo', $this->pages->page('farm')['values']['title_it']);
    }

    public function testTwoPeopleSavingTheSamePageAreWarned(): void
    {
        $version = $this->version('pages', 'page_key', 'farm');
        $this->pages->updatePage('farm', $this->pageInput(['title_it' => 'Primo']), $version);
        $this->expectException(StaleVersionException::class);
        try {
            $this->pages->updatePage('farm', $this->pageInput(['title_it' => 'Secondo']), $version);
        } finally {
            self::assertSame('Primo', $this->pages->page('farm')['values']['title_it'], 'the second save changed nothing');
        }
    }

    public function testAnUnknownPageKeyIsRefused(): void
    {
        self::assertNull($this->pages->page('blog'));
        $this->expectException(StateException::class);
        $this->pages->updatePage('blog', $this->pageInput(), 1);
    }

    public function testTheDraftNoticeBelongsToTheLegalPagesOnly(): void
    {
        $version = $this->version('pages', 'page_key', 'privacy');
        $this->pages->updatePage('privacy', $this->pageInput(['is_draft' => '0']), $version);
        self::assertSame(0, (int) $this->scalar("SELECT is_draft FROM {{pages}} WHERE page_key = 'privacy'"));
        $this->pages->updatePage('farm', $this->pageInput(['is_draft' => '1']), $this->version('pages', 'page_key', 'farm'));
        self::assertSame(0, (int) $this->scalar("SELECT is_draft FROM {{pages}} WHERE page_key = 'farm'"), 'a draft flag on another page is ignored');
    }

    public function testTheHeroPhotoIsForTheHomePage(): void
    {
        $media = $this->fakePhoto();
        $this->pages->updatePage('home', $this->pageInput(['hero_media_id' => (string) $media]), $this->version('pages', 'page_key', 'home'));
        self::assertSame($media, (int) $this->pages->page('home')['hero_media_id']);

        self::assertSame(['hero_media_id' => 'media_not_found'], $this->errorsOf(fn () => $this->pages->updatePage('farm', $this->pageInput(['hero_media_id' => (string) $media]), 1)));
        foreach (['999999', 'abc', '-1', '0', '1 OR 1=1'] as $bad) {
            self::assertSame(['hero_media_id' => 'media_not_found'], $this->errorsOf(fn () => $this->pages->updatePage('home', $this->pageInput(['hero_media_id' => $bad]), $this->version('pages', 'page_key', 'home'))), $bad);
        }
        $this->pages->updatePage('home', $this->pageInput(), $this->version('pages', 'page_key', 'home'));
        self::assertNull($this->pages->page('home')['hero_media_id'], 'an empty choice removes the photo');
    }

    // === Sections ===============================================================

    public function testSectionsAreAddedInOrderAndLogged(): void
    {
        $a = $this->addSection('around', ['title_it' => 'Prima']);
        $b = $this->addSection('around', ['title_it' => 'Seconda']);
        self::assertSame([$a, $b], array_map(static fn (array $s): int => (int) $s['id'], $this->pages->sections('around')));
        self::assertSame([], $this->pages->sections('farm'));
        self::assertSame('created', $this->scalar("SELECT action FROM {{audit_log}} WHERE entity_type = 'page_section' AND entity_id = ?", [$a]));
    }

    public function testOnlyFivePagesTakeSections(): void
    {
        foreach (['home', 'farm', 'around', 'privacy', 'cookies'] as $page) {
            self::assertGreaterThan(0, $this->addSection($page));
        }
        foreach (['contact', 'apartments', 'blog'] as $page) {
            try {
                $this->addSection($page);
                self::fail("$page must not take sections");
            } catch (StateException $e) {
                self::assertSame('page_no_sections', $e->reason);
            }
        }
    }

    public function testThereCanBeAtMostThirtySectionsPerPage(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->addSection('around', ['title_it' => "Sezione $i"]);
        }
        try {
            $this->addSection('around', ['title_it' => 'La trentunesima']);
            self::fail('The 31st section must be refused.');
        } catch (StateException $e) {
            self::assertSame('sections_full', $e->reason);
        }
        self::assertSame(30, $this->countRows('page_sections', "page_key = 'around'"));
        $this->addSection('farm'); // the limit is per page
        $this->pages->deleteSection('around', (int) $this->scalar("SELECT id FROM {{page_sections}} WHERE page_key = 'around' LIMIT 1"));
        $this->addSection('around', ['title_it' => 'Ora ci sta']);
    }

    public function testASectionIsEditedWithItsTranslationsAndTheChangeIsLogged(): void
    {
        $id = $this->addSection('around');
        $version = $this->version('page_sections', 'id', $id);
        $changed = $this->pages->updateSection('around', $id, $this->sectionInput([
            'title_it' => 'Le terme Berzieri', 'body_it' => "Prima riga\nSeconda riga", 'link_text_it' => 'Sito delle terme', 'link_url' => 'https://www.example.test/terme',
            'title_en' => 'The Berzieri spa', 'body_en' => 'Warm water.', 'link_text_en' => 'Spa website',
        ]), $version);
        self::assertTrue($changed);
        $section = $this->pages->section('around', $id);
        self::assertSame('Le terme Berzieri', $section['values']['title_it']);
        self::assertSame('The Berzieri spa', $section['values']['title_en']);
        self::assertSame('https://www.example.test/terme', $section['values']['link_url']);
        self::assertSame($version + 1, (int) $section['row_version']);
        $log = $this->db->query("SELECT * FROM {{audit_log}} WHERE entity_type = 'page_section' AND action = 'updated' ORDER BY id DESC LIMIT 1")->fetch();
        self::assertStringContainsString('Le terme Berzieri', (string) $log['new_values']);
        self::assertStringContainsString('"title_it":"Le terme"', (string) $log['old_values']);

        self::assertFalse($this->pages->updateSection('around', $id, $this->sectionInput([
            'title_it' => 'Le terme Berzieri', 'body_it' => "Prima riga\nSeconda riga", 'link_text_it' => 'Sito delle terme', 'link_url' => 'https://www.example.test/terme',
            'title_en' => 'The Berzieri spa', 'body_en' => 'Warm water.', 'link_text_en' => 'Spa website',
        ]), $version + 1), 'the same values change nothing');
    }

    #[DataProvider('invalidSections')]
    public function testInvalidSectionsAreRefusedWithTheErrorOnTheRightField(array $input, array $expected): void
    {
        $before = $this->countRows('page_sections');
        $errors = $this->errorsOf(fn () => $this->pages->addSection('around', $input));
        foreach ($expected as $field => $code) {
            self::assertSame($code, $errors[$field] ?? null, $field);
        }
        self::assertSame($before, $this->countRows('page_sections'), 'nothing is saved');
    }

    /** @return iterable<string, array{array<string, mixed>, array<string, string>}> */
    public static function invalidSections(): iterable
    {
        $ok = ['title_it' => 'Titolo', 'body_it' => 'Testo', 'is_visible' => '1'];
        yield 'visible without a title' => [['title_it' => '', 'body_it' => 'Testo', 'is_visible' => '1'], ['title_it' => 'section_title_required']];
        yield 'visible with a title of spaces' => [['title_it' => '    ', 'body_it' => 'Testo', 'is_visible' => '1'], ['title_it' => 'section_title_required']];
        yield 'visible without text or photo' => [['title_it' => 'Titolo', 'body_it' => '  ', 'is_visible' => '1'], ['body_it' => 'section_content_required']];
        yield 'visible with nothing' => [['is_visible' => '1'], ['title_it' => 'section_title_required', 'body_it' => 'section_content_required']];
        yield 'title too long' => [['title_it' => str_repeat('a', 121)] + $ok, ['title_it' => 'title_too_long']];
        yield 'english title too long' => [['title_en' => str_repeat('a', 121)] + $ok, ['title_en' => 'title_too_long']];
        yield 'text too long' => [['body_it' => str_repeat('a', 5001)] + $ok, ['body_it' => 'body_too_long']];
        yield 'english text too long' => [['body_en' => str_repeat('a', 5001)] + $ok, ['body_en' => 'body_too_long']];
        yield 'link text too long' => [['link_text_it' => str_repeat('a', 61), 'link_url' => 'https://example.test'] + $ok, ['link_text_it' => 'link_text_too_long']];
        yield 'address without text' => [['link_url' => 'https://example.test'] + $ok, ['link_text_it' => 'link_incomplete']];
        yield 'text without address' => [['link_text_it' => 'Sito'] + $ok, ['link_url' => 'link_incomplete']];
        yield 'english text without address' => [['link_text_en' => 'Site'] + $ok, ['link_text_en' => 'link_incomplete']];
        yield 'http address' => [['link_text_it' => 'Sito', 'link_url' => 'http://example.test'] + $ok, ['link_url' => 'invalid_url']];
        yield 'javascript address' => [['link_text_it' => 'Sito', 'link_url' => 'javascript:alert(1)'] + $ok, ['link_url' => 'invalid_url']];
        yield 'data address' => [['link_text_it' => 'Sito', 'link_url' => 'data:text/html,<script>alert(1)</script>'] + $ok, ['link_url' => 'invalid_url']];
        yield 'address without host' => [['link_text_it' => 'Sito', 'link_url' => 'https://'] + $ok, ['link_url' => 'invalid_url']];
        yield 'address with credentials' => [['link_text_it' => 'Sito', 'link_url' => 'https://user:pw@example.test'] + $ok, ['link_url' => 'invalid_url']];
        yield 'address with a space' => [['link_text_it' => 'Sito', 'link_url' => 'https://exam ple.test'] + $ok, ['link_url' => 'invalid_url']];
        yield 'address too long' => [['link_text_it' => 'Sito', 'link_url' => 'https://example.test/' . str_repeat('a', 500)] + $ok, ['link_url' => 'invalid_url']];
        yield 'photo that does not exist' => [['media_id' => '999999'] + $ok, ['media_id' => 'media_not_found']];
        yield 'photo that is not a number' => [['media_id' => 'abc'] + $ok, ['media_id' => 'media_not_found']];
        yield 'a list instead of a text' => [['title_it' => ['x']] + $ok, ['title_it' => 'invalid_text']];
    }

    public function testAHiddenSectionMayBeIncompleteButAPhotoCanReplaceTheText(): void
    {
        $id = $this->pages->addSection('around', ['title_it' => '', 'is_visible' => '0']);
        self::assertSame(0, (int) $this->pages->section('around', $id)['is_visible']);
        $media = $this->fakePhoto();
        $this->pages->addSection('around', ['title_it' => 'Solo foto', 'media_id' => (string) $media, 'is_visible' => '1']);
        self::assertSame(2, $this->countRows('page_sections'));
    }

    public function testASectionOfAnotherPageIsNeverTouched(): void
    {
        $farm = $this->addSection('farm', ['title_it' => 'Della fattoria']);
        $version = $this->version('page_sections', 'id', $farm);
        $calls = [
            'update' => fn () => $this->pages->updateSection('around', $farm, $this->sectionInput(['title_it' => 'Rubata']), $version),
            'move up' => fn () => $this->pages->move('around', $farm, 'up'),
            'move down' => fn () => $this->pages->move('around', $farm, 'down'),
            'hide' => fn () => $this->pages->setVisible('around', $farm, false),
            'show' => fn () => $this->pages->setVisible('around', $farm, true),
            'delete' => fn () => $this->pages->deleteSection('around', $farm),
        ];
        foreach ($calls as $name => $call) {
            try {
                $call();
                self::fail("$name must not reach a section of another page");
            } catch (StateException $e) {
                self::assertSame('section_not_found', $e->reason, $name);
            }
        }
        self::assertNull($this->pages->section('around', $farm));
        $section = $this->pages->section('farm', $farm);
        self::assertSame('Della fattoria', $section['values']['title_it']);
        self::assertSame(1, (int) $section['is_visible']);
        self::assertSame($version, (int) $section['row_version']);
    }

    public function testSectionsMoveUpAndDownAndTheEdgesDoNothing(): void
    {
        [$a, $b, $c] = [$this->addSection('around', ['title_it' => 'A']), $this->addSection('around', ['title_it' => 'B']), $this->addSection('around', ['title_it' => 'C'])];
        $order = fn (): array => array_map(static fn (array $s): int => (int) $s['id'], $this->pages->sections('around'));
        $this->pages->move('around', $a, 'up');
        $this->pages->move('around', $c, 'down');
        self::assertSame([$a, $b, $c], $order());
        $this->pages->move('around', $a, 'down');
        self::assertSame([$b, $a, $c], $order());
        $this->pages->move('around', $c, 'up');
        self::assertSame([$b, $c, $a], $order());
        self::assertSame(2, $this->countRows('audit_log', "action = 'moved'"));
    }

    public function testShowingAndHidingASection(): void
    {
        $id = $this->addSection('around', ['is_visible' => '0']);
        $version = $this->version('page_sections', 'id', $id);
        $this->pages->setVisible('around', $id, true);
        self::assertSame(1, (int) $this->pages->section('around', $id)['is_visible']);
        self::assertSame($version + 1, $this->version('page_sections', 'id', $id), 'a form opened before is now out of date');
        $this->pages->setVisible('around', $id, false);
        self::assertSame(0, (int) $this->pages->section('around', $id)['is_visible']);
        self::assertSame(['shown', 'hidden'], $this->db->query("SELECT action FROM {{audit_log}} WHERE entity_type = 'page_section' AND action IN ('shown', 'hidden') ORDER BY id")->fetchAll(PDO::FETCH_COLUMN));

        $empty = $this->pages->addSection('around', ['is_visible' => '0']);
        try {
            $this->pages->setVisible('around', $empty, true);
            self::fail('An empty section must not be shown.');
        } catch (ValidationException $e) {
            self::assertSame(['title_it' => 'section_title_required', 'body_it' => 'section_content_required'], $e->errors());
        }
        self::assertSame(0, (int) $this->pages->section('around', $empty)['is_visible']);
    }

    public function testTwoPeopleSavingTheSameSectionAreWarned(): void
    {
        $id = $this->addSection('around');
        $version = $this->version('page_sections', 'id', $id);
        $this->pages->updateSection('around', $id, $this->sectionInput(['title_it' => 'Primo']), $version);
        try {
            $this->pages->updateSection('around', $id, $this->sectionInput(['title_it' => 'Secondo']), $version);
            self::fail('The second save must be refused.');
        } catch (StaleVersionException) {
            self::assertSame('Primo', $this->pages->section('around', $id)['values']['title_it']);
        }
        $this->expectException(StaleVersionException::class);
        $this->pages->updateSection('around', $id, $this->sectionInput(), 0); // no version at all never matches
    }

    public function testDeletingASectionRemovesItsTextsAndIsLogged(): void
    {
        $id = $this->addSection('around', ['title_en' => 'The spa']);
        $this->pages->deleteSection('around', $id);
        self::assertSame(0, $this->countRows('page_sections'));
        self::assertSame(0, $this->countRows('page_section_translations'));
        $log = $this->db->query("SELECT * FROM {{audit_log}} WHERE entity_type = 'page_section' AND action = 'deleted'")->fetch();
        self::assertStringContainsString('Le terme', (string) $log['old_values']);
    }

    // === Photos in use ==========================================================

    public function testAPhotoUsedByAPageOrASectionCannotBeDeleted(): void
    {
        $hero = $this->realPhoto();
        $other = $this->realPhoto();
        $this->pages->updatePage('home', $this->pageInput(['hero_media_id' => (string) $hero]), $this->version('pages', 'page_key', 'home'));
        $this->addSection('around', ['title_it' => 'Le colline', 'media_id' => (string) $other]);

        $media = new MediaService($this->db);
        self::assertSame(['Pagina Home (foto principale)'], $media->usages($hero));
        self::assertSame(['Pagina Dintorni, sezione «Le colline»'], $media->usages($other));
        foreach ([$hero, $other] as $id) {
            try {
                $media->delete($id);
                self::fail('A photo in use must not be deleted.');
            } catch (MediaException $e) {
                self::assertSame('in_use', $e->reason());
            }
            self::assertSame(1, $this->countRows('media', "id = {$id}"));
        }

        $this->pages->updatePage('home', $this->pageInput(), $this->version('pages', 'page_key', 'home'));
        $media->delete($hero);
        $this->pages->deleteSection('around', (int) $this->scalar('SELECT id FROM {{page_sections}} LIMIT 1'));
        $media->delete($other);
        self::assertSame(0, $this->countRows('media'));
    }

    // === What the site reads ====================================================

    public function testWithNothingWrittenThePublicReadIsEmpty(): void
    {
        foreach (['home', 'farm', 'apartments', 'around', 'contact', 'privacy', 'cookies'] as $page) {
            foreach (['it', 'en'] as $locale) {
                $read = $this->content->load($page, $locale);
                self::assertSame(['', '', '', ''], [$read['title'], $read['intro'], $read['meta_title'], $read['meta_description']], "$page $locale");
                self::assertSame([], $read['sections']);
                self::assertNull($read['hero']);
                self::assertFalse($read['pending']);
                self::assertSame(in_array($page, ['privacy', 'cookies'], true), $read['draft'], $page);
            }
        }
        self::assertSame(['title' => '', 'intro' => '', 'meta_title' => '', 'meta_description' => '', 'draft' => false, 'hero' => null, 'sections' => [], 'pending' => false], $this->content->load('blog', 'it'));
    }

    public function testHiddenSectionsAreNeverRead(): void
    {
        $this->addSection('around', ['title_it' => 'Visibile']);
        $this->addSection('around', ['title_it' => 'Segreta', 'body_it' => 'Testo riservato', 'is_visible' => '0']);
        $read = $this->content->load('around', 'it');
        self::assertSame(['Visibile'], array_column($read['sections'], 'title'));
        self::assertStringNotContainsString('Segreta', json_encode($read, JSON_UNESCAPED_UNICODE));
        self::assertStringNotContainsString('riservato', json_encode($read, JSON_UNESCAPED_UNICODE));
    }

    public function testEnglishShowsOnlyTheSectionsThatAreCompleteInEnglish(): void
    {
        $this->addSection('around', ['title_it' => 'Completa', 'body_it' => 'Testo', 'link_text_it' => 'Sito', 'link_url' => 'https://example.test', 'title_en' => 'Complete', 'body_en' => 'Text', 'link_text_en' => 'Site']);
        $this->addSection('around', ['title_it' => 'Senza testo inglese', 'body_it' => 'Testo', 'title_en' => 'No English text']);
        $this->addSection('around', ['title_it' => 'Senza titolo inglese', 'body_it' => 'Testo', 'body_en' => 'Text']);
        $this->addSection('around', ['title_it' => 'Senza link inglese', 'body_it' => 'Testo', 'link_text_it' => 'Sito', 'link_url' => 'https://example.test', 'title_en' => 'T', 'body_en' => 'B']);
        $media = $this->fakePhoto();
        $this->addSection('around', ['title_it' => 'Solo foto', 'body_it' => '', 'media_id' => (string) $media, 'title_en' => 'Photo only']); // no Italian text: none needed in English

        self::assertSame(['Completa', 'Senza testo inglese', 'Senza titolo inglese', 'Senza link inglese', 'Solo foto'], array_column($this->content->load('around', 'it')['sections'], 'title'));
        $english = $this->content->load('around', 'en');
        self::assertSame(['Complete', 'Photo only'], array_column($english['sections'], 'title'));
        self::assertSame('Site', $english['sections'][0]['link_text']);
        self::assertSame('https://example.test', $english['sections'][0]['link_url']);
        self::assertFalse($english['pending']);
    }

    public function testEnglishWithNoCompleteSectionIsPendingButOnlyWhenThereIsSomethingToTranslate(): void
    {
        self::assertFalse($this->content->load('around', 'en')['pending'], 'no section at all: the usual placeholder, not "in preparation"');
        $this->addSection('around');
        $english = $this->content->load('around', 'en');
        self::assertSame([], $english['sections']);
        self::assertTrue($english['pending']);
        self::assertFalse($this->content->load('around', 'it')['pending']);
        $this->addSection('farm', ['is_visible' => '0']);
        self::assertFalse($this->content->load('farm', 'en')['pending'], 'a hidden section is not something to translate');
    }

    public function testALinkNeedsBothItsTextAndItsAddressToBeRead(): void
    {
        $this->addSection('around', ['link_text_it' => 'Sito', 'link_url' => 'https://example.test']);
        $this->db->exec("UPDATE {{page_sections}} SET link_url = NULL");
        $section = $this->content->load('around', 'it')['sections'][0];
        self::assertSame(['', ''], [$section['link_text'], $section['link_url']]);
    }

    public function testASectionWithoutAnItalianTitleIsNeverShown(): void
    {
        $id = $this->addSection('around');
        $this->db->exec("UPDATE {{page_section_translations}} SET title = NULL WHERE section_id = {$id}");
        self::assertSame([], $this->content->load('around', 'it')['sections']);
    }

    public function testThePhotoOfASectionAppearsOnlyWhileItsFilesExist(): void
    {
        $withFiles = $this->realPhoto();
        $withoutFiles = $this->fakePhoto(7);
        $this->addSection('around', ['title_it' => 'Con file', 'media_id' => (string) $withFiles]);
        $this->addSection('around', ['title_it' => 'Senza file', 'media_id' => (string) $withoutFiles]);
        $this->pages->updatePage('home', $this->pageInput(['hero_media_id' => (string) $withoutFiles]), $this->version('pages', 'page_key', 'home'));

        $sections = $this->content->load('around', 'it')['sections'];
        self::assertSame($withFiles, (int) $sections[0]['media']['id']);
        self::assertNull($sections[1]['media'], 'missing files: the section is shown without the picture');
        self::assertNull($this->content->load('home', 'it')['hero']);
        self::assertSame('Senza file', $sections[1]['title']);
    }

    public function testReadingAPageCostsThreeQueriesWhateverTheNumberOfSectionsAndPhotos(): void
    {
        $this->content->load('around', 'it'); // warm up
        $count = function (): int {
            $before = $this->questions();
            $this->content->load('around', 'en');
            return $this->questions() - $before - 1; // minus the SHOW STATUS itself
        };
        $empty = $count();
        for ($i = 1; $i <= 12; $i++) {
            $this->addSection('around', ['title_it' => "S$i", 'title_en' => "E$i", 'body_en' => 'x', 'media_id' => (string) $this->fakePhoto($i)]);
        }
        self::assertLessThanOrEqual(3, $empty);
        self::assertSame(3, $count());
    }

    // === Text format ============================================================

    public function testLongTextBecomesParagraphsAndLists(): void
    {
        self::assertSame([], ContentText::blocks(''));
        self::assertSame([], ContentText::blocks("  \n\n \r\n "));
        self::assertSame([['type' => 'p', 'lines' => ['Uno']]], ContentText::blocks('Uno'));
        self::assertSame(
            [['type' => 'p', 'lines' => ['Prima', 'a capo']], ['type' => 'p', 'lines' => ['Seconda']]],
            ContentText::blocks("Prima\r\na capo\r\n\r\n\r\n\r\nSeconda")
        );
        self::assertSame(
            [['type' => 'p', 'lines' => ['Cosa c\'è:']], ['type' => 'ul', 'lines' => ['terme', 'castelli']]],
            ContentText::blocks("Cosa c'è:\n\n- terme\n- castelli")
        );
        self::assertSame([['type' => 'p', 'lines' => ['Intro', '- una voce']]], ContentText::blocks("Intro\n- una voce"), 'a list needs EVERY line to start with "- "');
        self::assertSame([['type' => 'p', 'lines' => ['-', '-']]], ContentText::blocks("-\n- "), 'an empty item is not a list');
        self::assertSame([['type' => 'p', 'lines' => ['<b>x</b> <script>y</script>']]], ContentText::blocks('<b>x</b> <script>y</script>'), 'no markup is interpreted here');
    }
}
