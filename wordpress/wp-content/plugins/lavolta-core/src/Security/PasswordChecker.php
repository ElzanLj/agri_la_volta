<?php

declare(strict_types=1);

namespace LaVolta\Security;

/** Tells whether a password is the one of the person who is signed in. */
interface PasswordChecker
{
    /** @param string $password as typed (not escaped) */
    public function check(string $password): bool;
}
