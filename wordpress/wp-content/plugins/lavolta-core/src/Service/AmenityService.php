<?php

declare(strict_types=1);

namespace LaVolta\Service;

use LaVolta\Database\RowVersion;
use LaVolta\Database\TransactionRunner;
use LaVolta\Domain\BusyException;
use LaVolta\Domain\InUseException;
use LaVolta\Domain\StaleVersionException;
use LaVolta\Domain\StateException;
use LaVolta\Domain\ValidationException;
use LaVolta\Support\AuditLog;
use PDO;
use PDOException;

/**
 * The catalogue of amenities ("servizi"): Italian name (required, unique), English name (optional), active or not, and the
 * order. An amenity assigned to apartments cannot be deleted (it can be deactivated): the refusal says which apartments use it.
 */
final class AmenityService
{
    public const NAME_MIN = 2;
    public const NAME_MAX = 60;

    private TransactionRunner $tx;
    private AuditLog $audit;

    public function __construct(private PDO $db)
    {
        $this->tx = new TransactionRunner($db);
        $this->audit = new AuditLog($db);
    }

    /** @return list<array<string, mixed>> the catalogue in order, each with 'apartments' (how many use it) */
    public function all(): array
    {
        return $this->db->query(
            'SELECT a.*, (SELECT COUNT(*) FROM {{apartment_amenities}} aa WHERE aa.amenity_id = a.id) AS apartments
               FROM {{amenities}} a ORDER BY a.sort_order, a.id'
        )->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM {{amenities}} WHERE id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return list<string> names of the apartments that have the amenity */
    public function usedBy(int $id): array
    {
        $stmt = $this->db->prepare('SELECT a.name FROM {{apartment_amenities}} aa JOIN {{apartments}} a ON a.id = aa.apartment_id WHERE aa.amenity_id = ? ORDER BY a.sort_order, a.id');
        $stmt->execute([$id]);
        return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * @param array<string, mixed> $input name_it, name_en, is_active
     * @return int the new id
     * @throws ValidationException|BusyException
     */
    public function create(array $input): int
    {
        $clean = $this->validate($input);
        return (int) $this->tx->run(function () use ($clean): int {
            $this->assertNameFree($clean['name_it'], null);
            $order = (int) $this->db->query('SELECT COALESCE(MAX(sort_order), 0) + 10 FROM {{amenities}}')->fetchColumn();
            $this->db->prepare('INSERT INTO {{amenities}} (name_it, name_en, is_active, sort_order) VALUES (?, ?, ?, ?)')
                ->execute([$clean['name_it'], $clean['name_en'], $clean['is_active'], $order]);
            $id = (int) $this->db->lastInsertId();
            $this->audit->record('amenity', $id, 'created', 'Servizio creato: ' . $clean['name_it'], null, $clean);
            return $id;
        });
    }

    /**
     * @param array<string, mixed> $input name_it, name_en, is_active
     * @throws ValidationException|StaleVersionException|StateException|BusyException
     */
    public function update(int $id, array $input, int $expectedVersion): bool
    {
        $clean = $this->validate($input);
        return (bool) $this->tx->run(function () use ($id, $clean, $expectedVersion): bool {
            $stmt = $this->db->prepare('SELECT * FROM {{amenities}} WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!is_array($row)) {
                throw new StateException('amenity_not_found');
            }
            if ((int) $row['row_version'] !== $expectedVersion) {
                throw new StaleVersionException();
            }
            $this->assertNameFree($clean['name_it'], $id);

            $old = ['name_it' => (string) $row['name_it'], 'name_en' => $row['name_en'], 'is_active' => (int) $row['is_active']];
            if ($old === $clean) {
                return false;
            }
            RowVersion::update($this->db, 'amenities', 'id', $id, $clean, $expectedVersion);
            $this->audit->record('amenity', $id, 'updated', 'Servizio modificato: ' . $clean['name_it'], $old, $clean);
            return true;
        });
    }

    /** Moves an amenity one place up or down in the catalogue (swaps with its neighbour). @param 'up'|'down' $direction */
    public function move(int $id, string $direction): void
    {
        $this->tx->run(function () use ($id, $direction): void {
            $ids = array_map('intval', $this->db->query('SELECT id FROM {{amenities}} ORDER BY sort_order, id FOR UPDATE')->fetchAll(PDO::FETCH_COLUMN));
            $position = array_search($id, $ids, true);
            if ($position === false) {
                throw new StateException('amenity_not_found');
            }
            $target = $direction === 'up' ? $position - 1 : $position + 1;
            if ($target < 0 || $target >= count($ids)) {
                return; // already first or last: nothing to do
            }
            [$ids[$position], $ids[$target]] = [$ids[$target], $ids[$position]];
            $update = $this->db->prepare('UPDATE {{amenities}} SET sort_order = ? WHERE id = ?');
            foreach ($ids as $index => $amenityId) {
                $update->execute([($index + 1) * 10, $amenityId]);
            }
            $this->audit->record('amenity', $id, 'moved', 'Servizio spostato ' . ($direction === 'up' ? 'su' : 'giù'));
        });
    }

    /**
     * @throws StateException|InUseException|BusyException
     */
    public function delete(int $id): void
    {
        $this->tx->run(function () use ($id): void {
            $stmt = $this->db->prepare('SELECT * FROM {{amenities}} WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $row = $stmt->fetch();
            if (!is_array($row)) {
                throw new StateException('amenity_not_found');
            }
            $usedBy = $this->usedBy($id);
            if ($usedBy !== []) {
                throw new InUseException($usedBy);
            }
            try {
                $this->db->prepare('DELETE FROM {{amenities}} WHERE id = ?')->execute([$id]);
            } catch (PDOException) {
                // Someone assigned it between the check and the delete: the foreign key said no.
                throw new InUseException($this->usedBy($id) ?: ['un appartamento']);
            }
            $this->audit->record('amenity', $id, 'deleted', 'Servizio eliminato: ' . (string) $row['name_it'], ['name_it' => (string) $row['name_it'], 'name_en' => $row['name_en']], null);
        });
    }

    /**
     * @param array<string, mixed> $input
     * @return array{name_it: string, name_en: ?string, is_active: int}
     * @throws ValidationException
     */
    private function validate(array $input): array
    {
        $text = static fn (string $key): string => trim((string) preg_replace('/\s+/u', ' ', is_string($input[$key] ?? null) ? $input[$key] : ''));
        $errors = [];

        $nameIt = $text('name_it');
        if (mb_strlen($nameIt) < self::NAME_MIN || mb_strlen($nameIt) > self::NAME_MAX) {
            $errors['name_it'] = 'invalid_amenity_name';
        }
        $nameEn = $text('name_en');
        if ($nameEn !== '' && (mb_strlen($nameEn) < self::NAME_MIN || mb_strlen($nameEn) > self::NAME_MAX)) {
            $errors['name_en'] = 'invalid_amenity_name';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }
        return ['name_it' => $nameIt, 'name_en' => $nameEn === '' ? null : $nameEn, 'is_active' => (int) filter_var($input['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN)];
    }

    /** @throws ValidationException */
    private function assertNameFree(string $name, ?int $exceptId): void
    {
        $stmt = $this->db->prepare('SELECT id FROM {{amenities}} WHERE name_it = ? AND (? IS NULL OR id <> ?)');
        $stmt->execute([$name, $exceptId, $exceptId]);
        if ($stmt->fetchColumn() !== false) {
            throw new ValidationException(['name_it' => 'amenity_name_taken']);
        }
    }
}
