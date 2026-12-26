<?php

declare(strict_types=1);

namespace LaVolta\Database;

use LaVolta\Domain\StaleVersionException;
use InvalidArgumentException;
use PDO;

/**
 * Optimistic lock for the admin forms (docs/CMS_DESIGN.md section 7): two people, or two tabs, editing the
 * same record. The form carries the record's row_version as it was when the form was opened; the save
 * succeeds only if the record still has that version, and raises it by one.
 *
 * A counter is used, not the date of the last change: two saves in the same second cannot be told apart
 * by a DATETIME.
 *
 * Table and column names are written in code, never taken from a request.
 */
final class RowVersion
{
    /** Name of the hidden field of the forms (see row_version_field() in app/helpers.php). */
    public const FIELD = '_version';

    /**
     * UPDATE ... SET <columns>, row_version = row_version + 1 WHERE <id column> = ? AND row_version = ?
     *
     * @param array<string, scalar|null> $columns column => new value
     * @throws StaleVersionException when no row has that id and version any more
     */
    public static function update(PDO $db, string $table, string $idColumn, int|string $id, array $columns, int $expectedVersion): void
    {
        foreach ([$table, $idColumn, ...array_keys($columns)] as $name) {
            if (preg_match('/^[a-z_][a-z0-9_]*\z/', (string) $name) !== 1) {
                throw new InvalidArgumentException('Invalid SQL identifier.');
            }
        }
        $assignments = array_map(static fn (string $column): string => "{$column} = ?", array_keys($columns));
        $assignments[] = 'row_version = row_version + 1';

        $stmt = $db->prepare("UPDATE {{{$table}}} SET " . implode(', ', $assignments) . " WHERE {$idColumn} = ? AND row_version = ?");
        $stmt->execute([...array_values($columns), $id, $expectedVersion]);
        if ($stmt->rowCount() !== 1) {
            throw new StaleVersionException();
        }
    }

    /** The version sent by a form: a positive integer, otherwise 0 (which never matches, so the save is refused). */
    public static function parse(string $value): int
    {
        return preg_match('/^[1-9]\d{0,9}\z/', $value) === 1 ? (int) $value : 0;
    }
}
