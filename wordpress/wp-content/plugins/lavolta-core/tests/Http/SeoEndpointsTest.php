<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\PublicSiteHttpTestCase;

/** How robots.txt and the sitemap are served, and what changes while the site is hidden from search engines. */
final class SeoEndpointsTest extends PublicSiteHttpTestCase
{
    protected function tearDown(): void
    {
        $this->db->exec("UPDATE {{_}}options SET option_value = '1' WHERE option_name = 'blog_public'");
        parent::tearDown();
    }

    public function testBothMayBeKeptForOneHourAndAnswerHead(): void
    {
        foreach (['/robots.txt' => 'text/plain', '/sitemap.xml' => 'application/xml'] as $path => $type) {
            foreach ([$this->client()->get($path), $this->client()->head($path)] as $response) {
                self::assertSame(200, $response->status, $path);
                self::assertSame('public, max-age=3600', $response->headerLine('Cache-Control'), "$path {$response->status}");
                self::assertStringStartsWith($type, (string) $response->header('Content-Type'), $path);
                self::assertSame('DENY', $response->header('X-Frame-Options'), $path);
            }
        }
    }

    public function testAHiddenSiteClosesRobotsTxtAndMarksEveryPage(): void
    {
        $robots = "#<meta name='robots' content='[^']*noindex#";
        self::assertDoesNotMatchRegularExpression($robots, $this->body('/'));

        $this->db->exec("UPDATE {{_}}options SET option_value = '0' WHERE option_name = 'blog_public'");

        self::assertSame("User-agent: *\nDisallow: /\n", $this->client()->get('/robots.txt')->body);
        foreach (['/', '/en', '/contatti', '/appartamenti/rosa', '/en/privacy', '/richiedi-disponibilita'] as $path) {
            self::assertMatchesRegularExpression($robots, $this->body($path), $path);
        }
    }

    public function testTheSitemapHasTwoAddressesMoreForEveryActiveApartment(): void
    {
        self::assertSame(26, substr_count($this->client()->get('/sitemap.xml')->body, '<loc>'));

        $this->db->exec("UPDATE {{apartments}} SET is_active = 0 WHERE slug IN ('rosa', 'viola')");

        self::assertSame(22, substr_count($this->client()->get('/sitemap.xml')->body, '<loc>'));
    }
}
