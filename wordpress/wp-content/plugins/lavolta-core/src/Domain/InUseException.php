<?php

declare(strict_types=1);

namespace LaVolta\Domain;

use RuntimeException;

/** Something cannot be deleted because it is used elsewhere; usedBy() lists where, in words. */
final class InUseException extends RuntimeException
{
    /** @param list<string> $usedBy */
    public function __construct(private array $usedBy)
    {
        parent::__construct('In use: ' . implode(', ', $usedBy));
    }

    /** @return list<string> */
    public function usedBy(): array
    {
        return $this->usedBy;
    }
}
