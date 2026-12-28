<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\RequestFlowHttpTestCase;

/** "Search" on the home page: step 1 already filled in, then on to the apartments. */
final class HomeToFlowTest extends RequestFlowHttpTestCase
{
    public function testTheSearchOfTheHomeFillsStepOneWhichLeadsToTheApartments(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $before = $this->snapshot();

        foreach (['it' => '/', 'en' => '/en'] as $locale => $home) {
            self::assertSame(1, preg_match('#<form class="search" method="get" action="([^"]+)"#', $this->body($home), $form), $home);
            $sent = ['check_in' => $in, 'check_out' => $out, 'adults' => '3', 'children' => '1'];

            $body = $this->body($form[1] . '?' . http_build_query($sent));

            foreach ($sent + ['pets' => ''] as $name => $value) {
                self::assertStringContainsString('name="' . $name . '" value="' . $value . '"', $body, "$locale $name");
            }
            self::assertSame(1, preg_match('#<form class="panel" method="get" action="([^"]+)"#', $body, $step), $locale);
            self::assertSame(self::path('request.apartments', $locale), $step[1]);
            $list = $this->client()->get($step[1] . '?' . http_build_query($sent + ['pets' => '']));
            self::assertSame(200, $list->status, $locale);
            self::assertStringContainsString('/dati', str_replace('/details', '/dati', $list->body), $locale);
        }
        $this->assertDatabaseUnchanged($before, 'the search only reads');
    }

    public function testWhatIsNotValidIsShownBackEscapedAndNothingElse(): void
    {
        $body = $this->mainOf(self::path('request') . '?' . http_build_query(['check_in' => '"><script>alert(1)</script>', 'check_out' => ['x']]));

        self::assertStringNotContainsString('<script>', $body);
        self::assertStringContainsString('name="check_out" value=""', $body);
        self::assertStringContainsString('name="adults" value="2"', $body);
    }
}
