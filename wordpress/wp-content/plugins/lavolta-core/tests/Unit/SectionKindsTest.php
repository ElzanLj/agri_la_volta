<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use LaVolta\Support\Paths;
use LaVolta\Wp\Front\SectionKinds;
use PHPUnit\Framework\TestCase;

/** Which page takes which kind of section, what a link may point to, and the initial content against those rules. */
final class SectionKindsTest extends TestCase
{
    public function testTheKindComesFromTheClassesOfTheGroup(): void
    {
        self::assertSame('section', SectionKinds::of('lv-section'));
        self::assertSame('section', SectionKinds::of(''));
        self::assertSame('band', SectionKinds::of('lv-section lv-kind-band lv-hidden'));
        self::assertSame('other', SectionKinds::of('lv-section lv-kind-other'), 'an unknown kind is returned, then refused');
    }

    public function testEveryKindOfAPageIsAKnownOne(): void
    {
        foreach (SectionKinds::PAGES as $page => $kinds) {
            self::assertSame([], array_diff($kinds, SectionKinds::ALL), $page);
        }
        self::assertArrayNotHasKey('apartments', SectionKinds::PAGES);
    }

    public function testALinkIsAnHttpsAddressOrAPageOfTheSite(): void
    {
        foreach (['https://example.test/a', '/dintorni', '/en/around-us', '/appartamenti'] as $link) {
            self::assertTrue(SectionKinds::isLink($link), $link);
        }
        foreach (['http://example.test', 'tel:+390524587057', 'mailto:a@b.test', 'javascript:alert(1)', '//example.test', '/wp-admin', '/dintorni/../x', ''] as $link) {
            self::assertFalse(SectionKinds::isLink($link), $link);
        }
    }

    public function testTheInitialContentFollowsTheRulesAndIsTheSameInBothLanguages(): void
    {
        $it = require Paths::plugin('content/initial/it.php');
        $en = require Paths::plugin('content/initial/en.php');
        self::assertSame(array_keys($it['pages']), array_keys($en['pages']));
        self::assertSame(array_keys($it['apartments']), array_keys($en['apartments']));
        foreach ([$it, $en] as $content) {
            foreach ($content['pages'] as $key => $page) {
                foreach ($page['sections'] as [$kind, $fields]) {
                    self::assertContains($kind, SectionKinds::PAGES[$key] ?? [], "$key: $kind");
                    if (isset($fields['link'])) {
                        self::assertTrue(SectionKinds::isLink($fields['link'][0]), $fields['link'][0]);
                    }
                    self::assertLessThanOrEqual(SectionKinds::MAX_SERVICES, count($kind === 'services' ? $fields['items'] : []));
                    self::assertLessThanOrEqual(SectionKinds::KICKER_MAX, mb_strlen($fields['kicker'] ?? ''));
                    self::assertLessThanOrEqual(SectionKinds::NOTE_MAX, mb_strlen($fields['note'] ?? ''));
                }
            }
        }
        foreach (array_keys($it['pages']) as $key) {
            self::assertSame(array_column($it['pages'][$key]['sections'], 0), array_column($en['pages'][$key]['sections'], 0), $key);
        }
    }
}
