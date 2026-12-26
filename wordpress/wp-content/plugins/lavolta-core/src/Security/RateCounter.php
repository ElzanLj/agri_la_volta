<?php

declare(strict_types=1);

namespace LaVolta\Security;

/** Counts events per bucket and client in a sliding window: see RateLimiter. */
interface RateCounter
{
    /** Records an attempt and tells whether it is within the limit; a refused attempt is not kept. */
    public function attempt(string $bucket, string $clientKey, int $maxAttempts, int $windowSeconds): bool;

    /** Records an event without checking any limit. */
    public function hit(string $bucket, string $clientKey): void;

    public function countRecent(string $bucket, int $windowSeconds): int;

    public function clear(string $bucket, string $clientKey): void;
}
