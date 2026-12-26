<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Domain\ConsequencesException;
use App\Domain\ValidationException;
use App\Domain\WarningsException;
use App\Service\ApartmentAdminService;
use App\Service\BookingService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\DatabaseTestCase;

/** Prompt 23: the "at least N people" rule of an apartment (D1 A, D2 A, D3 A, D3b A, D4 A, D5 A) and the arrival notice (D7). */
final class MinimumGuestsTest extends DatabaseTestCase
{
    private ApartmentAdminService $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = new ApartmentAdminService($this->db, static fn (): string => self::TODAY);
    }

    /** @param array<string, mixed> $over @return array<string, mixed> */
    private function apartmentInput(array $over = []): array
    {
        return $over + [
            'name' => 'Margherita', 'is_active' => '1', 'accepts_online_requests' => '1', 'management_mode' => 'direct', 'managing_agency' => '',
            'max_guests' => '4', 'max_children' => '', 'max_pets' => '', 'bedrooms' => '', 'beds' => '', 'min_guests_enabled' => '1', 'min_guests' => '2',
            'check_in_from' => '', 'check_in_until' => '', 'check_out_until' => '', 'indicative_price' => '', 'sort_order' => '1',
        ];
    }

    private function rows(string $table): int
    {
        return (int) $this->scalar("SELECT COUNT(*) FROM $table");
    }

    /** The rule on or off on the apartment used by the tests. */
    private function rule(bool $on, ?int $min = 2, int $max = 4): void
    {
        $this->admin->update($this->apartmentId(), $this->apartmentInput(['min_guests_enabled' => $on ? '1' : '0', 'min_guests' => $min === null ? '' : (string) $min, 'max_guests' => (string) $max]));
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        return $this->row('SELECT * FROM apartments WHERE id = ?', [$this->apartmentId()]);
    }

    private function request(int $adults, int $children = 0): array
    {
        return $this->requestInput('2027-03-10', '2027-03-14', ['adults' => $adults, 'children' => $children]);
    }

    // === The rule on: public requests ============================================

    public function testWithTheRuleOnOnePersonIsRefusedAndTwoAreAccepted(): void
    {
        $this->rule(true);

        try {
            $this->service->createRequest($this->request(1));
            self::fail('one person must be refused');
        } catch (ValidationException $e) {
            self::assertSame(['guests' => 'below_min_guests'], $e->errors());
            self::assertSame(2, $e->context()['min']);
        }
        self::assertSame(0, $this->rows('booking_requests'), 'nothing is stored');

        self::assertGreaterThan(0, $this->service->createRequest($this->request(2))['id']);
    }

    public function testChildrenCountAsPeopleButTheFirstPersonMustStillBeAnAdult(): void
    {
        $this->rule(true);

        // D1 = A: adults + children. One adult and one child are two people.
        self::assertGreaterThan(0, $this->service->createRequest($this->request(1, 1))['id']);
        // At least one adult stays a rule of its own: zero adults is refused whatever the total.
        $this->expectException(ValidationException::class);
        $this->service->createRequest($this->request(0, 2));
    }

    public function testTheMinimumUsesTheSamePeopleAsTheCapacity(): void
    {
        $this->rule(true, 3, 4);
        // Babies are people for both (D5 = A): 2 adults + 1 baby reach the minimum of 3 and 5 people exceed the capacity of 4.
        self::assertGreaterThan(0, $this->service->createRequest($this->request(2, 1))['id']);
        try {
            $this->service->createRequest($this->request(3, 2));
            self::fail('over capacity');
        } catch (ValidationException $e) {
            self::assertSame(['guests' => 'over_capacity'], $e->errors());
        }
    }

    public function testPreviewAndSubmitUseTheSameRule(): void
    {
        $this->rule(true);

        $this->expectException(ValidationException::class);
        $this->service->previewRequest($this->request(1));
    }

    // === The rule off ===========================================================

    public function testWithTheRuleOffOneAdultIsAcceptedAsBefore(): void
    {
        $this->rule(false);

        self::assertGreaterThan(0, $this->service->createRequest($this->request(1))['id']);
    }

    public function testTheNumberSurvivesSwitchingTheRuleOffAndOn(): void
    {
        $this->rule(true, 3);
        $this->rule(false, 3);
        $row = $this->stored();
        self::assertSame([0, 3], [(int) $row['min_guests_enabled'], (int) $row['min_guests']]);
        self::assertGreaterThan(0, $this->service->createRequest($this->request(1))['id'], 'off: one adult is fine');

        // The request made with the rule off (one adult) is below the number: switching the rule on lists it and asks to confirm.
        try {
            $this->admin->update($this->apartmentId(), $this->apartmentInput(['min_guests_enabled' => '1', 'min_guests' => '3', 'max_guests' => '4']));
            self::fail('the pending request below the minimum must be listed first');
        } catch (ConsequencesException $e) {
            self::assertSame('request', $e->affected()[0]['type']);
        }
        $this->admin->update($this->apartmentId(), $this->apartmentInput(['min_guests_enabled' => '1', 'min_guests' => '3', 'max_guests' => '4']), null, true);
        $row = $this->stored();
        self::assertSame([1, 3], [(int) $row['min_guests_enabled'], (int) $row['min_guests']]);
        $this->expectException(ValidationException::class);
        $this->service->createRequest($this->request(2));
    }

    public function testSwitchingTheRuleOnAndOffIsInTheHistoryWithOldAndNewValues(): void
    {
        $this->rule(true);
        $this->rule(false);

        $rows = $this->db->query("SELECT old_values, new_values FROM audit_log WHERE entity_type = 'apartment' ORDER BY id")->fetchAll();
        self::assertCount(2, $rows);
        $on = json_decode($rows[0]['new_values'], true);
        self::assertSame(1, $on['min_guests_enabled']);
        self::assertSame(2, $on['min_guests']);
        self::assertSame(0, json_decode($rows[0]['old_values'], true)['min_guests_enabled']);
        $off = json_decode($rows[1]['new_values'], true);
        self::assertSame(0, $off['min_guests_enabled']);
        self::assertArrayNotHasKey('min_guests', $off, 'the number did not change, so it is not in the entry');
    }

    // === Validation of the fields ================================================

    /** @return array<string, array{array<string, string>, array<string, string>}> */
    public static function badInput(): array
    {
        return [
            'on without a number' => [['min_guests_enabled' => '1', 'min_guests' => ''], ['min_guests' => 'min_guests_required']],
            'on with only spaces' => [['min_guests_enabled' => '1', 'min_guests' => '   '], ['min_guests' => 'min_guests_required']],
            'zero' => [['min_guests' => '0'], ['min_guests' => 'invalid_number']],
            'negative' => [['min_guests' => '-1'], ['min_guests' => 'invalid_number']],
            'text' => [['min_guests' => 'due'], ['min_guests' => 'invalid_number']],
            'markup' => [['min_guests' => '<b>2</b>'], ['min_guests' => 'invalid_number']],
            'decimal' => [['min_guests' => '2.5'], ['min_guests' => 'invalid_number']],
            'above the limit' => [['min_guests' => '51', 'max_guests' => ''], ['min_guests' => 'invalid_number']],
            'above the capacity' => [['min_guests' => '5', 'max_guests' => '4'], ['min_guests' => 'min_over_capacity']],
            'above the capacity with the rule off' => [['min_guests_enabled' => '0', 'min_guests' => '5', 'max_guests' => '4'], ['min_guests' => 'min_over_capacity']],
        ];
    }

    /** @param array<string, string> $over @param array<string, string> $expected */
    #[DataProvider('badInput')]
    public function testBadValuesAreRefusedAndNothingChanges(array $over, array $expected): void
    {
        try {
            $this->admin->update($this->apartmentId(), $this->apartmentInput($over));
            self::fail('expected a ValidationException');
        } catch (ValidationException $e) {
            foreach ($expected as $field => $code) {
                self::assertSame($code, $e->errors()[$field] ?? null, $field);
            }
        }
        self::assertSame(0, (int) $this->stored()['min_guests_enabled'], 'nothing was saved');
    }

    public function testTheRuleOffWithoutANumberIsFineAndEqualToTheCapacityIsFine(): void
    {
        $this->admin->update($this->apartmentId(), $this->apartmentInput(['min_guests_enabled' => '0', 'min_guests' => '']));
        self::assertNull($this->stored()['min_guests']);
        $this->admin->update($this->apartmentId(), $this->apartmentInput(['min_guests' => '4', 'max_guests' => '4']));
        self::assertSame(4, (int) $this->stored()['min_guests']);
    }

    public function testTheCapacityCannotDropBelowTheMinimum(): void
    {
        $this->rule(true, 3, 6);
        try {
            $this->admin->update($this->apartmentId(), $this->apartmentInput(['min_guests' => '3', 'max_guests' => '2']));
            self::fail('capacity below the minimum');
        } catch (ValidationException $e) {
            self::assertSame('min_over_capacity', $e->errors()['min_guests']);
        }
    }

    // === Existing requests and bookings (B10) ======================================

    public function testRaisingTheMinimumListsTheGroupsItWouldExcludeAndChangesNothingTheyHave(): void
    {
        $id = $this->apartmentId();
        $this->service->createManualBooking(['apartment_id' => $id, 'origin' => 'phone', 'check_in' => '2027-04-10', 'check_out' => '2027-04-14', 'adults' => 1, 'children' => 0, 'pets' => 0, 'guest_name' => 'Solo Ospite']);

        try {
            $this->admin->update($id, $this->apartmentInput());
            self::fail('the list of what the change touches must come first');
        } catch (ConsequencesException $e) {
            self::assertCount(1, $e->affected());
            self::assertSame('booking', $e->affected()[0]['type']);
            self::assertStringContainsString('minimo di 2 persone', implode(' ', $e->affected()[0]['reasons']));
        }
        self::assertSame(0, (int) $this->stored()['min_guests_enabled'], 'nothing saved until the admin confirms');

        $this->admin->update($id, $this->apartmentInput(), null, true);
        self::assertSame(1, (int) $this->stored()['min_guests_enabled']);
        $booking = $this->row('SELECT * FROM bookings');
        self::assertSame(['confirmed', 1], [$booking['status'], (int) $booking['adults']], 'the existing booking is untouched');
    }

    public function testNoListWhenNobodyIsBelowTheMinimumOrTheRuleOnlyGetsEasier(): void
    {
        $id = $this->apartmentId();
        $this->service->createManualBooking(['apartment_id' => $id, 'origin' => 'phone', 'check_in' => '2027-04-10', 'check_out' => '2027-04-14', 'adults' => 2, 'children' => 0, 'pets' => 0, 'guest_name' => 'Due Ospiti']);
        $this->admin->update($id, $this->apartmentInput()); // 2 people: nobody below 2 -> no list
        $this->admin->update($id, $this->apartmentInput(['min_guests' => '1'])); // lowered: easier, no list
        self::assertSame(1, (int) $this->stored()['min_guests']);
    }

    // === Manual bookings: a warning, not a block (D4 = A) ===========================

    private function manual(int $adults, bool $confirm = false): int
    {
        return $this->service->createManualBooking(
            ['apartment_id' => $this->apartmentId(), 'origin' => 'phone', 'check_in' => '2027-05-10', 'check_out' => '2027-05-14', 'adults' => $adults, 'children' => 0, 'pets' => 0, 'guest_name' => 'Chiamata'],
            $confirm,
        );
    }

    public function testAManualBookingBelowTheMinimumNeedsAnExplicitConfirmation(): void
    {
        $this->rule(true);
        try {
            $this->manual(1);
            self::fail('a warning is expected first');
        } catch (WarningsException $e) {
            self::assertSame(['guests' => 'below_min_guests'], $e->warnings());
            self::assertSame(2, $e->context()['min']);
        }
        self::assertSame(0, $this->rows('bookings'));

        self::assertGreaterThan(0, $this->manual(1, true), 'with the box ticked the manager may make the exception');
        self::assertSame(1, $this->rows('bookings'));
    }

    public function testNoWarningWhenTheRuleIsOffOrTheGroupIsBigEnough(): void
    {
        $this->rule(true);
        self::assertGreaterThan(0, $this->manual(2));
        $this->rule(false);
        self::assertGreaterThan(0, $this->service->createManualBooking(['apartment_id' => $this->apartmentId(), 'origin' => 'email', 'check_in' => '2027-06-10', 'check_out' => '2027-06-12', 'adults' => 1, 'children' => 0, 'pets' => 0, 'guest_name' => 'Uno']));
    }

    public function testTheCapacityIsStillAHardLimitForTheManager(): void
    {
        $this->rule(true);
        $this->expectException(ValidationException::class);
        $this->manual(9, true);
    }

    // === The migration seed (D3b = A) ==================================================

    public function testTheMigrationSwitchesTheRuleOnWithTwoOnEveryApartment(): void
    {
        $sql = (string) file_get_contents(dirname(__DIR__, 2) . '/migrations/0014_booking_rules.sql');
        self::assertStringContainsString('UPDATE apartments SET min_guests_enabled = 1, min_guests = 2 WHERE min_guests IS NULL;', $sql);
        // The statement, run on the (test) seed state, gives every apartment the rule with 2 people.
        $this->db->exec('UPDATE apartments SET min_guests_enabled = 1, min_guests = 2 WHERE min_guests IS NULL');
        self::assertSame(6, (int) $this->scalar('SELECT COUNT(*) FROM apartments WHERE min_guests_enabled = 1 AND min_guests = 2'));
    }

    public function testTheDatabaseItselfRefusesInconsistentValues(): void
    {
        foreach (["min_guests_enabled = 1, min_guests = NULL", "min_guests = 0", "max_guests = 3, min_guests = 4", "min_guests_enabled = 2"] as $set) {
            try {
                $this->db->exec("UPDATE apartments SET $set WHERE slug = 'margherita'");
                self::fail("accepted: $set");
            } catch (\PDOException) {
                self::assertTrue(true);
            }
        }
    }

    // === Arrival notice (D7 = B) ==========================================================

    private function setNotice(?int $days): void
    {
        $this->db->prepare('UPDATE site_settings SET min_notice_days = ? WHERE id = 1')->execute([$days]);
        \App\Site\SiteSettings::forget();
    }

    /** @return array<string, array{string, ?int, bool}> arrival, notice days, accepted */
    public static function noticeCases(): array
    {
        // TODAY = 2027-01-10
        return [
            'default 1 day: today refused' => ['2027-01-10', null, false],
            'default 1 day: tomorrow accepted' => ['2027-01-11', null, true],
            'no notice: today accepted' => ['2027-01-10', 0, true],
            'no notice: yesterday still refused' => ['2027-01-09', 0, false],
            '2 days: tomorrow refused' => ['2027-01-11', 2, false],
            '2 days: the day after accepted' => ['2027-01-12', 2, true],
            '30 days: day 29 refused' => ['2027-02-08', 30, false],
            '30 days: day 30 accepted' => ['2027-02-09', 30, true],
        ];
    }

    #[DataProvider('noticeCases')]
    public function testTheArrivalNoticeComesFromTheSettings(string $arrival, ?int $days, bool $accepted): void
    {
        $this->setNotice($days);
        $input = $this->requestInput($arrival, (new \DateTimeImmutable($arrival))->modify('+3 days')->format('Y-m-d'));
        if ($accepted) {
            self::assertGreaterThan(0, $this->service->createRequest($input)['id']);
            return;
        }
        try {
            $this->service->createRequest($input);
            self::fail('refused');
        } catch (ValidationException $e) {
            self::assertContains($e->errors()['check_in'] ?? '', ['check_in_too_soon', 'check_in_in_past']);
        }
        self::assertSame(0, $this->rows('booking_requests'));
    }

    public function testTheNoticeErrorSaysHowManyDays(): void
    {
        $this->setNotice(2);
        try {
            $this->service->previewRequest($this->requestInput('2027-01-11', '2027-01-14'));
            self::fail('too soon');
        } catch (ValidationException $e) {
            self::assertSame('check_in_too_soon', $e->errors()['check_in']);
            self::assertSame(2, $e->context()['min_notice_days']);
        }
    }

    public function testTheNoticeAppliesAcrossTheEndOfTheYear(): void
    {
        $this->setNotice(2);
        $late = new BookingService($this->db, null, static fn (): string => '2027-12-31');
        $this->expectException(ValidationException::class);
        $late->previewRequest($this->requestInput('2028-01-01', '2028-01-04')); // 1 January is only 1 day after 31 December
    }

    public function testTheManagersManualBookingsHaveNoNotice(): void
    {
        $this->setNotice(5);
        self::assertGreaterThan(0, $this->service->createManualBooking(['apartment_id' => $this->apartmentId(), 'origin' => 'phone', 'check_in' => '2027-01-10', 'check_out' => '2027-01-12', 'adults' => 2, 'children' => 0, 'pets' => 0, 'guest_name' => 'Oggi']));
    }
}
