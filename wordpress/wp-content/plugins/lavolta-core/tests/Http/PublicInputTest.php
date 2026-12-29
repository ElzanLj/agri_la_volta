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
                $urls[] = '/richiedi-disponibilita/appartamenti?' . http_build_query([$name => $payload] + $search);
                $urls[] = '/richiedi-disponibilita/dati?' . http_build_query([$name => $payload] + $search + ['apartment' => 'margherita']);
            }
            foreach (['apartment', 'pets', 'first_name', 'message'] as $name) {
                $urls[] = '/richiedi-disponibilita/dati?' . http_build_query([$name => $payload] + $search + ['apartment' => 'margherita']);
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

    public function testHostileInputInEveryPostedFieldIsHarmless(): void
    {
        $this->seedRequest();
        $before = $this->snapshot();
        $fields = ['check_in', 'check_out', 'adults', 'children', 'pets', 'apartment', 'first_name', 'last_name', 'email', 'phone',
            'city', 'country', 'children_ages', 'message', 'as_message', '_form', 'contact_website', 'privacy_accepted', 'locale'];

        $bodies = [];
        foreach ($this->payloads() as $payload) {
            $bodies[$payload] = array_fill_keys($fields, $payload);
        }
        $bodies['arrays'] = array_fill_keys($fields, ['x' => ['y']]);

        foreach (['request.details', 'request.summary', 'request.submit', 'contact.submit'] as $key) {
            foreach ($bodies as $label => $body) {
                $url = self::path($key);
                $response = $this->client()->post($url, $body);
                $label = "$url " . substr((string) $label, 0, 40);

                self::assertLessThan(500, $response->status, $label);
                self::assertNull($response->header('Set-Cookie'), $label);
                self::assertNull($response->header('X-Injected'), "header injection through $label");
                self::assertStringNotContainsString('<script>alert(1)</script>', $response->body, $label);
                self::assertStringNotContainsString('<img src=x', $response->body, $label);
                self::assertStringNotContainsString('root:x:0', $response->body, $label);
                self::assertStringNotContainsString('SQLSTATE', $response->body, $label);
            }
        }
        $this->assertDatabaseUnchanged($before, 'hostile POST fields must not change anything');
    }

    /** PublicInput inside WordPress, with the slashes WordPress adds to what the browser sends. */
    public function testThePostedFieldsAreReadAsTheVisitorTypedThem(): void
    {
        $code = <<<'PHP'
            $sent = [
                'first_name' => "  \u{200B}O'Brien\u{202E}  ", 'last_name' => 'Rossi \\ "Bianchi"', 'email' => ['a@example.test'],
                'message' => "  Arriviamo <tardi>\r\nverso le 22 %20  ",
            ];
            $_POST = wp_slash($sent);
            $_GET = wp_slash(['first_name' => "D'Amico", 'adults' => ['2']]);
            $input = 'LaVolta\Wp\Front\PublicInput';
            try { $input::post('locale'); $refused = false; } catch (InvalidArgumentException $e) { $refused = true; }
            echo wp_json_encode([$input::post('first_name'), $input::post('last_name'), $input::post('email'), $input::post('phone'),
                $input::post('message'), $input::query('first_name'), $input::query('adults'), $refused]);
            PHP;

        self::assertSame(
            ["O'Brien", 'Rossi \ "Bianchi"', '', '', "Arriviamo <tardi>\r\nverso le 22 %20", "D'Amico", '', true],
            json_decode($this->wp('eval', $code), true),
        );
    }
}
