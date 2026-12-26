<?php

declare(strict_types=1);

namespace LaVolta\Domain;

use RuntimeException;

/**
 * The record was changed by somebody else (or in another tab) after the form was opened, so saving would
 * overwrite that change. Nothing has been written.
 */
final class StaleVersionException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The record was changed after the form was opened.');
    }
}
