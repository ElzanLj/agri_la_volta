<?php

declare(strict_types=1);

namespace Tests\Concurrency;

use App\Service\ConsistencyChecker;
use PDO;
use Tests\Support\DatabaseTestCase;

/**
 * Prompt 23: the connection of an operation is cut in the MIDDLE of its transaction by another process. The worker is held at a chosen
 * table by LOCK TABLES (so it has already written part of its work), then its MySQL connection is killed. Whatever it had written
 * must disappear with the transaction: no booking half made, the request still pending, the booking still as it was.
 */
final class ConnectionDropTest extends DatabaseTestCase
{
    /** @return array{resource, array<int, resource>} */
    private function startWorker(array $job): array
    {
        $job['start_at'] = microtime(true) + 0.5;
        $process = proc_open([PHP_BINARY, dirname(__DIR__) . '/Support/worker.php', json_encode($job, JSON_THROW_ON_ERROR)], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        return [$process, $pipes];
    }

    /** The id of the MySQL connection stuck on a statement that starts with $statementStart, once it is waiting for a lock. */
    private function waitForBlockedConnection(PDO $control, string $statementStart): int
    {
        $deadline = microtime(true) + 15;
        while (microtime(true) < $deadline) {
            $stmt = $control->prepare("SELECT ID FROM information_schema.PROCESSLIST WHERE INFO LIKE ? AND ID <> CONNECTION_ID() AND STATE LIKE '%lock%'");
            $stmt->execute([$statementStart . '%']);
            $id = $stmt->fetchColumn();
            if ($id !== false) {
                return (int) $id;
            }
            usleep(50_000);
        }
        $seen = $control->query('SELECT ID, STATE, LEFT(INFO, 80) AS INFO FROM information_schema.PROCESSLIST')->fetchAll();
        self::fail("no connection ever got stuck on «{$statementStart}». Connections: " . json_encode($seen));
    }

    /** @return array<string, mixed> what the cut worker reported */
    private function finish(array $process): array
    {
        [$handle, $pipes] = $process;
        $stdout = stream_get_contents($pipes[1]);
        stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($handle);
        $decoded = json_decode(trim((string) $stdout), true);
        return is_array($decoded) ? $decoded : ['ok' => false, 'error' => 'no output'];
    }

    /** A second connection of the test (the first one is the one the base class uses for its own checks). */
    private function control(): PDO
    {
        $config = \App\App::current()->config;
        return new PDO(
            sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $config->string('DB_HOST'), $config->string('DB_PORT', '3306'), $config->string('DB_NAME')),
            $config->string('DB_USER'),
            $config->string('DB_PASSWORD'),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC],
        );
    }

    /**
     * Holds the worker at $table, kills its connection, releases the lock.
     *
     * @param array<string, mixed> $job
     * @return array<string, mixed> the worker's own report
     */
    private function cutAt(string $table, string $statementStart, array $job): array
    {
        $control = $this->control();
        $control->exec("LOCK TABLES $table WRITE");
        try {
            $worker = $this->startWorker($job);
            $victim = $this->waitForBlockedConnection($this->control(), $statementStart);
            $other = $this->control();
            $other->exec("KILL $victim");
        } finally {
            $control->exec('UNLOCK TABLES');
        }
        return $this->finish($worker);
    }

    private function assertConsistent(string $context): void
    {
        self::assertSame(0, $this->overlapViolations(), "$context: overlaps");
        self::assertSame([], (new ConsistencyChecker($this->db))->run(), "$context: the consistency check found something");
    }

    public function testAConfirmationCutAfterTheBookingWasWrittenLeavesNothingBehind(): void
    {
        for ($round = 1; $round <= 3; $round++) {
            $this->resetDatabase();
            $requestId = $this->service->createRequest($this->requestInput('2027-06-10', '2027-06-14'))['id'];
            $mails = (int) $this->scalar('SELECT COUNT(*) FROM email_outbox');
            $audit = (int) $this->scalar('SELECT COUNT(*) FROM audit_log');

            // The confirmation inserts the booking and updates the request, then writes the history: held at the first history entry,
            // the booking and the new status of the request are already in the (uncommitted) transaction.
            $report = $this->cutAt('audit_log', 'INSERT INTO audit_log', ['action' => 'confirm', 'params' => ['request_id' => $requestId]]);

            $ctx = "round $round";
            self::assertFalse($report['ok'] ?? true, "$ctx: the cut operation must not report success: " . json_encode($report));
            self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM bookings'), "$ctx: no booking half made");
            self::assertSame('pending', $this->scalar('SELECT status FROM booking_requests WHERE id = ?', [$requestId]), "$ctx: the request is still pending");
            self::assertSame($audit, (int) $this->scalar('SELECT COUNT(*) FROM audit_log'), "$ctx: no history entry of something that did not happen");
            self::assertSame($mails, (int) $this->scalar('SELECT COUNT(*) FROM email_outbox'), $ctx);
            $this->assertConsistent($ctx);

            // The same request can be confirmed afterwards, normally.
            $this->service->confirmRequest($requestId);
            self::assertSame('confirmed', $this->scalar('SELECT status FROM booking_requests WHERE id = ?', [$requestId]), $ctx);
            $this->assertConsistent("$ctx (after the retry)");
        }
    }

    public function testAModificationCutAfterTheBookingWasUpdatedLeavesTheBookingAsItWas(): void
    {
        for ($round = 1; $round <= 3; $round++) {
            $this->resetDatabase();
            $id = $this->book('2027-06-10', '2027-06-15');
            $before = $this->row('SELECT * FROM bookings WHERE id = ?', [$id]);
            $audit = (int) $this->scalar('SELECT COUNT(*) FROM audit_log');

            $report = $this->cutAt('audit_log', 'INSERT INTO audit_log', ['action' => 'update_booking', 'params' => [
                'booking_id' => $id, 'version' => (int) $before['row_version'],
                'input' => ['check_in' => '2027-06-20', 'check_out' => '2027-06-25', 'adults' => 3, 'children' => 0, 'pets' => 0, 'guest_name' => 'Cambiato', 'email' => '', 'phone' => '', 'total_cents' => 9900, 'notes' => ''],
            ]]);

            $ctx = "round $round";
            self::assertFalse($report['ok'] ?? true, "$ctx: " . json_encode($report));
            self::assertSame($before, $this->row('SELECT * FROM bookings WHERE id = ?', [$id]), "$ctx: the booking is exactly as it was (dates, guests, total, version, name)");
            self::assertSame($audit, (int) $this->scalar('SELECT COUNT(*) FROM audit_log'), $ctx);
            $this->assertConsistent($ctx);

            // The form still carries the old version, and the change goes through now.
            $this->service->updateBooking($id, ['check_in' => '2027-06-20', 'check_out' => '2027-06-25', 'adults' => 3, 'children' => 0, 'pets' => 0, 'guest_name' => 'Cambiato', 'email' => '', 'phone' => '', 'total_cents' => 9900, 'notes' => ''], (int) $before['row_version']);
            self::assertSame('2027-06-20', $this->scalar('SELECT check_in FROM bookings WHERE id = ?', [$id]), $ctx);
            $this->assertConsistent("$ctx (after the retry)");
        }
    }

    public function testARestorationCutAfterTheBookingWasRestoredLeavesItCancelled(): void
    {
        for ($round = 1; $round <= 3; $round++) {
            $this->resetDatabase();
            $requestId = $this->service->createRequest($this->requestInput('2027-06-10', '2027-06-14'))['id'];
            $bookingId = $this->service->confirmRequest($requestId)['booking_id'];
            $this->service->cancelBooking($bookingId, 'errore');
            $before = $this->row('SELECT * FROM bookings WHERE id = ?', [$bookingId]);
            $audit = (int) $this->scalar('SELECT COUNT(*) FROM audit_log');

            $report = $this->cutAt('audit_log', 'INSERT INTO audit_log', ['action' => 'restore', 'params' => ['booking_id' => $bookingId]]);

            $ctx = "round $round";
            self::assertFalse($report['ok'] ?? true, "$ctx: " . json_encode($report));
            self::assertSame($before, $this->row('SELECT * FROM bookings WHERE id = ?', [$bookingId]), "$ctx: still cancelled, with its reason");
            self::assertSame('cancelled', $this->scalar('SELECT status FROM booking_requests WHERE id = ?', [$requestId]), "$ctx: the request did not move either");
            self::assertSame($audit, (int) $this->scalar('SELECT COUNT(*) FROM audit_log'), $ctx);
            $this->assertConsistent($ctx);
        }
    }

    public function testAClosureOfEveryApartmentCutHalfwayCreatesNoBlocks(): void
    {
        $this->resetDatabase();
        $audit = (int) $this->scalar('SELECT COUNT(*) FROM audit_log');

        // The first block is inserted, then its history entry is held: the closure is cut with one block already written.
        $report = $this->cutAt('audit_log', 'INSERT INTO audit_log', ['action' => 'block_all', 'params' => ['start' => '2027-06-10', 'end' => '2027-06-20', 'reason' => 'chiusura']]);

        self::assertFalse($report['ok'] ?? true, json_encode($report));
        self::assertSame(0, (int) $this->scalar('SELECT COUNT(*) FROM availability_blocks'), 'all or nothing: not even the first apartment is closed');
        self::assertSame($audit, (int) $this->scalar('SELECT COUNT(*) FROM audit_log'));
        $this->assertConsistent('closure');
    }
}
