<?php

declare(strict_types=1);

namespace LaVolta\Repository;

use PDO;

/** The messages of "Scriveteci". Rows are never deleted: personal data are anonymised. */
final class ContactMessageRepository
{
    public function __construct(private PDO $db)
    {
    }

    /** @param array<string, mixed> $row column => value */
    public function insert(array $row): int
    {
        $columns = array_keys($row);
        $this->db->prepare(
            'INSERT INTO {{contact_messages}} (`' . implode('`, `', $columns) . '`) VALUES (' . implode(', ', array_fill(0, count($columns), '?')) . ')'
        )->execute(array_values($row));
        return (int) $this->db->lastInsertId();
    }

    /** @return array{id: int, reference: string}|null */
    public function bySubmissionKey(string $key): ?array
    {
        $stmt = $this->db->prepare('SELECT id, reference FROM {{contact_messages}} WHERE submission_key = ?');
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        return is_array($row) ? ['id' => (int) $row['id'], 'reference' => (string) $row['reference']] : null;
    }

    /** @return array<string, mixed>|null with the name of the apartment, when one was chosen */
    public function find(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT m.*, a.name AS apartment_name FROM {{contact_messages}} m LEFT JOIN {{apartments}} a ON a.id = m.apartment_id WHERE m.id = ?');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        return is_array($row) ? $row : null;
    }

    /** @return list<array<string, mixed>> the ones to answer first, then the newest */
    public function page(?string $status, int $limit, int $offset): array
    {
        $stmt = $this->db->prepare(
            'SELECT m.*, a.name AS apartment_name FROM {{contact_messages}} m LEFT JOIN {{apartments}} a ON a.id = m.apartment_id'
            . ($status === null ? '' : ' WHERE m.status = ?')
            . ' ORDER BY m.created_at DESC, m.id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset)
        );
        $stmt->execute($status === null ? [] : [$status]);
        return $stmt->fetchAll();
    }

    public function count(?string $status): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM {{contact_messages}}' . ($status === null ? '' : ' WHERE status = ?'));
        $stmt->execute($status === null ? [] : [$status]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * The newest messages still to handle («Oggi»).
     *
     * @return list<array<string, mixed>>
     */
    public function recent(int $limit): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, reference, first_name, last_name, message, created_at FROM {{contact_messages}} WHERE status = 'new'"
            . ' ORDER BY created_at DESC, id DESC LIMIT ' . max(1, $limit)
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    /** @return array<string, int> status => rows (the counters of the views) */
    public function countsByStatus(): array
    {
        $rows = $this->db->query('SELECT status, COUNT(*) AS n FROM {{contact_messages}} GROUP BY status')->fetchAll();
        return array_map('intval', array_column($rows, 'n', 'status'));
    }

    /** @return bool false when it was not waiting any more */
    public function markHandled(int $id): bool
    {
        $stmt = $this->db->prepare("UPDATE {{contact_messages}} SET status = 'handled', handled_at = UTC_TIMESTAMP() WHERE id = ? AND status = 'new'");
        $stmt->execute([$id]);
        return $stmt->rowCount() === 1;
    }
}
