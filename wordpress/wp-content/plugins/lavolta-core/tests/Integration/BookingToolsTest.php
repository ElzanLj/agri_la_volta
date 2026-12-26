<?php

declare(strict_types=1);

namespace LaVolta\Tests\Integration;

use LaVolta\Domain\ConflictException;
use LaVolta\Domain\GuestCounts;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\StateException;
use LaVolta\Domain\StayDates;
use LaVolta\Domain\ValidationException;
use LaVolta\Domain\WarningsException;
use LaVolta\Repository\PricingRepository;
use LaVolta\Service\ConfiguredPriceQuoter;
use LaVolta\Service\PricingConfigService;
use LaVolta\Service\StaySimulator;
use PHPUnit\Framework\Attributes\DataProvider;
use LaVolta\Tests\Support\DatabaseTestCase;
use LaVolta\Tests\Support\PricingFixtures as F;

/** Prompt 23, D13: modify and restore a booking, close every apartment, copy periods, the simulator, the suggested total. TODAY = 2027-01-10. */
final class BookingToolsTest extends DatabaseTestCase
{
    private function rows(string $table, string $where = '1=1'): int
    {
        return (int) $this->scalar("SELECT COUNT(*) FROM {{{$table}}} WHERE $where");
    }

    private function version(int $bookingId): int
    {
        return (int) $this->scalar('SELECT row_version FROM {{bookings}} WHERE id = ?', [$bookingId]);
    }

    /** @param array<string, mixed> $over @return array<string, mixed> */
    private function change(array $over = []): array
    {
        return $over + ['check_in' => '2027-06-10', 'check_out' => '2027-06-15', 'adults' => 2, 'children' => 0, 'pets' => 0, 'guest_name' => 'Cliente Telefono', 'email' => '', 'phone' => '', 'total_cents' => null, 'notes' => ''];
    }

    // === Modify a booking ================================================================

    public function testDatesGuestsTotalAndDetailsCanBeChangedAndTheHistoryKeepsOldAndNewNumbers(): void
    {
        $id = $this->book('2027-06-10', '2027-06-15');

        $this->service->updateBooking($id, $this->change(['check_in' => '2027-06-11', 'check_out' => '2027-06-14', 'adults' => 3, 'total_cents' => 45000, 'guest_name' => 'Nome Nuovo', 'notes' => 'Arrivo tardi']), $this->version($id));

        $row = $this->row('SELECT * FROM {{bookings}} WHERE id = ?', [$id]);
        self::assertSame(['2027-06-11', '2027-06-14', 3, 45000, 'Nome Nuovo', 'Arrivo tardi'], [$row['check_in'], $row['check_out'], (int) $row['adults'], (int) $row['total_cents'], $row['guest_name'], $row['notes']]);
        self::assertNotNull($row['modified_at']);
        self::assertSame(2, (int) $row['row_version']);
        self::assertSame('confirmed', $row['status']);

        $audit = $this->row("SELECT * FROM {{audit_log}} WHERE entity_type = 'booking' AND action = 'updated'");
        $old = json_decode($audit['old_values'], true);
        $new = json_decode($audit['new_values'], true);
        self::assertSame(['2027-06-10', '2027-06-15', 2, null], [$old['check_in'], $old['check_out'], $old['adults'], $old['total_cents']]);
        self::assertSame(['2027-06-11', '2027-06-14', 3, 45000], [$new['check_in'], $new['check_out'], $new['adults'], $new['total_cents']]);
        self::assertEqualsCanonicalizing(['guest_name', 'notes'], $new['details_changed']);
        self::assertStringNotContainsString('Nome Nuovo', (string) $audit['new_values'], 'no free text of the guest in the history');
        self::assertStringNotContainsString('Arrivo tardi', (string) $audit['new_values']);
        self::assertStringNotContainsString('Cliente Telefono', (string) $audit['old_values']);
    }

    public function testNothingToChangeWritesNothing(): void
    {
        $id = $this->book('2027-06-10', '2027-06-15');
        $this->service->updateBooking($id, $this->change(), $this->version($id));

        self::assertSame(1, $this->version($id));
        self::assertNull($this->scalar('SELECT modified_at FROM {{bookings}} WHERE id = ?', [$id]));
        self::assertSame(0, $this->rows('audit_log', "entity_type = 'booking' AND action = 'updated'"));
    }

    public function testTheBookingMayOverlapItselfButNeverAnotherBookingOrABlock(): void
    {
        $id = $this->book('2027-06-10', '2027-06-15');
        $other = $this->book('2027-06-20', '2027-06-25');
        $this->service->createBlock($this->apartmentId(), '2027-07-01', '2027-07-05');

        // Longer, overlapping its own old dates: fine.
        $this->service->updateBooking($id, $this->change(['check_in' => '2027-06-08', 'check_out' => '2027-06-17']), $this->version($id));
        self::assertSame('2027-06-08', $this->scalar('SELECT check_in FROM {{bookings}} WHERE id = ?', [$id]));

        foreach ([['2027-06-18', '2027-06-22'], ['2027-06-24', '2027-06-30'], ['2027-06-30', '2027-07-02'], ['2027-07-03', '2027-07-04']] as [$in, $out]) {
            $before = $this->row('SELECT * FROM {{bookings}} WHERE id = ?', [$id]);
            try {
                $this->service->updateBooking($id, $this->change(['check_in' => $in, 'check_out' => $out]), $this->version($id));
                self::fail("$in..$out must be refused");
            } catch (ConflictException) {
                self::assertSame($before, $this->row('SELECT * FROM {{bookings}} WHERE id = ?', [$id]), 'nothing changed');
            }
        }
        self::assertSame($other, (int) $this->scalar("SELECT id FROM {{bookings}} WHERE check_in = '2027-06-20'"));
        self::assertSame(0, $this->overlapViolations());
    }

    public function testACancelledBookingCannotBeModified(): void
    {
        $id = $this->book('2027-06-10', '2027-06-15');
        $version = $this->version($id);
        $this->service->cancelBooking($id);

        $this->expectException(StateException::class);
        $this->service->updateBooking($id, $this->change(['adults' => 3]), $version);
    }

    public function testTwoTabsOnTheSameBookingAreNotSilentlyOverwritten(): void
    {
        $id = $this->book('2027-06-10', '2027-06-15');
        $version = $this->version($id);
        $this->service->updateBooking($id, $this->change(['adults' => 3]), $version);

        $this->expectException(StaleVersionException::class);
        $this->service->updateBooking($id, $this->change(['adults' => 4]), $version);
    }

    public function testCapacityIsAHardLimitAndTheMinimumIsAWarningOnlyWhenTheGroupChanges(): void
    {
        $this->db->exec("UPDATE {{apartments}} SET max_guests = 4, min_guests_enabled = 1, min_guests = 2 WHERE slug = 'margherita'");
        $id = $this->book('2027-06-10', '2027-06-15'); // 2 adults

        try {
            $this->service->updateBooking($id, $this->change(['adults' => 5]), $this->version($id), true);
            self::fail('over capacity');
        } catch (ValidationException $e) {
            self::assertSame(['guests' => 'over_capacity'], $e->errors());
        }

        try {
            $this->service->updateBooking($id, $this->change(['adults' => 1]), $this->version($id));
            self::fail('a warning is expected');
        } catch (WarningsException $e) {
            self::assertSame(['guests' => 'below_min_guests'], $e->warnings());
        }
        self::assertSame(2, (int) $this->scalar('SELECT adults FROM {{bookings}} WHERE id = ?', [$id]));
        $this->service->updateBooking($id, $this->change(['adults' => 1]), $this->version($id), true);
        self::assertSame(1, (int) $this->scalar('SELECT adults FROM {{bookings}} WHERE id = ?', [$id]));

        // Already below the minimum: an unrelated change (a note) is not nagged about.
        $this->service->updateBooking($id, $this->change(['adults' => 1, 'notes' => 'solo una nota']), $this->version($id));
        self::assertSame('solo una nota', $this->scalar('SELECT notes FROM {{bookings}} WHERE id = ?', [$id]));
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function badChanges(): array
    {
        return [
            'dates reversed' => [['check_in' => '2027-06-15', 'check_out' => '2027-06-10'], 'check_out'],
            'no name' => [['guest_name' => '   '], 'guest_name'],
            'bad email' => [['email' => 'non-una-email'], 'email'],
            'long notes' => [['notes' => str_repeat('x', 2001)], 'notes'],
            'bad total' => [['total_cents' => 'abc'], 'total_cents'],
            'zero adults' => [['adults' => 0], 'adults'],
        ];
    }

    /** @param array<string, mixed> $over */
    #[DataProvider('badChanges')]
    public function testInvalidValuesAreRefusedWithTheFieldAndNothingChanges(array $over, string $field): void
    {
        $id = $this->book('2027-06-10', '2027-06-15');
        try {
            $this->service->updateBooking($id, $this->change($over), $this->version($id));
            self::fail('refused');
        } catch (ValidationException $e) {
            self::assertArrayHasKey($field, $e->errors());
        }
        self::assertSame(1, $this->version($id));
    }

    public function testTheRequestStaysAsItWasAndNoEmailIsQueued(): void
    {
        $requestId = $this->service->createRequest($this->requestInput('2027-06-10', '2027-06-14'))['id'];
        $bookingId = $this->service->confirmRequest($requestId)['booking_id'];
        $mails = $this->rows('email_outbox');
        $request = $this->row('SELECT * FROM {{booking_requests}} WHERE id = ?', [$requestId]);

        $this->service->updateBooking($bookingId, $this->change(['check_in' => '2027-06-12', 'check_out' => '2027-06-16', 'guest_name' => 'Mario Rossi', 'email' => 'mario.rossi@example.com']), $this->version($bookingId));

        self::assertSame($request, $this->row('SELECT * FROM {{booking_requests}} WHERE id = ?', [$requestId]), 'the record of what the guest asked is untouched');
        self::assertSame($mails, $this->rows('email_outbox'), 'no e-mail');
        self::assertSame($requestId, (int) $this->scalar('SELECT booking_request_id FROM {{bookings}} WHERE id = ?', [$bookingId]));
    }

    // === Restore a cancelled booking ======================================================

    public function testACancelledBookingComesBackWhenItsDatesAreStillFree(): void
    {
        $requestId = $this->service->createRequest($this->requestInput('2027-06-10', '2027-06-14'))['id'];
        $bookingId = $this->service->confirmRequest($requestId)['booking_id'];
        $this->service->cancelBooking($bookingId, 'errore');
        self::assertSame('cancelled', $this->scalar('SELECT status FROM {{booking_requests}} WHERE id = ?', [$requestId]));

        $this->service->restoreBooking($bookingId);

        $row = $this->row('SELECT * FROM {{bookings}} WHERE id = ?', [$bookingId]);
        self::assertSame('confirmed', $row['status']);
        self::assertNull($row['cancelled_at']);
        self::assertNull($row['cancellation_reason']);
        self::assertSame('confirmed', $this->scalar('SELECT status FROM {{booking_requests}} WHERE id = ?', [$requestId]), 'the request is consistent again');
        self::assertSame(1, $this->rows('audit_log', "entity_type = 'booking' AND summary LIKE '%ripristinata%'"), 'the restoration is in the history');
        self::assertSame(1, $this->rows('audit_log', "entity_type = 'booking_request' AND summary = 'Richiesta cancelled → confirmed'"));
        self::assertSame(0, $this->overlapViolations());
        // The dates are occupied again.
        $this->expectException(ConflictException::class);
        $this->book('2027-06-12', '2027-06-13');
    }

    public function testItIsRefusedWhenSomebodyTookTheDatesMeanwhile(): void
    {
        $id = $this->book('2027-06-10', '2027-06-15');
        $this->service->cancelBooking($id);
        $this->book('2027-06-12', '2027-06-14'); // another booking took part of the dates

        try {
            $this->service->restoreBooking($id);
            self::fail('the dates are taken');
        } catch (ConflictException) {
            self::assertSame('cancelled', $this->scalar('SELECT status FROM {{bookings}} WHERE id = ?', [$id]), 'it stays cancelled');
        }
        self::assertSame(0, $this->overlapViolations());
    }

    public function testItIsRefusedWhenABlockCoversTheDates(): void
    {
        $id = $this->book('2027-06-10', '2027-06-15');
        $this->service->cancelBooking($id);
        $this->service->createBlock($this->apartmentId(), '2027-06-14', '2027-06-20');

        $this->expectException(ConflictException::class);
        $this->service->restoreBooking($id);
    }

    public function testRestoringTwiceOrAConfirmedBookingGivesAClearRefusal(): void
    {
        $id = $this->book('2027-06-10', '2027-06-15');
        try {
            $this->service->restoreBooking($id);
            self::fail('a confirmed booking has nothing to restore');
        } catch (StateException $e) {
            self::assertSame('booking_not_cancelled', $e->reason);
        }
        $this->service->cancelBooking($id);
        $this->service->restoreBooking($id);
        $this->expectException(StateException::class);
        $this->service->restoreBooking($id);
    }

    public function testRestoringQueuesNoEmail(): void
    {
        $requestId = $this->service->createRequest($this->requestInput('2027-06-10', '2027-06-14'))['id'];
        $bookingId = $this->service->confirmRequest($requestId)['booking_id'];
        $this->service->cancelBooking($bookingId);
        $mails = $this->rows('email_outbox');
        $this->service->restoreBooking($bookingId);
        self::assertSame($mails, $this->rows('email_outbox'));
    }

    // === Close every apartment ==========================================================

    public function testASeasonalClosureBlocksEveryActiveApartmentInOneAction(): void
    {
        $this->db->exec("UPDATE {{apartments}} SET is_active = 0 WHERE slug = 'viola'");

        $ids = $this->service->createBlockForAll('2027-01-15', '2027-02-15', 'chiusura invernale');

        self::assertCount(5, $ids, 'the inactive apartment is left out');
        self::assertSame(5, $this->rows('availability_blocks', "start_date = '2027-01-15' AND end_date = '2027-02-15'"));
        self::assertSame(5, $this->rows('audit_log', "entity_type = 'availability_block' AND action = 'created'"));
        self::assertSame(0, $this->rows('availability_blocks', "apartment_id = " . $this->apartmentId('viola')));
        self::assertSame(0, $this->overlapViolations());
    }

    public function testAConflictOnOneApartmentCreatesNothingAndNamesIt(): void
    {
        $this->book('2027-01-20', '2027-01-25', 'rosa');

        try {
            $this->service->createBlockForAll('2027-01-15', '2027-02-15');
            self::fail('a booking is in the way');
        } catch (ConflictException $e) {
            self::assertSame('Rosa', $e->conflicts()[0]['apartment_name']);
            self::assertSame('booking', $e->conflicts()[0]['type']); // the Italian message comes with the admin pages (phase 2)
        }
        self::assertSame(0, $this->rows('availability_blocks'), 'all or nothing');
        self::assertSame(0, $this->rows('audit_log', "entity_type = 'availability_block'"));
    }

    public function testClosureValidatesDatesAndReason(): void
    {
        foreach ([['2027-02-15', '2027-01-15'], ['bad', '2027-01-15']] as [$a, $b]) {
            try {
                $this->service->createBlockForAll($a, $b);
                self::fail('invalid dates');
            } catch (ValidationException) {
                self::assertSame(0, $this->rows('availability_blocks'));
            }
        }
        $this->expectException(ValidationException::class);
        $this->service->createBlockForAll('2027-01-15', '2027-01-20', str_repeat('x', 256));
    }

    // === Copy rate periods ===============================================================

    private function config(): PricingConfigService
    {
        return new PricingConfigService($this->db);
    }

    private function rate(string $slug, string $start, string $end, int $cents = 10000, ?int $min = null, bool $active = true, string $label = '[TEST] Periodo'): int
    {
        return $this->config()->createRate(F::rateInput($this->apartmentId($slug), $label, $start, $end, $cents, $min, $active));
    }

    /** No two active periods of one apartment may share a night: the invariant the copy must never break. */
    private function assertNoRateOverlaps(): void
    {
        $overlaps = (int) $this->scalar('SELECT COUNT(*) FROM {{seasonal_rates}} a JOIN {{seasonal_rates}} b ON a.apartment_id = b.apartment_id AND a.id < b.id AND a.is_active = 1 AND b.is_active = 1 AND a.start_date < b.end_date AND a.end_date > b.start_date');
        self::assertSame(0, $overlaps, 'overlapping active rate periods');
    }

    public function testPeriodsAreCopiedToOtherApartmentsWithAllTheirValues(): void
    {
        $a = $this->rate('margherita', '2027-06-01', '2027-07-01', 12000, 3, true, '[TEST] Alta');
        $b = $this->rate('margherita', '2027-07-01', '2027-08-01', 15000, null, false, '[TEST] Spenta');

        $result = $this->config()->copyRatesToApartments($this->apartmentId('margherita'), [$a, $b], [$this->apartmentId('rosa'), $this->apartmentId('viola')]);

        self::assertSame(4, $result['created']);
        self::assertSame([], $result['skipped']);
        foreach (['rosa', 'viola'] as $slug) {
            $copies = $this->db->prepare('SELECT label, start_date, end_date, nightly_rate_cents, min_nights, is_active FROM {{seasonal_rates}} WHERE apartment_id = ? ORDER BY start_date');
            $copies->execute([$this->apartmentId($slug)]);
            self::assertSame([
                ['label' => '[TEST] Alta', 'start_date' => '2027-06-01', 'end_date' => '2027-07-01', 'nightly_rate_cents' => 12000, 'min_nights' => 3, 'is_active' => 1],
                ['label' => '[TEST] Spenta', 'start_date' => '2027-07-01', 'end_date' => '2027-08-01', 'nightly_rate_cents' => 15000, 'min_nights' => null, 'is_active' => 0],
            ], $copies->fetchAll(\PDO::FETCH_ASSOC), $slug);
        }
        self::assertSame(4, $this->rows('audit_log', "entity_type = 'seasonal_rate' AND action = 'created' AND summary LIKE 'Tariffa copiata%'"));
        $this->assertNoRateOverlaps();
    }

    public function testACopyNeverGoesOverAnActivePeriodOfTheTarget(): void
    {
        $a = $this->rate('margherita', '2027-06-01', '2027-07-01', 12000, null, true, '[TEST] Alta');
        $existing = $this->rate('rosa', '2027-06-15', '2027-07-15', 9000, null, true, '[TEST] Di Rosa');

        $result = $this->config()->copyRatesToApartments($this->apartmentId('margherita'), [$a], [$this->apartmentId('rosa'), $this->apartmentId('viola')]);

        self::assertSame(1, $result['created'], 'only Viola got it');
        self::assertCount(1, $result['skipped']);
        self::assertSame('Rosa', $result['skipped'][0]['apartment']);
        self::assertSame(9000, (int) $this->scalar('SELECT nightly_rate_cents FROM {{seasonal_rates}} WHERE id = ?', [$existing]), 'what Rosa had is untouched');
        self::assertSame(1, $this->rows('seasonal_rates', 'apartment_id = ' . $this->apartmentId('rosa')));
        $this->assertNoRateOverlaps();
    }

    public function testOnlyPeriodsOfTheSourceApartmentCanBeCopied(): void
    {
        $theirs = $this->rate('rosa', '2027-06-01', '2027-07-01');
        $this->expectException(StateException::class);
        $this->config()->copyRatesToApartments($this->apartmentId('margherita'), [$theirs], [$this->apartmentId('viola')]);
    }

    public function testCopyNeedsPeriodsAndTargets(): void
    {
        $a = $this->rate('margherita', '2027-06-01', '2027-07-01');
        foreach ([[[], [$this->apartmentId('rosa')]], [[$a], []], [[$a], [$this->apartmentId('margherita')]]] as [$rates, $targets]) {
            try {
                $this->config()->copyRatesToApartments($this->apartmentId('margherita'), $rates, $targets);
                self::fail('refused');
            } catch (ValidationException $e) {
                self::assertNotSame([], $e->errors());
            }
        }
        self::assertSame(1, $this->rows('seasonal_rates'));
    }

    public function testAnUnknownApartmentIsRefused(): void
    {
        $a = $this->rate('margherita', '2027-06-01', '2027-07-01');
        $this->expectException(StateException::class);
        $this->config()->copyRatesToApartments($this->apartmentId('margherita'), [$a], [99999]);
    }

    /** @return array<string, array{string, int, string}> */
    public static function yearShifts(): array
    {
        return [
            'an ordinary day' => ['2027-06-10', 1, '2028-06-10'],
            'into a leap year' => ['2027-02-28', 1, '2028-02-28'],
            '29 February into a common year' => ['2028-02-29', 1, '2029-02-28'],
            '29 February into another leap year' => ['2028-02-29', 4, '2032-02-29'],
            '1 March keeps its day' => ['2028-03-01', 1, '2029-03-01'],
            '31 December' => ['2027-12-31', 1, '2028-12-31'],
            '31 January' => ['2027-01-31', 1, '2028-01-31'],
        ];
    }

    #[DataProvider('yearShifts')]
    public function testShiftingADateByYears(string $date, int $years, string $expected): void
    {
        self::assertSame($expected, PricingConfigService::shiftYears($date, $years));
    }

    public function testASeasonIsCopiedToTheNextYearIncludingLeapDays(): void
    {
        $a = $this->rate('margherita', '2027-06-01', '2027-09-01', 12000, 3, true, '[TEST] Estate');
        $b = $this->rate('margherita', '2027-12-20', '2028-01-08', 14000, 5, true, '[TEST] Capodanno');
        $c = $this->rate('margherita', '2028-02-10', '2028-03-05', 9000, null, true, '[TEST] Febbraio (bisestile)');

        $result = $this->config()->copyRatesToLaterYear($this->apartmentId('margherita'), [$a, $b, $c], 1);

        self::assertSame(3, $result['created']);
        $rows = $this->db->query('SELECT label, start_date, end_date FROM {{seasonal_rates}} WHERE start_date >= \'2028-06-01\' OR end_date >= \'2029-01-01\' OR start_date >= \'2028-12-01\' OR start_date = \'2029-02-10\' ORDER BY start_date')->fetchAll(\PDO::FETCH_ASSOC);
        $found = array_column($rows, null, 'label');
        self::assertSame(['2028-06-01', '2028-09-01'], [$found['[TEST] Estate']['start_date'], $found['[TEST] Estate']['end_date']]);
        self::assertSame(['2028-12-20', '2029-01-08'], [$found['[TEST] Capodanno']['start_date'], $found['[TEST] Capodanno']['end_date']]);
        self::assertSame(['2029-02-10', '2029-03-05'], [$found['[TEST] Febbraio (bisestile)']['start_date'], $found['[TEST] Febbraio (bisestile)']['end_date']]);
        $this->assertNoRateOverlaps();
    }

    public function testCopyingTwiceNeverDuplicatesAPeriod(): void
    {
        $a = $this->rate('margherita', '2027-06-01', '2027-09-01');
        $first = $this->config()->copyRatesToLaterYear($this->apartmentId('margherita'), [$a], 1);
        $second = $this->config()->copyRatesToLaterYear($this->apartmentId('margherita'), [$a], 1);

        self::assertSame(1, $first['created']);
        self::assertSame(0, $second['created']);
        self::assertCount(1, $second['skipped']);
        self::assertSame(2, $this->rows('seasonal_rates'));
        $this->assertNoRateOverlaps();
    }

    public function testAPeriodThatWouldCollapseIsSkippedNotCreated(): void
    {
        // 28 February -> 29 February 2028 (a one-night period in a leap year): next year both ends are 28 February.
        $a = $this->rate('margherita', '2028-02-28', '2028-02-29');
        $result = $this->config()->copyRatesToLaterYear($this->apartmentId('margherita'), [$a], 1);

        self::assertSame(0, $result['created']);
        self::assertCount(1, $result['skipped']);
        self::assertSame(1, $this->rows('seasonal_rates'));
    }

    // === Suggested total and simulator ====================================================

    private function priceList(): void
    {
        $this->db->exec("UPDATE {{apartments}} SET max_guests = 4 WHERE slug = 'margherita'");
        $this->rate('margherita', '2027-05-01', '2027-09-01', 10000);
        $this->config()->createRule(F::ruleInput('adult', 'per_night', 1500, 2));
    }

    public function testTheSuggestedTotalIsWhatTheGuestWouldBeQuoted(): void
    {
        $this->priceList();
        $input = ['apartment_id' => $this->apartmentId(), 'check_in' => '2027-06-10', 'check_out' => '2027-06-14', 'adults' => 3, 'children' => 0, 'pets' => 0];

        $suggested = $this->service->suggestedQuote($input);
        $public = $this->service->previewRequest($this->requestInput('2027-06-10', '2027-06-14', ['adults' => 3]))['quote'];

        self::assertSame(40000 + 6000, $suggested->totalCents);
        self::assertSame($public->totalCents, $suggested->totalCents);
        self::assertSame(0, $this->rows('bookings'), 'nothing is written');
    }

    public function testNoSuggestionWhenTheListDoesNotCoverTheNights(): void
    {
        $this->priceList();
        $quote = $this->service->suggestedQuote(['apartment_id' => $this->apartmentId(), 'check_in' => '2027-10-10', 'check_out' => '2027-10-12', 'adults' => 2]);
        self::assertNull($quote->totalCents);
    }

    public function testSuggestionRefusesBadInput(): void
    {
        $this->expectException(ValidationException::class);
        $this->service->suggestedQuote(['apartment_id' => $this->apartmentId(), 'check_in' => '2027-06-14', 'check_out' => '2027-06-10', 'adults' => 2]);
    }

    private function simulator(): StaySimulator
    {
        return new StaySimulator($this->db, new ConfiguredPriceQuoter(new PricingRepository($this->db)), self::TODAY);
    }

    public function testTheSimulatorGivesTheSamePriceAsThePublicRequestForEveryApartment(): void
    {
        $this->priceList();
        $this->rate('rosa', '2027-05-01', '2027-09-01', 8000);
        $this->db->exec("UPDATE {{apartments}} SET max_guests = 4 WHERE slug = 'rosa'");

        $result = $this->simulator()->simulate(StayDates::fromStrings('2027-06-10', '2027-06-14'), GuestCounts::from(3, 0, 0));

        $byName = [];
        foreach ($result['rows'] as $row) {
            $byName[$row['apartment']['name']] = $row;
        }
        self::assertNull($result['dateNote']);
        self::assertSame([], $byName['Margherita']['problems']);
        $public = $this->service->previewRequest($this->requestInput('2027-06-10', '2027-06-14', ['adults' => 3]))['quote'];
        self::assertSame($public->totalCents, $byName['Margherita']['quote']->totalCents, 'the same number as the public flow');
        self::assertSame($public->summary('it'), $byName['Margherita']['quote']->summary('it'), 'the same lines');
        $rosaPublic = $this->service->previewRequest($this->requestInput('2027-06-10', '2027-06-14', ['adults' => 3, 'apartment_id' => $this->apartmentId('rosa')]))['quote'];
        self::assertSame($rosaPublic->totalCents, $byName['Rosa']['quote']->totalCents);
        self::assertCount(6, $result['rows'], 'every active apartment');
    }

    public function testTheSimulatorSaysWhyAnApartmentCannotTakeTheRequest(): void
    {
        $this->priceList();
        $this->db->exec("UPDATE {{apartments}} SET min_guests_enabled = 1, min_guests = 2, max_children = 0, max_pets = 0 WHERE slug = 'margherita'");
        $this->db->exec("UPDATE {{apartments}} SET accepts_online_requests = 0 WHERE slug = 'rosa'");
        $this->book('2027-06-12', '2027-06-13', 'girasole');
        $this->rate('girasole', '2027-05-01', '2027-09-01', 10000, 6);

        $rows = [];
        foreach ($this->simulator()->simulate(StayDates::fromStrings('2027-06-10', '2027-06-14'), GuestCounts::from(1, 1, 1))['rows'] as $row) {
            $rows[$row['apartment']['name']] = array_column($row['problems'], 'code');
        }

        self::assertSame(['too_many_children'], $rows['Margherita'], 'the first rule that is broken');
        self::assertSame(['online_requests_off'], $rows['Rosa']);
        self::assertContains('not_available', $rows['Girasole']);
        self::assertContains('below_minimum_stay', $rows['Girasole']);
    }

    public function testTheSimulatorStillPricesDatesTheSiteWouldRefuse(): void
    {
        $this->priceList();
        $result = $this->simulator()->simulate(StayDates::fromStrings('2027-01-10', '2027-01-12'), GuestCounts::from(2, 0, 0));
        self::assertSame('check_in_too_soon', $result['dateNote'], 'today is inside the default notice');
        self::assertCount(6, $result['rows']);

        $past = $this->simulator()->simulate(StayDates::fromStrings('2026-12-01', '2026-12-03'), GuestCounts::from(2, 0, 0));
        self::assertSame('check_in_in_past', $past['dateNote']);
    }

    public function testTheSimulatorWritesNothing(): void
    {
        $this->priceList();
        $tables = ['bookings', 'booking_requests', 'availability_blocks', 'audit_log', 'email_outbox'];
        $before = array_map(fn (string $t): int => $this->rows($t), $tables);
        $this->simulator()->simulate(StayDates::fromStrings('2027-06-10', '2027-06-14'), GuestCounts::from(2, 0, 0));
        self::assertSame($before, array_map(fn (string $t): int => $this->rows($t), $tables));
    }
}
