<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Site\Locale;
use LaVolta\Site\Routes;
use LaVolta\Tests\Support\Http\HttpTestCase;

/** The public addresses of the site (SPEC: the same as before), their status and their redirects. */
final class UrlRegressionTest extends HttpTestCase
{
    /** @return array<string, array{key: string, locale: string, path: string}> */
    private static function addresses(): array
    {
        $addresses = [];
        foreach (array_keys(Routes::PATHS) as $key) {
            foreach (Locale::SUPPORTED as $locale) {
                $path = Routes::path($key, $locale, ['slug' => 'rosa']);
                $addresses[$path] = ['key' => $key, 'locale' => $locale, 'path' => $path];
            }
        }
        return $addresses;
    }

    public function testEveryAddressOfTheTableAnswersInItsLanguageWithoutARedirect(): void
    {
        foreach (self::addresses() as $path => $address) {
            // The summary and the sending of a request only take a POST; without a search, steps 2 and 3 send back.
            $expected = match ($address['key']) {
                'request.summary', 'request.submit' => 405,
                'request.apartments', 'request.details' => 303,
                default => 200,
            };
            $response = $this->client()->get($path);

            self::assertSame($expected, $response->status, $path);
            if ($expected === 303) {
                $back = $address['key'] === 'request.apartments' ? 'request' : 'request.apartments';
                self::assertSame(Routes::path($back, $address['locale']), $response->location(), $path);
                continue;
            }
            self::assertNull($response->location(), $path);
            self::assertStringContainsString('<html lang="' . $address['locale'] . '">', $response->body, $path);
            self::assertSame($expected, $this->client()->head($path)->status, "HEAD $path");
            if (!str_starts_with($address['key'], 'request')) {
                self::assertStringContainsString('<link rel="canonical" href="' . self::BASE_URL . $path . '">', $response->body, $path);
            } else {
                self::assertStringNotContainsString('rel="canonical"', $response->body, $path);
            }
        }
    }

    public function testEveryAddressWithATrailingSlashIsOnePermanentRedirect(): void
    {
        foreach (array_keys(self::addresses()) as $path) {
            if ($path === '/') {
                continue;
            }
            $response = $this->client()->get($path . '/');

            self::assertSame(301, $response->status, "$path/");
            self::assertSame(self::BASE_URL . $path, $response->location(), "$path/");
        }
    }

    public function testOldAddressesAndAnotherHostAreAnsweredWithOneRedirect(): void
    {
        $cases = [
            '/dovesiamo' => '/dintorni',
            '/DoveSiamo' => '/dintorni',
            '/dovesiamo/' => '/dintorni',
            '/home' => '/',
            '/home/' => '/',
            '/en/contact/' => '/en/contact',
        ];
        foreach ($cases as $from => $to) {
            foreach ([[], ['Host' => 'www.altro.example.test']] as $headers) {
                $response = $this->client()->get($from, $headers);
                self::assertSame(301, $response->status, $from);
                self::assertSame(self::BASE_URL . $to, $response->location(), $from);
            }
        }
        self::assertSame(200, $this->client()->get('/dintorni')->status);
    }

    public function testTheSameContentUnderAnyOtherAddressIsNotFound(): void
    {
        $contact = $this->pageId('contact', 'it');
        $paths = [
            '/index.php', "/?page_id=$contact", "/?p=$contact", '/?pagename=contatti', '/Contatti', '/contatti/2', '/contatti/page/2', '/page/2',
            '/en/agriturismo', '/apartments', '/agriturismo/en', '/appartamenti/rosa/foto', '/contatti?lavolta_route=request',
            '/richiedi-disponibilita?lavolta_locale=en',
        ];
        foreach ($paths as $path) {
            $response = $this->client()->get($path);
            self::assertSame(404, $response->status, $path);
            self::assertNull($response->location(), $path);
        }
    }

    public function testAnUnknownOrSwitchedOffApartmentIsNotFoundInTheLanguageOfTheAddress(): void
    {
        foreach (['it' => '/appartamenti/inesistente', 'en' => '/en/apartments/inesistente'] as $locale => $path) {
            $response = $this->client()->get($path);
            self::assertSame(404, $response->status, $path);
            self::assertStringContainsString('<html lang="' . $locale . '">', $response->body, $path);
        }
        self::assertStringContainsString('Page not found', $this->client()->get('/en/apartments/inesistente')->body);

        $this->db->exec("UPDATE {{apartments}} SET is_active = 0 WHERE slug = 'rosa'");
        try {
            self::assertSame(404, $this->client()->get('/appartamenti/rosa')->status);
            self::assertSame(404, $this->client()->get('/en/apartments/rosa')->status);
        } finally {
            $this->db->exec("UPDATE {{apartments}} SET is_active = 1 WHERE slug = 'rosa'");
        }
    }

    public function testAnApartmentAddressInAnotherLetterCaseIsServed(): void
    {
        $response = $this->client()->get('/appartamenti/ROSA');

        self::assertSame(200, $response->status);
        self::assertStringContainsString('Rosa', $response->body);
    }

    public function testOtherMethodsAreNotAllowed(): void
    {
        foreach (['/', '/en', '/contatti', '/appartamenti/rosa', '/richiedi-disponibilita'] as $path) {
            $response = $this->client()->post($path, ['a' => 'b']);
            self::assertSame(405, $response->status, $path);
            self::assertSame('GET, HEAD', $response->header('Allow'), $path);
            self::assertSame('noindex', $response->header('X-Robots-Tag'), $path);
        }
        self::assertSame(404, $this->client()->post('/sconosciuto', ['a' => 'b'])->status);
    }

    public function testOnlyTheRequestPageAndTheErrorsAreKeptOutOfCachesAndIndexes(): void
    {
        foreach (['/richiedi-disponibilita', '/en/request-availability', '/sconosciuto'] as $path) {
            $response = $this->client()->get($path);
            self::assertStringContainsString('no-store', $response->headerLine('Cache-Control'), $path);
            self::assertSame('noindex', $response->header('X-Robots-Tag'), $path);
        }
        foreach (['/', '/appartamenti', '/appartamenti/rosa'] as $path) {
            $response = $this->client()->get($path);
            self::assertStringNotContainsString('no-store', $response->headerLine('Cache-Control'), $path);
            self::assertNull($response->header('X-Robots-Tag'), $path);
        }
    }

    public function testTheShortcutToTheAdminStillLeadsThere(): void
    {
        $response = $this->client()->get('/admin');

        self::assertContains($response->status, [301, 302]);
        self::assertSame(self::BASE_URL . '/wp-admin/', $response->location());
    }

    public function testThePermalinksOfThePagesAreTheAddressesOfTheTable(): void
    {
        $permalinks = json_decode($this->wp('eval', '$out = [];
            foreach (LaVolta\Wp\Front\Pages::ids() as $name => $id) { $out[$name] = get_permalink($id); }
            echo wp_json_encode($out);'), true);

        self::assertCount(14, $permalinks);
        foreach ($permalinks as $name => $permalink) {
            [$key, $locale] = explode('|', $name);
            self::assertSame(self::BASE_URL . Routes::path($key, $locale), $permalink, $name);
        }
    }

    public function testRobotsAndSitemapAnswerWithoutARedirect(): void
    {
        $robots = $this->client()->get('/robots.txt');
        self::assertSame(200, $robots->status);
        self::assertStringContainsString('text/plain', $robots->headerLine('Content-Type'));

        $sitemap = $this->client()->get('/sitemap.xml');
        self::assertSame(200, $sitemap->status);
        self::assertStringContainsString('application/xml', $sitemap->headerLine('Content-Type'));
        self::assertStringContainsString('<loc>' . self::BASE_URL . '/en/apartments/rosa</loc>', $sitemap->body);
    }

    private function pageId(string $key, string $locale): int
    {
        return (int) $this->scalar(
            "SELECT k.post_id FROM {{_}}postmeta k JOIN {{_}}postmeta l ON l.post_id = k.post_id AND l.meta_key = '_lavolta_locale' AND l.meta_value = ?
              WHERE k.meta_key = '_lavolta_page_key' AND k.meta_value = ?",
            [$locale, $key],
        );
    }
}
