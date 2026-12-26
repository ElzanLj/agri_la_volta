<?php

declare(strict_types=1);

namespace LaVolta\Support;

use DateTimeImmutable;
use DateTimeZone;

/**
 * "Today" as the farm lives it: the calendar date in the business time zone (LAVOLTA_TIMEZONE, Europe/Rome by default), NOT the date in
 * UTC. Between 00:00 and 01:00 or 02:00 in Italy (23:00 or 22:00 the evening before in UTC) the two dates differ, and a guest asking
 * at 00:30 must be told about "today" as Italy sees it. The rules on the arrival date and its notice all start from this.
 */
final class BusinessDay
{
    public const DEFAULT_TIMEZONE = 'Europe/Rome';

    private static string $timezone = self::DEFAULT_TIMEZONE;

    /**
     * Sets the business time zone (bootstrap). PHP's default time zone is never used: WordPress forces it to UTC.
     *
     * @return bool false when the name is not a time zone: the default stays in force
     */
    public static function useTimezone(string $name): bool
    {
        $valid = in_array($name, DateTimeZone::listIdentifiers(), true);
        self::$timezone = $valid ? $name : self::DEFAULT_TIMEZONE;
        return $valid;
    }

    public static function timezone(): DateTimeZone
    {
        return new DateTimeZone(self::$timezone);
    }

    /** @param DateTimeImmutable|null $now an instant (tests); the real clock by default */
    public static function today(?DateTimeImmutable $now = null): string
    {
        return ($now ?? new DateTimeImmutable('now'))->setTimezone(self::timezone())->format('Y-m-d');
    }
}
