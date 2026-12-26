<?php

declare(strict_types=1);

namespace LaVolta\Security;

/** Five login attempts in fifteen minutes for each address, on top of RateLimiter (record first, count afterwards). */
final class LoginThrottle
{
    public const BUCKET = 'admin_login';
    /** Failed password checks (login and re-confirmation), never cleared by a success: shown for the last 24 hours. */
    public const FAILED_BUCKET = 'admin_login_failed';
    public const MAX_ATTEMPTS = 5;
    public const WINDOW_SECONDS = 900;

    public function __construct(private RateCounter $limiter)
    {
    }

    /** Records an attempt: false when it is over the limit and must be refused, whatever the password. */
    public function attempt(string $client): bool
    {
        return $this->limiter->attempt(self::BUCKET, $client, self::MAX_ATTEMPTS, self::WINDOW_SECONDS);
    }

    public function succeeded(string $client): void
    {
        $this->limiter->clear(self::BUCKET, $client);
    }

    public function failed(string $client): void
    {
        $this->limiter->hit(self::FAILED_BUCKET, $client);
    }

    public function failedInLastDay(): int
    {
        return $this->limiter->countRecent(self::FAILED_BUCKET, 86400);
    }
}
