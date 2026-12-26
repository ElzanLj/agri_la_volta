<?php

declare(strict_types=1);

namespace LaVolta\Wp\Auth;

use LaVolta\Security\SessionPolicy;
use WP_Session_Tokens;
use WP_User;

/**
 * How long an access lasts: 12 hours at most and 2 hours without activity (SessionPolicy), with no
 * "remember me". A session that is over is destroyed, so every later check of WordPress refuses it.
 */
final class SessionGuard
{
    private const SEEN = 'lavolta_seen';
    public const PREVIOUS_LOGIN = 'lavolta_prev_login';
    private const LAST_LOGIN_META = 'lavolta_last_login';

    /** @var array<string, int> sessions presented by this request: token => user */
    private static array $presented = [];

    public static function register(): void
    {
        add_filter('auth_cookie_expiration', static fn (): int => SessionPolicy::MAX_SECONDS, 100);
        add_filter('attach_session_information', [self::class, 'sessionStarted'], 10, 2);
        add_filter('determine_current_user', [self::class, 'determineUser'], 30);
        add_action('init', [self::class, 'enforce'], 1);
        // The activity is written at the end: only then it is known whether this was a REST request.
        add_action('shutdown', [self::class, 'recordActivity']);
        add_action('wp_login', [self::class, 'rememberLogin'], 10, 2);
        add_action('login_init', [self::class, 'noRememberMe']);
        add_action('login_enqueue_scripts', [self::class, 'hideRememberMe']);
        add_filter('login_redirect', [self::class, 'landOnHome'], 10, 3);
    }

    /**
     * @param array<string, mixed> $session
     * @return array<string, mixed>
     */
    public static function sessionStarted(array $session, int $userId): array
    {
        $previous = get_user_meta($userId, self::LAST_LOGIN_META, true);
        if (is_string($previous) && $previous !== '') {
            $session[self::PREVIOUS_LOGIN] = $previous;
        }
        return $session;
    }

    public static function rememberLogin(string $login, WP_User $user): void
    {
        update_user_meta($user->ID, self::LAST_LOGIN_META, gmdate('Y-m-d H:i:s'));
        SessionData::purge($user->ID);
    }

    /** Background requests (the heartbeat above all) and the REST API do not keep a session alive. */
    public static function recordActivity(): void
    {
        if (wp_doing_ajax() || wp_doing_cron() || (defined('WP_CLI') && WP_CLI) || (defined('REST_REQUEST') && REST_REQUEST)) {
            return;
        }
        $now = time();
        foreach (self::$presented as $token => $userId) {
            $session = SessionData::read($userId, (string) $token);
            if ($session !== null && SessionPolicy::needsRefresh((int) ($session[self::SEEN] ?? $session['login'] ?? 0), $now)) {
                SessionData::change($userId, (string) $token, static fn (array $s): array => [self::SEEN => $now] + $s);
            }
        }
    }

    /**
     * Must not ask who the current user is: it is being decided here.
     *
     * @param int|false $userId
     * @return int|false
     */
    public static function determineUser($userId)
    {
        return $userId && !self::stillValid((int) $userId) ? false : $userId;
    }

    public static function enforce(): void
    {
        $userId = get_current_user_id();
        if ($userId > 0 && !self::stillValid($userId)) {
            wp_set_current_user(0);
        }
    }

    public static function noRememberMe(): void
    {
        unset($_POST['rememberme'], $_REQUEST['rememberme']);
    }

    /**
     * After the login the manager lands on the plugin's Home instead of the WordPress Dashboard, unless the login form
     * carried a precise destination (redirect_to of a page that asked for the login).
     *
     * @param \WP_User|\WP_Error $user
     */
    public static function landOnHome(string $redirectTo, string $requested, $user): string
    {
        $default = admin_url();
        $isDefault = $requested === '' || untrailingslashit($requested) === untrailingslashit($default);
        if ($isDefault && $user instanceof WP_User && $user->has_cap(\LaVolta\Wp\Capability::MANAGE)) {
            return admin_url('admin.php?page=lavolta');
        }
        return $redirectTo;
    }

    public static function hideRememberMe(): void
    {
        // WordPress styles it with `.login form .forgetmenot{display:flex}`: the rule must be at least as specific.
        wp_add_inline_style('login', '.login form .forgetmenot{display:none}');
    }

    /** Checks every session this request presents; destroys the ones that are over. */
    private static function stillValid(int $userId): bool
    {
        $tokens = [];
        foreach (['logged_in', 'auth', 'secure_auth'] as $scheme) {
            $cookie = wp_parse_auth_cookie('', $scheme);
            if ($cookie !== false && $cookie['token'] !== '') {
                $tokens[$cookie['token']] = true;
            }
        }

        $valid = true;
        foreach (array_keys($tokens) as $token) {
            $token = (string) $token;
            $session = SessionData::read($userId, $token);
            if ($session === null) {
                continue; // WordPress refuses it on its own
            }
            $now = time();
            $login = (int) ($session['login'] ?? 0);
            $seen = (int) ($session[self::SEEN] ?? $login);
            if (SessionPolicy::isExpired($login, $seen, $now)) {
                WP_Session_Tokens::get_instance($userId)->destroy($token);
                SessionData::purge($userId);
                $valid = false;
                continue;
            }
            self::$presented[$token] = $userId;
        }
        return $valid;
    }
}
