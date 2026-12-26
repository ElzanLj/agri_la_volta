<?php

declare(strict_types=1);

namespace LaVolta\Domain;

use RuntimeException;

/**
 * Saving an apartment would affect requests or bookings that already exist (it is deactivated, online requests are switched
 * off, or its capacity drops below the size of a group). Nothing has been saved: the admin must confirm explicitly.
 */
final class ConsequencesException extends RuntimeException
{
    /** @param list<array{type: string, ref: string, check_in: string, check_out: string, guests: int, reasons: list<string>}> $affected */
    public function __construct(private array $affected)
    {
        parent::__construct('The change affects existing requests or bookings.');
    }

    /** @return list<array{type: string, ref: string, check_in: string, check_out: string, guests: int, reasons: list<string>}> */
    public function affected(): array
    {
        return $this->affected;
    }
}
