<?php

declare(strict_types=1);

namespace LaVolta\Tests\Support\Http;

use LaVolta\Service\SiteSettingsService;
use LaVolta\Site\SettingsCache;
use LaVolta\Site\SiteSettings;
use LaVolta\Support\Paths;

/**
 * Tests of the settings screen: the single row of the settings and the cache file of the test site go back to what
 * they were after each test. The service used here writes the cache of the site, not one inside the plugin.
 */
abstract class SettingsHttpTestCase extends SiteHttpTestCase
{
    protected const SETTINGS = 'lavolta-impostazioni';
    protected const SIMULATOR = 'lavolta-simulatore';
    protected const STORAGE = '/var/www/html/wp-content/lavolta-storage';
    protected const CACHE = self::STORAGE . '/cache/settings.php';

    /** @var array<string, mixed> */
    private array $settingsRow = [];

    protected function setUp(): void
    {
        parent::setUp();
        Paths::useStorage(self::STORAGE);
        $this->settingsRow = $this->row('SELECT * FROM {{site_settings}} WHERE id = 1');
        $this->removeCache();
    }

    protected function tearDown(): void
    {
        $row = $this->settingsRow;
        unset($row['id']);
        $set = implode(', ', array_map(static fn (string $c): string => "`$c` = ?", array_keys($row)));
        $this->db->prepare("UPDATE {{site_settings}} SET $set WHERE id = 1")->execute(array_values($row));
        $this->removeCache();
        SettingsCache::delete();
        SiteSettings::forget();
        Paths::useStorage(null);
        parent::tearDown();
    }

    /** The cache file, or the folder a test put in its place to make the writing fail. */
    private function removeCache(): void
    {
        if (is_dir(self::CACHE)) {
            array_map('unlink', glob(self::CACHE . '/*') ?: []);
            rmdir(self::CACHE);
        } elseif (is_file(self::CACHE)) {
            unlink(self::CACHE);
        }
    }

    /** @param array<string, string> $over saved through the service, everything else empty */
    protected function saveSettings(array $over): void
    {
        $service = new SiteSettingsService($this->db);
        $service->save($over + array_fill_keys(SiteSettings::FIELDS, '') + ['notice_active' => '0'], $service->load()['version']);
    }

    /** @return array{values: array<string, string>, version: int} */
    protected function stored(): array
    {
        return (new SiteSettingsService($this->db))->load();
    }

    /** @return array{action: string, fields: array<string, mixed>} */
    protected function settingsForm(): array
    {
        return $this->browserForm(self::adminPath(self::SETTINGS), 'settings_save');
    }

    /** Opens the form and sends it back with these changes, like a browser. @param array<string, mixed> $over */
    protected function submitSettings(array $over = []): HttpResponse
    {
        return $this->sendForm($this->settingsForm(), $over);
    }
}
