<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Prompt 22b: the admin stylesheet (public/assets/css/admin.css) is self-contained, uses only its variables for colour,
 * meets WCAG 2.2 AA on every pair it defines, stays inside a size budget and never reaches outside the site.
 */
final class AdminStyleTest extends TestCase
{
    private const CSS = __DIR__ . '/../../public/assets/css/admin.css';
    /** Budget: weight and number of rules. */
    private const MAX_BYTES = 24_000;
    private const MAX_RULES = 260;

    /** @var array<string, string> */
    private static array $colors = [];
    private static string $css = '';

    public static function setUpBeforeClass(): void
    {
        self::$css = str_replace("\r\n", "\n", (string) file_get_contents(self::CSS));
        preg_match('/:root\s*\{(.*?)\n\}/s', self::$css, $root);
        preg_match_all('/--([a-z0-9-]+):\s*(#[0-9a-fA-F]{3,6})\s*;/', $root[1] ?? '', $m, PREG_SET_ORDER);
        foreach ($m as $match) {
            self::$colors[$match[1]] = $match[2];
        }
    }

    private function color(string $name): string
    {
        self::assertArrayHasKey($name, self::$colors, "--$name is not a colour variable of admin.css");
        return self::$colors[$name];
    }

    /** @return array<string, array{string, string, float}> foreground, background, minimum ratio */
    public static function pairs(): array
    {
        return [
            'text on page' => ['a-text', 'a-bg', 4.5],
            'text on cards' => ['a-text', 'a-surface', 4.5],
            'muted text on page' => ['a-muted', 'a-bg', 4.5],
            'muted text on cards' => ['a-muted', 'a-surface', 4.5],
            'links on page' => ['a-link', 'a-bg', 4.5],
            'links on cards' => ['a-link', 'a-surface', 4.5],
            'hovered links on cards' => ['a-link-hover', 'a-surface', 4.5],
            'menu text on forest' => ['a-on-forest', 'a-forest', 4.5],
            'menu text on hovered item' => ['a-surface', 'a-forest-hover', 4.5],
            'menu text (secondary) on forest' => ['a-on-forest-muted', 'a-forest', 4.5],
            'menu group label on forest' => ['a-on-forest-label', 'a-forest', 4.5],
            'current menu item' => ['a-forest', 'a-bg', 4.5],
            'main button' => ['a-surface', 'a-ochre', 4.5],
            'main button hovered' => ['a-surface', 'a-ochre-hover', 4.5],
            'destructive button' => ['a-surface', 'a-danger', 4.5],
            'destructive button hovered' => ['a-surface', 'a-danger-hover', 4.5],
            'status: new' => ['a-new-fg', 'a-new-bg', 4.5],
            'status: waiting' => ['a-wait-fg', 'a-wait-bg', 4.5],
            'status: ok' => ['a-ok-fg', 'a-ok-bg', 4.5],
            'status: no' => ['a-no-fg', 'a-no-bg', 4.5],
            'status: off' => ['a-off-fg', 'a-off-bg', 4.5],
            'notice' => ['a-warn-fg', 'a-warn-bg', 4.5],
            'explanation line' => ['a-off-fg', 'a-surface', 4.5],
            'field error on cards' => ['a-no-fg', 'a-surface', 4.5],
            'field error on page' => ['a-no-fg', 'a-bg', 4.5],
            // Non-text elements (WCAG 1.4.11): 3:1.
            'field border on cards' => ['a-control', 'a-surface', 3.0],
            'invalid field border on cards' => ['a-danger', 'a-surface', 3.0],
            'focus outline on page' => ['a-focus', 'a-bg', 3.0],
            'focus outline on cards' => ['a-focus', 'a-surface', 3.0],
            'focus outline on forest' => ['a-focus-on-dark', 'a-forest', 3.0],
            'outline button border on forest' => ['a-on-forest-label', 'a-forest', 3.0],
        ];
    }

    #[DataProvider('pairs')]
    public function testEveryPairMeetsWcagAa(string $foreground, string $background, float $minimum): void
    {
        $ratio = ContrastTest::ratio($this->color($foreground), $this->color($background));
        self::assertGreaterThanOrEqual($minimum, $ratio, sprintf('%s on %s is %.2f:1, needs %.1f:1', $foreground, $background, $ratio, $minimum));
    }

    public function testNoColourIsWrittenOutsideTheVariables(): void
    {
        $outside = (string) preg_replace('/:root\s*\{.*?\n\}/s', '', self::$css, 1);
        $outside = (string) preg_replace('~/\*.*?\*/~s', '', $outside);
        self::assertSame(0, preg_match('/#[0-9a-fA-F]{3,8}\b|\b(?:rgb|rgba|hsl|hsla)\(/', $outside, $m), 'a colour is written in a rule: ' . ($m[0] ?? ''));
        // Every var() used is defined.
        preg_match_all('/var\(--([a-z0-9-]+)\)/', $outside, $used);
        preg_match_all('/--([a-z0-9-]+):/', self::$css, $defined);
        self::assertSame([], array_values(array_diff(array_unique($used[1]), array_unique($defined[1]))));
    }

    public function testItReachesNothingOutsideTheSite(): void
    {
        self::assertStringNotContainsString('@import', self::$css);
        self::assertStringNotContainsString('url(', self::$css, 'no image, font or other file is loaded');
        self::assertStringNotContainsString('http', self::$css);
        self::assertStringNotContainsString('@font-face', self::$css);
    }

    public function testItStaysInsideTheBudget(): void
    {
        self::assertLessThan(self::MAX_BYTES, strlen(self::$css), 'admin.css is too heavy');
        $rules = substr_count((string) preg_replace('~/\*.*?\*/~s', '', self::$css), '{');
        self::assertLessThan(self::MAX_RULES, $rules, "admin.css has $rules rules");
    }

    public function testTouchTargetsFocusAndMotion(): void
    {
        self::assertMatchesRegularExpression('/--a-target:\s*2\.75rem/', self::$css, '44 px');
        foreach (['.button', '.a-nav a', '.a-tabs a', 'summary', '.field input', '.pagination a'] as $selector) {
            self::assertMatchesRegularExpression('/' . preg_quote($selector, '/') . ',?[^{]*\{[^}]*min-height:\s*var\(--a-target\)/s', self::$css, "$selector reaches 44 px");
        }
        self::assertStringContainsString(':focus-visible', self::$css);
        self::assertStringContainsString('prefers-reduced-motion: reduce', self::$css);
        preg_match_all('/([^{}]+)\{[^}]*outline:\s*none/', self::$css, $hidden);
        $selectors = array_unique(array_map('trim', $hidden[1]));
        sort($selectors);
        self::assertSame(['.a-login-card:focus', '.a-main:focus'], $selectors, 'only the programmatic focus target of the page (tabindex="-1") may hide its outline');
    }

    /** @return array<string, array{string}> */
    public static function components(): array
    {
        $names = ['.a-shell', '.a-side', '.a-nav', '.a-main', '.a-login-card', '.a-page-head', '.a-card', '.a-grid', '.a-tabs', '.a-why', '.a-example', '.a-empty', '.a-info',
            '.button', '.button-secondary', '.button-danger', '.button-small', '.decision-reject', '.alert', '.alert-error', '.alert-ok', '.notice', '.field', '.field-error', '.field-check',
            '.field-row', '.hint', '.filters', '.pagination', '.table-wrap', 'table.a-cards', '.badge', '.badge-new', '.badge-waiting', '.badge-confirmed', '.badge-rejected', '.badge-skipped',
            '.details', '.stats', '.calendar', '.cell-booking', '.cell-block', '.section-list', '.media-list', '.visually-hidden', '.skip-link'];
        return array_combine($names, array_map(static fn (string $n): array => [$n], $names));
    }

    #[DataProvider('components')]
    public function testTheComponentExists(string $selector): void
    {
        self::assertStringContainsString($selector, self::$css);
    }

    public function testTheOldAdminRulesAreNotLeftInThePublicStylesheet(): void
    {
        $public = (string) file_get_contents(__DIR__ . '/../../public/assets/css/site.css');
        foreach (['.admin-nav', '.stats', '.calendar', '.cell-booking', '.cell-block', '.badge', '.button-danger', '.decision-reject', '.media-list', '.section-list', '.filters', '.pagination', '.tag {', '.row-actions'] as $selector) {
            self::assertStringNotContainsString($selector, $public, "$selector belongs to admin.css");
        }
    }

    public function testNoAdminTemplateHasAScriptOrAnExternalAddress(): void
    {
        $dir = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../templates/admin', \FilesystemIterator::SKIP_DOTS));
        $files = 0;
        foreach ($dir as $file) {
            if (!str_ends_with((string) $file, '.php')) {
                continue;
            }
            $files++;
            $source = (string) file_get_contents((string) $file);
            self::assertStringNotContainsString('<script', $source, (string) $file);
            self::assertStringNotContainsString('style="', $source, "$file has an inline style: use a component of admin.css");
            self::assertSame(0, preg_match('~(?:src|href|action)="https?://~i', $source), "$file points to an external address");
        }
        self::assertGreaterThan(25, $files);
        self::assertSame(0, preg_match('/<script|https?:\/\//', (string) file_get_contents(__DIR__ . '/../../templates/admin/layout.php')));
    }
}
