<?php

declare(strict_types=1);

namespace LaVolta\Tests\Support\Http;

use LaVolta\Service\SiteSettingsService;
use LaVolta\Site\Routes;
use LaVolta\Site\SettingsCache;
use LaVolta\Site\SiteSettings;
use LaVolta\Support\Paths;

/**
 * Tests of the public site. Apartments, page texts, catalogue and settings (with their cache file) go back to
 * what they were after each test.
 */
abstract class PublicSiteHttpTestCase extends HttpTestCase
{
    use PageFixtures;

    private const STORAGE = '/var/www/html/wp-content/lavolta-storage';

    /** LAVOLTA_SECRET of the test site (docker-compose.yml): fictitious, it signs the tokens of the public forms. */
    protected const TEST_SECRET = 'fictitious-public-form-secret-for-tests-only';

    protected const INFO_PAGES = ['home', 'farm', 'apartments', 'around', 'contact', 'privacy', 'cookies', 'request'];
    protected const SLUGS = ['margherita', 'girasole', 'rosa', 'mimosa', 'ciclamino', 'viola'];

    /** parents before children */
    private const TABLES = [
        'amenities', 'apartment_translations', 'apartment_amenities',
        'pages', 'page_translations', 'page_sections', 'page_section_translations',
    ];

    /** @var array<string, list<array<string, mixed>>> */
    private array $kept = [];

    protected function setUp(): void
    {
        parent::setUp();
        Paths::useStorage(self::STORAGE);
        foreach (['apartments', 'site_settings', ...self::TABLES] as $table) {
            $this->kept[$table] = $this->db->query("SELECT * FROM {{{$table}}}")->fetchAll();
        }
        $this->keepPages();
        $this->forgetSettings();
    }

    protected function tearDown(): void
    {
        foreach (['apartments', 'site_settings'] as $table) {
            foreach ($this->kept[$table] as $row) {
                $id = $row['id'];
                unset($row['id']);
                $set = implode(', ', array_map(static fn (string $c): string => "`$c` = ?", array_keys($row)));
                $this->db->prepare("UPDATE {{{$table}}} SET $set WHERE id = ?")->execute([...array_values($row), $id]);
            }
        }
        foreach (array_reverse(self::TABLES) as $table) {
            $this->db->exec("DELETE FROM {{{$table}}}");
        }
        foreach (self::TABLES as $table) {
            foreach ($this->kept[$table] as $row) {
                $columns = '`' . implode('`, `', array_keys($row)) . '`';
                $marks = implode(', ', array_fill(0, count($row), '?'));
                $this->db->prepare("INSERT INTO {{{$table}}} ($columns) VALUES ($marks)")->execute(array_values($row));
            }
        }
        $this->restorePages();
        $this->forgetSettings();
        Paths::useStorage(null);
        parent::tearDown();
    }

    private function forgetSettings(): void
    {
        SettingsCache::delete();
        SiteSettings::forget();
    }

    /**
     * A token of the public forms as the site would have issued it $secondsAgo seconds ago. The default is old
     * enough for the minimum filling time; 0 gives a "too fast" one, more than 7200 an expired one.
     */
    protected static function formToken(int $secondsAgo = 100, ?string $secret = null): string
    {
        $time = (string) (time() - $secondsAgo);
        return $time . '.' . hash_hmac('sha256', 'public-enquiry|' . $time, $secret ?? self::TEST_SECRET);
    }

    /** @param array<string, string> $params */
    protected static function path(string $key, string $locale = 'it', array $params = []): string
    {
        return Routes::path($key, $locale, $params);
    }

    protected function apartmentId(string $slug): int
    {
        return (int) $this->scalar('SELECT id FROM {{apartments}} WHERE slug = ?', [$slug]);
    }

    /** @param array<string, string> $over saved as the admin does, everything else empty */
    protected function saveSettings(array $over): void
    {
        $service = new SiteSettingsService($this->db);
        $service->save($over + array_fill_keys(SiteSettings::FIELDS, '') + ['notice_active' => '0'], $service->load()['version']);
        SiteSettings::forget();
    }

    /** From now on the connection of the plugin is refused (the one of WordPress is not). */
    protected function refuseTheDatabaseOfThePlugin(): void
    {
        $this->db->exec("INSERT INTO {{_}}options (option_name, option_value, autoload) VALUES ('lavolta_test_refuse_db', '1', 'no')");
    }

    protected function body(string $path): string
    {
        $response = $this->client()->get($path);
        self::assertSame(200, $response->status, $path);
        return $response->body;
    }

    protected function mainOf(string $path): string
    {
        self::assertSame(1, preg_match('#<main.*</main>#s', $this->body($path), $m), $path);
        return $m[0];
    }
}
