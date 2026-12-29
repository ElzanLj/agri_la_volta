<?php

declare(strict_types=1);

namespace LaVolta\Database;

use InvalidArgumentException;
use PDO;
use PDOStatement;

/**
 * The only place where table names get their prefix. SQL is written with placeholders:
 *
 *   {{bookings}}  => <prefix>lavolta_bookings   (only the names listed in TABLES)
 *   {{_}}         => <prefix>                    (names of the foreign keys, unique in the whole database)
 *
 * The replacement happens on the SQL TEXT given to prepare(), query() and exec(). Bound values never pass
 * through it, so a value containing "{{bookings}}" is stored as typed.
 */
final class PrefixedPdo extends PDO
{
    public const TABLES = [
        'schema_migrations', 'apartments', 'apartment_translations', 'media', 'amenities', 'apartment_amenities',
        'apartment_photos', 'booking_requests', 'bookings', 'availability_blocks', 'seasonal_rates', 'pricing_rules',
        'audit_log', 'rate_limit_hits', 'email_outbox', 'site_settings', 'pages', 'page_translations',
        'page_sections', 'page_section_translations', 'videos', 'contact_messages',
    ];

    /** @param array<int, mixed> $options */
    public function __construct(private string $prefix, string $dsn, ?string $user = null, ?string $password = null, array $options = [])
    {
        // Same rule as WordPress for $table_prefix: the prefix is pasted into SQL, so nothing else is accepted.
        if (preg_match('/^[A-Za-z0-9_]*\z/', $prefix) !== 1) {
            throw new InvalidArgumentException('Invalid table prefix.');
        }
        parent::__construct($dsn, $user, $password, $options);
    }

    /** Full name of a table, e.g. for "LOCK TABLES" or DROP. */
    public static function tableName(string $prefix, string $name): string
    {
        if (!in_array($name, self::TABLES, true)) {
            throw new InvalidArgumentException("Unknown table placeholder: {{{$name}}}");
        }
        return $prefix . 'lavolta_' . $name;
    }

    /** The statement as the server receives it. */
    public function expand(string $sql): string
    {
        return self::expandWith($this->prefix, $sql);
    }

    /** @throws InvalidArgumentException when a placeholder is not a known table */
    public static function expandWith(string $prefix, string $sql): string
    {
        return (string) preg_replace_callback(
            '/\{\{([^{}]*)\}\}/',
            static fn (array $m): string => $m[1] === '_' ? $prefix : self::tableName($prefix, $m[1]),
            $sql,
        );
    }

    /** @param array<int, mixed> $options */
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare($this->expand($query), $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        return parent::query($this->expand($query), $fetchMode, ...$fetchModeArgs);
    }

    public function exec(string $statement): int|false
    {
        return parent::exec($this->expand($statement));
    }
}
