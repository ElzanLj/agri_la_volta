<?php

declare(strict_types=1);

namespace LaVolta\Tests\Integration;

use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\ValidationException;
use LaVolta\Domain\WarningsException;
use LaVolta\Service\ApartmentAdminService;
use LaVolta\Service\PricingConfigService;
use PHPUnit\Framework\Attributes\DataProvider;
use LaVolta\Tests\Support\DatabaseTestCase;
use LaVolta\Tests\Support\PricingFixtures as F;

/** Prompt 23: implausible amounts (B24), rules that add up (A4, B7), the lock of the forms, the indicative price (D10). FICTITIOUS data. */
final class PricingWarningsTest extends DatabaseTestCase
{
    private PricingConfigService $config;

    protected function setUp(): void
    {
        parent::setUp();
        $this->config = new PricingConfigService($this->db);
    }

    private function rows(string $table): int
    {
        return (int) $this->scalar("SELECT COUNT(*) FROM {{{$table}}}");
    }

    // === Implausible amounts =========================================================

    /** @return array<string, array{int, ?string}> amount in cents, expected warning code (null = none) */
    public static function amounts(): array
    {
        return [
            'zero' => [0, 'amount_zero'], 'one cent' => [1, null], 'ordinary' => [9000, null], 'exactly 1.000 euro' => [100_000, null],
            'one cent above 1.000' => [100_001, 'amount_very_high'], 'ten thousand' => [1_000_000, 'amount_very_high'],
        ];
    }

    #[DataProvider('amounts')]
    public function testARateWithAnImplausibleAmountNeedsConfirmation(int $cents, ?string $code): void
    {
        $input = F::rateInput($this->apartmentId(), '[TEST] Bassa', '2027-06-01', '2027-06-15', $cents);
        if ($code === null) {
            self::assertGreaterThan(0, $this->config->createRate($input));
            return;
        }
        try {
            $this->config->createRate($input);
            self::fail('a warning is expected');
        } catch (WarningsException $e) {
            self::assertSame(['nightly_rate' => $code], $e->warnings());
        }
        self::assertSame(0, $this->rows('seasonal_rates'), 'nothing is saved before the confirmation');
        self::assertGreaterThan(0, $this->config->createRate($input, true));
        self::assertSame($cents, (int) $this->scalar('SELECT nightly_rate_cents FROM {{seasonal_rates}}'));
    }

    #[DataProvider('amounts')]
    public function testARuleWithAnImplausibleAmountNeedsConfirmation(int $cents, ?string $code): void
    {
        $input = F::ruleInput('adult', 'per_night', $cents);
        if ($code === null) {
            self::assertGreaterThan(0, $this->config->createRule($input));
            return;
        }
        try {
            $this->config->createRule($input);
            self::fail('a warning is expected');
        } catch (WarningsException $e) {
            self::assertSame(['amount' => $code], $e->warnings());
        }
        self::assertSame(0, $this->rows('pricing_rules'));
        self::assertGreaterThan(0, $this->config->createRule($input, true));
    }

    public function testAnInvalidValueIsStillAnErrorBeforeAnyWarning(): void
    {
        $input = F::rateInput($this->apartmentId(), '[TEST] Bassa', '2027-06-15', '2027-06-01', 0); // dates reversed AND amount zero
        $this->expectException(ValidationException::class);
        $this->config->createRate($input);
    }

    public function testEditingToAnImplausibleAmountAsksAgainAndKeepsTheOldValueUntilConfirmed(): void
    {
        $id = $this->config->createRate(F::rateInput($this->apartmentId(), '[TEST] Bassa', '2027-06-01', '2027-06-15', 9000));
        $version = (int) $this->scalar('SELECT row_version FROM {{seasonal_rates}} WHERE id = ' . $id);

        try {
            $this->config->updateRate($id, F::rateInput($this->apartmentId(), '[TEST] Bassa', '2027-06-01', '2027-06-15', 900_000), $version);
            self::fail('warning');
        } catch (WarningsException) {
            self::assertSame(9000, (int) $this->scalar('SELECT nightly_rate_cents FROM {{seasonal_rates}} WHERE id = ' . $id));
        }
        $this->config->updateRate($id, F::rateInput($this->apartmentId(), '[TEST] Bassa', '2027-06-01', '2027-06-15', 900_000), $version, true);
        self::assertSame(900_000, (int) $this->scalar('SELECT nightly_rate_cents FROM {{seasonal_rates}} WHERE id = ' . $id));
    }

    // === The lock of the forms ==============================================================

    public function testTwoTabsOnARateAreNotSilentlyOverwritten(): void
    {
        $id = $this->config->createRate(F::rateInput($this->apartmentId(), '[TEST] Bassa', '2027-06-01', '2027-06-15', 9000));
        $version = (int) $this->scalar('SELECT row_version FROM {{seasonal_rates}} WHERE id = ' . $id);

        $this->config->updateRate($id, F::rateInput($this->apartmentId(), '[TEST] Bassa', '2027-06-01', '2027-06-15', 9500), $version);
        self::assertSame($version + 1, (int) $this->scalar('SELECT row_version FROM {{seasonal_rates}} WHERE id = ' . $id));

        try {
            $this->config->updateRate($id, F::rateInput($this->apartmentId(), '[TEST] Bassa', '2027-06-01', '2027-06-15', 7000), $version);
            self::fail('the second tab is refused');
        } catch (StaleVersionException) {
            self::assertSame(9500, (int) $this->scalar('SELECT nightly_rate_cents FROM {{seasonal_rates}} WHERE id = ' . $id));
        }
    }

    public function testTwoTabsOnARuleAreNotSilentlyOverwritten(): void
    {
        $id = $this->config->createRule(F::ruleInput('adult', 'per_night', 1500));
        $version = (int) $this->scalar('SELECT row_version FROM {{pricing_rules}} WHERE id = ' . $id);

        $this->config->updateRule($id, F::ruleInput('adult', 'per_night', 1600), $version);
        $this->expectException(StaleVersionException::class);
        $this->config->updateRule($id, F::ruleInput('adult', 'per_night', 1700), $version);
    }

    public function testAnOldCallWithoutAVersionStillWorks(): void
    {
        $id = $this->config->createRule(F::ruleInput('adult', 'per_night', 1500));
        $this->config->updateRule($id, F::ruleInput('adult', 'per_night', 1600));
        self::assertSame(1600, (int) $this->scalar('SELECT amount_cents FROM {{pricing_rules}} WHERE id = ' . $id));
    }

    // === Rules that add up ====================================================================

    private function rule(string $applies, string $basis, ?int $apartment = null, ?string $from = null, ?string $to = null, bool $active = true, string $label = '[TEST] R'): int
    {
        return $this->config->createRule(F::ruleInput($applies, $basis, 1500, 0, $apartment, $label) + ['valid_from' => $from, 'valid_to' => $to, 'is_active' => $active]);
    }

    public function testTwoGlobalAdultRulesAddUp(): void
    {
        $a = $this->rule('adult', 'per_night', null, null, null, true, '[TEST] A');
        $b = $this->rule('adult', 'per_night', null, null, null, true, '[TEST] B');

        $others = $this->config->stackingWith($b);
        self::assertSame([$a], array_map(static fn (array $r): int => (int) $r['id'], $others));
        self::assertSame($b, (int) $this->config->stackingWith($a)[0]['id'], 'it is symmetrical');
    }

    public function testAGlobalRuleAndOneForASingleApartmentAddUpOnThatApartmentOnly(): void
    {
        $mar = $this->apartmentId('margherita');
        $ros = $this->apartmentId('rosa');
        $this->rule('adult', 'per_night', null, null, null, true, '[TEST] Tutti');
        $this->rule('adult', 'per_night', $mar, null, null, true, '[TEST] Margherita');

        self::assertCount(1, $this->config->stackingPairs($mar));
        self::assertSame([], $this->config->stackingPairs($ros), 'for Rosa only the global rule applies');
    }

    /** @return array<string, array{array<string, mixed>, array<string, mixed>}> two rules that must NOT add up */
    public static function notStacking(): array
    {
        return [
            'different item' => [['applies' => 'adult'], ['applies' => 'child']],
            'different basis' => [['basis' => 'per_night'], ['basis' => 'per_stay']],
            'different apartments' => [['apartment' => 'margherita'], ['apartment' => 'rosa']],
            'disjoint windows' => [['from' => '2027-06-01', 'to' => '2027-07-01'], ['from' => '2027-08-01', 'to' => '2027-09-01']],
            'adjacent windows (the end day is excluded)' => [['from' => '2027-06-01', 'to' => '2027-07-01'], ['from' => '2027-07-01', 'to' => '2027-08-01']],
            'one is inactive' => [[], ['active' => false]],
        ];
    }

    /** @param array<string, mixed> $a @param array<string, mixed> $b */
    #[DataProvider('notStacking')]
    public function testRulesThatDoNotAddUp(array $a, array $b): void
    {
        $make = fn (array $o): int => $this->rule($o['applies'] ?? 'adult', $o['basis'] ?? 'per_night', isset($o['apartment']) ? $this->apartmentId($o['apartment']) : null, $o['from'] ?? null, $o['to'] ?? null, $o['active'] ?? true);
        $first = $make($a);
        $second = $make($b);
        self::assertSame([], $this->config->stackingWith($second));
        self::assertSame([], $this->config->stackingWith($first));
        self::assertSame([], $this->config->stackingPairs($this->apartmentId('margherita')));
    }

    public function testOverlappingWindowsAddUp(): void
    {
        $this->rule('pet', 'per_stay', null, '2027-06-01', '2027-07-01');
        $b = $this->rule('pet', 'per_stay', null, '2027-06-20', '2027-08-01');
        self::assertCount(1, $this->config->stackingWith($b));
        // An open window overlaps everything.
        $c = $this->rule('pet', 'per_stay', null, null, null);
        self::assertCount(2, $this->config->stackingWith($c));
    }

    // === The indicative price (D10) ============================================================

    private function admin(): ApartmentAdminService
    {
        return new ApartmentAdminService($this->db);
    }

    private function setIndicative(?int $cents): void
    {
        $this->db->prepare('UPDATE {{apartments}} SET indicative_price_cents = ? WHERE id = ?')->execute([$cents, $this->apartmentId()]);
    }

    public function testTheIndicativePriceIsFlaggedWhenBelowTheLowestActiveRate(): void
    {
        $id = $this->apartmentId();
        $this->config->createRate(F::rateInput($id, '[TEST] Bassa', '2027-03-01', '2027-04-01', 9000));
        $this->config->createRate(F::rateInput($id, '[TEST] Alta', '2027-07-01', '2027-08-01', 15000));

        $this->setIndicative(7000);
        $note = $this->admin()->indicativePriceNote($id);
        self::assertNotNull($note);
        self::assertStringContainsString('70,00', $note);
        self::assertStringContainsString('90,00', $note);
        self::assertSame(7000, (int) $this->scalar('SELECT indicative_price_cents FROM {{apartments}} WHERE id = ' . $id), 'the value is never changed');
    }

    /** @return array<string, array{?int}> */
    public static function fineIndicative(): array
    {
        return ['equal to the lowest' => [9000], 'above the lowest' => [12000], 'not set' => [null]];
    }

    #[DataProvider('fineIndicative')]
    public function testNoNoteWhenItIsNotBelowTheLowestRate(?int $cents): void
    {
        $this->config->createRate(F::rateInput($this->apartmentId(), '[TEST] Bassa', '2027-03-01', '2027-04-01', 9000));
        $this->setIndicative($cents);
        self::assertNull($this->admin()->indicativePriceNote($this->apartmentId()));
    }

    public function testNoNoteWithoutRatesOrWithOnlyInactiveOnes(): void
    {
        $this->setIndicative(100);
        self::assertNull($this->admin()->indicativePriceNote($this->apartmentId()));
        $this->config->createRate(F::rateInput($this->apartmentId(), '[TEST] Spenta', '2027-03-01', '2027-04-01', 9000, null, false));
        self::assertNull($this->admin()->indicativePriceNote($this->apartmentId()));
    }
}
