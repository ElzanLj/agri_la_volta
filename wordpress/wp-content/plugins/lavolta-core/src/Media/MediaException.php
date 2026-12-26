<?php

declare(strict_types=1);

namespace LaVolta\Media;

use RuntimeException;

/**
 * A photograph cannot be accepted. The message is written for the owner (Italian, says what to do) and is safe to
 * show: it never contains a path, a file name sent by the browser or a technical detail. code() is a short machine code.
 */
final class MediaException extends RuntimeException
{
    public function __construct(private string $reason, string $userMessage)
    {
        parent::__construct($userMessage);
    }

    public function reason(): string
    {
        return $this->reason;
    }
}
