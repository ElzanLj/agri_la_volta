<?php

declare(strict_types=1);

namespace LaVolta\Wp\Auth;

use LaVolta\Http\ClientAddress;
use LaVolta\Security\LoginThrottle;
use LaVolta\Security\RateCounter;
use LaVolta\Security\RateLimiter;
use LaVolta\Wp\Plugin;
use PDOException;
use WP_Error;
use WP_User;

/**
 * The limit of login attempts and of password recovery requests, and messages that never say whether a user
 * exists. When the plugin's connection to the database fails, the count goes on over the connection of
 * WordPress; it is noted in the log and in Site Health. The limit lets people in only when the table of the
 * attempts is missing: the owner must not be locked out by an installation that is not complete.
 */
final class LoginGuard
{
    private const LIMITED = 'lavolta_too_many';
    private const BAD_CREDENTIALS = 'lavolta_credentials';
    private const CREDENTIAL_CODES = ['invalid_username', 'invalid_email', 'incorrect_password', 'authentication_failed'];
    private const LOST_BUCKET = 'admin_lostpassword';
    private const FAILURE_OPTION = 'lavolta_login_limit_failure';

    public static function register(): void
    {
        add_filter('authenticate', [self::class, 'authenticate'], 999, 3);
        add_action('wp_login_failed', [self::class, 'loginFailed'], 10, 2);
        add_action('wp_login', [self::class, 'loginSucceeded']);
        add_filter('shake_error_codes', static fn (array $codes): array => [...$codes, self::LIMITED, self::BAD_CREDENTIALS]);
        add_filter('lostpassword_errors', [self::class, 'lostPassword'], 10, 2);
        add_action('lost_password', [self::class, 'lostPasswordNotSent']);
        add_filter('password_reset_expiration', static fn (): int => HOUR_IN_SECONDS);
        add_filter('site_status_tests', [self::class, 'siteHealth']);
    }

    /** The address of the connection. Behind a proxy it is the proxy's: to be checked on the hosting. */
    public static function client(): string
    {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- set by the web server, only hashed to count attempts.
        return ClientAddress::of($_SERVER);
    }

    /**
     * @param WP_User|WP_Error|null $user
     * @param string $username
     * @param string $password
     * @return WP_User|WP_Error|null
     */
    public static function authenticate($user, $username, $password)
    {
        if ((string) $username === '' || (string) $password === '') {
            return $user; // an empty form is not an attempt (cookie checks come this way too)
        }
        // The attempt is recorded before the outcome is used, so parallel guesses cannot all slip under the limit.
        $allowed = self::guarded(static fn (RateCounter $counter): bool => (new LoginThrottle($counter))->attempt(self::client()));
        if (!$allowed) {
            Plugin::app()->logger->warning('Admin login rate limited');
            return new WP_Error(self::LIMITED, esc_html__('Troppi tentativi non riusciti. Riprova tra qualche minuto.', 'lavolta'));
        }
        if (is_wp_error($user) && in_array($user->get_error_code(), self::CREDENTIAL_CODES, true)) {
            // One code and one text: the page behaves the same for an unknown user and for a wrong password.
            return new WP_Error(self::BAD_CREDENTIALS, esc_html__('Nome utente o password non corretti.', 'lavolta'));
        }
        return $user;
    }

    public static function loginFailed(string $username, ?WP_Error $error = null): void
    {
        if ($error !== null && $error->get_error_code() === self::LIMITED) {
            return;
        }
        self::guarded(static function (RateCounter $counter): bool {
            (new LoginThrottle($counter))->failed(self::client());
            return true;
        });
        Plugin::app()->logger->warning('Admin login failed');
    }

    public static function loginSucceeded(): void
    {
        self::guarded(static function (RateCounter $counter): bool {
            (new LoginThrottle($counter))->succeeded(self::client());
            return true;
        });
        Plugin::app()->logger->info('Admin login succeeded');
    }

    /**
     * @param WP_User|false $user
     */
    public static function lostPassword(WP_Error $errors, $user): WP_Error
    {
        // The same filter serves "send reset link" inside the admin: only the public form is limited.
        if (($GLOBALS['pagenow'] ?? '') !== 'wp-login.php' || $errors->get_error_code() === 'empty_username') {
            return $errors;
        }
        $allowed = self::guarded(static fn (RateCounter $counter): bool => $counter
            ->attempt(self::LOST_BUCKET, self::client(), LoginThrottle::MAX_ATTEMPTS, LoginThrottle::WINDOW_SECONDS));
        if (!$allowed) {
            Plugin::app()->logger->warning('Password recovery rate limited');
            return new WP_Error(self::LIMITED, esc_html__('Troppe richieste. Riprova tra qualche minuto.', 'lavolta'));
        }
        if (!$user) {
            self::answerAsIfSent();
        }
        return $errors;
    }

    /** A failure of the mail server is reported only for accounts that exist: it is logged, not shown. */
    public static function lostPasswordNotSent(WP_Error $errors): void
    {
        if (in_array('retrieve_password_email_failure', $errors->get_error_codes(), true)) {
            Plugin::app()->logger->error('Password recovery e-mail could not be sent');
            self::answerAsIfSent();
        }
    }

    private static function answerAsIfSent(): never
    {
        wp_safe_redirect('wp-login.php?checkemail=confirm');
        exit;
    }

    /**
     * @param array<string, array<string, mixed>> $tests
     * @return array<string, array<string, mixed>>
     */
    public static function siteHealth(array $tests): array
    {
        $tests['direct']['lavolta_login_limit'] = [
            'label' => __('Limite dei tentativi di accesso (La Volta)', 'lavolta'),
            'test' => [self::class, 'siteHealthResult'],
        ];
        return $tests;
    }

    /** @return array<string, mixed> */
    public static function siteHealthResult(): array
    {
        $failedAt = (int) get_option(self::FAILURE_OPTION, 0);
        $ok = $failedAt < time() - WEEK_IN_SECONDS;
        return [
            'label' => $ok
                ? __('Il limite dei tentativi di accesso funziona', 'lavolta')
                : __('Il limite dei tentativi di accesso ha avuto un problema negli ultimi 7 giorni', 'lavolta'),
            'status' => $ok ? 'good' : 'critical',
            'badge' => ['label' => __('Sicurezza', 'lavolta'), 'color' => 'blue'],
            'description' => '<p>' . ($ok
                ? esc_html__('Nessun problema registrato.', 'lavolta')
                : esc_html__('Il database del plugin non ha risposto durante un accesso. I tentativi sono stati contati con la connessione di WordPress, a meno che mancasse la tabella: in quel caso non erano limitati. Controllare il registro in wp-content/lavolta-storage/logs.', 'lavolta')) . '</p>',
            'actions' => '',
            'test' => 'lavolta_login_limit',
        ];
    }

    /**
     * Runs on the plugin's connection and, if the database fails there, again on the one of WordPress. Only the
     * failures of the database are handled: any other error stops the request and never opens the limit.
     *
     * @param callable(RateCounter): bool $action
     * @return bool what the action says; when it could not be run, true only if the table is missing
     */
    private static function guarded(callable $action): bool
    {
        try {
            return $action(new RateLimiter(Plugin::app()->db()));
        } catch (PDOException $e) {
            self::noteFailure($e);
        }
        try {
            return $action(new WpdbRateLimiter());
        } catch (WpdbException $e) {
            self::noteFailure($e);
            return $e->tableMissing;
        }
    }

    private static function noteFailure(PDOException|WpdbException $e): void
    {
        Plugin::app()->logger->error('Login limit not available', ['exception' => $e]);
        update_option(self::FAILURE_OPTION, time(), false);
    }
}
