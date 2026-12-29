<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Media\MediaPaths;
use LaVolta\Service\ApartmentGalleryService;
use LaVolta\Service\MediaService;
use LaVolta\Tests\Support\Http\PublicSiteHttpTestCase;
use LaVolta\Tests\Support\ImageFixtures;

/** robots.txt, sitemap, social metadata, structured data, breadcrumbs and accessibility structure. */
final class PublicSeoTest extends PublicSiteHttpTestCase
{
    private const INDEXABLE = ['home', 'farm', 'apartments', 'around', 'contact', 'privacy', 'cookies'];

    // === robots.txt and sitemap ===============================================

    public function testRobotsTxtBlocksTheAdminAndTheFlowStepsAndPointsToTheSitemap(): void
    {
        $response = $this->client()->get('/robots.txt');

        self::assertSame(200, $response->status);
        self::assertStringStartsWith('text/plain', (string) $response->header('Content-Type'));
        self::assertStringContainsString("User-agent: *\n", $response->body);
        self::assertStringContainsString("Disallow: /admin\n", $response->body);
        self::assertStringContainsString("Disallow: /richiedi-disponibilita/\n", $response->body);
        self::assertStringContainsString("Disallow: /en/request-availability/\n", $response->body);
        self::assertStringContainsString("Disallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n\n", $response->body);
        self::assertStringContainsString('Sitemap: ' . self::BASE_URL . "/sitemap.xml\n", $response->body);
        self::assertStringNotContainsString("Disallow: /\n", $response->body, 'the public site must not be blocked');
        self::assertNull($response->header('Set-Cookie'));
    }

    public function testSitemapListsEveryPublicPageOnceWithLanguageAlternates(): void
    {
        $response = $this->client()->get('/sitemap.xml');

        self::assertSame(200, $response->status);
        self::assertStringStartsWith('application/xml', (string) $response->header('Content-Type'));
        $xml = simplexml_load_string($response->body);
        self::assertNotFalse($xml, 'the sitemap must be well-formed XML');

        $xml->registerXPathNamespace('s', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $locs = array_map('strval', $xml->xpath('//s:url/s:loc'));

        // 7 informational pages + 6 apartments, in 2 languages.
        self::assertCount(26, $locs);
        self::assertSame($locs, array_values(array_unique($locs)), 'no URL is listed twice');
        foreach (['/', '/en', '/agriturismo', '/en/the-farm', '/appartamenti', '/en/apartments', '/appartamenti/rosa', '/en/apartments/rosa', '/privacy', '/en/cookies'] as $path) {
            self::assertContains(self::BASE_URL . $path, $locs, $path);
        }
        foreach ($xml->xpath('//s:url') as $url) {
            $url->registerXPathNamespace('x', 'http://www.w3.org/1999/xhtml');
            $hreflangs = array_map(static fn ($a): string => (string) $a['hreflang'], $url->xpath('x:link'));
            self::assertSame(['it', 'en', 'x-default'], $hreflangs, (string) $url->loc);
        }
    }

    public function testSitemapLeavesOutFlowStepsAdminAndInactiveApartments(): void
    {
        $this->db->exec("UPDATE {{apartments}} SET is_active = 0 WHERE slug = 'rosa'");
        $body = $this->client()->get('/sitemap.xml')->body;

        foreach (['/admin', 'wp-admin', 'richiedi-disponibilita', 'request-availability', '/appartamenti/rosa', '/en/apartments/rosa'] as $never) {
            self::assertStringNotContainsString($never, $body);
        }
        self::assertStringContainsString('/appartamenti/viola', $body);
    }

    public function testRobotsAndSitemapAreNotLinkedOrServedByTheAdminGuards(): void
    {
        $client = $this->client();

        foreach (['/robots.txt', '/sitemap.xml'] as $path) {
            $response = $client->post($path, ['x' => 'y']);
            self::assertSame(405, $response->status, $path);
            self::assertStringContainsString('GET', (string) $response->header('Allow'), $path);
            self::assertStringNotContainsString('Disallow', $response->body, $path);
        }
        self::assertSame(302, $client->get('/wp-admin/')->status, 'the admin is still protected');
    }

    // === Social metadata, favicon, assets =====================================

    public function testEveryIndexablePageHasSocialMetadataInItsLanguage(): void
    {
        foreach (['it' => 'it_IT', 'en' => 'en_GB'] as $locale => $og) {
            foreach (self::INDEXABLE as $key) {
                $path = self::path($key, $locale);
                $body = $this->body($path);

                self::assertStringContainsString('<meta property="og:type" content="website">', $body, $path);
                self::assertStringContainsString('<meta property="og:site_name" content="Agriturismo La Volta">', $body, $path);
                self::assertStringContainsString('<meta property="og:locale" content="' . $og . '">', $body, $path);
                self::assertMatchesRegularExpression('#<meta property="og:title" content="[^"]+">#', $body, $path);
                self::assertMatchesRegularExpression('#<meta property="og:description" content="[^"]+">#', $body, $path);
                self::assertStringContainsString('<meta property="og:url" content="' . self::BASE_URL . $path . '">', $body, $path);
                self::assertStringContainsString('<meta name="twitter:card" content="summary">', $body, $path);
                self::assertStringNotContainsString('og:image', $body, "$path: no image until a verified photograph exists");
            }
        }
        $missing = $this->client()->get('/non-esiste')->body;
        self::assertStringNotContainsString('og:url', $missing, 'a page that is not indexed has no address');
    }

    public function testOnlyAnApartmentWithAPhotographHasASocialImageInBothLanguages(): void
    {
        // The photographs of these tests live only in the "uploads" folder that run.sh marked as the test one.
        self::assertFileExists('/var/www/html/wp-content/uploads/.lavolta-test-uploads');
        MediaPaths::override('/var/www/html/wp-content/lavolta-storage/media', '/var/www/html/wp-content/uploads/lavolta');
        $media = new MediaService($this->db);
        $gallery = new ApartmentGalleryService($this->db);
        $rosa = $this->apartmentId('rosa');
        $id = null;
        $fixtures = new ImageFixtures(); // kept: it removes its files when it goes away
        try {
            $id = $media->upload(
                ['name' => 'p.jpg', 'tmp_name' => $fixtures->jpeg(900, 600), 'error' => 0, 'size' => 1],
                ['alt_it' => 'Facciata del casale', 'alt_en' => '', 'credit' => '', 'provenance' => '1'],
            )['id'];
            $gallery->add($rosa, $id);

            foreach (['it', 'en'] as $locale) {
                $body = $this->body(self::path('apartment', $locale, ['slug' => 'rosa']));
                self::assertSame(1, preg_match('#<meta property="og:image" content="(' . preg_quote(self::BASE_URL, '#') . '/wp-content/uploads/lavolta/[0-9a-f]{2}/[0-9a-f]{32}-800\.jpg)">#', $body, $m), $locale);
                self::assertStringContainsString('<meta property="og:image:width" content="800">', $body);
                self::assertMatchesRegularExpression('#<meta property="og:image:height" content="\d+">#', $body);
                self::assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $body);
                $blocks = $this->jsonLd($body);
                self::assertSame($m[1], $blocks[1]['image']);
                self::assertSame(200, $this->client()->get(substr($m[1], strlen(self::BASE_URL)))->status);
            }
            foreach (['/', '/appartamenti', '/appartamenti/mimosa'] as $path) {
                self::assertStringNotContainsString('og:image', $this->body($path), $path);
            }
        } finally {
            if ($id !== null) {
                $this->db->prepare('DELETE FROM {{apartment_photos}} WHERE media_id = ?')->execute([$id]);
                $media->delete($id);
            }
            MediaPaths::override(null, null);
        }
    }

    public function testFaviconAndStylesheetAreServedWithAVersionForLongCaching(): void
    {
        $body = $this->body('/');

        self::assertSame(1, preg_match('#<link rel="icon" href="(/wp-content/themes/lavolta/assets/favicon\.svg\?v=\d+)" type="image/svg\+xml">#', $body, $icon));
        self::assertSame(1, preg_match("#href='" . preg_quote(self::BASE_URL, '#') . "(/wp-content/themes/lavolta/assets/site\.css\?ver=\d+)'#", $body, $css));

        $favicon = $this->client()->get($icon[1]);
        self::assertSame(200, $favicon->status);
        self::assertStringContainsString('image/svg+xml', (string) $favicon->header('Content-Type'));
        self::assertStringContainsString('<svg', $favicon->body);
        self::assertSame(200, $this->client()->get($css[1])->status);
    }

    // === Breadcrumbs and structured data ======================================

    public function testBreadcrumbsAppearOnInnerPagesNotOnTheHomeOrTheFlow(): void
    {
        $apartment = $this->body('/appartamenti/rosa');
        self::assertSame(1, preg_match('#<nav class="breadcrumb[^"]*" aria-label="Percorso">(.*?)</nav>#s', $apartment, $m));
        self::assertSame(3, substr_count($m[1], '<li>'));
        self::assertStringContainsString('<span aria-current="page">Rosa</span>', $m[1]);
        self::assertStringContainsString('href="/appartamenti"', $m[1]);

        $english = $this->body('/en/apartments/rosa');
        self::assertStringContainsString('aria-label="Breadcrumb"', $english);
        self::assertStringContainsString('href="/en/apartments"', $english);

        self::assertStringNotContainsString('class="breadcrumb', $this->body('/'));
        self::assertStringNotContainsString('class="breadcrumb', $this->body('/richiedi-disponibilita'));
        self::assertSame(1, substr_count($this->body('/privacy'), 'class="breadcrumb'));
    }

    /** @return list<array<string, mixed>> */
    private function jsonLd(string $html): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        return array_map(static fn (string $json): array => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $m[1]);
    }

    public function testBreadcrumbStructuredDataMirrorsTheVisibleBreadcrumb(): void
    {
        $all = $this->jsonLd($this->body('/appartamenti/rosa'));
        self::assertSame(['BreadcrumbList', 'Apartment'], array_column($all, '@type'), 'an apartment page carries its breadcrumb and its Apartment data');

        $items = $all[0]['itemListElement'];
        self::assertSame(['Home', 'Appartamenti', 'Rosa'], array_column($items, 'name'));
        self::assertSame([1, 2, 3], array_column($items, 'position'));
        self::assertSame(self::BASE_URL . '/', $items[0]['item']);
        self::assertSame(self::BASE_URL . '/appartamenti', $items[1]['item']);
        self::assertArrayNotHasKey('item', $items[2], 'the current page has no link');
    }

    public function testNoBusinessStructuredDataWithoutRealContactDetails(): void
    {
        self::assertSame([], $this->jsonLd($this->body('/')), 'the home page has no breadcrumb and, without contact details, no business data');
        self::assertSame([], $this->jsonLd($this->client()->get('/non-esiste')->body));
        self::assertSame([], $this->jsonLd($this->body('/richiedi-disponibilita')));
    }

    public function testBusinessStructuredDataUsesOnlyConfiguredDetailsAndIsInjectionSafe(): void
    {
        $address = 'Via </script><script>alert(1)</script> 1';
        $this->saveSettings(['phone_landline' => '+39 0521 123456', 'address' => $address]);

        $body = $this->body('/');
        self::assertDoesNotMatchRegularExpression('#<script(?![^>]*(?:ld\+json|/assets/site\.js\?))#', $body);
        self::assertStringNotContainsString('</script><script>alert', $body);
        $blocks = $this->jsonLd($body);
        self::assertSame(['LodgingBusiness'], array_column($blocks, '@type'));
        self::assertSame('Agriturismo La Volta', $blocks[0]['name']);
        self::assertSame(self::BASE_URL . '/', $blocks[0]['url']);
        self::assertSame('+39 0521 123456', $blocks[0]['telephone']);
        self::assertSame($address, $blocks[0]['address']);
        self::assertArrayNotHasKey('email', $blocks[0], 'a detail that is not configured is not invented');
    }

    // === Accessibility structure ==============================================

    /** @return list<string> every public page */
    private function allPages(): array
    {
        $pages = [];
        foreach (['it', 'en'] as $locale) {
            foreach (self::INFO_PAGES as $key) {
                $pages[] = self::path($key, $locale);
            }
            $pages[] = self::path('apartment', $locale, ['slug' => 'margherita']);
        }
        $search = '?check_in=2027-06-10&check_out=2027-06-14&adults=2&children=0';
        foreach (['it', 'en'] as $locale) {
            $pages[] = self::path('request', $locale) . $search;
            $pages[] = self::path('request', $locale) . $search . '&apartment=margherita';
        }
        return $pages;
    }

    public function testEachPageHasOneH1AndHeadingsNeverSkipALevel(): void
    {
        foreach ($this->allPages() as $path) {
            preg_match_all('#<h([1-6])[ >]#', $this->body($path), $m);
            $levels = array_map('intval', $m[1]);

            self::assertSame(1, count(array_filter($levels, static fn (int $l): bool => $l === 1)), "$path must have exactly one h1");
            self::assertSame(1, $levels[0], "$path: the first heading is the h1");
            for ($i = 1; $i < count($levels); $i++) {
                self::assertLessThanOrEqual($levels[$i - 1] + 1, $levels[$i], "$path: heading level jumps from h{$levels[$i - 1]} to h{$levels[$i]}");
            }
        }
    }

    public function testLandmarksAreUniqueAndLabelled(): void
    {
        foreach ($this->allPages() as $path) {
            $body = $this->body($path);

            foreach (['main', 'header', 'footer'] as $landmark) {
                self::assertSame(1, substr_count($body, "<$landmark "), "$path: one $landmark");
            }
            preg_match_all('#<nav\b([^>]*)>#', $body, $navs);
            foreach ($navs[1] as $attributes) {
                self::assertStringContainsString('aria-label="', $attributes, "$path: every nav is labelled");
            }
            self::assertStringContainsString('<a class="skip-link" href="#main">', $body, $path);
            self::assertStringContainsString('id="main"', $body, $path);
        }
    }

    public function testEveryFormControlHasALabelAndErrorsPointToExistingElements(): void
    {
        foreach ($this->allPages() as $path) {
            $body = $this->body($path);
            preg_match_all('#<(?:input|select|textarea)\b([^>]*)>#', $body, $controls);
            foreach ($controls[1] as $attributes) {
                if (str_contains($attributes, 'type="hidden"')) {
                    continue;
                }
                self::assertSame(1, preg_match('#\bid="([^"]+)"#', $attributes, $id), "$path: a control has no id: $attributes");
                self::assertMatchesRegularExpression('#<label for="' . preg_quote($id[1], '#') . '"[ >]#', $body, "$path: no label for {$id[1]}");
            }
        }

        // Errors: every aria-describedby and every link of the summary has its target, and the page announces them.
        $bad = $this->client()->get('/richiedi-disponibilita?check_in=2027-06-14&check_out=2027-06-10&adults=0')->body;
        self::assertStringContainsString('role="alert"', $bad);
        preg_match_all('#aria-describedby="([^"]+)"|href="\#([^"]+)"#', $bad, $refs);
        $targets = array_filter(array_merge($refs[1], $refs[2]));
        self::assertNotEmpty(array_filter($refs[1]));
        foreach ($targets as $target) {
            self::assertStringContainsString('id="' . $target . '"', $bad, "target $target");
        }
    }

    public function testNoDuplicateIdsOnAnyPage(): void
    {
        foreach ($this->allPages() as $path) {
            preg_match_all('#\sid=["\']([^"\']+)["\']#', $this->body($path), $m);
            self::assertSame(array_values(array_unique($m[1])), $m[1], "$path has duplicate ids: " . implode(', ', array_diff_assoc($m[1], array_unique($m[1]))));
        }
    }

    public function testLinksHaveAccessibleNamesAndExternalOnesAreSafe(): void
    {
        $this->saveSettings(['whatsapp' => '393331234567', 'instagram_url' => 'https://www.instagram.com/lavolta', 'address' => 'Via Esempio 1']);
        foreach ($this->allPages() as $path) {
            preg_match_all('#<a\b([^>]*)>(.*?)</a>#s', $this->body($path), $links, PREG_SET_ORDER);
            self::assertNotEmpty($links, $path);
            foreach ($links as $link) {
                $name = trim(strip_tags($link[2])) . (preg_match('#\saria-label="([^"]+)"#', $link[1], $label) === 1 ? $label[1] : '');
                self::assertNotSame('', $name, "$path: a link has no name: " . $link[0]);
                if (str_contains($link[1], 'target="_blank"')) {
                    self::assertStringContainsString('noopener', $link[1], "$path: " . $link[0]);
                }
            }
        }
    }

    public function testTheCssMeetsTheTouchTargetAndMotionRules(): void
    {
        $css = $this->client()->get('/wp-content/themes/lavolta/assets/site.css')->body;

        self::assertMatchesRegularExpression('#\.site-nav a \{[^}]*min-height: 44px#s', $css);
        self::assertMatchesRegularExpression('#\.button \{[^}]*min-height: 44px#s', $css);
        self::assertStringContainsString(':focus-visible', $css);
        if (preg_match('#\b(transition|animation|scroll-behavior)\b#', $css) === 1) {
            self::assertStringContainsString('prefers-reduced-motion: reduce', $css, 'whatever moves must be able to stop');
        }
        self::assertStringNotContainsString('@import', $css, 'no external fonts or stylesheets');
        self::assertStringNotContainsString('url(http', $css);
    }

    public function testPublicPagesAreLightweight(): void
    {
        $this->saveSettings(['phone_landline' => '+39 0524 111111', 'email' => 'info@example.test', 'address' => "Via Esempio 1\n43000 Parma", 'whatsapp' => '393331234567']);
        $search = '?check_in=2027-06-10&check_out=2027-06-14&adults=2';
        // The availability page holds the search, the free apartments, the chosen one and the form "Scriveteci".
        foreach (['/richiedi-disponibilita' . $search, '/richiedi-disponibilita' . $search . '&apartment=margherita'] as $path) {
            self::assertLessThan(30_000, strlen($this->body($path)), "$path HTML size");
        }
        foreach (['/', '/appartamenti', '/appartamenti/rosa'] as $path) {
            self::assertLessThan(20_000, strlen($this->body($path)), "$path HTML size");
        }
        self::assertLessThan(36_000, strlen($this->client()->get('/wp-content/themes/lavolta/assets/site.css')->body), 'one stylesheet, with the local fonts');
        self::assertLessThan(30 * 1024, strlen($this->client()->get('/wp-content/themes/lavolta/assets/site.js')->body), 'one small script');
    }
}
