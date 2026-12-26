<?php

declare(strict_types=1);

namespace LaVolta\Wp\Auth;

use LaVolta\Security\RateLimiter;
use LaVolta\Security\ReauthGuard;
use LaVolta\Security\ReauthStore;
use LaVolta\Wp\Plugin;

/** The password confirmation, kept with the data of the current session (SessionData). */
final class WpReauthStore implements ReauthStore
{
    private const KEY = 'lavolta_reauth_at';

    public static function guard(): ReauthGuard
    {
        return new ReauthGuard(new self(), new WpPasswordChecker(), new RateLimiter(Plugin::app()->db()));
    }

    public function hasSession(): bool
    {
        return SessionData::current() !== null;
    }

    public function confirmedAt(): ?int
    {
        $at = SessionData::current()[self::KEY] ?? null;
        return is_int($at) ? $at : null;
    }

    public function remember(int $at): void
    {
        SessionData::changeCurrent(static fn (array $s): array => [self::KEY => $at] + $s);
    }

    public function forget(): void
    {
        SessionData::changeCurrent(static function (array $s): array {
            unset($s[self::KEY]);
            return $s;
        });
    }
}
