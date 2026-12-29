<?php

declare(strict_types=1);

namespace LaVolta\Tests\Integration;

use LaVolta\Domain\ValidationException;
use LaVolta\Service\MediaService;
use LaVolta\Service\SiteSettingsService;
use LaVolta\Site\SettingsCache;
use LaVolta\Site\SiteSettings;
use LaVolta\Tests\Support\DatabaseTestCase;

/** Migration 0004: national identification code, mark of the footer and picture of the map. */
final class SiteSettingsV2Test extends DatabaseTestCase
{
    private SiteSettingsService $settings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settings = new SiteSettingsService($this->db, '39');
    }

    protected function tearDown(): void
    {
        $this->db->exec('UPDATE {{site_settings}} SET footer_mark_media_id = NULL, map_media_id = NULL');
        SettingsCache::delete();
        SiteSettings::forget();
        parent::tearDown();
    }

    /** @param array<string, string> $over */
    private function save(array $over): void
    {
        $this->settings->save($over + array_fill_keys(SiteSettings::FIELDS, '') + ['notice_active' => '0'], $this->settings->load()['version']);
    }

    private function photo(): int
    {
        $this->db->prepare("INSERT INTO {{media}} (file_key, width, height, source_type, variant_widths, bytes_total, content_hash, alt_it, provenance_declared) VALUES (?, 100, 100, 'jpeg', '100', 100, ?, 'Targa', 1)")
            ->execute([bin2hex(random_bytes(16)), hash('sha256', random_bytes(8))]);
        return (int) $this->db->lastInsertId();
    }

    public function testTheCodeAndTheTwoPhotographsAreSaved(): void
    {
        $mark = $this->photo();
        $map = $this->photo();
        $this->save(['cin_code' => 'IT000000X0XXXXXXXX', 'footer_mark_media_id' => (string) $mark, 'map_media_id' => (string) $map]);

        $values = $this->settings->load()['values'];
        self::assertSame('IT000000X0XXXXXXXX', $values['cin_code']);
        self::assertSame((string) $mark, (string) $values['footer_mark_media_id']);
        self::assertSame((string) $map, (string) $values['map_media_id']);
        self::assertContains('Impostazioni: marchio nel piè di pagina', (new MediaService($this->db))->usages($mark));
        self::assertContains('Impostazioni: immagine della mappa', (new MediaService($this->db))->usages($map));

        $this->save([]);
        self::assertSame('', (string) $this->settings->load()['values']['footer_mark_media_id']);
    }

    public function testAPhotographThatDoesNotExistAndATooLongCodeAreRefused(): void
    {
        foreach ([['footer_mark_media_id' => '999999'], ['map_media_id' => 'abc'], ['cin_code' => str_repeat('A', 31)]] as $over) {
            try {
                $this->save($over);
                self::fail('refused: ' . array_key_first($over));
            } catch (ValidationException $e) {
                self::assertArrayHasKey(array_key_first($over), $e->errors());
            }
        }
    }
}
