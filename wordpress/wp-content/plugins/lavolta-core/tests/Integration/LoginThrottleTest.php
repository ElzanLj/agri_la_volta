<?php

declare(strict_types=1);

namespace LaVolta\Tests\Integration;

use LaVolta\Security\LoginThrottle;
use LaVolta\Security\RateLimiter;
use LaVolta\Tests\Support\DatabaseTestCase;

/** Five attempts in fifteen minutes for each address; failed logins are counted apart for the dashboard. */
final class LoginThrottleTest extends DatabaseTestCase
{
    public function testTheSixthAttemptIsRefusedUntilASuccessOrAnotherAddress(): void
    {
        $throttle = new LoginThrottle(new RateLimiter($this->db));
        for ($i = 0; $i < 5; $i++) {
            self::assertTrue($throttle->attempt('203.0.113.1'), "attempt $i");
        }
        self::assertFalse($throttle->attempt('203.0.113.1'));
        self::assertTrue($throttle->attempt('203.0.113.2'));

        $throttle->succeeded('203.0.113.1');

        self::assertTrue($throttle->attempt('203.0.113.1'));
    }

    public function testFailuresStayCountedAfterASuccess(): void
    {
        $throttle = new LoginThrottle(new RateLimiter($this->db));
        $throttle->failed('203.0.113.1');
        $throttle->failed('203.0.113.2');
        $throttle->succeeded('203.0.113.1');

        self::assertSame(2, $throttle->failedInLastDay());
    }
}
