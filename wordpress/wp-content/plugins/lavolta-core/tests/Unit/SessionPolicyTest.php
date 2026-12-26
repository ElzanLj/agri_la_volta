<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use LaVolta\Security\SessionPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Two hours without activity, twelve hours at most, and a clock that goes backwards extends nothing. */
final class SessionPolicyTest extends TestCase
{
    private const NOW = 1_800_000_000;

    /** @return array<string, array{int, int, bool}> seconds since login, seconds since last activity, expired */
    public static function cases(): array
    {
        return [
            'just logged in' => [0, 0, false],
            'idle exactly two hours' => [7200, 7200, false],
            'idle one second more' => [7201, 7201, true],
            'twelve hours, active' => [43200, 0, false],
            'twelve hours and a second, active' => [43201, 0, true],
            'activity written by a server a little ahead' => [100, -30, false],
            'the clock went back' => [-3600, -3600, true],
        ];
    }

    #[DataProvider('cases')]
    public function testExpiry(int $sinceLogin, int $sinceSeen, bool $expired): void
    {
        self::assertSame($expired, SessionPolicy::isExpired(self::NOW - $sinceLogin, self::NOW - $sinceSeen, self::NOW));
    }

    public function testActivityIsWrittenAtMostOnceAMinute(): void
    {
        self::assertFalse(SessionPolicy::needsRefresh(self::NOW - 59, self::NOW));
        self::assertTrue(SessionPolicy::needsRefresh(self::NOW - 60, self::NOW));
    }
}
