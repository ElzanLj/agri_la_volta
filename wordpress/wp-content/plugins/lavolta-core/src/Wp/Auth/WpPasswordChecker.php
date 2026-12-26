<?php

declare(strict_types=1);

namespace LaVolta\Wp\Auth;

use LaVolta\Security\PasswordChecker;

/**
 * The password of the signed-in WordPress user. WordPress hashes passwords as they arrive from a request,
 * that is with the added slashes and trimmed: the same form is compared here.
 */
final class WpPasswordChecker implements PasswordChecker
{
    public static function stored(string $password): string
    {
        return wp_slash(trim($password));
    }

    public function check(string $password): bool
    {
        $user = wp_get_current_user();
        return $user->ID > 0 && wp_check_password(self::stored($password), $user->user_pass, $user->ID);
    }
}
