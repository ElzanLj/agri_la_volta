<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The stylesheet of the plugin's pages (assets/admin.css) is self-contained, uses only its variables for colour, meets
 * WCAG 2.2 AA on every pair it defines, stays inside a size budget, reaches nothing outside the site and styles nothing
 * outside .lavolta-admin. Ported from tests/Unit/AdminStyleTest.php of the old site (prompt 22b).
 */
final class AdminStyleTest extends TestCase
{
    private const CSS = __DIR__ . '/../../assets/admin.css';
    /** Budget: weight and number of rules (bytes raised from 24 000 for the calendar of fase WP 9, see DECISIONS). */
    private const MAX_BYTES = 32_000;
    private const MAX_RULES = 260;

    /** @var array<string, string> */
    private static array $colors = [];
    private static string $css = '';

    public static function setUpBeforeClass(): void
    {
        self::$css = str_replace("\r\n", "\n", (string) file_get_contents(self::CSS));
        preg_match('/^\.lavolta-admin\s*\{(.*?)\n\}/ms', self::$css, $root);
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
            // Calendar (fase WP 9): bars, weekends, today.
            'calendar: booking bar' => ['a-booking-fg', 'a-booking-bg', 4.5],
            'calendar: closed dates on the dark stripe' => ['a-off-fg', 'a-hatch-1', 4.5],
            'calendar: closed dates on the light stripe' => ['a-off-fg', 'a-hatch-2', 4.5],
            'calendar: day initials on a weekend' => ['a-muted', 'a-weekend-bg', 4.5],
            'calendar: day numbers on a weekend' => ['a-text', 'a-weekend-bg', 4.5],
            'calendar: today on a weekday' => ['a-today', 'a-surface', 4.5],
            'calendar: today on a weekend' => ['a-today', 'a-weekend-bg', 4.5],
            'calendar: arrival chosen' => ['a-surface', 'a-ochre', 4.5],
            'calendar: links on the chosen nights' => ['a-link', 'a-new-bg', 4.5],
            // Lists and «Oggi» (block B): a row under the pointer.
            'text on a hovered row' => ['a-text', 'a-head-bg', 4.5],
            'muted text on a hovered row' => ['a-muted', 'a-head-bg', 4.5],
            'links on a hovered row' => ['a-link', 'a-head-bg', 4.5],
            'status: expired' => ['a-no-fg', 'a-no-bg', 4.5],
            'border of the expired label' => ['a-danger', 'a-no-bg', 3.0],
            // Non-text elements (WCAG 1.4.11): 3:1.
            'calendar: request border on cards' => ['a-request-border', 'a-surface', 3.0],
            'calendar: request border on its fill' => ['a-request-border', 'a-wait-bg', 3.0],
            'calendar: booking bar on cards' => ['a-booking-bg', 'a-surface', 3.0],
            'calendar: chosen nights on cards' => ['a-ochre', 'a-surface', 3.0],
            'calendar: mark of today on a weekend' => ['a-today', 'a-weekend-bg', 3.0],
            'calendar: border of the closed dates' => ['a-control', 'a-surface', 3.0],
            'field border on cards' => ['a-control', 'a-surface', 3.0],
            'invalid field border on cards' => ['a-danger', 'a-surface', 3.0],
            'focus outline on page' => ['a-focus', 'a-bg', 3.0],
            'focus outline on cards' => ['a-focus', 'a-surface', 3.0],
        ];
    }

    private static function ratio(string $a, string $b): float
    {
        $luminance = static function (string $hex): float {
            $hex = ltrim($hex, '#');
            if (strlen($hex) === 3) {
                $hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
            }
            $c = array_map(static function (string $channel): float {
                $v = hexdec($channel) / 255;
                return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
            }, str_split($hex, 2));
            return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
        };
        return (max($luminance($a), $luminance($b)) + 0.05) / (min($luminance($a), $luminance($b)) + 0.05);
    }

    #[DataProvider('pairs')]
    public function testEveryPairMeetsWcagAa(string $foreground, string $background, float $minimum): void
    {
        $ratio = self::ratio($this->color($foreground), $this->color($background));
        self::assertGreaterThanOrEqual($minimum, $ratio, sprintf('%s on %s is %.2f:1, needs %.1f:1', $foreground, $background, $ratio, $minimum));
    }

    public function testNoColourIsWrittenOutsideTheVariables(): void
    {
        $outside = (string) preg_replace('/^\.lavolta-admin\s*\{.*?\n\}/ms', '', self::$css, 1);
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
        foreach (['.button', '.a-tabs a', 'summary', '.field input', '.pagination a'] as $selector) {
            self::assertMatchesRegularExpression('/' . preg_quote($selector, '/') . ',?[^{]*\{[^}]*min-height:\s*var\(--a-target\)/s', self::$css, "$selector reaches 44 px");
        }
        self::assertStringContainsString(':focus-visible', self::$css);
        self::assertStringContainsString('prefers-reduced-motion: reduce', self::$css);
        self::assertDoesNotMatchRegularExpression('/outline:\s*none/', self::$css, 'no outline is hidden');
    }

    /** @return array<string, array{string}> */
    public static function components(): array
    {
        $names = ['.a-page-head', '.a-card', '.a-grid', '.a-tabs', '.a-why', '.a-example', '.a-empty', '.a-info',
            '.button', '.button-secondary', '.button-danger', '.button-small', '.decision-reject', '.alert', '.alert-error', '.alert-ok', '.lv-notice', '.field', '.field-error', '.field-check',
            '.button', '.button-secondary', '.button-danger', '.button-small', '.decision-reject', '.alert', '.alert-error', '.alert-ok', '.notice', '.field', '.field-error', '.field-check',
            '.field-row', '.hint', '.filters', '.pagination', '.table-wrap', 'table.a-cards', '.badge', '.badge-new', '.badge-waiting', '.badge-confirmed', '.badge-rejected', '.badge-skipped',
            '.details', '.lv-row-actions', '.calendar', '.section-list', '.media-list', '.visually-hidden',
            '.cal-legend', '.cal-swatch', '.cal-bar', '.cal-booking', '.cal-closed', '.cal-request', '.cal-cont-start', '.cal-cont-end', '.cal-lane',
            '.cal-we', '.cal-today', '.cal-past', '.cal-sel-start', '.cal-sel-end', '.cal-selected', '.cal-choice-box', '.cal-departures',
            '.cal-agenda', '.cal-agenda-list', '.cal-wide', '.cal-narrow-only',
            // Oggi and the lists (fase WP 9, block B).
            '.a-row-link', '.a-rows', '.a-sub', '.a-count', '.a-more', '.a-active', '.badge-expired', '.a-today', '.a-today-list', '.a-contact', '.a-figures', '.cal-tools',
            // Clear forms (fase WP 9, block D).
            '.a-opt', '.a-toc', '.a-section', '.a-savebar'];
        return array_combine($names, array_map(static fn (string $n): array => [$n], $names));
    }

    #[DataProvider('components')]
    public function testTheComponentExists(string $selector): void
    {
        self::assertStringContainsString($selector, self::$css);
    }

    public function testEveryRuleStaysInsideThePagesOfThePlugin(): void
    {
        $css = (string) preg_replace('~/\*.*?\*/~s', '', self::$css);
        $css = (string) preg_replace('/@media[^{]*\{/', '', $css);
        preg_match_all('/([^{}]+)\{/', $css, $rules);
        $outside = [];
        foreach ($rules[1] as $group) {
            foreach (explode(',', $group) as $selector) {
                if (!str_starts_with(trim($selector), '.lavolta-admin')) {
                    $outside[] = trim($selector);
                }
            }
        }
        self::assertSame([], $outside);
        // WordPress moves every div.notice to the top of the page and hides .row-actions.
        self::assertDoesNotMatchRegularExpression('/\.(notice|row-actions)\b(?![\w-])/', str_replace(['.lv-notice', '.lv-row-actions'], '', $css));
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
        self::assertGreaterThanOrEqual(3, $files);
    }
}
