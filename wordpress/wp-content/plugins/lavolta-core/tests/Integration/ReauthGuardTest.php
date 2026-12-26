<?php

declare(strict_types=1);

namespace LaVolta\Tests\Integration;

use LaVolta\Security\LoginThrottle;
use LaVolta\Security\PasswordChecker;
use LaVolta\Security\RateLimiter;
use LaVolta\Security\ReauthGuard;
use LaVolta\Security\ReauthStore;
use LaVolta\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * "Enter your password again": a confirmation lasts five minutes, only in the session that made it, and
 * wrong passwords are counted. The session is an object in memory (the clock is injected); the behaviour with
 * real WordPress sessions is in Http/AccountTest.
 */
final class ReauthGuardTest extends DatabaseTestCase
{
    private const PASSWORD = 'k7#Qv9!xTz2$mWp4Lr8';
    private const CLIENT = '203.0.113.50';

    private int $now = 1_800_000_000;
    private ReauthStore $session;
    private ReauthGuard $guard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->session = new class implements ReauthStore {
            public bool $signedIn = true;
            public ?int $at = null;

            public function hasSession(): bool
            {
                return $this->signedIn;
            }

            public function confirmedAt(): ?int
            {
                return $this->at;
            }

            public function remember(int $at): void
            {
                $this->at = $at;
            }

            public function forget(): void
            {
                $this->at = null;
            }
        };
        $checker = new class (password_hash(self::PASSWORD, PASSWORD_DEFAULT)) implements PasswordChecker {
            public function __construct(private string $hash)
            {
            }

            public function check(string $password): bool
            {
                return password_verify($password, $this->hash);
            }
        };
        $this->guard = new ReauthGuard($this->session, $checker, new RateLimiter($this->db), fn (): int => $this->now);
    }

    public function testNothingIsConfirmedAtTheStart(): void
    {
        self::assertFalse($this->guard->isFresh());
    }

    public function testTheRightPasswordConfirmsForFiveMinutesAndNotLonger(): void
    {
        self::assertSame(ReauthGuard::OK, $this->guard->confirm(self::PASSWORD, self::CLIENT));

        self::assertTrue($this->guard->isFresh());
        $this->now += 299;
        self::assertTrue($this->guard->isFresh(), 'after 4 minutes 59 seconds');
        $this->now += 1;
        self::assertTrue($this->guard->isFresh(), 'exactly five minutes');
        $this->now += 1;
        self::assertFalse($this->guard->isFresh(), 'after five minutes and one second');
    }

    public function testAWrongPasswordConfirmsNothingAndIsCounted(): void
    {
        self::assertSame(ReauthGuard::WRONG, $this->guard->confirm('password-sbagliata-1234', self::CLIENT));

        self::assertFalse($this->guard->isFresh());
        $limiter = new RateLimiter($this->db);
        self::assertSame(1, $limiter->countRecent(ReauthGuard::BUCKET, 3600), 'the attempt counts towards the limit');
        self::assertSame(1, $limiter->countRecent(LoginThrottle::FAILED_BUCKET, 3600), 'and appears among the failed accesses');
    }

    public function testAWrongPasswordEndsAConfirmationThatWasStillValid(): void
    {
        $this->guard->confirm(self::PASSWORD, self::CLIENT);
        self::assertTrue($this->guard->isFresh());

        $this->guard->confirm('password-sbagliata-1234', self::CLIENT);

        self::assertFalse($this->guard->isFresh());
    }

    public function testAfterFiveWrongPasswordsEvenTheRightOneIsRefused(): void
    {
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(ReauthGuard::WRONG, $this->guard->confirm("sbagliata-$i-xxxxxxx", self::CLIENT));
        }

        self::assertSame(ReauthGuard::LIMITED, $this->guard->confirm(self::PASSWORD, self::CLIENT));
        self::assertFalse($this->guard->isFresh());
        self::assertSame(ReauthGuard::OK, $this->guard->confirm(self::PASSWORD, '203.0.113.99'), 'another client is not affected');
    }

    public function testASuccessForgetsThePreviousMistakes(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $this->guard->confirm("sbagliata-$i-xxxxxxx", self::CLIENT);
        }
        self::assertSame(ReauthGuard::OK, $this->guard->confirm(self::PASSWORD, self::CLIENT));

        for ($i = 0; $i < 4; $i++) {
            self::assertSame(ReauthGuard::WRONG, $this->guard->confirm("ancora-$i-xxxxxxx", self::CLIENT), 'a new series of four is still allowed');
        }
    }

    public function testTheConfirmationIsLostWhenItIsClearedOrThereIsNoSession(): void
    {
        $this->guard->confirm(self::PASSWORD, self::CLIENT);
        $this->guard->clear();
        self::assertFalse($this->guard->isFresh());

        $this->guard->confirm(self::PASSWORD, self::CLIENT);
        self::assertTrue($this->guard->isFresh());
        $this->session->signedIn = false;
        self::assertFalse($this->guard->isFresh(), 'a confirmation does not count without a session');
    }

    public function testAClockThatWentBackwardsNeverMakesAConfirmationFresh(): void
    {
        $this->guard->confirm(self::PASSWORD, self::CLIENT);
        $this->now -= 3600;

        self::assertFalse($this->guard->isFresh());
    }

    public function testWithoutASessionThePasswordIsNotAccepted(): void
    {
        $this->session->signedIn = false;

        self::assertSame(ReauthGuard::WRONG, $this->guard->confirm(self::PASSWORD, self::CLIENT));
    }

    public function testAnEmptyOrHugePasswordIsRefused(): void
    {
        self::assertSame(ReauthGuard::WRONG, $this->guard->confirm('', self::CLIENT));
        self::assertSame(ReauthGuard::WRONG, $this->guard->confirm(str_repeat('a', 5000), self::CLIENT));
    }

    /** @return array<string, array{string, string}> */
    public static function targets(): array
    {
        $home = ReauthGuard::DEFAULT_TARGET;
        return [
            'the home of the plugin' => [$home, $home],
            'a page' => ['admin.php?page=lavolta-accesso', 'admin.php?page=lavolta-accesso'],
            'a record' => ['admin.php?page=lavolta-richieste&id=12&view=rifiuta', 'admin.php?page=lavolta-richieste&id=12&view=rifiuta'],
            'the profile' => ['profile.php', 'profile.php'],
            'the profile by id' => ['user-edit.php?user_id=1', 'user-edit.php?user_id=1'],
            'another page of WordPress' => ['users.php', $home],
            'another plugin' => ['admin.php?page=other', $home],
            'another parameter' => ['admin.php?page=lavolta&action=x', $home],
            'another site' => ['https://evil.example/wp-admin/', $home],
            'protocol relative' => ['//evil.example', $home],
            'absolute path' => ['/wp-admin/profile.php', $home],
            'parent directory' => ['../wp-login.php', $home],
            'with a fragment' => ['profile.php#x', $home],
            'javascript' => ['javascript:alert(1)', $home],
            'a line break' => ["profile.php\r\nSet-Cookie: a=b", $home],
            'a trailing newline' => ["profile.php\n", $home],
            'a backslash' => ['profile.php\\evil', $home],
            'empty' => ['', $home],
        ];
    }

    #[DataProvider('targets')]
    public function testOnlyKnownPagesAreAcceptedAsAReturnAddress(string $given, string $expected): void
    {
        self::assertSame($expected, ReauthGuard::safeTarget($given), (string) json_encode($given));
    }
}
