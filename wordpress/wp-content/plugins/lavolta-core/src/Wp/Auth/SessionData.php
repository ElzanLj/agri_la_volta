<?php

declare(strict_types=1);

namespace LaVolta\Wp\Auth;

use WP_Session_Tokens;
use WP_User_Meta_Session_Tokens;

/**
 * The data of one access. WordPress keeps every session of a user in one value (session_tokens), rewritten as a
 * whole: a request still running with a closed session could write the old list back. So the plugin only READS it
 * and keeps its own keys (last activity, password confirmation, messages) in one user meta per session, named
 * after the SHA-256 of the token. A session is alive only when WordPress says so: writing that meta revives nothing.
 */
final class SessionData
{
    public const META_PREFIX = 'lavolta_sess_';

    /**
     * What WordPress knows about the session, with the keys of the plugin on top.
     *
     * @return array<string, mixed>|null null when there is no such session
     */
    public static function read(int $userId, string $token): ?array
    {
        if ($userId <= 0 || $token === '') {
            return null;
        }
        // Read again from the database: another request may have closed the session or changed the data.
        wp_cache_delete($userId, 'user_meta');
        $session = WP_Session_Tokens::get_instance($userId)->get($token);
        return is_array($session) ? self::own($userId, $token) + $session : null;
    }

    /** @param callable(array<string, mixed>): array<string, mixed> $change applied to the keys of the plugin only */
    public static function change(int $userId, string $token, callable $change): void
    {
        if (self::read($userId, $token) === null) {
            return;
        }
        // update_user_meta() removes one level of slashes from what it is given.
        update_user_meta($userId, self::key($token), wp_slash($change(self::own($userId, $token))));
    }

    /** @return array<string, mixed>|null the session of the person making this request */
    public static function current(): ?array
    {
        return self::read(get_current_user_id(), wp_get_session_token());
    }

    /** @param callable(array<string, mixed>): array<string, mixed> $change */
    public static function changeCurrent(callable $change): void
    {
        self::change(get_current_user_id(), wp_get_session_token(), $change);
    }

    /** Deletes the data left by the sessions of a user that no longer exist. */
    public static function purge(int $userId): void
    {
        // With another session store the list of the live sessions is not known here: keep everything.
        if (!WP_Session_Tokens::get_instance($userId) instanceof WP_User_Meta_Session_Tokens) {
            return;
        }
        wp_cache_delete($userId, 'user_meta');
        $sessions = get_user_meta($userId, 'session_tokens', true);
        // The keys of that list are the SHA-256 of the tokens, as in the names of the meta of the plugin.
        $alive = is_array($sessions) ? $sessions : [];
        foreach (array_keys((array) get_user_meta($userId)) as $key) {
            if (str_starts_with((string) $key, self::META_PREFIX) && !isset($alive[substr((string) $key, strlen(self::META_PREFIX))])) {
                delete_user_meta($userId, (string) $key);
            }
        }
    }

    private static function key(string $token): string
    {
        return self::META_PREFIX . hash('sha256', $token);
    }

    /** @return array<string, mixed> */
    private static function own(int $userId, string $token): array
    {
        $own = get_user_meta($userId, self::key($token), true);
        return is_array($own) ? $own : [];
    }
}
