<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\RequestFlowHttpTestCase;

/** From a page that was rendered, the other language opens the availability page with the same search. */
final class FlowLanguageSwitchTest extends RequestFlowHttpTestCase
{
    public function testTheSwitchOfEveryRenderedPageCarriesTheSearch(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $search = $this->searchParams($in, $out);
        $personal = ['first_name' => 'Segretissimo', 'email' => 'mario@example.com'];

        foreach (['it' => 'en', 'en' => 'it'] as $from => $to) {
            $pages = [
                'search' => $this->requestPage($search, $from),
                'search with errors' => $this->requestPage(['adults' => '0'] + $search, $from),
                'chosen' => $this->requestPage($search + ['apartment' => 'margherita'], $from),
                'refused sending' => $this->client()->post(self::path('request.submit', $from), $search + $personal + ['apartment' => 'margherita', '_form' => self::formToken()]),
            ];
            foreach ($pages as $label => $page) {
                self::assertSame(1, preg_match('#<a href="([^"]+)" lang="' . $to . '" hreflang="' . $to . '">#', $page->body, $m), "$from $label");
                $url = html_entity_decode($m[1], ENT_QUOTES);
                foreach (['Segretissimo', 'mario', 'apartment='] as $never) {
                    self::assertStringNotContainsString($never, $url, "$from $label");
                }
                $other = $this->client()->get($url)->body; // a search that is wrong stays wrong in the other language
                self::assertStringContainsString('<html lang="' . $to . '">', $other, "$from $label");
                self::assertStringContainsString('name="check_in" value="' . $in . '"', $other, "$from $label");
            }
        }
    }
}
