<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Site\Locale;
use LaVolta\Tests\Support\Http\HttpResponse;
use LaVolta\Tests\Support\Http\PublicSiteHttpTestCase;

/** No page of the request flow is kept by a browser, a proxy or a page cache, nor indexed, whatever it answers. */
final class RequestFlowCacheTest extends PublicSiteHttpTestCase
{
    private const READABLE = ['request', 'request.received', 'contact.received'];
    private const OLD = ['request.apartments', 'request.details', 'request.summary'];
    private const SENDINGS = ['request.submit', 'contact.submit'];

    public function testEveryPageThatIsReadIsNeverCachedNorIndexed(): void
    {
        $search = '?check_in=2027-06-10&check_out=2027-06-14&adults=2';
        foreach (self::READABLE as $key) {
            foreach (Locale::SUPPORTED as $locale) {
                $path = self::path($key, $locale);
                foreach ([$path, $path . $search . '&apartment=margherita', $path . $search . '&adults=0'] as $url) {
                    $status = $key === 'request' && str_contains($url, 'adults=0') ? 422 : 200;
                    $response = $this->client()->get($url);
                    self::assertSame($status, $response->status, $url);
                    $this->assertNeverKept($response, $url);
                    $this->assertNotForSearchEngines($response, $url);
                    // Only the availability page has a description: the others have no text for it.
                    self::assertSame($key === 'request' && $status === 200, str_contains($response->body, 'name="description"'), $url);

                    $head = $this->client()->head($url);
                    self::assertSame($status, $head->status, "HEAD $url");
                    $this->assertNeverKept($head, "HEAD $url");
                }
            }
        }
        // The addresses of the old steps send on, and that answer is not kept either.
        foreach (self::OLD as $key) {
            foreach (Locale::SUPPORTED as $locale) {
                $path = self::path($key, $locale);
                foreach ([$path, $path . $search] as $url) {
                    $response = $this->client()->get($url);
                    self::assertSame(303, $response->status, $url);
                    $this->assertNeverKept($response, $url);
                }
            }
        }
    }

    public function testEveryPageThatIsPostedIsNeverCachedNorIndexed(): void
    {
        foreach (self::SENDINGS as $key) {
            foreach (Locale::SUPPORTED as $locale) {
                $path = self::path($key, $locale);
                $response = $this->client()->post($path, ['check_in' => '2027-06-10']);
                self::assertSame(403, $response->status, "POST $path");
                $this->assertNeverKept($response, "POST $path");
                $this->assertNotForSearchEngines($response, "POST $path");
            }
        }
    }

    public function testEveryAnswerOfTheSendingIsNeverCached(): void
    {
        $fields = ['check_in' => '2027-06-10', 'check_out' => '2027-06-14', 'adults' => '2', 'apartment' => 'margherita',
            'first_name' => 'Mario', 'last_name' => 'Rossi', 'email' => 'mario@example.com', 'phone' => '3331234567'];
        $this->db->exec("UPDATE {{apartments}} SET max_guests = 4 WHERE slug = 'margherita'");
        $cases = [
            'data errors' => [['_form' => self::formToken(), 'email' => 'x', 'privacy_accepted' => '1'], 422],
            'too fast' => [['_form' => self::formToken(0)], 422],
            'trap field' => [['_form' => self::formToken(), 'contact_website' => 'x'], 303],
            'no consent' => [['_form' => self::formToken()], 422],
            'sent' => [['_form' => self::formToken(), 'privacy_accepted' => '1'], 303],
        ];
        foreach ($cases as $name => [$over, $status]) {
            $response = $this->client()->post(self::path('request.submit'), $over + $fields);
            self::assertSame($status, $response->status, $name);
            $this->assertNeverKept($response, $name);
            if ($status !== 303) {
                $this->assertNotForSearchEngines($response, $name);
            }
        }
        for ($i = 0; $i < 6; $i++) {
            $limited = $this->client()->post(self::path('contact.submit'), ['_form' => self::formToken()] + $fields);
        }
        self::assertSame(429, $limited->status);
        $this->assertNeverKept($limited, '429');
        $this->assertNotForSearchEngines($limited, '429');
    }

    public function testARefusedMethodIsNeverCachedEither(): void
    {
        $cases = [
            ['POST', 'request'], ['POST', 'request.apartments'], ['POST', 'request.received'], ['PUT', 'request.summary'],
            ['GET', 'request.submit'], ['HEAD', 'contact.submit'], ['PUT', 'request.details'], ['POST', 'contact.received'],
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

        foreach ([['GET', 'request'], ['GET', 'request.received'], ['POST', 'request.submit'], ['POST', 'contact.submit']] as [$method, $key]) {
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
