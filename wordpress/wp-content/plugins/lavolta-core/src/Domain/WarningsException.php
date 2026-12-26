<?php

declare(strict_types=1);

namespace LaVolta\Domain;

use RuntimeException;

/**
 * Something the admin should know before saving, but that is NOT forbidden (a group below the minimum of people on a manual
 * booking, an implausible price). Nothing has been saved: the form comes back with the warnings and a box "save anyway".
 * The save is repeated with the box ticked.
 */
final class WarningsException extends RuntimeException
{
    /** @param array<string, string> $warnings field (or "form") => code, in the same codes as ErrorMessages @param array<string, mixed> $context values for the message (e.g. min_guests) */
    public function __construct(private array $warnings, private array $context = [])
    {
        parent::__construct('The change needs the admin to confirm.');
    }

    /** @return array<string, string> */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /** @return array<string, mixed> */
    public function context(): array
    {
        return $this->context;
    }
}
