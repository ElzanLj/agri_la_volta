<?php

declare(strict_types=1);

namespace LaVolta\Service;

use LaVolta\Database\TransactionRunner;
use LaVolta\Domain\BusyException;
use LaVolta\Domain\ConsequencesException;
use LaVolta\Domain\Money;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\StateException;
use LaVolta\Domain\ValidationException;
use LaVolta\Repository\AdminQueryRepository;
use LaVolta\Repository\ApartmentRepository;
use LaVolta\Site\Amenities;
use LaVolta\Support\AuditLog;
use PDO;

/**
 * Admin edits to the apartment details (SPEC §4). The slug is immutable so public URLs never change.
 * The photo gallery is ApartmentGalleryService; the catalogue of amenities is AmenityService; here an apartment is
 * given its amenities (a list of catalogue ids) together with its other details.
 *
 * Two safeguards protect the people who already wrote to the farm:
 *  - optimistic lock: the form carries the row_version it was opened on; a stale form is refused;
 *  - consequences: a change that deactivates the apartment, switches online requests off, lowers the capacity below a
 *    group that already asked, or raises the minimum number of people above a group that already asked, is refused until the admin confirms the list of requests and bookings it touches.
 *    Nothing that exists is ever modified by that change.
 */
final class ApartmentAdminService
{
    public const MAX_AMENITIES = 30;

    private const TEXT_FIELDS = ['description' => 5000, 'short_description' => 160, 'rules' => 5000, 'amenities' => 2000, 'meta_title' => 255, 'meta_description' => 300];
    private const NUMBER_LIMITS = ['max_guests' => [1, 50], 'max_children' => [0, 20], 'max_pets' => [0, 20], 'bedrooms' => [0, 30], 'beds' => [0, 60]];
    private const TIME_FIELDS = ['check_in_from', 'check_in_until', 'check_out_until'];

    private ApartmentRepository $apartments;
    private AdminQueryRepository $queries;
    private AuditLog $audit;
    private TransactionRunner $tx;

    /** @param \Closure(): string|null $today "today" as Y-m-d (tests inject it); the real date by default */
    public function __construct(private PDO $db, private ?\Closure $today = null)
    {
        $this->apartments = new ApartmentRepository($db);
        $this->queries = new AdminQueryRepository($db);
        $this->audit = new AuditLog($db);
        $this->tx = new TransactionRunner($db);
    }

    /**
     * @param array<string, mixed> $input name, is_active, accepts_online_requests, management_mode, managing_agency,
     *        max_guests, max_children, max_pets, bedrooms, beds, floor, step_free ("", "1" or "0"), check_in_from,
     *        check_in_until, check_out_until, indicative_price (euros), sort_order, amenity_ids (list of catalogue ids;
     *        when the key is missing the assignments are left as they are), and
     *        {description,short_description,rules,amenities,meta_title,meta_description}_{it,en}
     * @param int|null $expectedVersion the row_version the form was opened on (null: no check)
     * @param bool $confirmedConsequences the admin accepted the list of affected requests and bookings
     * @throws ValidationException|StateException|BusyException|StaleVersionException|ConsequencesException
     */
    public function update(int $id, array $input, ?int $expectedVersion = null, bool $confirmedConsequences = false): void
    {
        $this->apartments->find($id) ?? throw new StateException('apartment_not_found');
        // Every error is reported at once: the details and the list of amenities are checked together.
        $errors = [];
        $apartment = $translations = $amenityIds = null;
        try {
            [$apartment, $translations] = $this->validate($input);
        } catch (ValidationException $e) {
            $errors = $e->errors();
        }
        if (array_key_exists('amenity_ids', $input)) {
            try {
                $amenityIds = $this->validatedAmenityIds($input['amenity_ids']);
            } catch (ValidationException $e) {
                $errors += $e->errors();
            }
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $this->tx->run(function () use ($id, $apartment, $translations, $amenityIds, $expectedVersion, $confirmedConsequences): void {
            $this->apartments->lockForUpdate($id) ?? throw new StateException('apartment_not_found');
            $oldRow = $this->queries->apartment($id) ?? throw new StateException('apartment_not_found');
            if ($expectedVersion !== null && (int) $oldRow['row_version'] !== $expectedVersion) {
                throw new StaleVersionException();
            }
            $affected = $this->affected($id, $oldRow, $apartment);
            if ($affected !== [] && !$confirmedConsequences) {
                throw new ConsequencesException($affected);
            }
            $oldTranslations = $this->queries->apartmentTranslations($id);

            $old = [];
            $new = [];
            foreach ($apartment as $field => $value) {
                $before = $oldRow[$field];
                if ($before !== null && !is_string($before)) {
                    $before = (int) $before;
                }
                if (in_array($field, self::TIME_FIELDS, true) && is_string($before)) {
                    $before = substr($before, 0, 8);
                }
                if ($before !== $value) {
                    $old[$field] = $before;
                    $new[$field] = $value;
                }
            }

            $this->db->prepare(
                'UPDATE {{apartments}} SET name = ?, is_active = ?, accepts_online_requests = ?, management_mode = ?, managing_agency = ?,
                        max_guests = ?, min_guests_enabled = ?, min_guests = ?, max_children = ?, max_pets = ?, bedrooms = ?, beds = ?, floor = ?, step_free = ?,
                        check_in_from = ?, check_in_until = ?, check_out_until = ?, indicative_price_cents = ?, sort_order = ?,
                        row_version = row_version + 1
                 WHERE id = ?'
            )->execute([
                $apartment['name'], $apartment['is_active'], $apartment['accepts_online_requests'], $apartment['management_mode'], $apartment['managing_agency'],
                $apartment['max_guests'], $apartment['min_guests_enabled'], $apartment['min_guests'], $apartment['max_children'], $apartment['max_pets'], $apartment['bedrooms'], $apartment['beds'], $apartment['floor'], $apartment['step_free'],
                $apartment['check_in_from'], $apartment['check_in_until'], $apartment['check_out_until'], $apartment['indicative_price_cents'], $apartment['sort_order'], $id,
            ]);

            foreach ($translations as $locale => $texts) {
                $existing = $oldTranslations[$locale] ?? null;
                if ($existing === null && !array_filter($texts, static fn (?string $t): bool => $t !== null)) {
                    continue; // nothing entered for this language
                }
                foreach ($texts as $field => $text) {
                    $before = $existing[$field] ?? null;
                    if ($before !== $text) {
                        $old["{$locale}.{$field}"] = $before;
                        $new["{$locale}.{$field}"] = $text;
                    }
                }
                $this->db->prepare(
                    'INSERT INTO {{apartment_translations}} (apartment_id, locale, description, short_description, rules, amenities, meta_title, meta_description)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE description = VALUES(description), short_description = VALUES(short_description), rules = VALUES(rules),
                         amenities = VALUES(amenities), meta_title = VALUES(meta_title), meta_description = VALUES(meta_description)'
                )->execute([$id, $locale, $texts['description'], $texts['short_description'], $texts['rules'], $texts['amenities'], $texts['meta_title'], $texts['meta_description']]);
            }

            if ($amenityIds !== null) {
                $before = $this->amenityNames($id);
                $this->db->prepare('DELETE FROM {{apartment_amenities}} WHERE apartment_id = ?')->execute([$id]);
                $insert = $this->db->prepare('INSERT INTO {{apartment_amenities}} (apartment_id, amenity_id) VALUES (?, ?)');
                foreach ($amenityIds as $amenityId) {
                    $insert->execute([$id, $amenityId]);
                }
                $after = $this->amenityNames($id);
                if ($before !== $after) {
                    $old['amenities'] = $before;
                    $new['amenities'] = $after;
                }
            }
            if ($affected !== []) {
                $new['consequences_confirmed'] = count($affected); // how many requests and bookings the change touched
            }

            if ($new !== []) {
                $this->audit->record('apartment', $id, 'updated', 'Appartamento modificato: ' . (string) $oldRow['name'], $old, $new);
            }
        });
    }

    /**
     * A note when the "from X a night" price of the apartment is LOWER than its lowest active nightly rate in the price list
     * (prompt 23, D10 = B): it is only said, the value stays as the owner wrote it. Null when there is nothing to say.
     */
    public function indicativePriceNote(int $id): ?string
    {
        $row = $this->queries->apartment($id);
        if ($row === null || $row['indicative_price_cents'] === null) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT MIN(nightly_rate_cents) FROM {{seasonal_rates}} WHERE apartment_id = ? AND is_active = 1');
        $stmt->execute([$id]);
        $min = $stmt->fetchColumn();
        if ($min === null || $min === false || (int) $row['indicative_price_cents'] >= (int) $min) {
            return null;
        }
        return 'Il prezzo «da ' . Money::format((int) $row['indicative_price_cents'], 'it') . ' a notte» è più basso della tariffa più bassa attiva nel listino (' . Money::format((int) $min, 'it')
            . ' a notte): chi lo legge sul sito si aspetta un prezzo che nel listino non c\'è. Il valore è stato salvato come l\'hai scritto: controllalo.';
    }

    /**
     * What the new values would do to requests and bookings that already exist. Read only.
     *
     * @param array<string, mixed> $oldRow the apartments row
     * @param array<string, mixed> $new validated values
     * @return list<array{type: string, ref: string, check_in: string, check_out: string, guests: int, reasons: list<string>}>
     */
    public function affected(int $id, array $oldRow, array $new): array
    {
        $deactivated = (int) $oldRow['is_active'] === 1 && (int) $new['is_active'] === 0;
        $onlineOff = (int) $oldRow['accepts_online_requests'] === 1 && (int) $new['accepts_online_requests'] === 0;
        $oldMax = $oldRow['max_guests'] === null ? null : (int) $oldRow['max_guests'];
        $newMax = $new['max_guests'];
        $capacityDown = $newMax !== null && ($oldMax === null || $newMax < $oldMax);
        // The minimum of people: switched on, or raised. Existing groups below it are NOT changed, only listed (B10).
        $oldMin = BookingService::minGuests($oldRow);
        $newMin = (int) $new['min_guests_enabled'] === 1 ? $new['min_guests'] : null;
        $minUp = $newMin !== null && ($oldMin === null || $newMin > $oldMin);
        if (!$deactivated && !$onlineOff && !$capacityDown && !$minUp) {
            return [];
        }

        $today = $this->today !== null ? ($this->today)() : \LaVolta\Support\BusinessDay::today();
        $found = [];
        $add = function (string $type, string $key, string $ref, array $row) use (&$found, $deactivated, $onlineOff, $capacityDown, $newMax, $minUp, $newMin): void {
            $guests = (int) $row['adults'] + (int) $row['children'];
            $reasons = [];
            if ($deactivated) {
                $reasons[] = 'appartamento disattivato';
            }
            if ($onlineOff && $type === 'request') {
                $reasons[] = 'richieste online spente';
            }
            if ($capacityDown && $guests > (int) $newMax) {
                $reasons[] = 'la capienza scende a ' . (int) $newMax;
            }
            if ($minUp && $guests < (int) $newMin) {
                $reasons[] = 'sotto il nuovo minimo di ' . (int) $newMin . ' persone (la prenotazione resta com\'è)';
            }
            if ($reasons !== []) {
                $found[$key] = ['type' => $type, 'ref' => $ref, 'check_in' => (string) $row['check_in'], 'check_out' => (string) $row['check_out'], 'guests' => $guests, 'reasons' => $reasons];
            }
        };

        $stmt = $this->db->prepare("SELECT id, reference, check_in, check_out, adults, children FROM {{booking_requests}} WHERE apartment_id = ? AND status = 'pending' AND check_out > ? ORDER BY check_in, id");
        $stmt->execute([$id, $today]);
        foreach ($stmt->fetchAll() as $row) {
            $add('request', 'r' . $row['id'], (string) $row['reference'], $row);
        }
        $stmt = $this->db->prepare("SELECT id, check_in, check_out, adults, children FROM {{bookings}} WHERE apartment_id = ? AND status = 'confirmed' AND check_out > ? ORDER BY check_in, id");
        $stmt->execute([$id, $today]);
        foreach ($stmt->fetchAll() as $row) {
            $add('booking', 'b' . $row['id'], 'n. ' . $row['id'], $row);
        }
        $list = array_values($found);
        usort($list, static fn (array $a, array $b): int => [$a['check_in'], $a['type'], $a['ref']] <=> [$b['check_in'], $b['type'], $b['ref']]);
        return $list; // in date order, so the admin reads it like a calendar
    }

    /**
     * @param mixed $value the submitted list of ids
     * @return list<int> distinct existing catalogue ids
     * @throws ValidationException
     */
    private function validatedAmenityIds(mixed $value): array
    {
        $ids = [];
        foreach (is_array($value) ? $value : [] as $item) {
            if (!is_string($item) && !is_int($item)) {
                throw new ValidationException(['amenity_ids' => 'unknown_amenity']);
            }
            if (preg_match('/^[1-9]\d{0,9}\z/', (string) $item) !== 1) {
                throw new ValidationException(['amenity_ids' => 'unknown_amenity']);
            }
            $ids[(int) $item] = (int) $item;
        }
        $ids = array_values($ids);
        if (count($ids) > self::MAX_AMENITIES) {
            throw new ValidationException(['amenity_ids' => 'too_many_amenities']);
        }
        if ($ids !== []) {
            $marks = implode(',', array_fill(0, count($ids), '?'));
            $stmt = $this->db->prepare("SELECT COUNT(*) FROM {{amenities}} WHERE id IN ({$marks})");
            $stmt->execute($ids);
            if ((int) $stmt->fetchColumn() !== count($ids)) {
                throw new ValidationException(['amenity_ids' => 'unknown_amenity']);
            }
        }
        return $ids;
    }

    /** @return list<string> Italian names of the amenities assigned to an apartment, in catalogue order */
    private function amenityNames(int $apartmentId): array
    {
        $stmt = $this->db->prepare('SELECT a.name_it FROM {{apartment_amenities}} aa JOIN {{amenities}} a ON a.id = aa.amenity_id WHERE aa.apartment_id = ? ORDER BY a.sort_order, a.id');
        $stmt->execute([$apartmentId]);
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @param array<string, mixed> $input
     * @return array{array<string, mixed>, array<string, array<string, ?string>>}
     * @throws ValidationException
     */
    private function validate(array $input): array
    {
        $errors = [];
        $str = static fn (string $k): string => is_string($input[$k] ?? null) ? trim($input[$k]) : '';

        $name = $str('name');
        if (mb_strlen($name) < 1 || mb_strlen($name) > 100) {
            $errors['name'] = 'invalid_name';
        }

        $mode = $str('management_mode') ?: 'direct';
        if (!in_array($mode, ['direct', 'agency'], true)) {
            $errors['management_mode'] = 'invalid_management_mode';
        }
        $agency = $str('managing_agency');
        if (mb_strlen($agency) > 100) {
            $errors['managing_agency'] = 'invalid_agency';
        }

        $apartment = [
            'name' => $name,
            'is_active' => (int) filter_var($input['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'accepts_online_requests' => (int) filter_var($input['accepts_online_requests'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'management_mode' => $mode,
            'managing_agency' => ($mode === 'agency' && $agency !== '') ? $agency : null,
        ];

        foreach (self::NUMBER_LIMITS as $field => [$min, $max]) {
            $raw = $str($field);
            if ($raw === '') {
                $apartment[$field] = null;
            } elseif (preg_match('/^\d{1,3}$/', $raw) && (int) $raw >= $min && (int) $raw <= $max) {
                $apartment[$field] = (int) $raw;
            } else {
                $apartment[$field] = null;
                $errors[$field] = 'invalid_number';
            }
        }
        if (!isset($errors['max_children']) && !isset($errors['max_guests'])
            && $apartment['max_children'] !== null && $apartment['max_guests'] !== null && $apartment['max_children'] > $apartment['max_guests']) {
            $errors['max_children'] = 'children_over_capacity';
        }

        // Minimum number of people (adults + children), switched on or off per apartment; switched off it keeps its number.
        $minRaw = $str('min_guests');
        $minGuests = null;
        if ($minRaw !== '') {
            if (preg_match('/^\d{1,2}$/', $minRaw) === 1 && (int) $minRaw >= 1 && (int) $minRaw <= 50) {
                $minGuests = (int) $minRaw;
            } else {
                $errors['min_guests'] = 'invalid_number';
            }
        }
        $minEnabled = (int) filter_var($input['min_guests_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
        if (!isset($errors['min_guests'])) {
            if ($minEnabled === 1 && $minGuests === null) {
                $errors['min_guests'] = 'min_guests_required';
            } elseif ($minGuests !== null && !isset($errors['max_guests']) && $apartment['max_guests'] !== null && $minGuests > $apartment['max_guests']) {
                $errors['min_guests'] = 'min_over_capacity';
            }
        }
        $apartment['min_guests_enabled'] = $minEnabled;
        $apartment['min_guests'] = $minGuests;

        $floor = $str('floor');
        if (mb_strlen($floor) > 50) {
            $errors['floor'] = 'invalid_floor';
        }
        $apartment['floor'] = $floor === '' ? null : $floor;

        $stepFree = $str('step_free');
        if ($stepFree === '') {
            $apartment['step_free'] = null; // not stated: nothing is shown on the site
        } elseif ($stepFree === '1' || $stepFree === '0') {
            $apartment['step_free'] = (int) $stepFree;
        } else {
            $apartment['step_free'] = null;
            $errors['step_free'] = 'invalid_step_free';
        }

        foreach (self::TIME_FIELDS as $field) {
            $raw = $str($field);
            if ($raw === '') {
                $apartment[$field] = null;
            } elseif (preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:00)?$/', $raw, $m)) {
                $apartment[$field] = $m[1] . ':' . $m[2] . ':00';
            } else {
                $apartment[$field] = null;
                $errors[$field] = 'invalid_time';
            }
        }

        $price = $str('indicative_price');
        if ($price === '') {
            $apartment['indicative_price_cents'] = null;
        } else {
            $cents = Money::parse($price);
            if ($cents === null) {
                $errors['indicative_price'] = 'invalid_amount';
            }
            $apartment['indicative_price_cents'] = $cents;
        }

        $sort = $str('sort_order') === '' ? '0' : $str('sort_order');
        if (preg_match('/^-?\d{1,4}$/', $sort) && (int) $sort >= -1000 && (int) $sort <= 1000) {
            $apartment['sort_order'] = (int) $sort;
        } else {
            $apartment['sort_order'] = 0;
            $errors['sort_order'] = 'invalid_sort_order';
        }

        $translations = [];
        foreach (['it', 'en'] as $locale) {
            foreach (self::TEXT_FIELDS as $field => $max) {
                $text = $str("{$field}_{$locale}");
                if (mb_strlen($text) > $max) {
                    $errors["{$field}_{$locale}"] = 'text_too_long';
                }
                if ($field === 'amenities') {
                    // One amenity per line: short lines, a sensible number of them.
                    if (!Amenities::isValid($text)) {
                        $errors["{$field}_{$locale}"] = 'invalid_amenities';
                    }
                    $translations[$locale][$field] = Amenities::normalise($text);
                    continue;
                }
                if ($field === 'short_description') {
                    $text = trim((string) preg_replace('/\s+/u', ' ', $text)); // one line on the cards
                }
                $translations[$locale][$field] = $text === '' ? null : $text;
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return [$apartment, $translations];
    }
}
