<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\PublicSiteHttpTestCase;

/** Hostile values in the addresses and parameters a visitor controls. */
final class PublicInputTest extends PublicSiteHttpTestCase
{
    /** @return list<string> */
    private function payloads(): array
    {
        return [
            "' OR '1'='1", "1; DROP TABLE apartments; --", "' UNION SELECT user_pass FROM wp_users --", '" OR ""="',
            '<script>alert(1)</script>', '"><img src=x onerror=alert(1)>', 'javascript:alert(1)',
            '../../../../etc/passwd', '..%2f..%2f.env', '{{7*7}}', '${7*7}', '%00', "a\0b",
            "x\r\nSet-Cookie: pwned=1", "x\r\nX-Injected: 1", str_repeat('A', 5000), '😀', '%', '\\', "\xC3\x28",
        ];
    }

    public function testHostileInputInEveryPublicParameterIsHarmless(): void
    {
        $this->seedRequest();
        $before = $this->snapshot();
        $search = ['check_in' => '2027-06-10', 'check_out' => '2027-06-14', 'adults' => '2', 'children' => '0'];

        foreach ($this->payloads() as $payload) {
            $urls = [
                '/appartamenti/' . rawurlencode($payload),
                '/en/apartments/' . rawurlencode($payload),
                '/' . rawurlencode($payload),
                '/contatti?' . http_build_query(['x' => $payload]),
                '/sitemap.xml?' . http_build_query(['x' => $payload]),
            ];
            foreach (array_keys($search) as $name) {
                $urls[] = '/richiedi-disponibilita?' . http_build_query([$name => $payload] + $search);
            }
            foreach ($urls as $url) {
                $response = $this->client()->get($url);

                self::assertLessThan(500, $response->status, "$url -> " . $response->status);
                self::assertNull($response->header('Set-Cookie'), $url);
                self::assertNull($response->header('X-Injected'), "header injection through $url");
                self::assertStringNotContainsString('<script>alert(1)</script>', $response->body, $url);
                self::assertStringNotContainsString('<img src=x', $response->body, $url);
                self::assertStringNotContainsString('root:x:0', $response->body, $url);
                self::assertStringNotContainsString('SQLSTATE', $response->body, $url);
            }
        }
        $this->assertDatabaseUnchanged($before, 'hostile GET parameters must not change anything');
    }
}
