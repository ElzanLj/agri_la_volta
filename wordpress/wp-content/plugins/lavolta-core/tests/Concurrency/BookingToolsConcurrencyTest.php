<?php

declare(strict_types=1);

namespace LaVolta\Tests\Concurrency;

use LaVolta\Service\ConsistencyChecker;
use LaVolta\Tests\Support\DatabaseTestCase;

/**
 * Prompt 23 (D13): the new operations that move or free dates - modify a booking, restore a cancelled one, close every apartment -
 * racing with each other and with the existing ones. Same method as ConcurrencyTest: separate PHP processes released together,
 * rounds, and after every round the database itself is checked (overlaps, and the consistency check of prompt 15).
 */
final class BookingToolsConcurrencyTest extends DatabaseTestCase
{
    private const ROUNDS = 6;
    private const START_DELAY = 1.0;

    /** @param list<array{action: string, params: array<string, mixed>}> $jobs @return list<array<string, mixed>> */
    private function runParallel(array $jobs): array
    {
        $startAt = microtime(true) + self::START_DELAY;
        $processes = [];
        foreach ($jobs as $i => $job) {
            $command = [PHP_BINARY, dirname(__DIR__) . '/Support/worker.php', json_encode($job + ['start_at' => $startAt], JSON_THROW_ON_ERROR)];
            $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
            self::assertIsResource($process, "could not start worker $i");
            $processes[$i] = [$process, $pipes];
        }
        $results = [];
        foreach ($processes as $i => [$process, $pipes]) {
            $stdout = stream_get_contents($pipes[1]);
            $stderr = stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            proc_close($process);
            $decoded = json_decode(trim((string) $stdout), true);
            self::assertIsArray($decoded, "worker $i produced no valid output. stdout=[$stdout] stderr=[$stderr]");
            $results[$i] = $decoded;
        }
        return $results;
    }

    /** @param list<array<string, mixed>> $results */
    private function assertOnlyBusinessRefusals(array $results, string $context): void
    {
        foreach ($results as $i => $result) {
            if (($result['ok'] ?? false) !== true) {
                self::assertContains($result['error'] ?? null, ['conflict', 'state', 'stale'], "$context: worker $i failed unexpectedly: " . json_encode($result));
            }
        }
    }

    /** @param list<array<string, mixed>> $results */
    private function countOk(array $results): int
    {
        return count(array_filter($results, static fn (array $r): bool => $r['ok'] === true));
    }

    private function assertConsistent(string $context): void
    {
        self::assertSame(0, $this->overlapViolations(), "$context: overlapping bookings");
        self::assertSame([], (new ConsistencyChecker($this->db))->run(), "$context: the consistency check found something");
    }

    /** @param array<string, mixed> $over @return array<string, mixed> */
    private function change(array $over = []): array
    {
        return $over + ['check_in' => '2027-06-10', 'check_out' => '2027-06-15', 'adults' => 2, 'children' => 0, 'pets' => 0, 'guest_name' => 'Cliente Telefono', 'email' => '', 'phone' => '', 'total_cents' => null, 'notes' => ''];
    }

    private function version(int $bookingId): int
    {
        return (int) $this->scalar('SELECT row_version FROM {{bookings}} WHERE id = ?', [$bookingId]);
    }

    public function testTwoBookingsMovedOntoTheSameFreeDatesOnlyOneWins(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $this->resetDatabase();
            $a = $this->book('2027-06-01', '2027-06-04');
            $b = $this->book('2027-06-05', '2027-06-08');

            $results = $this->runParallel([
                ['action' => 'update_booking', 'params' => ['booking_id' => $a, 'version' => $this->version($a), 'input' => $this->change(['check_in' => '2027-06-20', 'check_out' => '2027-06-25'])]],
                ['action' => 'update_booking', 'params' => ['booking_id' => $b, 'version' => $this->version($b), 'input' => $this->change(['check_in' => '2027-06-22', 'check_out' => '2027-06-27'])]],
            ]);

            $ctx = "round $round";
            $this->assertOnlyBusinessRefusals($results, $ctx);
            self::assertSame(1, $this->countOk($results), "$ctx: exactly one move wins: " . json_encode($results));
            $moved = (int) $this->scalar("SELECT COUNT(*) FROM {{bookings}} WHERE check_in >= '2027-06-20'");
            self::assertSame(1, $moved, $ctx);
            $this->assertConsistent($ctx);
        }
    }

    public function testAModificationRacingWithANewBookingOnTheSameFreeDates(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $this->resetDatabase();
            $a = $this->book('2027-06-01', '2027-06-04');

            $results = $this->runParallel([
                ['action' => 'update_booking', 'params' => ['booking_id' => $a, 'version' => $this->version($a), 'input' => $this->change(['check_in' => '2027-06-20', 'check_out' => '2027-06-25'])]],
                ['action' => 'manual', 'params' => ['input' => $this->manualInput('2027-06-22', '2027-06-24', ['guest_name' => 'Telefono'])]],
            ]);

            $ctx = "round $round";
            $this->assertOnlyBusinessRefusals($results, $ctx);
            self::assertSame(1, $this->countOk($results), "$ctx: " . json_encode($results));
            $this->assertConsistent($ctx);
        }
    }

    public function testAModificationRacingWithABlock(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $this->resetDatabase();
            $a = $this->book('2027-06-01', '2027-06-04');

            $results = $this->runParallel([
                ['action' => 'update_booking', 'params' => ['booking_id' => $a, 'version' => $this->version($a), 'input' => $this->change(['check_in' => '2027-06-20', 'check_out' => '2027-06-25'])]],
                ['action' => 'block', 'params' => ['apartment_id' => $this->apartmentId(), 'start' => '2027-06-22', 'end' => '2027-06-24', 'reason' => 'lavori']],
            ]);

            $ctx = "round $round";
            $this->assertOnlyBusinessRefusals($results, $ctx);
            self::assertSame(1, $this->countOk($results), "$ctx: " . json_encode($results));
            $this->assertConsistent($ctx);
        }
    }

    public function testAModificationRacingWithAConfirmationOfARequest(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $this->resetDatabase();
            $a = $this->book('2027-06-01', '2027-06-04');
            $requestId = $this->service->createRequest($this->requestInput('2027-06-21', '2027-06-24'))['id'];

            $results = $this->runParallel([
                ['action' => 'update_booking', 'params' => ['booking_id' => $a, 'version' => $this->version($a), 'input' => $this->change(['check_in' => '2027-06-20', 'check_out' => '2027-06-25'])]],
                ['action' => 'confirm', 'params' => ['request_id' => $requestId]],
            ]);

            $ctx = "round $round";
            $this->assertOnlyBusinessRefusals($results, $ctx);
            self::assertSame(1, $this->countOk($results), "$ctx: " . json_encode($results));
            $status = (string) $this->scalar('SELECT status FROM {{booking_requests}} WHERE id = ?', [$requestId]);
            self::assertSame($results[1]['ok'] ? 'confirmed' : 'pending', $status, "$ctx: the request is left in a state that matches what happened");
            $this->assertConsistent($ctx);
        }
    }

    public function testTheSameFormSavedByTwoTabsAtOnceOnlyOneIsAccepted(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $this->resetDatabase();
            $a = $this->book('2027-06-01', '2027-06-04');
            $version = $this->version($a);

            $results = $this->runParallel([
                ['action' => 'update_booking', 'params' => ['booking_id' => $a, 'version' => $version, 'input' => $this->change(['check_in' => '2027-06-01', 'check_out' => '2027-06-04', 'guest_name' => 'Scheda uno'])]],
                ['action' => 'update_booking', 'params' => ['booking_id' => $a, 'version' => $version, 'input' => $this->change(['check_in' => '2027-06-01', 'check_out' => '2027-06-04', 'guest_name' => 'Scheda due'])]],
            ]);

            $ctx = "round $round";
            $this->assertOnlyBusinessRefusals($results, $ctx);
            self::assertSame(1, $this->countOk($results), "$ctx: " . json_encode($results));
            self::assertSame($version + 1, $this->version($a), "$ctx: one version step");
            $this->assertConsistent($ctx);
        }
    }

    public function testRestoringACancelledBookingRacingWithANewBookingOnItsDates(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $this->resetDatabase();
            $a = $this->book('2027-06-10', '2027-06-15');
            $this->service->cancelBooking($a);

            $results = $this->runParallel([
                ['action' => 'restore', 'params' => ['booking_id' => $a]],
                ['action' => 'manual', 'params' => ['input' => $this->manualInput('2027-06-12', '2027-06-14', ['guest_name' => 'Nuovo'])]],
            ]);

            $ctx = "round $round";
            $this->assertOnlyBusinessRefusals($results, $ctx);
            self::assertSame(1, $this->countOk($results), "$ctx: the restoration and the new booking exclude each other: " . json_encode($results));
            self::assertSame((int) $results[0]['ok'], (int) $this->scalar("SELECT COUNT(*) FROM {{bookings}} WHERE id = $a AND status = 'confirmed'"), $ctx);
            $this->assertConsistent($ctx);
        }
    }

    public function testRestoringARequestBookingRacingWithTheConfirmationOfAnotherRequest(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $this->resetDatabase();
            $first = $this->service->createRequest($this->requestInput('2027-06-10', '2027-06-15'))['id'];
            $bookingId = $this->service->confirmRequest($first)['booking_id'];
            $this->service->cancelBooking($bookingId);
            $second = $this->service->createRequest($this->requestInput('2027-06-11', '2027-06-14', ['first_name' => 'Altro', 'email' => 'altro@example.com']))['id'];

            $results = $this->runParallel([
                ['action' => 'restore', 'params' => ['booking_id' => $bookingId]],
                ['action' => 'confirm', 'params' => ['request_id' => $second]],
            ]);

            $ctx = "round $round";
            $this->assertOnlyBusinessRefusals($results, $ctx);
            self::assertSame(1, $this->countOk($results), "$ctx: " . json_encode($results));
            self::assertSame($results[0]['ok'] ? 'confirmed' : 'cancelled', $this->scalar('SELECT status FROM {{booking_requests}} WHERE id = ?', [$first]), "$ctx: the first request matches its booking");
            $this->assertConsistent($ctx);
        }
    }

    public function testRestoringTwiceAtOnceRestoresOnce(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $this->resetDatabase();
            $a = $this->book('2027-06-10', '2027-06-15');
            $this->service->cancelBooking($a);

            $results = $this->runParallel([
                ['action' => 'restore', 'params' => ['booking_id' => $a]],
                ['action' => 'restore', 'params' => ['booking_id' => $a]],
                ['action' => 'restore', 'params' => ['booking_id' => $a]],
            ]);

            $ctx = "round $round";
            $this->assertOnlyBusinessRefusals($results, $ctx);
            self::assertSame(1, $this->countOk($results), $ctx);
            foreach ($results as $result) {
                if ($result['ok'] === false) {
                    self::assertSame('state', $result['error'], "$ctx: a clean 'already restored' refusal");
                }
            }
            $this->assertConsistent($ctx);
        }
    }

    public function testAClosureOfEveryApartmentRacingWithABookingIsAllOrNothing(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $this->resetDatabase();

            $results = $this->runParallel([
                ['action' => 'block_all', 'params' => ['start' => '2027-06-10', 'end' => '2027-06-20', 'reason' => 'chiusura']],
                ['action' => 'manual', 'params' => ['input' => $this->manualInput('2027-06-12', '2027-06-14', ['apartment_id' => $this->apartmentId('rosa')])]],
            ]);

            $ctx = "round $round";
            $this->assertOnlyBusinessRefusals($results, $ctx);
            $blocks = (int) $this->scalar('SELECT COUNT(*) FROM {{availability_blocks}}');
            $bookings = (int) $this->scalar("SELECT COUNT(*) FROM {{bookings}} WHERE status = 'confirmed'");
            self::assertTrue(($blocks === 6 && $bookings === 0) || ($blocks === 0 && $bookings === 1), "$ctx: blocks=$blocks bookings=$bookings (never a closure with holes): " . json_encode($results));
            self::assertSame(1, $this->countOk($results), $ctx);
            $this->assertConsistent($ctx);
        }
    }

    public function testTwoClosuresAtOnceNeverDeadlock(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $this->resetDatabase();

            $results = $this->runParallel([
                ['action' => 'block_all', 'params' => ['start' => '2027-06-10', 'end' => '2027-06-20']],
                ['action' => 'block_all', 'params' => ['start' => '2027-06-15', 'end' => '2027-06-25']],
                ['action' => 'manual', 'params' => ['input' => $this->manualInput('2027-08-01', '2027-08-05', ['apartment_id' => $this->apartmentId('viola')])]],
            ]);

            $ctx = "round $round";
            $this->assertOnlyBusinessRefusals($results, $ctx);
            self::assertSame(3, $this->countOk($results), "$ctx: overlapping blocks are harmless and an unrelated booking is never held up: " . json_encode($results));
            self::assertSame(12, (int) $this->scalar('SELECT COUNT(*) FROM {{availability_blocks}}'), $ctx);
            $this->assertConsistent($ctx);
        }
    }
}
