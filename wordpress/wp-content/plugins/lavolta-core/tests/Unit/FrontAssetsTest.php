<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use LaVolta\Support\Paths;
use PHPUnit\Framework\TestCase;

/** The files of the theme the browser receives: the fonts of the stylesheet and the only script. */
final class FrontAssetsTest extends TestCase
{
    private static function assets(string $file): string
    {
        return Paths::plugin('../../themes/lavolta/assets/' . $file);
    }

    public function testEveryFontOfTheStylesheetIsAFileOfTheThemeWithItsLicence(): void
    {
        preg_match_all('#url\(([^)]+)\)#', (string) file_get_contents(self::assets('site.css')), $m);
        $fonts = array_filter($m[1], static fn (string $u): bool => str_starts_with($u, 'fonts/'));
        self::assertCount(10, $fonts);
        foreach ($fonts as $url) {
            self::assertFileExists(self::assets($url));
            self::assertSame('wOF2', substr((string) file_get_contents(self::assets($url), false, null, 0, 4), 0, 4), $url);
        }
        $licences = glob(self::assets('fonts/*.txt')) ?: [];
        self::assertCount(2, $licences);
        foreach ($licences as $licence) {
            self::assertStringContainsString('SIL OPEN FONT LICENSE', (string) file_get_contents($licence), basename($licence));
        }
    }

    public function testTheScriptIsSmallAndNeverBuildsMarkupCallsOrStoresAnything(): void
    {
        $script = (string) file_get_contents(self::assets('site.js'));
        self::assertLessThan(30_000, strlen($script));
        foreach (['innerHTML', 'outerHTML', 'insertAdjacentHTML', 'document.write', 'eval(', 'Function(', 'fetch(', 'XMLHttpRequest', 'sendBeacon',
            'localStorage', 'sessionStorage', 'document.cookie', 'http:', 'https:', 'import(', '.cssText', "setAttribute('style'"] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $script, $forbidden);
        }
    }

    public function testTheDrawnMapHasNoScriptAndNoStyleAndNamesItsSource(): void
    {
        $map = (string) file_get_contents(self::assets('map.svg'));
        self::assertStringNotContainsString('<script', $map);
        self::assertStringNotContainsString('<style', $map);
        self::assertStringNotContainsString('style=', $map);
        self::assertStringContainsString('OpenStreetMap', $map);
    }
}
