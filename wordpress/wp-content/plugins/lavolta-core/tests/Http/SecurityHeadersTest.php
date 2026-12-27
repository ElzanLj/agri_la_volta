<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpResponse;
use LaVolta\Tests\Support\Http\HttpTestCase;

/** The headers of every public answer. */
final class SecurityHeadersTest extends HttpTestCase
{
    private const CSP = "default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; font-src 'self'; "
        . "frame-ancestors 'none'; form-action 'self'; base-uri 'self'; object-src 'none'";

    private static function assertPublicHeaders(HttpResponse $response, string $context): void
    {
        $expected = [
            'Content-Security-Policy' => self::CSP,
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()',
            'Cross-Origin-Opener-Policy' => 'same-origin',
            'X-Permitted-Cross-Domain-Policies' => 'none',
        ];
        foreach ($expected as $name => $value) {
            self::assertSame($value, $response->headerLine($name), "$name on $context");
        }
        self::assertNull($response->header('X-Powered-By'), $context);
        self::assertNull($response->header('Strict-Transport-Security'), "no HSTS over plain HTTP: $context");
    }

    public function testEveryPublicAnswerCarriesTheSecurityHeaders(): void
    {
        foreach (['/', '/en', '/contatti', '/en/apartments/rosa', '/richiedi-disponibilita', '/sconosciuto', '/feed', '/contatti/', '/robots.txt', '/sitemap.xml'] as $path) {
            self::assertPublicHeaders($this->client()->get($path), $path);
        }
        self::assertPublicHeaders($this->client()->post('/contatti', ['a' => 'b']), 'POST /contatti');
        self::assertPublicHeaders($this->client()->head('/'), 'HEAD /');
        self::assertPublicHeaders($this->loggedInClient()->get('/contatti'), 'signed in');
    }

    public function testTheAdminKeepsItsOwnHeaders(): void
    {
        $admin = $this->loggedInClient();

        foreach ([self::adminPath('lavolta'), '/wp-admin/edit.php?post_type=page'] as $path) {
            $response = $admin->get($path);
            self::assertSame(200, $response->status, $path);
            self::assertStringNotContainsString("script-src 'self'", $response->headerLine('Content-Security-Policy'), $path);
        }
    }
}
