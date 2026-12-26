<?php

declare(strict_types=1);

namespace LaVolta\Support;

use ErrorException;

/**
 * Turns PHP warnings and notices into exceptions for ONE operation, then restores the previous handler.
 * Some libraries only warn when they fail (GD on a damaged photograph, the socket layer under SMTP).
 * A global handler is not installed: in WordPress it would change the behaviour of every other plugin.
 */
final class Warnings
{
    /**
     * @template T
     * @param callable(): T $operation
     * @return T
     * @throws ErrorException
     */
    public static function asExceptions(callable $operation): mixed
    {
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false; // silenced with "@"
            }
            throw new ErrorException($message, 0, $severity, $file, $line);
        });
        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }
}
