<?php

declare(strict_types=1);

namespace LaVolta\Wp\Auth;

use RuntimeException;

/** A query of $wpdb failed. The message of the database is left out: it can contain the values of the query. */
final class WpdbException extends RuntimeException
{
    public function __construct(public readonly bool $tableMissing)
    {
        parent::__construct($tableMissing ? 'The table of the attempts does not exist.' : 'A query of the attempts failed.');
    }
}
