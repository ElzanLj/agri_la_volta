<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Site\Locale;
use LaVolta\Tests\Support\Http\HttpResponse;
use LaVolta\Tests\Support\Http\PublicSiteHttpTestCase;

/** No page of the request flow is kept by a browser, a proxy or a page cache, nor indexed, whatever it answers. */
final class RequestFlowCacheTest extends PublicSiteHttpTestCase
{
    private const READABLE = ['request', 'request.apartments', 'request.details', 'request.received'];

    public function testEveryStepThatIsReadIsNeverCachedNorIndexed(): void
    {
        $search = '?check_in=2027-06-10&check_out=2027-06-14&adults=2';
        foreach (self::READABLE as $key) {
            foreach (Locale::SUPPORTED as $locale) {
                $path = self::path($key, $locale);
                $full = $path . $search . ($key === 'request.details' ? '&apartment=margherita' : '');
                // Without what they need, steps 2 and 3 send the visitor back: that answer is not kept either.
                $bare = in_array($key, ['request.apartments', 'request.details'], true) ? 303 : 200;
                foreach ([[$path, $bare], [$full, 200], [$path . $search . '&adults=0', $key === 'request.apartments' ? 422 : ($key === 'request.details' ? 303 : 200)]] as [$url, $status]) {
                    $response = $this->client()->get($url);
                    self::assertSame($status, $response->status, $url);
                    $this->assertNeverKept($response, $url);
                    if ($status === 303) {
                        continue;
                    }
                    $this->assertNotForSearchEngines($response, $url);
                    // Only the first step has a description: the others have no text for it.
                    $described = str_contains($response->body, 'name="description"');
                    self::assertSame($key === 'request', $described, $url);

                    $head = $this->client()->head($url);
                    self::assertSame($status, $head->status, "HEAD $url");
                    $this->assertNeverKept($head, "HEAD $url");
                }
            }
        }
    }

    public function testEveryStepThatIsPostedIsNeverCachedNorIndexed(): void
    {
        foreach (['request.details', 'request.summary', 'request.submit'] as $key) {
            foreach (Locale::SUPPORTED as $locale) {
                $path = self::path($key, $locale);
                // Step 3 without a valid choice sends back to the list; summary and sending refuse a form without token.
                $response = $this->client()->post($path, ['check_in' => '2027-06-10']);
                self::assertSame($key === 'request.details' ? 303 : 403, $response->status, "POST $path");
                $this->assertNeverKept($response, "POST $path");
                if ($key !== 'request.details') {
                    $this->assertNotForSearchEngines($response, "POST $path");
                }
            }
        }
    }

    public function testTheFormAndTheRefusalOfStepThreeAreNeverCachedEither(): void
    {
        $fields = ['check_in' => '2027-06-10', 'check_out' => '2027-06-14', 'adults' => '2', 'apartment' => 'margherita'];
        foreach ([200 => [], 403 => ['Origin' => 'https://evil.example']] as $status => $headers) {
            $response = $this->client()->post(self::path('request.details'), $fields, $headers);
            self::assertSame($status, $response->status);
            $this->assertNeverKept($response, "POST $status");
            $this->assertNotForSearchEngines($response, "POST $status");
        }
    }

    public function testEveryAnswerOfTheSummaryAndTheSendingIsNeverCached(): void
    {
        $fields = ['check_in' => '2027-06-10', 'check_out' => '2027-06-14', 'adults' => '2', 'apartment' => 'margherita',
            'first_name' => 'Mario', 'last_name' => 'Rossi', 'email' => 'mario@example.com', 'phone' => '3331234567'];
        $this->db->exec("UPDATE {{apartments}} SET max_guests = 4 WHERE slug = 'margherita'");
        $cases = [
            'summary' => ['request.summary', ['_form' => self::formToken()], 200],
            'data errors' => ['request.summary', ['_form' => self::formToken(), 'email' => 'x'], 422],
            'too fast' => ['request.summary', ['_form' => self::formToken(0)], 422],
            'trap field' => ['request.submit', ['_form' => self::formToken(), 'contact_website' => 'x'], 303],
            'no consent' => ['request.submit', ['_form' => self::formToken()], 422],
            'sent' => ['request.submit', ['_form' => self::formToken(), 'privacy_accepted' => '1'], 303],
        ];
        foreach ($cases as $name => [$key, $over, $status]) {
            $response = $this->client()->post(self::path($key), $over + $fields);
            self::assertSame($status, $response->status, $name);
            $this->assertNeverKept($response, $name);
            if ($status !== 303) {
                $this->assertNotForSearchEngines($response, $name);
            }
        }
        for ($i = 0; $i < 6; $i++) {
            $limited = $this->client()->post(self::path('request.submit'), ['_form' => self::formToken()] + $fields);
        }
        self::assertSame(429, $limited->status);
        $this->assertNeverKept($limited, '429');
        $this->assertNotForSearchEngines($limited, '429');
    }

    public function testARefusedMethodIsNeverCachedEither(): void
    {
        $cases = [
            ['POST', 'request'], ['POST', 'request.apartments'], ['POST', 'request.received'], ['GET', 'request.summary'],
            ['HEAD', 'request.summary'], ['GET', 'request.submit'], ['PUT', 'request.details'],
        ];
        foreach ($cases as [$method, $key]) {
            foreach (Locale::SUPPORTED as $locale) {
                $path = self::path($key, $locale);
                $response = $this->client()->send($method, $path);
                self::assertSame(405, $response->status, "$method $path");
                $this->assertNeverKept($response, "$method $path");
                if ($method !== 'HEAD') {
                    $this->assertNotForSearchEngines($response, "$method $path");
                }
            }
        }
    }

    public function testWithoutTheDatabaseOfThePluginAStepSaysToComeBackAndIsNotCached(): void
    {
        $this->refuseTheDatabaseOfThePlugin();

        foreach ([['GET', 'request.apartments'], ['GET', 'request.received'], ['POST', 'request.submit']] as [$method, $key]) {
            $response = $this->client()->send($method, self::path($key));
            self::assertSame(503, $response->status, "$method $key");
            self::assertSame('120', $response->header('Retry-After'), "$method $key");
            $this->assertNeverKept($response, "$method $key");
            $this->assertNotForSearchEngines($response, "$method $key");
        }
    }

    public function testThePagesOutsideTheFlowStayCacheable(): void
    {
        foreach (['/', '/en', '/appartamenti', '/appartamenti/rosa', '/contatti'] as $path) {
            $response = $this->client()->get($path);
            self::assertStringNotContainsString('no-store', $response->headerLine('Cache-Control'), $path);
            self::assertNull($response->header('X-Lavolta-Test-Donotcache'), $path);
            self::assertNull($response->header('X-Accel-Expires'), $path);
        }
    }

    private function assertNeverKept(HttpResponse $response, string $label): void
    {
        self::assertStringContainsString('no-store', $response->headerLine('Cache-Control'), $label);
        self::assertSame('1', $response->header('X-Lavolta-Test-Donotcache'), "$label: DONOTCACHEPAGE");
        self::assertSame('noindex', $response->header('X-Robots-Tag'), $label);
        self::assertSame([], $response->setCookies(), $label);
        // For the proxies and server caches that do not obey "no-store".
        self::assertSame('0', $response->header('X-Accel-Expires'), $label);
        self::assertSame('no-cache', $response->header('X-LiteSpeed-Cache-Control'), $label);
    }

    private function assertNotForSearchEngines(HttpResponse $response, string $label): void
    {
        self::assertMatchesRegularExpression("#<meta name='robots' content='[^']*noindex[^']*' />#", $response->body, $label);
        self::assertStringNotContainsString('rel="canonical"', $response->body, $label);
        self::assertStringNotContainsString('rel="alternate"', $response->body, $label);
    }
}
