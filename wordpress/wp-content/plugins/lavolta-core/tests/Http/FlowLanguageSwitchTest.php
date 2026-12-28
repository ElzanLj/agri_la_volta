<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\RequestFlowHttpTestCase;

/** From a step that was rendered, the other language starts again at step 1 with the same search. */
final class FlowLanguageSwitchTest extends RequestFlowHttpTestCase
{
    public function testTheSwitchOfEveryRenderedStepLeadsToStepOneFilledIn(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $search = $this->searchParams($in, $out);
        $personal = ['first_name' => 'Segretissimo', 'email' => 'mario@example.com'];

        foreach (['it' => 'en', 'en' => 'it'] as $from => $to) {
            $pages = [
                'step 1' => $this->step('request', $search, $from),
                'step 2' => $this->step('request.apartments', $search, $from),
                'step 2 with errors' => $this->step('request.apartments', ['adults' => '0'] + $search, $from),
                'step 3' => $this->step('request.details', $search + ['apartment' => 'margherita'], $from),
                'step 3 edited' => $this->client()->post(self::path('request.details', $from), $search + $personal + ['apartment' => 'margherita']),
            ];
            foreach ($pages as $label => $page) {
                self::assertSame(1, preg_match('#<a href="([^"]+)" lang="' . $to . '" hreflang="' . $to . '">#', $page->body, $m), "$from $label");
                $url = html_entity_decode($m[1], ENT_QUOTES);
                foreach (['Segretissimo', 'mario', 'apartment='] as $never) {
                    self::assertStringNotContainsString($never, $url, "$from $label");
                }
                $other = $this->body($url);
                self::assertStringContainsString('<html lang="' . $to . '">', $other, "$from $label");
                self::assertStringContainsString('name="check_in" value="' . $in . '"', $other, "$from $label");
            }
        }
    }
}
