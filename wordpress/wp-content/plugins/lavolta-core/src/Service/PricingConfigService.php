<?php

declare(strict_types=1);

namespace LaVolta\Service;

use LaVolta\Database\TransactionRunner;
use LaVolta\Domain\BusyException;
use LaVolta\Domain\ChargeRule;
use LaVolta\Domain\DateRanges;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\StateException;
use LaVolta\Domain\StayDates;
use LaVolta\Domain\ValidationException;
use LaVolta\Domain\WarningsException;
use LaVolta\Repository\ApartmentRepository;
use LaVolta\Repository\PricingRepository;
use LaVolta\Support\AuditLog;
use PDO;

/**
 * Admin-side editing of the price list, with consistency checks and an audit trail
 * (SPEC §15: "prezzo modificato"). Prices are data, never code.
 *
 * Rate periods of one apartment must not overlap while active; writes lock the apartment row
 * (like BookingService) so two simultaneous edits cannot both pass the overlap check.
 */
final class PricingConfigService
{
    /** Technical anti-abuse limits (not business rules). */
    private const MAX_AMOUNT_CENTS = 10_000_000;
    private const MAX_FREE_UNITS = 20;
    private const MAX_PERIOD_NIGHTS = 3660;

    /** Above this amount (euros x 100) a rate or a charge is almost certainly a typing slip: it needs an explicit confirmation (B24). */
    public const IMPLAUSIBLE_ABOVE_CENTS = 100_000;

    private PricingRepository $pricing;
    private ApartmentRepository $apartments;
    private AuditLog $audit;
    private TransactionRunner $tx;

    public function __construct(PDO $db)
    {
        $this->pricing = new PricingRepository($db);
        $this->apartments = new ApartmentRepository($db);
        $this->audit = new AuditLog($db);
        $this->tx = new TransactionRunner($db);
    }

    // === Rate periods ========================================================

    /**
     * @param array<string, mixed> $input apartment_id, label_it, label_en?, start_date, end_date, nightly_rate_cents, min_nights?, is_active?
     * @param bool $confirmWarnings the admin ticked "save anyway" for an implausible amount
     * @throws ValidationException|StateException|BusyException|WarningsException
     */
    public function createRate(array $input, bool $confirmWarnings = false): int
    {
        $apartmentId = self::intOrNull($input['apartment_id'] ?? null);
        if ($apartmentId === null) {
            throw new ValidationException(['apartment_id' => 'invalid_apartment']);
        }

        return $this->tx->run(function () use ($apartmentId, $input, $confirmWarnings): int {
            $this->apartments->lockForUpdate($apartmentId) ?? throw new StateException('apartment_not_found');
            $values = $this->validateRate($input, $apartmentId, null);
            $this->assertPlausible('nightly_rate', (int) $values['nightly_rate_cents'], $confirmWarnings);

            $id = $this->pricing->insertRate($values);
            $this->audit->record('seasonal_rate', $id, 'created', 'Tariffa creata', null, $values);
            return $id;
        });
    }

    /**
     * Replaces the editable fields of a rate period (the apartment cannot be changed).
     *
     * @param array<string, mixed> $input
     * @param int|null $expectedVersion the row_version the form was opened on (null: no check)
     * @throws ValidationException|StateException|BusyException|StaleVersionException|WarningsException
     */
    public function updateRate(int $id, array $input, ?int $expectedVersion = null, bool $confirmWarnings = false): void
    {
        $existing = $this->pricing->rate($id) ?? throw new StateException('rate_not_found');
        $apartmentId = (int) $existing['apartment_id'];

        $this->tx->run(function () use ($id, $apartmentId, $input, $expectedVersion, $confirmWarnings): void {
            $this->apartments->lockForUpdate($apartmentId);
            $old = $this->pricing->rate($id, true) ?? throw new StateException('rate_not_found');
            if ($expectedVersion !== null && (int) $old['row_version'] !== $expectedVersion) {
                throw new StaleVersionException();
            }
            $values = $this->validateRate($input, $apartmentId, $id);
            $this->assertPlausible('nightly_rate', (int) $values['nightly_rate_cents'], $confirmWarnings);

            $this->pricing->updateRate($id, $values);
            $this->audit->record('seasonal_rate', $id, 'updated', 'Tariffa modificata', self::rateValues($old), $values);
        });
    }

    /** @throws StateException|BusyException */
    public function deleteRate(int $id): void
    {
        $existing = $this->pricing->rate($id) ?? throw new StateException('rate_not_found');

        $this->tx->run(function () use ($id, $existing): void {
            $this->apartments->lockForUpdate((int) $existing['apartment_id']);
            $old = $this->pricing->rate($id) ?? throw new StateException('rate_not_found');

            $this->pricing->deleteRate($id);
            $this->audit->record('seasonal_rate', $id, 'deleted', 'Tariffa eliminata', self::rateValues($old), null);
        });
    }

    /**
     * Ranges of $from..$to (half-open) with no active rate: dates for which a stay cannot be priced.
     *
     * @return list<array{start_date: string, end_date: string}>
     * @throws ValidationException
     */
    public function coverageGaps(int $apartmentId, string $from, string $to): array
    {
        $range = StayDates::fromStrings($from, $to, self::MAX_PERIOD_NIGHTS);
        $periods = $this->pricing->activeRatesBetween($apartmentId, $range->checkIn, $range->checkOut);

        $uncovered = array_values(array_filter(
            $range->nightDates(),
            static function (string $night) use ($periods): bool {
                foreach ($periods as $period) {
                    if ($period->coversNight($night)) {
                        return false;
                    }
                }
                return true;
            },
        ));
        return DateRanges::fromNights($uncovered);
    }

    // === Charge rules ========================================================

    /**
     * @param array<string, mixed> $input apartment_id (null = all), applies_to, charge_basis, free_units?, amount_cents,
     *                                    valid_from?, valid_to?, is_active?, sort_order?, label_it, label_en?
     * @param bool $confirmWarnings the admin ticked "save anyway" for an implausible amount
     * @throws ValidationException|StateException|BusyException|WarningsException
     */
    public function createRule(array $input, bool $confirmWarnings = false): int
    {
        return $this->tx->run(function () use ($input, $confirmWarnings): int {
            $values = $this->validateRule($input);
            $this->assertPlausible('amount', (int) $values['amount_cents'], $confirmWarnings);
            $id = $this->pricing->insertRule($values);
            $this->audit->record('pricing_rule', $id, 'created', 'Regola di prezzo creata', null, $values);
            return $id;
        });
    }

    /**
     * @param array<string, mixed> $input
     * @param int|null $expectedVersion the row_version the form was opened on (null: no check)
     * @throws ValidationException|StateException|BusyException|StaleVersionException|WarningsException
     */
    public function updateRule(int $id, array $input, ?int $expectedVersion = null, bool $confirmWarnings = false): void
    {
        $this->tx->run(function () use ($id, $input, $expectedVersion, $confirmWarnings): void {
            $old = $this->pricing->rule($id, true) ?? throw new StateException('rule_not_found');
            if ($expectedVersion !== null && (int) $old['row_version'] !== $expectedVersion) {
                throw new StaleVersionException();
            }
            $values = $this->validateRule($input);
            $this->assertPlausible('amount', (int) $values['amount_cents'], $confirmWarnings);

            $this->pricing->updateRule($id, $values);
            $this->audit->record('pricing_rule', $id, 'updated', 'Regola di prezzo modificata', self::ruleValues($old), $values);
        });
    }

    /** @throws StateException|BusyException */
    public function deleteRule(int $id): void
    {
        $this->tx->run(function () use ($id): void {
            $old = $this->pricing->rule($id) ?? throw new StateException('rule_not_found');
            $this->pricing->deleteRule($id);
            $this->audit->record('pricing_rule', $id, 'deleted', 'Regola di prezzo eliminata', self::ruleValues($old), null);
        });
    }

    // === Copying rate periods ==================================================

    public const MAX_COPY_TARGETS = 30;

    /**
     * Copies rate periods of one apartment onto other apartments (prompt 23, D13). A period is NEVER copied over an active one:
     * the target keeps what it has and the copy is reported as skipped. Everything runs under the locks of the apartments involved
     * (taken in order), so two copies at the same time cannot create an overlap.
     *
     * @param list<int> $rateIds periods of $fromApartmentId
     * @param list<int> $targetIds other apartments
     * @return array{created: int, skipped: list<array{apartment: string, label: string, start_date: string, end_date: string}>}
     * @throws ValidationException|StateException|BusyException
     */
    public function copyRatesToApartments(int $fromApartmentId, array $rateIds, array $targetIds): array
    {
        $targetIds = array_values(array_unique(array_filter(array_map('intval', $targetIds), static fn (int $id): bool => $id > 0 && $id !== $fromApartmentId)));
        $this->assertCopyInput($rateIds, $targetIds, 'apartment_ids');

        return $this->copy($fromApartmentId, $rateIds, array_map(static fn (int $id): array => ['apartment_id' => $id, 'years' => 0], $targetIds));
    }

    /**
     * Copies rate periods of an apartment onto the same apartment one year later (or more): the same calendar days, with 29 February
     * becoming 28 February in a year that is not a leap year.
     *
     * @param list<int> $rateIds
     * @return array{created: int, skipped: list<array{apartment: string, label: string, start_date: string, end_date: string}>}
     * @throws ValidationException|StateException|BusyException
     */
    public function copyRatesToLaterYear(int $apartmentId, array $rateIds, int $years = 1): array
    {
        if ($years < 1 || $years > 5) {
            throw new ValidationException(['years' => 'invalid_years']);
        }
        $this->assertCopyInput($rateIds, [$apartmentId], 'rate_ids');
        return $this->copy($apartmentId, $rateIds, [['apartment_id' => $apartmentId, 'years' => $years]]);
    }

    /** The same calendar day $years later; 29 February in a non-leap year becomes 28 February. */
    public static function shiftYears(string $date, int $years): string
    {
        [$y, $m, $d] = array_map('intval', explode('-', $date));
        $y += $years;
        $last = (int) (new \DateTimeImmutable(sprintf('%04d-%02d-01', $y, $m)))->format('t');
        return sprintf('%04d-%02d-%02d', $y, $m, min($d, $last));
    }

    /** @param list<int> $rateIds @param list<int> $targetIds @throws ValidationException */
    private function assertCopyInput(array $rateIds, array $targetIds, string $targetField): void
    {
        $errors = [];
        if ($rateIds === [] || count($rateIds) > 200) {
            $errors['rate_ids'] = 'choose_rates';
        }
        if ($targetIds === [] || count($targetIds) > self::MAX_COPY_TARGETS) {
            $errors[$targetField === 'rate_ids' ? 'rate_ids' : 'apartment_ids'] = $targetField === 'rate_ids' ? 'choose_rates' : 'choose_apartments';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }

    /**
     * @param list<int> $rateIds
     * @param list<array{apartment_id: int, years: int}> $targets
     * @return array{created: int, skipped: list<array{apartment: string, label: string, start_date: string, end_date: string}>}
     */
    private function copy(int $fromApartmentId, array $rateIds, array $targets): array
    {
        return $this->tx->run(function () use ($fromApartmentId, $rateIds, $targets): array {
            $lock = array_unique([$fromApartmentId, ...array_column($targets, 'apartment_id')]);
            sort($lock);
            $names = [];
            foreach ($lock as $apartmentId) {
                $row = $this->apartments->lockForUpdate($apartmentId) ?? throw new StateException('apartment_not_found');
                $names[$apartmentId] = (string) $row['name'];
            }

            $sources = [];
            foreach (array_values(array_unique(array_map('intval', $rateIds))) as $rateId) {
                $rate = $this->pricing->rate($rateId);
                if ($rate === null || (int) $rate['apartment_id'] !== $fromApartmentId) {
                    throw new StateException('rate_not_found'); // a period of another apartment can never be copied from here
                }
                $sources[] = $rate;
            }

            $created = 0;
            $skipped = [];
            foreach ($targets as $target) {
                foreach ($sources as $rate) {
                    $start = (string) $rate['start_date'];
                    $end = (string) $rate['end_date'];
                    if ($target['years'] > 0) {
                        $start = self::shiftYears($start, $target['years']);
                        $end = self::shiftYears($end, $target['years']);
                    }
                    $active = (bool) $rate['is_active'];
                    if ($end <= $start || ($active && $this->pricing->overlappingActiveRateIds($target['apartment_id'], $start, $end) !== [])) {
                        $skipped[] = ['apartment' => $names[$target['apartment_id']], 'label' => (string) $rate['label'], 'start_date' => $start, 'end_date' => $end];
                        continue;
                    }
                    $values = [
                        'apartment_id' => $target['apartment_id'], 'label_it' => $rate['label'], 'label_en' => $rate['label_en'], 'start_date' => $start, 'end_date' => $end,
                        'nightly_rate_cents' => (int) $rate['nightly_rate_cents'], 'min_nights' => $rate['min_nights'] === null ? null : (int) $rate['min_nights'], 'is_active' => $active,
                    ];
                    $id = $this->pricing->insertRate($values);
                    $this->audit->record('seasonal_rate', $id, 'created', 'Tariffa copiata dalla tariffa n. ' . $rate['id'], null, $values + ['copied_from' => (int) $rate['id']]);
                    $created++;
                }
            }
            return ['created' => $created, 'skipped' => $skipped];
        });
    }

    // === Warnings (not blocks) =================================================

    /** @throws WarningsException an amount of 0 or above 1.000 euro needs an explicit confirmation */
    private function assertPlausible(string $field, int $cents, bool $confirmed): void
    {
        if (!$confirmed && ($cents === 0 || $cents > self::IMPLAUSIBLE_ABOVE_CENTS)) {
            throw new WarningsException([$field => $cents === 0 ? 'amount_zero' : 'amount_very_high'], ['amount' => $cents]);
        }
    }

    /**
     * The active rules that ADD UP to this one: same item (adults, children, pets, stay) and same basis, the apartment of one
     * contains the other (or either is for all), and their validity windows share a day. They are not wrong: the guest pays both
     * (prompt 23, A4/B7). Said after saving and listed in the price list.
     *
     * @return list<array<string, mixed>> the other rules
     */
    public function stackingWith(int $ruleId): array
    {
        $rule = $this->pricing->rule($ruleId);
        if ($rule === null || !(int) $rule['is_active']) {
            return [];
        }
        $all = $this->pricing->activeRules();
        return array_values(array_filter($all, static fn (array $other): bool => (int) $other['id'] !== $ruleId && self::stack($rule, $other)));
    }

    /**
     * Every pair of active rules that add up, among the rules that apply to the apartment (its own and the global ones).
     *
     * @return list<array{0: array<string, mixed>, 1: array<string, mixed>}>
     */
    public function stackingPairs(int $apartmentId): array
    {
        $rules = array_values(array_filter($this->pricing->activeRules(), static fn (array $r): bool => $r['apartment_id'] === null || (int) $r['apartment_id'] === $apartmentId));
        $pairs = [];
        foreach ($rules as $i => $a) {
            foreach (array_slice($rules, $i + 1) as $b) {
                if (self::stack($a, $b)) {
                    $pairs[] = [$a, $b];
                }
            }
        }
        return $pairs;
    }

    /** @param array<string, mixed> $a @param array<string, mixed> $b */
    private static function stack(array $a, array $b): bool
    {
        if ($a['applies_to'] !== $b['applies_to'] || $a['charge_basis'] !== $b['charge_basis']) {
            return false;
        }
        $sameScope = $a['apartment_id'] === null || $b['apartment_id'] === null || (int) $a['apartment_id'] === (int) $b['apartment_id'];
        if (!$sameScope) {
            return false;
        }
        // Windows [valid_from, valid_to) with NULL = open: they share a day when each starts before the other ends.
        $aStartsBeforeBEnds = $a['valid_from'] === null || $b['valid_to'] === null || (string) $a['valid_from'] < (string) $b['valid_to'];
        $bStartsBeforeAEnds = $b['valid_from'] === null || $a['valid_to'] === null || (string) $b['valid_from'] < (string) $a['valid_to'];
        return $aStartsBeforeBEnds && $bStartsBeforeAEnds;
    }

    // === Validation ==========================================================

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed> normalised values
     * @throws ValidationException
     */
    private function validateRate(array $input, int $apartmentId, ?int $excludeId): array
    {
        $errors = [];
        $context = [];
        $start = $end = null;

        try {
            $period = StayDates::fromStrings(self::str($input, 'start_date'), self::str($input, 'end_date'), self::MAX_PERIOD_NIGHTS);
            $start = $period->checkIn;
            $end = $period->checkOut;
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $code) {
                $errors[$field === 'check_in' ? 'start_date' : 'end_date'] = $code === 'check_out_not_after_check_in' ? 'end_not_after_start' : $code;
            }
        }

        $labelIt = trim(self::str($input, 'label_it'));
        $labelEn = trim(self::str($input, 'label_en'));
        if (mb_strlen($labelIt) < 1 || mb_strlen($labelIt) > 100) {
            $errors['label_it'] = 'invalid_label';
        }
        if (mb_strlen($labelEn) > 100) {
            $errors['label_en'] = 'invalid_label';
        }

        $amount = self::intOrNull($input['nightly_rate_cents'] ?? null);
        if ($amount === null || $amount < 0 || $amount > self::MAX_AMOUNT_CENTS) {
            $errors['nightly_rate_cents'] = 'invalid_amount';
        }

        $minRaw = $input['min_nights'] ?? null;
        $minNights = ($minRaw === null || $minRaw === '') ? null : self::intOrNull($minRaw);
        if ($minRaw !== null && $minRaw !== '' && ($minNights === null || $minNights < 1 || $minNights > StayDates::MAX_NIGHTS_STAY)) {
            $errors['min_nights'] = 'invalid_min_nights';
        }

        $isActive = filter_var($input['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN);

        if ($errors === [] && $isActive) {
            $overlapping = $this->pricing->overlappingActiveRateIds($apartmentId, $start, $end, $excludeId);
            if ($overlapping !== []) {
                $errors['start_date'] = 'overlaps_existing_period';
                $context['overlapping_rate_ids'] = $overlapping;
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors, $context);
        }

        return [
            'apartment_id' => $apartmentId,
            'label_it' => $labelIt,
            'label_en' => $labelEn === '' ? null : $labelEn,
            'start_date' => $start,
            'end_date' => $end,
            'nightly_rate_cents' => $amount,
            'min_nights' => $minNights,
            'is_active' => $isActive,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed> normalised values
     * @throws ValidationException|StateException
     */
    private function validateRule(array $input): array
    {
        $errors = [];

        $apartmentRaw = $input['apartment_id'] ?? null;
        $apartmentId = ($apartmentRaw === null || $apartmentRaw === '') ? null : self::intOrNull($apartmentRaw);
        if ($apartmentRaw !== null && $apartmentRaw !== '' && $apartmentId === null) {
            $errors['apartment_id'] = 'invalid_apartment';
        }

        $appliesTo = self::str($input, 'applies_to');
        if (!in_array($appliesTo, ChargeRule::APPLIES_TO, true)) {
            $errors['applies_to'] = 'invalid_applies_to';
        }
        $basis = self::str($input, 'charge_basis');
        if (!in_array($basis, ChargeRule::BASES, true)) {
            $errors['charge_basis'] = 'invalid_charge_basis';
        }

        $freeUnits = self::intOrNull($input['free_units'] ?? 0);
        if ($freeUnits === null || $freeUnits < 0 || $freeUnits > self::MAX_FREE_UNITS) {
            $errors['free_units'] = 'invalid_free_units';
        } elseif ($appliesTo === 'stay' && $freeUnits !== 0) {
            $errors['free_units'] = 'free_units_not_allowed_for_stay';
        }

        $amount = self::intOrNull($input['amount_cents'] ?? null);
        if ($amount === null || $amount < 0 || $amount > self::MAX_AMOUNT_CENTS) {
            $errors['amount_cents'] = 'invalid_amount';
        }

        $validFrom = $this->optionalDate($input, 'valid_from', $errors);
        $validTo = $this->optionalDate($input, 'valid_to', $errors);
        if ($validFrom !== null && $validTo !== null && $validTo <= $validFrom) {
            $errors['valid_to'] = 'end_not_after_start';
        }

        $sortOrder = self::intOrNull($input['sort_order'] ?? 0, allowNegative: true);
        if ($sortOrder === null || $sortOrder < -1000 || $sortOrder > 1000) {
            $errors['sort_order'] = 'invalid_sort_order';
        }

        $labelIt = trim(self::str($input, 'label_it'));
        $labelEn = trim(self::str($input, 'label_en'));
        if (mb_strlen($labelIt) < 1 || mb_strlen($labelIt) > 100) {
            $errors['label_it'] = 'invalid_label';
        }
        if (mb_strlen($labelEn) > 100) {
            $errors['label_en'] = 'invalid_label';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        if ($apartmentId !== null && $this->apartments->find($apartmentId) === null) {
            throw new StateException('apartment_not_found');
        }

        return [
            'apartment_id' => $apartmentId,
            'applies_to' => $appliesTo,
            'charge_basis' => $basis,
            'free_units' => $freeUnits,
            'amount_cents' => $amount,
            'valid_from' => $validFrom,
            'valid_to' => $validTo,
            'is_active' => filter_var($input['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN),
            'sort_order' => $sortOrder,
            'label_it' => $labelIt,
            'label_en' => $labelEn === '' ? null : $labelEn,
        ];
    }

    /** @param array<string, mixed> $input @param array<string, string> $errors */
    private function optionalDate(array $input, string $key, array &$errors): ?string
    {
        $value = $input[$key] ?? null;
        if ($value === null || $value === '') {
            return null;
        }
        if (is_string($value) && StayDates::isValidDate($value)) {
            return $value;
        }
        $errors[$key] = 'invalid_date';
        return null;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private static function rateValues(array $row): array
    {
        return [
            'apartment_id' => (int) $row['apartment_id'],
            'label_it' => $row['label'],
            'label_en' => $row['label_en'],
            'start_date' => (string) $row['start_date'],
            'end_date' => (string) $row['end_date'],
            'nightly_rate_cents' => (int) $row['nightly_rate_cents'],
            'min_nights' => $row['min_nights'] === null ? null : (int) $row['min_nights'],
            'is_active' => (bool) $row['is_active'],
        ];
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private static function ruleValues(array $row): array
    {
        return [
            'apartment_id' => $row['apartment_id'] === null ? null : (int) $row['apartment_id'],
            'applies_to' => $row['applies_to'],
            'charge_basis' => $row['charge_basis'],
            'free_units' => (int) $row['free_units'],
            'amount_cents' => (int) $row['amount_cents'],
            'valid_from' => $row['valid_from'] === null ? null : (string) $row['valid_from'],
            'valid_to' => $row['valid_to'] === null ? null : (string) $row['valid_to'],
            'is_active' => (bool) $row['is_active'],
            'sort_order' => (int) $row['sort_order'],
            'label_it' => $row['label_it'],
            'label_en' => $row['label_en'],
        ];
    }

    /** @param array<string, mixed> $input */
    private static function str(array $input, string $key): string
    {
        $value = $input[$key] ?? '';
        return is_string($value) ? $value : '';
    }

    private static function intOrNull(mixed $value, bool $allowNegative = false): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        $pattern = $allowNegative ? '/^-?\d{1,10}$/' : '/^\d{1,10}$/';
        return is_string($value) && preg_match($pattern, $value) ? (int) $value : null;
    }
}
