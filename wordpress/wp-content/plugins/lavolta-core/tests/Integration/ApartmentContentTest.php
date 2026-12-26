<?php

declare(strict_types=1);

namespace LaVolta\Tests\Integration;

use LaVolta\Domain\ConsequencesException;
use LaVolta\Domain\InUseException;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\StateException;
use LaVolta\Domain\ValidationException;
use LaVolta\Media\MediaException;
use LaVolta\Media\MediaPaths;
use LaVolta\Service\AmenityService;
use LaVolta\Service\ApartmentAdminService;
use LaVolta\Service\ApartmentGalleryService;
use LaVolta\Service\MediaService;
use LaVolta\Site\ApartmentContent;
use PDO;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use LaVolta\Tests\Support\DatabaseTestCase;
use LaVolta\Tests\Support\ImageFixtures;

/** Prompt 20: galleries, amenities and details of the apartments, against the test database. */
final class ApartmentContentTest extends DatabaseTestCase
{
    private ImageFixtures $fx;
    private ApartmentGalleryService $gallery;
    private AmenityService $amenities;
    private ApartmentAdminService $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fx = new ImageFixtures();
        $this->gallery = new ApartmentGalleryService($this->db);
        $this->amenities = new AmenityService($this->db);
        $this->admin = new ApartmentAdminService($this->db, static fn (): string => self::TODAY);
    }

    // === Helpers ================================================================

    private function photo(string $alt = 'Soggiorno con camino acceso', ?string $altEn = null): int
    {
        static $n = 0;
        $n++;
        $result = (new MediaService($this->db))->upload(
            ['name' => 'p.jpg', 'tmp_name' => $this->fx->jpeg(700 + $n, 500, "p{$n}.jpg"), 'error' => 0, 'size' => 1],
            ['alt_it' => $alt, 'alt_en' => $altEn ?? '', 'credit' => '', 'provenance' => '1'],
        );
        return $result['id'];
    }

    /** A media row without files (cheap): enough for the gallery rules. */
    private function fakePhoto(int $n): int
    {
        $this->db->prepare(
            "INSERT INTO {{media}} (file_key, width, height, source_type, variant_widths, has_webp, bytes_total, content_hash, alt_it, provenance_declared)
             VALUES (?, 100, 100, 'jpeg', '100', 0, 1, ?, 'Foto di prova per il limite', 1)"
        )->execute([sprintf('%032x', $n), sprintf('%064x', $n)]);
        return (int) $this->db->lastInsertId();
    }

    /** @return list<int> media ids in gallery order */
    private function order(int $apartmentId): array
    {
        return array_map(static fn (array $r): int => (int) $r['id'], $this->gallery->gallery($apartmentId));
    }

    /** @return array<string, mixed> everything the admin form sends for an apartment, with changes */
    private function form(string $slug = 'margherita', array $over = []): array
    {
        $row = $this->row('SELECT * FROM {{apartments}} WHERE slug = ?', [$slug]);
        return $over + [
            'name' => $row['name'], 'is_active' => '1', 'accepts_online_requests' => '1', 'management_mode' => 'direct',
            'max_guests' => (string) ($row['max_guests'] ?? ''), 'sort_order' => (string) $row['sort_order'],
        ];
    }

    private function amenityId(string $name): int
    {
        return (int) $this->scalar('SELECT id FROM {{amenities}} WHERE name_it = ?', [$name]);
    }

    private function version(string $slug = 'margherita'): int
    {
        return (int) $this->scalar('SELECT row_version FROM {{apartments}} WHERE slug = ?', [$slug]);
    }

    private function countRows(string $sql): int
    {
        return (int) $this->scalar($sql);
    }

    // === Gallery ================================================================

    public function testPhotosAreAddedInOrderAndTheFirstIsTheCover(): void
    {
        $apartment = $this->apartmentId();
        [$a, $b, $c] = [$this->photo('Prima foto della casa'), $this->photo('Seconda foto della casa'), $this->photo('Terza foto della casa')];
        foreach ([$a, $b, $c] as $id) {
            $this->gallery->add($apartment, $id);
        }
        self::assertSame([$a, $b, $c], $this->order($apartment));
        self::assertSame(3, $this->countRows("SELECT COUNT(*) FROM {{audit_log}} WHERE action = 'photo_added'"));
    }

    public function testPhotosAreMovedUpAndDownAndEdgesDoNothing(): void
    {
        $apartment = $this->apartmentId();
        [$a, $b, $c] = [$this->photo('Prima foto della casa'), $this->photo('Seconda foto della casa'), $this->photo('Terza foto della casa')];
        foreach ([$a, $b, $c] as $id) {
            $this->gallery->add($apartment, $id);
        }
        $entry = static fn (array $rows, int $mediaId): int => (int) array_values(array_filter($rows, static fn (array $r): bool => (int) $r['id'] === $mediaId))[0]['entry_id'];

        $this->gallery->move($apartment, $entry($this->gallery->gallery($apartment), $c), 'up');
        self::assertSame([$a, $c, $b], $this->order($apartment));
        $this->gallery->move($apartment, $entry($this->gallery->gallery($apartment), $c), 'up');
        self::assertSame([$c, $a, $b], $this->order($apartment), 'now the cover is the former third photo');
        $this->gallery->move($apartment, $entry($this->gallery->gallery($apartment), $c), 'up');
        self::assertSame([$c, $a, $b], $this->order($apartment), 'the first one cannot go up');
        $this->gallery->move($apartment, $entry($this->gallery->gallery($apartment), $b), 'down');
        self::assertSame([$c, $a, $b], $this->order($apartment), 'the last one cannot go down');
        $this->gallery->move($apartment, $entry($this->gallery->gallery($apartment), $c), 'down');
        self::assertSame([$a, $c, $b], $this->order($apartment));
    }

    public function testRemovingFromTheGalleryKeepsThePhotoInTheLibrary(): void
    {
        $apartment = $this->apartmentId();
        $id = $this->photo();
        $this->gallery->add($apartment, $id);
        $this->gallery->remove($apartment, (int) $this->gallery->gallery($apartment)[0]['entry_id']);

        self::assertSame([], $this->order($apartment));
        self::assertNotNull((new MediaService($this->db))->find($id));
        self::assertCount(1, $this->gallery->available($apartment));
    }

    public function testTheSamePhotoCannotBeAddedTwiceAndUnknownIdsAreRefused(): void
    {
        $apartment = $this->apartmentId();
        $id = $this->photo();
        $this->gallery->add($apartment, $id);
        foreach ([[$apartment, $id, 'photo_already_in_gallery'], [$apartment, 999999, 'media_not_found'], [999999, $id, 'apartment_not_found'], [$apartment, 0, 'media_not_found']] as [$a, $m, $code]) {
            try {
                $this->gallery->add($a, $m);
                self::fail("should be refused: $code");
            } catch (StateException $e) {
                self::assertSame($code, $e->reason);
            }
        }
        self::assertCount(1, $this->gallery->gallery($apartment));
    }

    public function testAGalleryHoldsAtMostTwentyPhotos(): void
    {
        $apartment = $this->apartmentId();
        for ($i = 1; $i <= 20; $i++) {
            $this->gallery->add($apartment, $this->fakePhoto($i));
        }
        try {
            $this->gallery->add($apartment, $this->fakePhoto(21));
            self::fail('the 21st photo should be refused');
        } catch (StateException $e) {
            self::assertSame('gallery_full', $e->reason);
        }
        self::assertCount(20, $this->gallery->gallery($apartment));
    }

    public function testNothingCanBeDoneWithTheGalleryOfAnotherApartment(): void
    {
        $rosa = $this->apartmentId('rosa');
        $margherita = $this->apartmentId('margherita');
        [$a, $b] = [$this->photo('Prima foto di Rosa'), $this->photo('Seconda foto di Rosa')];
        $this->gallery->add($rosa, $a);
        $this->gallery->add($rosa, $b);
        $entry = (int) $this->gallery->gallery($rosa)[1]['entry_id'];

        foreach (['up', 'down'] as $direction) {
            try {
                $this->gallery->move($margherita, $entry, $direction);
                self::fail('another apartment must not move this entry');
            } catch (StateException $e) {
                self::assertSame('photo_not_found', $e->reason);
            }
        }
        try {
            $this->gallery->remove($margherita, $entry);
            self::fail('another apartment must not remove this entry');
        } catch (StateException $e) {
            self::assertSame('photo_not_found', $e->reason);
        }
        self::assertSame([$a, $b], $this->order($rosa), 'Rosa is untouched');
    }

    public function testAPhotoInAGalleryCannotBeDeletedFromTheLibrary(): void
    {
        $apartment = $this->apartmentId('rosa');
        $id = $this->photo();
        $this->gallery->add($apartment, $id);
        $media = new MediaService($this->db);

        self::assertSame(['Appartamento Rosa'], $media->usages($id));
        try {
            $media->delete($id);
            self::fail('a photo in use must not be deleted');
        } catch (MediaException $e) {
            self::assertSame('in_use', $e->reason());
            self::assertStringContainsString('Appartamento Rosa', $e->getMessage());
        }
        self::assertFileExists(MediaPaths::master((string) $media->find($id)['file_key']));

        // The database says no as well, whatever the application does.
        $this->expectException(PDOException::class);
        $this->db->exec('DELETE FROM {{media}} WHERE id = ' . $id);
    }

    public function testAfterTheGalleryEntryIsRemovedThePhotoCanBeDeleted(): void
    {
        $apartment = $this->apartmentId();
        $id = $this->photo();
        $this->gallery->add($apartment, $id);
        $this->gallery->remove($apartment, (int) $this->gallery->gallery($apartment)[0]['entry_id']);
        (new MediaService($this->db))->delete($id);
        self::assertNull((new MediaService($this->db))->find($id));
    }

    // === Amenity catalogue =====================================================

    public function testTheCatalogueStartsWithTheOldSiteListAllInactive(): void
    {
        $rows = $this->amenities->all();
        self::assertCount(7, $rows);
        foreach ($rows as $row) {
            self::assertSame(0, (int) $row['is_active'], $row['name_it'] . ' must start inactive');
            self::assertSame(0, (int) $row['apartments']);
        }
        self::assertSame('Piscina', $rows[0]['name_it']);
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM {{apartment_amenities}}'), 'no amenity is assigned to any apartment');
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM {{apartment_photos}}'), 'no photo is assigned either');
    }

    public function testAnAmenityIsCreatedEditedAndOrdered(): void
    {
        $id = $this->amenities->create(['name_it' => '  Lavatrice  ', 'name_en' => 'Washing machine', 'is_active' => '1']);
        $row = $this->amenities->find($id);
        self::assertSame('Lavatrice', $row['name_it']);
        self::assertSame(1, (int) $row['row_version']);
        $all = $this->amenities->all();
        self::assertSame('Lavatrice', $all[count($all) - 1]['name_it'], 'new ones go last');

        self::assertTrue($this->amenities->update($id, ['name_it' => 'Lavatrice', 'name_en' => '', 'is_active' => '0'], 1));
        $row = $this->amenities->find($id);
        self::assertNull($row['name_en']);
        self::assertSame(0, (int) $row['is_active']);
        self::assertSame(2, (int) $row['row_version']);
        self::assertFalse($this->amenities->update($id, ['name_it' => 'Lavatrice', 'name_en' => '', 'is_active' => '0'], 2), 'same values: nothing to save');

        $this->amenities->move($id, 'up');
        $names = array_column($this->amenities->all(), 'name_it');
        self::assertSame('Lavatrice', $names[count($names) - 2]);
        $this->amenities->move($id, 'down');
        self::assertSame('Lavatrice', array_column($this->amenities->all(), 'name_it')[count($names) - 1]);
        $this->amenities->move($this->amenities->all()[0]['id'], 'up'); // the first one cannot go up: no error
        self::assertSame('Piscina', $this->amenities->all()[0]['name_it']);
    }

    #[DataProvider('badAmenities')]
    public function testBadAmenitiesAreRefused(array $input, string $field, string $code): void
    {
        try {
            $this->amenities->create($input + ['name_en' => '', 'is_active' => '1']);
            self::fail('should be refused');
        } catch (ValidationException $e) {
            self::assertSame($code, $e->errors()[$field] ?? null);
        }
        self::assertCount(7, $this->amenities->all());
    }

    /** @return array<string, array{array<string, string>, string, string}> */
    public static function badAmenities(): array
    {
        return [
            'empty name' => [['name_it' => ''], 'name_it', 'invalid_amenity_name'],
            'only spaces' => [['name_it' => '    '], 'name_it', 'invalid_amenity_name'],
            'one letter' => [['name_it' => 'A'], 'name_it', 'invalid_amenity_name'],
            'too long' => [['name_it' => str_repeat('a', 61)], 'name_it', 'invalid_amenity_name'],
            'duplicate' => [['name_it' => 'Piscina'], 'name_it', 'amenity_name_taken'],
            'duplicate in another case' => [['name_it' => 'piscina'], 'name_it', 'amenity_name_taken'],
            'english too short' => [['name_it' => 'Lavatrice', 'name_en' => 'W'], 'name_en', 'invalid_amenity_name'],
            'english too long' => [['name_it' => 'Lavatrice', 'name_en' => str_repeat('a', 61)], 'name_en', 'invalid_amenity_name'],
        ];
    }

    public function testRenamingToAnExistingNameIsRefused(): void
    {
        $id = $this->amenityId('Barbecue');
        $this->expectException(ValidationException::class);
        $this->amenities->update($id, ['name_it' => 'Piscina', 'name_en' => '', 'is_active' => '1'], 1);
    }

    public function testTwoTabsOnAnAmenityAreHandled(): void
    {
        $id = $this->amenityId('Barbecue');
        $this->amenities->update($id, ['name_it' => 'Barbecue', 'name_en' => 'BBQ', 'is_active' => '1'], 1);
        $this->expectException(StaleVersionException::class);
        $this->amenities->update($id, ['name_it' => 'Barbecue', 'name_en' => 'Grill', 'is_active' => '1'], 1);
    }

    public function testAnAmenityInUseCannotBeDeletedAndTheRefusalNamesTheApartments(): void
    {
        $pool = $this->amenityId('Piscina');
        $this->admin->update($this->apartmentId('rosa'), $this->form('rosa', ['amenity_ids' => [(string) $pool]]));
        $this->admin->update($this->apartmentId('mimosa'), $this->form('mimosa', ['amenity_ids' => [(string) $pool]]));

        self::assertSame(['Mimosa', 'Rosa'], $this->sortedNames($this->amenities->usedBy($pool)));
        try {
            $this->amenities->delete($pool);
            self::fail('an amenity in use must not be deleted');
        } catch (InUseException $e) {
            self::assertSame(['Mimosa', 'Rosa'], $this->sortedNames($e->usedBy()));
        }
        self::assertNotNull($this->amenities->find($pool));

        $this->expectException(PDOException::class); // and the foreign key refuses it too
        $this->db->exec('DELETE FROM {{amenities}} WHERE id = ' . $pool);
    }

    /** @param list<string> $names @return list<string> */
    private function sortedNames(array $names): array
    {
        sort($names);
        return $names;
    }

    public function testAnUnusedAmenityCanBeDeleted(): void
    {
        $id = $this->amenityId('Barbecue');
        $this->amenities->delete($id);
        self::assertNull($this->amenities->find($id));
        self::assertNotFalse($this->row("SELECT id FROM {{audit_log}} WHERE entity_type = 'amenity' AND action = 'deleted'"));
        $this->expectException(StateException::class);
        $this->amenities->delete($id);
    }

    // === Assigning amenities to an apartment ===================================

    public function testAmenitiesAreAssignedAndTheHistoryNamesThem(): void
    {
        $apartment = $this->apartmentId();
        $ids = [(string) $this->amenityId('Piscina'), (string) $this->amenityId('Posto auto')];
        $this->admin->update($apartment, $this->form('margherita', ['amenity_ids' => $ids]));

        self::assertSame(2, $this->countRows('SELECT COUNT(*) FROM {{apartment_amenities}} WHERE apartment_id = ' . $apartment));
        $audit = $this->row("SELECT * FROM {{audit_log}} WHERE entity_type = 'apartment' AND action = 'updated'");
        self::assertSame(['Piscina', 'Posto auto'], json_decode((string) $audit['new_values'], true)['amenities']);

        // Replaced by another list; the missing key leaves things alone.
        $this->admin->update($apartment, $this->form('margherita', ['amenity_ids' => [(string) $this->amenityId('Barbecue')]]));
        self::assertSame(1, $this->countRows('SELECT COUNT(*) FROM {{apartment_amenities}} WHERE apartment_id = ' . $apartment));
        $this->admin->update($apartment, $this->form('margherita'));
        self::assertSame(1, $this->countRows('SELECT COUNT(*) FROM {{apartment_amenities}} WHERE apartment_id = ' . $apartment), 'no amenity_ids key: unchanged');
        $this->admin->update($apartment, $this->form('margherita', ['amenity_ids' => []]));
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM {{apartment_amenities}} WHERE apartment_id = ' . $apartment), 'an empty list clears them');
    }

    #[DataProvider('badAmenityLists')]
    public function testBadAmenityListsAreRefusedAndNothingIsSaved(mixed $list, string $code): void
    {
        $apartment = $this->apartmentId();
        try {
            $this->admin->update($apartment, $this->form('margherita', ['name' => 'Nome nuovo', 'amenity_ids' => $list]));
            self::fail('should be refused');
        } catch (ValidationException $e) {
            self::assertSame($code, $e->errors()['amenity_ids']);
        }
        self::assertSame('Margherita', $this->scalar('SELECT name FROM {{apartments}} WHERE id = ?', [$apartment]), 'not even the name was saved');
    }

    /** @return array<string, array{mixed, string}> */
    public static function badAmenityLists(): array
    {
        return [
            'unknown id' => [['99999'], 'unknown_amenity'],
            'zero' => [['0'], 'unknown_amenity'],
            'negative' => [['-1'], 'unknown_amenity'],
            'text' => [['abc'], 'unknown_amenity'],
            'scientific notation' => [['1e3'], 'unknown_amenity'],
            'nested list' => [[['1']], 'unknown_amenity'],
        ];
    }

    public function testAnApartmentHasAtMostThirtyAmenities(): void
    {
        $ids = [];
        for ($i = 1; $i <= 31; $i++) {
            $ids[] = (string) $this->amenities->create(['name_it' => "Servizio numero $i", 'name_en' => '', 'is_active' => '1']);
        }
        try {
            $this->admin->update($this->apartmentId(), $this->form('margherita', ['amenity_ids' => $ids]));
            self::fail('31 amenities should be refused');
        } catch (ValidationException $e) {
            self::assertSame('too_many_amenities', $e->errors()['amenity_ids']);
        }
        $this->admin->update($this->apartmentId(), $this->form('margherita', ['amenity_ids' => array_slice($ids, 0, 30)]));
        self::assertSame(30, $this->countRows('SELECT COUNT(*) FROM {{apartment_amenities}}'));
    }

    public function testAnInactiveAmenityIsAssignedButNotShown(): void
    {
        $apartment = $this->apartmentId();
        $pool = $this->amenityId('Piscina');
        $parking = $this->amenityId('Posto auto');
        $this->admin->update($apartment, $this->form('margherita', ['amenity_ids' => [(string) $pool, (string) $parking]]));
        $this->amenities->update($parking, ['name_it' => 'Posto auto', 'name_en' => 'Parking space', 'is_active' => '1'], 1);

        $content = new ApartmentContent($this->db);
        $row = $this->row('SELECT * FROM {{apartments}} WHERE id = ?', [$apartment]);
        self::assertSame(['Posto auto'], $content->attach([$row], 'it')[0]['amenity_names'], 'only the active one');
        self::assertSame(['Parking space'], $content->attach([$row], 'en')[0]['amenity_names'], 'English name when it exists');

        $this->amenities->update($parking, ['name_it' => 'Posto auto', 'name_en' => '', 'is_active' => '1'], 2);
        self::assertSame(['Posto auto'], $content->attach([$row], 'en')[0]['amenity_names'], 'without an English name the Italian one is used');
    }

    // === Details ===============================================================

    public function testFloorStepFreeAndShortDescriptionAreSavedAndEmptyMeansNothing(): void
    {
        $apartment = $this->apartmentId();
        $this->admin->update($apartment, $this->form('margherita', [
            'floor' => '  Piano terra ', 'step_free' => '1', 'short_description_it' => "Una casa\n  luminosa   con vista", 'short_description_en' => 'A bright home',
        ]));
        $row = $this->row('SELECT * FROM {{apartments}} WHERE id = ?', [$apartment]);
        self::assertSame('Piano terra', $row['floor']);
        self::assertSame(1, (int) $row['step_free']);
        self::assertSame('Una casa luminosa con vista', $this->scalar("SELECT short_description FROM {{apartment_translations}} WHERE apartment_id = ? AND locale = 'it'", [$apartment]), 'one line');

        $this->admin->update($apartment, $this->form('margherita', ['floor' => '', 'step_free' => '0']));
        $row = $this->row('SELECT * FROM {{apartments}} WHERE id = ?', [$apartment]);
        self::assertNull($row['floor']);
        self::assertSame(0, (int) $row['step_free'], '"no" is stated, not empty');

        $this->admin->update($apartment, $this->form('margherita', ['step_free' => '']));
        self::assertNull($this->scalar('SELECT step_free FROM {{apartments}} WHERE id = ?', [$apartment]), '"not stated" is NULL');
    }

    #[DataProvider('badDetails')]
    public function testBadDetailsAreRefused(array $over, string $field, string $code): void
    {
        try {
            $this->admin->update($this->apartmentId(), $this->form('margherita', $over));
            self::fail('should be refused');
        } catch (ValidationException $e) {
            self::assertSame($code, $e->errors()[$field] ?? null);
        }
    }

    /** @return array<string, array{array<string, string>, string, string}> */
    public static function badDetails(): array
    {
        return [
            'floor too long' => [['floor' => str_repeat('a', 51)], 'floor', 'invalid_floor'],
            'step free garbage' => [['step_free' => 'yes'], 'step_free', 'invalid_step_free'],
            'step free 2' => [['step_free' => '2'], 'step_free', 'invalid_step_free'],
            'short description too long' => [['short_description_it' => str_repeat('a', 161)], 'short_description_it', 'text_too_long'],
            'english short description too long' => [['short_description_en' => str_repeat('a', 161)], 'short_description_en', 'text_too_long'],
            'more children than guests' => [['max_guests' => '4', 'max_children' => '5'], 'max_children', 'children_over_capacity'],
        ];
    }

    public function testChildrenEqualToCapacityAndMissingLimitsAreFine(): void
    {
        $this->admin->update($this->apartmentId(), $this->form('margherita', ['max_guests' => '4', 'max_children' => '4']));
        $this->admin->update($this->apartmentId(), $this->form('margherita', ['max_guests' => '', 'max_children' => '9']));
        $this->admin->update($this->apartmentId(), $this->form('margherita', ['max_guests' => '6', 'max_children' => '']));
        self::assertSame(6, (int) $this->scalar('SELECT max_guests FROM {{apartments}} WHERE slug = ?', ['margherita']));
    }

    public function testHtmlInTheNewTextsIsStoredAsText(): void
    {
        $this->admin->update($this->apartmentId(), $this->form('margherita', ['floor' => '<b>1</b>', 'short_description_it' => '<script>alert(1)</script>']));
        self::assertSame('<b>1</b>', $this->scalar('SELECT floor FROM {{apartments}} WHERE slug = ?', ['margherita']));
        self::assertSame('<script>alert(1)</script>', $this->scalar("SELECT short_description FROM {{apartment_translations}} WHERE apartment_id = ? AND locale = 'it'", [$this->apartmentId()]));
    }

    public function testEveryChangeIsInTheHistory(): void
    {
        $this->admin->update($this->apartmentId(), $this->form('margherita', ['floor' => 'Primo piano', 'step_free' => '1', 'short_description_it' => 'Una descrizione breve']));
        $audit = $this->row("SELECT * FROM {{audit_log}} WHERE entity_type = 'apartment' AND action = 'updated'");
        $new = json_decode((string) $audit['new_values'], true);
        self::assertSame('Primo piano', $new['floor']);
        self::assertSame(1, $new['step_free']);
        self::assertSame('Una descrizione breve', $new['it.short_description']);
    }

    // === Optimistic lock =======================================================

    public function testTwoTabsOnAnApartmentAreHandled(): void
    {
        $apartment = $this->apartmentId();
        $opened = $this->version();
        $this->admin->update($apartment, $this->form('margherita', ['floor' => 'Piano terra']), $opened);
        self::assertSame($opened + 1, $this->version());

        try {
            $this->admin->update($apartment, $this->form('margherita', ['floor' => 'Secondo piano']), $opened);
            self::fail('the stale form should be refused');
        } catch (StaleVersionException) {
            // expected
        }
        self::assertSame('Piano terra', $this->scalar('SELECT floor FROM {{apartments}} WHERE id = ?', [$apartment]));
    }

    // === Consequences of a change (A6, B10) ====================================

    /** One confirmed booking and one pending request in the future, one booking in the past. @return array{booking: int, request: array{id: int, reference: string}} */
    private function seedDemand(string $slug = 'margherita'): array
    {
        $id = $this->apartmentId($slug);
        $booking = $this->service->createManualBooking($this->manualInput('2027-06-10', '2027-06-17', ['apartment_id' => $id, 'adults' => 5]));
        $this->service->createManualBooking($this->manualInput('2026-06-01', '2026-06-05', ['apartment_id' => $id]));
        $request = $this->service->createRequest($this->requestInput('2027-08-01', '2027-08-05', ['apartment_id' => $id, 'adults' => 2]));
        return ['booking' => $booking, 'request' => $request];
    }

    private function bookingsChecksum(): string
    {
        return implode('|', array_map(static fn (array $r): string => $r['Table'] . ':' . $r['Checksum'], $this->db->query('CHECKSUM TABLE {{bookings}}, booking_requests, availability_blocks')->fetchAll()));
    }

    public function testDeactivatingAnApartmentWithFutureDemandListsItAndSavesNothing(): void
    {
        $demand = $this->seedDemand();
        $before = $this->bookingsChecksum();

        try {
            $this->admin->update($this->apartmentId(), $this->form('margherita', ['is_active' => '0', 'name' => 'Nome cambiato']));
            self::fail('the consequences must be confirmed first');
        } catch (ConsequencesException $e) {
            $affected = $e->affected();
            self::assertCount(2, $affected, 'the booking in the past is not listed');
            self::assertSame(['booking', 'request'], array_column($affected, 'type'), 'in date order: the booking of June, then the request of August');
        }
        self::assertSame(1, (int) $this->scalar('SELECT is_active FROM {{apartments}} WHERE slug = ?', ['margherita']), 'nothing saved');
        self::assertSame('Margherita', $this->scalar('SELECT name FROM {{apartments}} WHERE slug = ?', ['margherita']));
        self::assertSame($before, $this->bookingsChecksum(), 'requests and bookings were not touched');
        self::assertSame(0, $this->countRows("SELECT COUNT(*) FROM {{audit_log}} WHERE entity_type = 'apartment' AND action = 'updated'"));
        unset($demand);
    }

    public function testTheListHasReferenceDatesGuestsAndReason(): void
    {
        $demand = $this->seedDemand();
        try {
            $this->admin->update($this->apartmentId(), $this->form('margherita', ['is_active' => '0']));
            self::fail('should ask for confirmation');
        } catch (ConsequencesException $e) {
            $byType = array_column($e->affected(), null, 'type');
            self::assertSame('n. ' . $demand['booking'], $byType['booking']['ref']);
            self::assertSame('2027-06-10', $byType['booking']['check_in']);
            self::assertSame('2027-06-17', $byType['booking']['check_out']);
            self::assertSame(5, $byType['booking']['guests']);
            self::assertSame($demand['request']['reference'], $byType['request']['ref']);
            self::assertContains('appartamento disattivato', $byType['booking']['reasons']);
        }
    }

    public function testWithConfirmationItSavesAndTheHistoryRecordsIt(): void
    {
        $this->seedDemand();
        $before = $this->bookingsChecksum();

        $this->admin->update($this->apartmentId(), $this->form('margherita', ['is_active' => '0']), null, true);

        self::assertSame(0, (int) $this->scalar('SELECT is_active FROM {{apartments}} WHERE slug = ?', ['margherita']));
        self::assertSame($before, $this->bookingsChecksum(), 'even confirmed, nothing that exists is changed');
        $audit = $this->row("SELECT * FROM {{audit_log}} WHERE entity_type = 'apartment' AND action = 'updated'");
        $new = json_decode((string) $audit['new_values'], true);
        self::assertSame(0, $new['is_active']);
        self::assertSame(2, $new['consequences_confirmed']);
    }

    public function testSwitchingOnlineRequestsOffListsTheRequestsOnly(): void
    {
        $this->seedDemand();
        try {
            $this->admin->update($this->apartmentId(), $this->form('margherita', ['accepts_online_requests' => '0']));
            self::fail('should ask for confirmation');
        } catch (ConsequencesException $e) {
            self::assertSame(['request'], array_column($e->affected(), 'type'), 'a confirmed booking is not affected by that switch');
            self::assertSame(['richieste online spente'], $e->affected()[0]['reasons']);
        }
    }

    public function testLoweringTheCapacityListsOnlyTheGroupsThatNoLongerFit(): void
    {
        $this->seedDemand(); // a group of 5 (booking) and a group of 2 (request)
        try {
            $this->admin->update($this->apartmentId(), $this->form('margherita', ['max_guests' => '4']));
            self::fail('the group of 5 does not fit in 4');
        } catch (ConsequencesException $e) {
            self::assertCount(1, $e->affected());
            self::assertSame('booking', $e->affected()[0]['type']);
            self::assertSame(['la capienza scende a 4'], $e->affected()[0]['reasons']);
        }
        // 5 and above still fits everyone.
        $this->admin->update($this->apartmentId(), $this->form('margherita', ['max_guests' => '5']));
        self::assertSame(5, (int) $this->scalar('SELECT max_guests FROM {{apartments}} WHERE slug = ?', ['margherita']));
    }

    public function testChangesThatTouchNobodyNeedNoConfirmation(): void
    {
        $this->seedDemand();
        $this->admin->update($this->apartmentId(), $this->form('margherita', ['name' => 'Margherita Nuova', 'floor' => 'Piano terra']));
        self::assertSame('Margherita Nuova', $this->scalar('SELECT name FROM {{apartments}} WHERE slug = ?', ['margherita']));

        // An apartment with no future demand can be deactivated at once; and reactivating never asks.
        $this->admin->update($this->apartmentId('rosa'), $this->form('rosa', ['is_active' => '0']));
        $this->admin->update($this->apartmentId('rosa'), $this->form('rosa', ['is_active' => '1']));
        self::assertSame(1, (int) $this->scalar('SELECT is_active FROM {{apartments}} WHERE slug = ?', ['rosa']));
    }

    public function testRequestsThatWereDecidedAndBookingsAlreadyCancelledAreNotListed(): void
    {
        $id = $this->apartmentId();
        $request = $this->service->createRequest($this->requestInput('2027-08-01', '2027-08-05', ['apartment_id' => $id]));
        $this->service->rejectRequest($request['id']);
        $booking = $this->service->createManualBooking($this->manualInput('2027-09-01', '2027-09-05', ['apartment_id' => $id]));
        $this->service->cancelBooking($booking);

        $this->admin->update($id, $this->form('margherita', ['is_active' => '0']));
        self::assertSame(0, (int) $this->scalar('SELECT is_active FROM {{apartments}} WHERE id = ?', [$id]));
    }

    public function testNothingHappensWhenTheStayEndedBeforeToday(): void
    {
        $id = $this->apartmentId();
        // Checked out yesterday (TODAY is 2027-01-10): not "future".
        $this->service->createManualBooking($this->manualInput('2027-01-05', '2027-01-09', ['apartment_id' => $id]));
        $this->admin->update($id, $this->form('margherita', ['is_active' => '0']));
        self::assertSame(0, (int) $this->scalar('SELECT is_active FROM {{apartments}} WHERE id = ?', [$id]));
    }

    // === Queries ===============================================================

    private function questions(): int
    {
        return (int) $this->db->query("SHOW SESSION STATUS LIKE 'Questions'")->fetch(PDO::FETCH_NUM)[1];
    }

    public function testPhotosAndAmenitiesOfAnyNumberOfApartmentsCostTwoQueries(): void
    {
        $rows = $this->db->query('SELECT * FROM {{apartments}} WHERE is_active = 1 ORDER BY id')->fetchAll();
        self::assertGreaterThanOrEqual(6, count($rows));
        foreach ($rows as $row) {
            $this->gallery->add((int) $row['id'], $this->fakePhoto((int) $row['id']));
        }
        $content = new ApartmentContent($this->db);
        $content->attach(array_slice($rows, 0, 1), 'it'); // warm up

        $a = $this->questions();
        $content->attach(array_slice($rows, 0, 1), 'it');
        $b = $this->questions();
        $content->attach($rows, 'it');
        $c = $this->questions();

        self::assertSame(2 + 1, $b - $a, 'one apartment: two queries (plus the counter itself)');
        self::assertSame($b - $a, ($c - $b) - 0, 'six apartments: exactly the same number');
    }

    public function testPhotosWhoseFilesAreMissingAreLeftOut(): void
    {
        $apartment = $this->apartmentId();
        $good = $this->photo('Foto con i suoi file');
        $broken = $this->photo('Foto a cui mancano i file');
        $this->gallery->add($apartment, $broken);
        $this->gallery->add($apartment, $good);
        foreach (MediaService::variantFiles((new MediaService($this->db))->find($broken)) as $file) {
            unlink($file);
        }

        $row = $this->row('SELECT * FROM {{apartments}} WHERE id = ?', [$apartment]);
        $photos = (new ApartmentContent($this->db))->attach([$row], 'it')[0]['photos'];
        self::assertSame([$good], array_map(static fn (array $p): int => (int) $p['id'], $photos), 'the broken one is skipped, the page does not fail');
    }

    public function testTheCoverPathPrefersTheTwelveHundredVariant(): void
    {
        $apartment = $this->apartmentId();
        $id = $this->photo('Foto grande della facciata');
        $this->gallery->add($apartment, $id);
        $row = $this->row('SELECT * FROM {{apartments}} WHERE id = ?', [$apartment]);
        $attached = (new ApartmentContent($this->db))->attach([$row], 'it')[0];
        $key = (string) (new MediaService($this->db))->find($id)['file_key'];
        $widths = array_map('intval', explode(',', (string) (new MediaService($this->db))->find($id)['variant_widths']));
        self::assertSame(MediaPaths::variantUrlPath($key, (int) max($widths), 'jpg'), ApartmentContent::coverPath($attached));
        self::assertNull(ApartmentContent::coverPath(['photos' => []]));
    }

    public function testMigrationDataDoesNotInventAnything(): void
    {
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM {{apartments}} WHERE floor IS NOT NULL OR step_free IS NOT NULL'));
        self::assertSame(0, $this->countRows('SELECT COUNT(*) FROM {{apartment_translations}} WHERE short_description IS NOT NULL'));
    }

    public function testTheDatabaseRefusesBadStepFreeAndOrphans(): void
    {
        try {
            $this->db->exec('UPDATE {{apartments}} SET step_free = 2 WHERE id = ' . $this->apartmentId());
            self::fail('step_free must be 0, 1 or NULL');
        } catch (PDOException) {
            // expected
        }
        try {
            $this->db->exec('INSERT INTO {{apartment_photos}} (apartment_id, media_id, sort_order) VALUES (' . $this->apartmentId() . ', 999999, 10)');
            self::fail('a photo that does not exist must be refused');
        } catch (PDOException) {
            // expected
        }
        $this->expectException(PDOException::class);
        $this->db->exec('INSERT INTO {{apartment_amenities}} (apartment_id, amenity_id) VALUES (' . $this->apartmentId() . ', 999999)');
    }
}
