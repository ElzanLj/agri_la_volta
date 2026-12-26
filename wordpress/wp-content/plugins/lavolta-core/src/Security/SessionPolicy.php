<?php

declare(strict_types=1);

namespace LaVolta\Security;

/**
 * How long an access to the admin lasts: two hours without activity, twelve hours at most.
 * A clock that went backwards never extends a session.
 */
final class SessionPolicy
{
    public const IDLE_SECONDS = 7200;
    public const MAX_SECONDS = 43200;
    /** The activity is written down at most this often. */
    public const REFRESH_SECONDS = 60;
    private const CLOCK_SKEW = 60;

    public static function isExpired(int $loginAt, int $seenAt, int $now): bool
    {
        return $now - $seenAt > self::IDLE_SECONDS
            || $now - $loginAt > self::MAX_SECONDS
            || max($loginAt, $seenAt) - $now > self::CLOCK_SKEW;
    }

    public static function needsRefresh(int $seenAt, int $now): bool
    {
        return $now - $seenAt >= self::REFRESH_SECONDS;
    }
}
