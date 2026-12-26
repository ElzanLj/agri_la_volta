<?php

declare(strict_types=1);

namespace LaVolta\Support;

/**
 * Validation of the links the owner types in the admin area (docs/CAMPI_CONTENUTI.md, rule 8): only
 * https://, with a host, no credentials in the address, no spaces or control characters, bounded length.
 * Anything else (javascript:, data:, http:, //host, mailto:) is refused.
 */
final class SafeUrl
{
    public const MAX_LENGTH = 500;

    public static function isValidHttps(string $url): bool
    {
        if ($url === '' || strlen($url) > self::MAX_LENGTH) {
            return false;
        }
        if (preg_match('/[\x00-\x20\x7F"\'<>\\\\`{}|^]/', $url) === 1) {
            return false; // spaces, control characters and characters that never belong in an address
        }
        if (!str_starts_with(strtolower($url), 'https://')) {
            return false;
        }
        $parts = parse_url($url);
        if ($parts === false || strtolower((string) ($parts['scheme'] ?? '')) !== 'https') {
            return false;
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        $host = (string) ($parts['host'] ?? '');
        // A host name with at least one dot (maps.app.goo.gl, www.instagram.com) made of letters, digits, "-" and ".".
        return preg_match('/^(?=.{3,253}\z)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\z/i', $host) === 1;
    }
}
