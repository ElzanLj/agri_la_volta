<?php

declare(strict_types=1);

namespace LaVolta\Tests\Integration;

use LaVolta\Repository\ApartmentRepository;
use LaVolta\Tests\Support\DatabaseTestCase;

/** How many people the biggest apartment of the public form can hold (the word for large groups, D13). */
final class OnlineCapacityTest extends DatabaseTestCase
{
    private function capacity(): ?int
    {
        return (new ApartmentRepository($this->db))->onlineCapacity();
    }

    public function testTheBiggestCapacityOfTheApartmentsThatTakeOnlineRequests(): void
    {
        $this->db->exec('UPDATE {{apartments}} SET max_guests = 2, accepts_online_requests = 1, is_active = 1');
        $this->db->exec("UPDATE {{apartments}} SET max_guests = 5 WHERE slug = 'rosa'");
        $this->db->exec("UPDATE {{apartments}} SET max_guests = 9, accepts_online_requests = 0 WHERE slug = 'viola'");
        $this->db->exec("UPDATE {{apartments}} SET max_guests = 8, is_active = 0 WHERE slug = 'mimosa'");

        self::assertSame(5, $this->capacity());
    }

    public function testThereIsNoLimitWhenOneCapacityIsNotConfigured(): void
    {
        $this->db->exec('UPDATE {{apartments}} SET max_guests = 2, accepts_online_requests = 1, is_active = 1');
        $this->db->exec("UPDATE {{apartments}} SET max_guests = NULL WHERE slug = 'rosa'");

        self::assertNull($this->capacity());
    }

    public function testThereIsNoLimitWhenNoApartmentTakesOnlineRequests(): void
    {
        $this->db->exec('UPDATE {{apartments}} SET max_guests = 2, accepts_online_requests = 0');

        self::assertNull($this->capacity());
    }
}
