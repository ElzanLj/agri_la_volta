<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Site\SettingsCache;
use LaVolta\Site\SiteSettings;
use LaVolta\Support\Paths;
use LaVolta\Tests\Support\Http\PageEditingHttpTestCase;

/**
 * "wp lavolta import legacy", on a stand-in for the database of the old site: the tables of the old names, without the
 * prefix of the plugin, inside the test database. All texts and numbers are FICTITIOUS.
 */
final class LegacyImportTest extends PageEditingHttpTestCase
{
    private const OLD = ['pages', 'page_translations', 'page_sections', 'page_section_translations', 'site_settings'];
    private const DATABASE = 'agriturismo_wp_http_test';

    /** @var array<string, mixed> */
    private array $settings = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings = $this->row('SELECT * FROM {{site_settings}} WHERE id = 1');
        $this->db->exec("UPDATE {{site_settings}} SET phone_mobile = NULL, phone_landline = '000 111', notice_active = 0, notice_text_it = NULL");
        foreach (self::OLD as $table) {
            $this->db->exec("DROP TABLE IF EXISTS `$table`");
            $this->db->exec("CREATE TABLE `$table` LIKE {{{$table}}}");
            $this->db->exec("INSERT INTO `$table` SELECT * FROM {{{$table}}}");
        }
    }

    protected function tearDown(): void
    {
        foreach (self::OLD as $table) {
            $this->db->exec("DROP TABLE IF EXISTS `$table`");
        }
        $row = $this->settings;
        unset($row['id']);
        $set = implode(', ', array_map(static fn (string $c): string => "`$c` = ?", array_keys($row)));
        $this->db->prepare("UPDATE {{site_settings}} SET $set WHERE id = 1")->execute(array_values($row));
        // The command wrote the cache the public pages read.
        Paths::useStorage('/var/www/html/wp-content/lavolta-storage');
        SettingsCache::delete();
        Paths::useStorage(null);
        SiteSettings::forget();
        parent::tearDown();
    }

    private function changeTheOldSite(): void
    {
        $this->db->exec("UPDATE site_settings SET phone_mobile = '333 000', phone_landline = '999 999', notice_active = 1, notice_text_it = 'Avviso di prova'");
        // The first section of "Dintorni" shown under a new title, and an introduction.
        $this->db->exec("UPDATE page_sections SET is_visible = 1 WHERE page_key = 'around' AND sort_order = 10");
        $this->db->exec("UPDATE page_section_translations SET title = 'Titolo del vecchio sito', body = 'Testo del vecchio sito' WHERE locale = 'it' AND section_id =
            (SELECT id FROM page_sections WHERE sort_order = 10 AND page_key = 'around')");
        $this->db->exec("UPDATE page_translations SET intro = 'Introduzione del vecchio sito' WHERE locale = 'it' AND page_key = 'around'");
        $this->db->exec("UPDATE page_translations SET intro = 'Scritta nel vecchio sito' WHERE locale = 'it' AND page_key = 'farm'");
    }

    private function import(string ...$options): string
    {
        [$code, $output] = $this->wpResult('lavolta', 'import', 'legacy', '--database=' . self::DATABASE, ...$options);
        self::assertSame(0, $code, $output);
        return $output;
    }

    public function testTheDryRunNamesWhatDiffersAndWritesNothing(): void
    {
        $this->changeTheOldSite();
        $this->setPage('farm', 'it', ['post_excerpt' => 'Scritta qui']);
        $before = $this->snapshot();

        $output = $this->import('--dry-run');
        self::assertStringContainsString('around|it: da importare introduzione, sezioni.', $output);
        self::assertStringContainsString('farm|it: già modificato qui, resta com\'è: introduzione.', $output);
        self::assertStringContainsString('da importare phone_mobile, notice_active, notice_text_it.', $output);
        self::assertStringContainsString('restano com\'erano: phone_landline.', $output);
        foreach (['333 000', '999 999', 'Avviso di prova', 'vecchio sito'] as $value) {
            self::assertStringNotContainsString($value, $output, 'names of fields, never values');
        }
        $this->assertDatabaseUnchanged($before, 'a dry run writes nothing');
    }

    public function testApplyWritesOnlyWhatWasStillAsInstalled(): void
    {
        $this->changeTheOldSite();
        $this->setPage('farm', 'it', ['post_excerpt' => 'Scritta qui']);

        $this->import('--apply');
        SiteSettings::forget();
        $page = $this->visit('/dintorni');
        self::assertStringContainsString('<p class="lead">Introduzione del vecchio sito</p>', $page);
        self::assertStringContainsString('>Titolo del vecchio sito</h2>', $page);
        self::assertStringContainsString('<p class="lead">Scritta qui</p>', $this->visit('/agriturismo'));
        $settings = $this->row('SELECT * FROM {{site_settings}} WHERE id = 1');
        self::assertSame(['333 000', '000 111', 'Avviso di prova'], [$settings['phone_mobile'], $settings['phone_landline'], $settings['notice_text_it']]);

        // Again: nothing left to take, what was kept stays kept.
        $output = $this->import('--apply');
        self::assertStringNotContainsString('da importare', $output);
    }

    public function testADatabaseNameWithOtherCharactersIsRefused(): void
    {
        [$code] = $this->wpResult('lavolta', 'import', 'legacy', '--database=a`;DROP TABLE x;--');
        self::assertNotSame(0, $code);
    }
}
