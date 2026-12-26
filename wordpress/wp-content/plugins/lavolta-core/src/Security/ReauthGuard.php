<?php

declare(strict_types=1);

namespace LaVolta\Security;

/**
 * "Enter your password again" for sensitive actions (CSV export, "close all devices", password or e-mail in the
 * profile). A confirmation lasts five minutes, only in the session that made it; wrong passwords have their own
 * rate limit and also count as failed accesses.
 */
final class ReauthGuard
{
    public const VALID_SECONDS = 300;
    public const BUCKET = 'admin_reauth';
    private const MAX_ATTEMPTS = 5;
    private const WINDOW_SECONDS = 900;
    private const MAX_PASSWORD_BYTES = 4096;

    public const OK = 'ok';
    public const WRONG = 'wrong';
    public const LIMITED = 'limited';

    /** The only places a person can be sent back to, relative to wp-admin. */
    private const TARGET = '#^(?:index\.php|profile\.php|user-edit\.php\?user_id=[1-9][0-9]{0,9}|admin\.php\?page=lavolta(?:-[a-z]+)*(?:&(?:id|view)=[a-z0-9]+)*)$#D';
    public const DEFAULT_TARGET = 'admin.php?page=lavolta';

    /** @var callable(): int */
    private $now;

    /** @param (callable(): int)|null $now injectable clock for tests */
    public function __construct(
        private ReauthStore $store,
        private PasswordChecker $checker,
        private RateLimiter $limiter,
        ?callable $now = null,
    ) {
        $this->now = $now ?? static fn (): int => time();
    }

    /** True when the password was confirmed in the last five minutes, in THIS session. */
    public function isFresh(): bool
    {
        if (!$this->store->hasSession()) {
            return false;
        }
        $at = $this->store->confirmedAt();
        if ($at === null) {
            return false;
        }
        $age = ($this->now)() - $at;
        return $age >= 0 && $age <= self::VALID_SECONDS;
    }

    /**
     * Checks the password and, if it is right, remembers the confirmation.
     *
     * @param string $client the client key of the rate limit (the connection address)
     * @return string self::OK, self::WRONG or self::LIMITED
     */
    public function confirm(string $password, string $client): string
    {
        if (!$this->limiter->attempt(self::BUCKET, $client, self::MAX_ATTEMPTS, self::WINDOW_SECONDS)) {
            return self::LIMITED;
        }
        $plausible = $password !== '' && strlen($password) <= self::MAX_PASSWORD_BYTES;
        if (!$this->store->hasSession() || !$plausible || !$this->checker->check($password)) {
            $this->limiter->hit(LoginThrottle::FAILED_BUCKET, $client);
            $this->store->forget();
            return self::WRONG;
        }
        $this->limiter->clear(self::BUCKET, $client);
        $this->store->remember(($this->now)());
        return self::OK;
    }

    public function clear(): void
    {
        $this->store->forget();
    }

    /** A page of wp-admin that is safe to send the person back to; anything else becomes the home of the plugin. */
    public static function safeTarget(string $target): string
    {
        return preg_match(self::TARGET, $target) === 1 ? $target : self::DEFAULT_TARGET;
    }
}
