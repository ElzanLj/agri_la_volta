<?php

declare(strict_types=1);

namespace LaVolta\Security;

/**
 * When the browser sends Origin (or Referer) on a state-changing request, it must be this site.
 * Without either header the token alone decides.
 */
final class OriginCheck
{
    /**
     * @param string $origin  the Origin header, "" when absent
     * @param string $referer the Referer header, "" when absent
     * @param string $siteUrl an address of the site (scheme, host and port are what counts)
     */
    public static function allowed(string $origin, string $referer, string $siteUrl): bool
    {
        $source = $origin !== '' ? $origin : $referer;
        if ($source === '') {
            return true; // no browser hint: the token alone decides
        }
        $expected = self::normalise($siteUrl);
        return $expected !== null && self::normalise($source) === $expected;
    }

    /** scheme://host[:port], or null when the text is not an address ("null" included: opaque origins). */
    private static function normalise(string $url): ?string
    {
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        $port = isset($parts['port']) ? (int) $parts['port'] : null;
        $default = $scheme === 'https' ? 443 : 80;

        return $scheme . '://' . strtolower($parts['host']) . ($port !== null && $port !== $default ? ':' . $port : '');
    }
}
