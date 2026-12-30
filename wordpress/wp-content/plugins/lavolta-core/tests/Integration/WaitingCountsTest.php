<?php

declare(strict_types=1);

namespace LaVolta\Tests\Integration;

use LaVolta\Repository\AdminQueryRepository;
use LaVolta\Tests\Support\DatabaseTestCase;

/** The counters of the menu: requests still to answer (arrival not passed) and messages not handled. */
final class WaitingCountsTest extends DatabaseTestCase
{
    private function request(string $reference, string $checkIn, string $checkOut, string $status): void
    {
        $this->db->prepare(
            'INSERT INTO {{booking_requests}} (reference, apartment_id, check_in, check_out, adults, first_name, last_name, email, phone, status, privacy_accepted_at, decided_at)
             VALUES (?, ?, ?, ?, 2, \'Prova\', \'Prova\', \'prova@example.test\', \'+39 333 1234567\', ?, UTC_TIMESTAMP(), ' . ($status === 'pending' ? 'NULL' : 'UTC_TIMESTAMP()') . ')'
        )->execute([$reference, $this->apartmentId(), $checkIn, $checkOut, $status]);
    }

    private function message(string $reference, string $status): void
    {
        $this->db->prepare(
            "INSERT INTO {{contact_messages}} (reference, first_name, last_name, email, phone, adults, privacy_accepted_at, status) VALUES (?, 'Anna', 'Neri', 'anna@example.test', '123', 2, UTC_TIMESTAMP(), ?)"
        )->execute([$reference, $status]);
    }

    public function testNothingWaiting(): void
    {
        self::assertSame(['requests' => 0, 'messages' => 0], (new AdminQueryRepository($this->db))->waitingCounts(self::TODAY));
    }

    public function testOnlyPendingRequestsWhoseArrivalHasNotPassedAndNewMessagesCount(): void
    {
        $this->request('LV-TODAY', self::TODAY, '2027-01-12', 'pending');        // arrives today: still to answer
        $this->request('LV-LATER', '2027-06-10', '2027-06-15', 'pending');
        $this->request('LV-PAST1', '2027-01-09', '2027-01-12', 'pending');       // expired: only a rejection is left
        $this->request('LV-DONE1', '2027-07-10', '2027-07-15', 'rejected');
        $this->message('MS-NEW00001', 'new');
        $this->message('MS-DONE0001', 'handled');

        self::assertSame(['requests' => 2, 'messages' => 1], (new AdminQueryRepository($this->db))->waitingCounts(self::TODAY));
    }
}
