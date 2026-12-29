<?php

declare(strict_types=1);

namespace LaVolta\Http;

use LaVolta\Config;

/** The security headers of every public answer, also of the one given while WordPress has no database. */
final class SecurityHeaders
{
    /** No nonce and nothing inline: the only script and style are files of the theme (the JSON-LD blocks are data, never run). */
    public const CSP = "default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; "
        . "font-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'; object-src 'none'";

    /** @return array<string, string> HSTS only over HTTPS and when the owner asked for it */
    public static function all(Config $config, bool $https): array
    {
        $headers = [
            'Content-Security-Policy' => self::CSP,
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'X-Permitted-Cross-Domain-Policies' => 'none',
        ];
        $maxAge = $config->int('LAVOLTA_HSTS_MAX_AGE', 0);
        if ($https && $maxAge > 0) {
            $headers['Strict-Transport-Security'] = 'max-age=' . $maxAge;
        }
        return $headers;
    }
}
