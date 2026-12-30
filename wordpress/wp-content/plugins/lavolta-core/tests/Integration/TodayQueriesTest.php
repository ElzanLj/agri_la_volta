<?php

declare(strict_types=1);

namespace LaVolta\Tests\Integration;

use DateTimeImmutable;
use DateTimeZone;
use LaVolta\Admin\CalendarMonth;
use LaVolta\Repository\AdminQueryRepository;
use LaVolta\Repository\ContactMessageRepository;
use LaVolta\Repository\ListFilters;
use LaVolta\Support\BusinessDay;
use LaVolta\Tests\Support\DatabaseTestCase;

/**
 * The queries of «Oggi» and the counters of the views of the lists (fase WP 9, block B). «Oggi» is the farm's date:
 * at 00:30 in Italy (22:30 UTC the evening before) the arrivals of the Italian day are «today».
 */
final class TodayQueriesTest extends DatabaseTestCase
{
    private function queries(): AdminQueryRepository
    {
        return new AdminQueryRepository($this->db);
    }

    private function request(string $reference, string $checkIn, string $checkOut, string $status, string $slug = 'margherita'): void
    {
        $this->db->prepare(
            'INSERT INTO {{booking_requests}} (reference, apartment_id, check_in, check_out, adults, first_name, last_name, email, phone, status, privacy_accepted_at, decided_at)
             VALUES (?, ?, ?, ?, 2, \'Prova\', ?, \'prova@example.test\', \'+39 333 1234567\', ?, UTC_TIMESTAMP(), ' . ($status === 'pending' ? 'NULL' : 'UTC_TIMESTAMP()') . ')'
        )->execute([$reference, $this->apartmentId($slug), $checkIn, $checkOut, $reference, $status]);
    }

    private function message(string $reference, string $status, string $createdAt): void
    {
        $this->db->prepare(
            "INSERT INTO {{contact_messages}} (reference, first_name, last_name, email, phone, adults, message, privacy_accepted_at, status, created_at)
             VALUES (?, 'Anna', 'Neri', 'anna@example.test', '123', 2, 'Una domanda', UTC_TIMESTAMP(), ?, ?)"
        )->execute([$reference, $status, $createdAt]);
    }

    public function testArrivalsAndDeparturesOfTheItalianDayAtHalfPastMidnight(): void
    {
        $today = BusinessDay::today(new DateTimeImmutable('2027-08-09 22:30:00', new DateTimeZone('UTC')));
        self::assertSame('2027-08-10', $today, 'in UTC it is still the 9th');

        $leaving = $this->book('2027-08-05', '2027-08-10', 'girasole');
        $arriving = $this->book('2027-08-10', '2027-08-13', 'rosa');
        $inHouse = $this->book('2027-08-09', '2027-08-12');
        $this->book('2027-08-17', '2027-08-20', 'girasole'); // the 8th day: outside the week
        $gone = $this->book('2027-08-11', '2027-08-14', 'girasole');
        $this->service->cancelBooking($gone);

        $movements = $this->queries()->movements($today, CalendarMonth::addDays($today, 7));

        self::assertSame([
            ['2027-08-10', 'departure', $leaving],
            ['2027-08-10', 'arrival', $arriving],
            ['2027-08-12', 'departure', $inHouse],
            ['2027-08-13', 'departure', $arriving],
        ], array_map(static fn (array $m): array => [(string) $m['day'], (string) $m['kind'], (int) $m['id']], $movements), 'departures first on the same day; cancelled and later ones out');

        // With the UTC date the arrival of yesterday would be "today": the explicit time zone keeps it out.
        self::assertNotContains('2027-08-09', array_column($movements, 'day'));
    }

    public function testTonight(): void
    {
        $this->book('2027-08-09', '2027-08-12');                       // margherita: in house
        $this->book('2027-08-05', '2027-08-10', 'girasole');           // leaves today: free tonight
        $this->service->createBlock($this->apartmentId('rosa'), '2027-08-10', '2027-08-11', 'lavori');

        $tonight = array_column($this->queries()->occupancyOn('2027-08-10'), null, 'name');

        self::assertSame(6, count($tonight));
        self::assertNotNull($tonight['Margherita']['booking_id']);
        self::assertSame('Cliente Telefono', $tonight['Margherita']['guest_name']);
        self::assertNull($tonight['Girasole']['booking_id'], 'the day of departure is a free night');
        self::assertFalse($tonight['Girasole']['closed']);
        self::assertTrue($tonight['Rosa']['closed']);
        self::assertNull($tonight['Rosa']['booking_id']);
    }

    public function testRequestsToAnswerAndExpiredOnesAreCountedApart(): void
    {
        $this->request('LV-LATER', '2027-09-01', '2027-09-05', 'pending');
        $this->request('LV-TODAY', self::TODAY, '2027-01-12', 'pending');
        $this->request('LV-PAST1', '2027-01-09', '2027-01-12', 'pending');
        $this->request('LV-PAST2', '2027-01-01', '2027-01-03', 'pending');
        $this->request('LV-DONE1', '2027-02-01', '2027-02-03', 'confirmed');

        $queries = $this->queries();
        self::assertSame(['LV-TODAY', 'LV-LATER'], array_column($queries->pendingRequestsByArrival(self::TODAY, 5), 'reference'), 'nearest arrival first, expired out');
        self::assertSame(['LV-TODAY'], array_column($queries->pendingRequestsByArrival(self::TODAY, 1), 'reference'));
        self::assertSame(2, $queries->expiredPendingCount(self::TODAY));
        self::assertSame(2, $queries->waitingCounts(self::TODAY)['requests'], 'the counter of the menu does not count the expired ones');
    }

    public function testTheNewestNewMessages(): void
    {
        $this->message('MS-OLD00001', 'new', '2027-01-01 10:00:00');
        $this->message('MS-NEW00001', 'new', '2027-01-09 10:00:00');
        $this->message('MS-DONE0001', 'handled', '2027-01-09 11:00:00');
        $this->message('MS-MID00001', 'new', '2027-01-05 10:00:00');

        $messages = new ContactMessageRepository($this->db);
        self::assertSame(['MS-NEW00001', 'MS-MID00001'], array_column($messages->recent(2), 'reference'));
        self::assertEqualsCanonicalizing(['new' => 3, 'handled' => 1], $messages->countsByStatus());
    }

    public function testTheCountersOfTheViewsFollowTheOtherFilters(): void
    {
        $this->request('LV-A', '2027-06-10', '2027-06-12', 'pending');
        $this->request('LV-B', '2027-06-10', '2027-06-12', 'rejected');
        $this->request('LV-C', '2027-06-10', '2027-06-12', 'pending', 'rosa');

        $statuses = ['pending' => '', 'confirmed' => '', 'rejected' => '', 'cancelled' => ''];
        $rosa = ListFilters::fromQuery(['appartamento' => (string) $this->apartmentId('rosa')], $statuses, defaultView: ['stato' => 'pending']);
        self::assertSame(['pending' => 1], $this->queries()->requestCountsByStatus($rosa));
        $all = ListFilters::fromQuery(['stato' => 'tutte'], $statuses);
        self::assertEqualsCanonicalizing(['pending' => 2, 'rejected' => 1], $this->queries()->requestCountsByStatus($all));

        // Bookings: «In arrivo e in corso» = departure today or later; the one leaving today is still there.
        $this->book('2027-01-05', self::TODAY, 'rosa');
        $this->book('2027-01-01', '2027-01-04', 'rosa');
        $this->book('2027-02-01', '2027-02-04');
        $gone = $this->book('2027-03-01', '2027-03-04');
        $this->service->cancelBooking($gone);
        $bookingStatuses = ['confirmed' => '', 'cancelled' => ''];
        $default = ListFilters::fromQuery([], $bookingStatuses, defaultView: ['stato' => 'confirmed', 'periodo' => 'future'], withPeriod: true);
        self::assertSame(['future' => 2, 'past' => 1, 'cancelled' => 1, 'all' => 4], $this->queries()->bookingViewCounts($default, self::TODAY));
        $rows = $this->queries()->bookings($default, true, self::TODAY);
        self::assertSame([self::TODAY, '2027-02-04'], array_column($rows, 'check_out'), 'the nearest first');
        self::assertSame(2, $this->queries()->countBookings($default, self::TODAY));

        // Closed dates: «Da oggi in poi» = a night from today on.
        $this->service->createBlock($this->apartmentId('girasole'), '2027-01-11', '2027-01-13');
        $this->service->createBlock($this->apartmentId('girasole'), '2027-04-01', '2027-04-03');
        $this->db->prepare('INSERT INTO {{availability_blocks}} (apartment_id, start_date, end_date, reason) VALUES (?, ?, ?, NULL)')
            ->execute([$this->apartmentId('girasole'), '2027-01-02', self::TODAY]); // ended this morning
        self::assertSame(['future' => 2, 'past' => 1, 'all' => 3], $this->queries()->blockViewCounts(null, null, null, self::TODAY));
        self::assertSame(['2027-01-11', '2027-04-01'], array_column($this->queries()->blocks(null, null, null, 'future', self::TODAY), 'start_date'), 'the next ones first');
        self::assertSame(['2027-01-02'], array_column($this->queries()->blocks(null, null, null, 'past', self::TODAY), 'start_date'));
    }
}
