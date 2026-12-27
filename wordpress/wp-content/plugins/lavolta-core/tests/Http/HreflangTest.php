<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\PublicSiteHttpTestCase;

/** The two languages of every indexable page name each other, in the pages and in the sitemap alike. */
final class HreflangTest extends PublicSiteHttpTestCase
{
    /** @return array<string, array{it: string, en: string, x-default: string}> path => what it declares */
    private function sitemap(): array
    {
        $xml = simplexml_load_string($this->client()->get('/sitemap.xml')->body);
        self::assertNotFalse($xml);
        $entries = [];
        foreach ($xml->url as $url) {
            $alternates = [];
            foreach ($url->children('http://www.w3.org/1999/xhtml')->link as $link) {
                $alternates[(string) $link->attributes()->hreflang] = (string) $link->attributes()->href;
            }
            $entries[(string) $url->loc] = $alternates;
        }
        return $entries;
    }

    public function testEveryPageOfTheSitemapDeclaresTheSamePairAndItself(): void
    {
        $sitemap = $this->sitemap();
        self::assertCount(26, $sitemap);

        foreach ($sitemap as $address => $expected) {
            $path = substr($address, strlen(self::BASE_URL));
            $body = $this->body($path);
            preg_match_all('#<link rel="alternate" hreflang="([^"]+)" href="([^"]+)">#', $body, $m);
            self::assertSame($expected, array_combine($m[1], $m[2]), $path);
            self::assertSame($expected['it'], $expected['x-default'], $path);
            self::assertContains($address, [$expected['it'], $expected['en']], "$path names itself");
            self::assertSame($expected, $sitemap[$expected['it']], "$path: the other language names the same pair");
            self::assertSame($expected, $sitemap[$expected['en']], $path);
            self::assertStringContainsString('<link rel="canonical" href="' . $address . '">', $body, $path);
        }
    }

    public function testPagesThatAreNotIndexedDeclareNone(): void
    {
        foreach (['/richiedi-disponibilita', '/en/request-availability', '/non-esiste', '/en/nothing', '/appartamenti/non-esiste'] as $path) {
            $response = $this->client()->get($path);
            self::assertStringNotContainsString('hreflang="x-default"', $response->body, $path);
            self::assertStringNotContainsString('rel="canonical"', $response->body, $path);
            self::assertMatchesRegularExpression("#<meta name='robots' content='[^']*noindex#", $response->body, $path);
        }
        $post = $this->client()->post('/contatti', ['a' => 'b']);
        self::assertStringNotContainsString('rel="canonical"', $post->body);
        self::assertMatchesRegularExpression("#<meta name='robots' content='[^']*noindex#", $post->body);
    }
}
