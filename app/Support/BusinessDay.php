<?php

declare(strict_types=1);

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;

/**
 * "Today" as the farm lives it: the calendar date in the business time zone (APP_TIMEZONE, Europe/Rome by default), NOT the date in
 * UTC. Between 00:00 and 01:00 or 02:00 in Italy (23:00 or 22:00 the evening before in UTC) the two dates differ, and a guest asking
 * at 00:30 must be told about "today" as Italy sees it. The rules on the arrival date and its notice all start from this.
 */
final class BusinessDay
{
    /** @param DateTimeImmutable|null $now an instant (tests); the real clock by default */
    public static function today(?DateTimeImmutable $now = null): string
    {
        return ($now ?? new DateTimeImmutable('now'))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d');
    }
}
