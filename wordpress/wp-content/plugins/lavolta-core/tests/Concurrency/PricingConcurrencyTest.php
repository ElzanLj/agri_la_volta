<?php

declare(strict_types=1);

namespace LaVolta\Tests\Concurrency;

use LaVolta\Service\PricingConfigService;
use LaVolta\Tests\Support\DatabaseTestCase;
use LaVolta\Tests\Support\PricingFixtures as F;

/**
 * The price list written by two requests at once (two tabs, two people): separate PHP processes released together,
 * rounds, and after every round no two active rates of an apartment share a night. All prices are FICTITIOUS.
 */
final class PricingConcurrencyTest extends DatabaseTestCase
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

    private function overlappingRates(): int
    {
        return (int) $this->scalar(
            'SELECT COUNT(*) FROM {{seasonal_rates}} a JOIN {{seasonal_rates}} b ON a.apartment_id = b.apartment_id AND a.id < b.id
             WHERE a.is_active = 1 AND b.is_active = 1 AND a.start_date < b.end_date AND b.start_date < a.end_date'
        );
    }

    public function testTwoOverlappingPeriodsCreatedAtOnceOnlyOneIsAccepted(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $this->resetDatabase();

            $results = $this->runParallel([
                ['action' => 'create_rate', 'params' => ['input' => F::rateInput($this->apartmentId(), '[TEST] Uno', '2027-06-01', '2027-07-01', 1000)]],
                ['action' => 'create_rate', 'params' => ['input' => F::rateInput($this->apartmentId(), '[TEST] Due', '2027-06-15', '2027-07-15', 2000)]],
            ]);

            $ctx = "round $round: " . json_encode($results);
            $accepted = array_values(array_filter($results, static fn (array $r): bool => $r['ok'] === true));
            $refused = array_values(array_filter($results, static fn (array $r): bool => $r['ok'] !== true));
            self::assertCount(1, $accepted, $ctx);
            self::assertSame('validation', $refused[0]['error'], $ctx);
            self::assertSame('overlaps_existing_period', $refused[0]['errors']['start_date'], $ctx);
            self::assertSame(1, (int) $this->scalar('SELECT COUNT(*) FROM {{seasonal_rates}}'), $ctx);
        }
    }

    public function testTwoCopiesOntoTheSameApartmentNeverOverlapNorDeadlock(): void
    {
        for ($round = 1; $round <= self::ROUNDS; $round++) {
            $this->resetDatabase();
            $config = new PricingConfigService($this->db);
            $margherita = $config->createRate(F::rateInput($this->apartmentId(), '[TEST] Margherita', '2027-06-01', '2027-07-01', 1000));
            $rosa = $config->createRate(F::rateInput($this->apartmentId('rosa'), '[TEST] Rosa', '2027-06-15', '2027-07-15', 2000));
            $viola = $this->apartmentId('viola');

            // Crossed sources and targets: each copy also needs the apartment the other one starts from.
            $results = $this->runParallel([
                ['action' => 'copy_rates', 'params' => ['from' => $this->apartmentId(), 'rate_ids' => [$margherita], 'targets' => [$viola, $this->apartmentId('rosa')]]],
                ['action' => 'copy_rates', 'params' => ['from' => $this->apartmentId('rosa'), 'rate_ids' => [$rosa], 'targets' => [$viola, $this->apartmentId()]]],
            ]);

            $ctx = "round $round: " . json_encode($results);
            foreach ($results as $result) {
                self::assertTrue($result['ok'], "$ctx: neither copy fails, neither waits for ever");
            }
            self::assertSame(1, array_sum(array_map(static fn (array $r): int => $r['result']['created'], $results)), "$ctx: only one of the two reaches Viola");
            self::assertSame(3, array_sum(array_map(static fn (array $r): int => count($r['result']['skipped']), $results)), $ctx);
            self::assertSame(1, (int) $this->scalar('SELECT COUNT(*) FROM {{seasonal_rates}} WHERE apartment_id = ?', [$viola]), $ctx);
            self::assertSame(0, $this->overlappingRates(), $ctx);
        }
    }
}
