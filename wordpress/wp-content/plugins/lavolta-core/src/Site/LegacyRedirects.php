<?php

declare(strict_types=1);

namespace LaVolta\Site;

/**
 * Addresses of the old React site that people may still have bookmarked or that search engines may still know. The table is
 * in the code, not in the database (prompt 22): the old router (legacy/src/App.jsx) had only "/" and "/dovesiamo", and "/" is
 * still the home page, so there is one entry. The target is always a CURRENT page (never another redirect): no chains.
 */
final class LegacyRedirects
{
    /** old path (lower case, no trailing slash) => route key of Routes::PATHS */
    public const PATHS = [
        '/dovesiamo' => 'around',
    ];

    /**
     * The new path (Italian, without the installation prefix) for an old one, or null when the path is not an old address.
     * The old router ignored letter case and a trailing slash, so both are accepted here and the answer is still ONE redirect.
     */
    public static function target(string $path): ?string
    {
        $key = self::PATHS[strtolower(rtrim($path, '/'))] ?? null;
        return $key === null ? null : Routes::path($key, 'it');
    }
}
