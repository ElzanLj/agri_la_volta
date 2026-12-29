<?php

declare(strict_types=1);

namespace LaVolta\Tests\Support;

use LaVolta\App;
use LaVolta\Service\BookingService;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Base class for tests that use the (dedicated) test database. Every test starts from
 * the seeded apartments with no requests, bookings, blocks or audit rows.
 */
abstract class DatabaseTestCase extends TestCase
{
    /** Fixed "today" for the public-request date rules. */
    protected const TODAY = '2027-01-10';

    /** The catalogue that migration 0011 inserts (inactive): [Italian, English]. */
    protected const SEEDED_AMENITIES = [
        ['Piscina', 'Swimming pool'], ['Posto auto', 'Parking'], ['Terrazzo o portico', 'Terrace or porch'], ['Televisione', 'TV'],
        ['Barbecue', 'Barbecue'], ['Animali ammessi', 'Pets allowed'], ['Ricarica auto elettriche', 'Electric car charging'],
    ];

    protected PDO $db;
    protected BookingService $service;

    protected function setUp(): void
    {
        [$storage, $public] = $this->mediaRoots();
        foreach ([$storage, $public] as $dir) {
            if ($dir !== null && !is_dir($dir)) {
                mkdir($dir, 0775, true);
            }
        }
        \LaVolta\Media\MediaPaths::override($storage, $public);
        $this->db = App::current()->db();
        $this->resetDatabase();
        $this->service = new BookingService($this->db, null, static fn (): string => self::TODAY);
    }

    /**
     * Where the photo files of a test go: private temporary folders, so the tests never touch real photographs.
     * [master folder, variants folder]; null = the real folder (HTTP tests share the public folder with the test server).
     *
     * @return array{0: ?string, 1: ?string}
     */
    protected function mediaRoots(): array
    {
        static $base = null;
        if ($base === null) {
            $base = sys_get_temp_dir() . '/lavolta-test-media-' . getmypid();
            register_shutdown_function(static fn () => \LaVolta\Service\MediaService::removeDir($base));
        }
        return [$base . '/storage', $base . '/public'];
    }

    protected function tearDown(): void
    {
        \LaVolta\Media\MediaPaths::override(null, null);
    }

    /** Empties all booking data and restores the apartments to their seeded state. */
    protected function resetDatabase(): void
    {
        foreach (['email_outbox', 'contact_messages', 'audit_log', 'bookings', 'booking_requests', 'availability_blocks', 'seasonal_rates', 'pricing_rules', 'rate_limit_hits'] as $table) {
            $this->db->exec("DELETE FROM {{{$table}}}");
        }
        // Apartment galleries and amenities (prompt 20): assignments first (they reference the media rows below), then the
        // catalogue back to the seed of migration 0011 (seven INACTIVE entries of the old site).
        $this->db->exec('DELETE FROM {{apartment_photos}}');
        // Pages (prompt 21): sections and texts away, the seven pages back to the seed of migration 0012 (the draft notice ON for the
        // two legal pages). They reference the media rows below with RESTRICT, so they go first.
        $this->db->exec('DELETE FROM {{page_sections}}');
        $this->db->exec('DELETE FROM {{page_translations}}');
        $this->db->exec("UPDATE {{pages}} SET hero_media_id = NULL, row_version = 1, is_draft = (page_key IN ('privacy', 'cookies'))");
        $this->db->exec('DELETE FROM {{apartment_amenities}}');
        $this->db->exec('DELETE FROM {{amenities}}');
        $this->db->exec('ALTER TABLE {{amenities}} AUTO_INCREMENT = 1');
        foreach (self::SEEDED_AMENITIES as $i => [$nameIt, $nameEn]) {
            $this->db->prepare('INSERT INTO {{amenities}} (name_it, name_en, is_active, sort_order) VALUES (?, ?, 0, ?)')->execute([$nameIt, $nameEn, ($i + 1) * 10]);
        }
        // Photo library: the files of every row, the scratch folders, then the rows.
        foreach ($this->db->query('SELECT file_key, variant_widths, has_webp FROM {{media}}')->fetchAll() as $row) {
            foreach (\LaVolta\Service\MediaService::variantFiles($row) as $file) {
                @unlink($file);
            }
            @unlink(\LaVolta\Media\MediaPaths::master($row['file_key']));
        }
        \LaVolta\Service\MediaService::removeDir(\LaVolta\Media\MediaPaths::scratchRoot());
        // Private temporary roots are emptied completely (a test may have written files that have no row); the real
        // public folder is never wiped: it may hold the photos of the local development site.
        foreach ([\LaVolta\Media\MediaPaths::storageRoot(), \LaVolta\Media\MediaPaths::publicRoot()] as $root) {
            if (str_starts_with($root, sys_get_temp_dir() . '/lavolta-test-media-')) {
                \LaVolta\Service\MediaService::removeDir($root);
                mkdir($root, 0775, true);
            }
        }
        $this->db->exec('DELETE FROM {{videos}}');
        $this->db->exec('DELETE FROM {{media}}');
        // Site settings: the single row back to empty (migration 0009), and no leftover cache file from another test.
        $this->db->exec('DELETE FROM {{site_settings}}');
        $this->db->exec('INSERT INTO {{site_settings}} (id) VALUES (1)');
        \LaVolta\Site\SettingsCache::delete();
        \LaVolta\Site\SiteSettings::forget();
        // Back to the seeded state (migration 0002): every field the admin can edit is restored.
        $this->db->exec('DELETE FROM {{apartment_translations}}');
        $this->db->exec(
            "UPDATE {{apartments}} SET name = CONCAT(UPPER(LEFT(slug, 1)), SUBSTRING(slug, 2)), is_active = 1, accepts_online_requests = 1,
                    management_mode = 'direct', managing_agency = NULL, max_guests = NULL, max_children = NULL, max_pets = NULL,
                    bedrooms = NULL, beds = NULL, check_in_from = NULL, check_in_until = NULL, check_out_until = NULL,
                    indicative_price_cents = NULL, floor = NULL, step_free = NULL, min_guests_enabled = 0, min_guests = NULL, row_version = 1, sort_order = FIELD(slug, 'margherita', 'girasole', 'rosa', 'mimosa', 'ciclamino', 'viola')"
        );
    }

    protected function apartmentId(string $slug = 'margherita'): int
    {
        $stmt = $this->db->prepare('SELECT id FROM {{apartments}} WHERE slug = ?');
        $stmt->execute([$slug]);
        return (int) $stmt->fetchColumn();
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    protected function requestInput(string $checkIn, string $checkOut, array $overrides = []): array
    {
        return $overrides + [
            'apartment_id' => $this->apartmentId(),
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'adults' => 2,
            'children' => 0,
            'pets' => 0,
            'first_name' => 'Mario',
            'last_name' => 'Rossi',
            'email' => 'mario.rossi@example.com',
            'phone' => '+39 333 1234567',
            'notes' => '',
            'locale' => 'it',
            'privacy_accepted' => true,
        ];
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    protected function manualInput(string $checkIn, string $checkOut, array $overrides = []): array
    {
        return $overrides + [
            'apartment_id' => $this->apartmentId(),
            'check_in' => $checkIn,
            'check_out' => $checkOut,
            'adults' => 2,
            'origin' => 'phone',
            'guest_name' => 'Cliente Telefono',
        ];
    }

    /** Creates a confirmed manual booking and returns its id. */
    protected function book(string $checkIn, string $checkOut, string $slug = 'margherita'): int
    {
        return $this->service->createManualBooking($this->manualInput($checkIn, $checkOut, ['apartment_id' => $this->apartmentId($slug)]));
    }

    /** Number of overlapping pairs among confirmed bookings of the same apartment, plus bookings overlapping blocks. */
    protected function overlapViolations(): int
    {
        return Invariants::overlapViolations($this->db);
    }

    /** @return array<string, mixed>|false */
    protected function row(string $sql, array $params = []): array|false
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetch();
    }

    protected function scalar(string $sql, array $params = []): mixed
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }
}
