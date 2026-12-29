<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\RequestFlowHttpTestCase;

/** "Search" on the home page: the availability page already filled in, with the free apartments. */
final class HomeToFlowTest extends RequestFlowHttpTestCase
{
    public function testTheSearchOfTheHomeOpensThePageFilledInWithTheApartments(): void
    {
        [$in, $out] = $this->stay();
        $this->equip('margherita', 4, [$in, $out]);
        $before = $this->snapshot();

        foreach (['it' => '/', 'en' => '/en'] as $locale => $home) {
            self::assertSame(1, preg_match('#<form class="search" method="get" action="([^"]+)"#', $this->body($home), $form), $home);
            $sent = ['check_in' => $in, 'check_out' => $out, 'adults' => '3', 'children' => '1'];

            $body = $this->body($form[1] . '?' . http_build_query($sent));

            foreach (['check_in' => $in, 'check_out' => $out] as $name => $value) {
                self::assertStringContainsString('name="' . $name . '" value="' . $value . '"', $body, "$locale $name");
            }
            self::assertStringContainsString('<option selected>3</option>', $body, "$locale adults");
            self::assertStringContainsString('name="apartment" value="margherita"', $body, "$locale: the free apartment can be chosen");
        }
        $this->assertDatabaseUnchanged($before, 'the search only reads');
    }

    public function testWhatIsNotValidIsShownBackEscapedAndNothingElse(): void
    {
        $body = $this->client()->get(self::path('request') . '?' . http_build_query(['check_in' => '"><script>alert(1)</script>', 'check_out' => ['x']]))->body;

        self::assertStringNotContainsString('<script>alert(1)', $body);
        self::assertStringContainsString('name="check_out" value=""', $body);
        self::assertStringContainsString('<option selected>2</option>', $body);
    }
}
