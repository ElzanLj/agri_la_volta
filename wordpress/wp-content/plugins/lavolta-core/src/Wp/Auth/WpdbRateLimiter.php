<?php

declare(strict_types=1);

namespace LaVolta\Wp\Auth;

use LaVolta\Database\PrefixedPdo;
use LaVolta\Security\RateCounter;
use LaVolta\Security\RateLimiter;

/**
 * The same count as RateLimiter, on the same table and with the same rules (record first, count afterwards, drop
 * a refused attempt), over the connection WordPress already has open. It serves the login limit when the plugin
 * cannot open its own connection, for instance because the hosting has no connections left for the account.
 */
final class WpdbRateLimiter implements RateCounter
{
    public function attempt(string $bucket, string $clientKey, int $maxAttempts, int $windowSeconds): bool
    {
        global $wpdb;
        $id = $this->record($bucket, $clientKey);
        $count = $this->run(static fn () => $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE bucket = %s AND key_hash = %s AND created_at > UTC_TIMESTAMP() - INTERVAL %d SECOND',
            self::table(),
            $bucket,
            RateLimiter::keyHash($clientKey),
            $windowSeconds,
        )));
        if ((int) $count <= $maxAttempts) {
            return true;
        }
        $this->run(static fn () => $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE id = %d', self::table(), $id)));
        return false;
    }

    public function hit(string $bucket, string $clientKey): void
    {
        $this->record($bucket, $clientKey);
    }

    public function countRecent(string $bucket, int $windowSeconds): int
    {
        global $wpdb;
        return (int) $this->run(static fn () => $wpdb->get_var($wpdb->prepare(
            'SELECT COUNT(*) FROM %i WHERE bucket = %s AND created_at > UTC_TIMESTAMP() - INTERVAL %d SECOND',
            self::table(),
            $bucket,
            min($windowSeconds, RateLimiter::RETENTION_SECONDS),
        )));
    }

    public function clear(string $bucket, string $clientKey): void
    {
        global $wpdb;
        $this->run(static fn () => $wpdb->query($wpdb->prepare(
            'DELETE FROM %i WHERE bucket = %s AND key_hash = %s',
            self::table(),
            $bucket,
            RateLimiter::keyHash($clientKey),
        )));
    }

    private function record(string $bucket, string $clientKey): int
    {
        global $wpdb;
        // The time is written explicitly: the session of WordPress is not necessarily in UTC.
        $this->run(static fn () => $wpdb->query($wpdb->prepare(
            'INSERT INTO %i (bucket, key_hash, created_at) VALUES (%s, %s, UTC_TIMESTAMP())',
            self::table(),
            $bucket,
            RateLimiter::keyHash($clientKey),
        )));
        return (int) $wpdb->insert_id;
    }

    private static function table(): string
    {
        global $wpdb;
        return PrefixedPdo::tableName($wpdb->prefix, 'rate_limit_hits');
    }

    /**
     * $wpdb reports a failed query with a value, not an exception: turn it into one.
     *
     * @param callable(): mixed $query
     * @throws WpdbException
     */
    private function run(callable $query): mixed
    {
        global $wpdb;
        $suppressed = $wpdb->suppress_errors(true);
        try {
            $wpdb->last_error = '';
            $result = $query();
            if ($result !== false && $wpdb->last_error === '') {
                return $result;
            }
            // Asked to the database rather than read from the text of the error, which depends on its language.
            $wpdb->last_error = '';
            $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like(self::table())));
            throw new WpdbException($found === null && $wpdb->last_error === '');
        } finally {
            $wpdb->suppress_errors($suppressed);
        }
    }
}
