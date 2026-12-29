<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The theme is presentation only: data comes from the plugin (ViewData), no script and no inline style reach
 * the pages (strict CSP), and text is escaped with e(), which also escapes entities already written.
 */
final class ThemeBoundaryTest extends TestCase
{
    private const FORBIDDEN = [
        'database' => '/\bPDO\b|\$wpdb\b|->(prepare|query|exec)\s*\(/',
        'services of the plugin' => '/Plugin::app\b|->db\s*\(|\b[A-Z][A-Za-z]*(Repository|Service)\b|LaVolta\\\\(Repository|Service|Database)\b/',
        'script' => '/<script\b|wp_enqueue_script\b|wp_add_inline_script|javascript:/i',
        'inline style' => '/<style\b|\sstyle\s*=|wp_add_inline_style/i',
        'event handler' => '/<[^>]*\son[a-z]+\s*=/i',
        'request data' => '/\$_(GET|POST|REQUEST|COOKIE)\b/',
        'WordPress escaping of text' => '/\besc_(html|attr)(__|_e|_x)?\s*\(/',
    ];

    /** @return list<string> what the source does that the theme must not */
    private function violations(string $source): array
    {
        $found = [];
        foreach (self::FORBIDDEN as $rule => $pattern) {
            if (preg_match($pattern, $source) === 1) {
                $found[] = $rule;
            }
        }
        return $found;
    }

    public function testTheThemeOnlyPresentsTheDataOfThePlugin(): void
    {
        $theme = dirname(__DIR__, 2) . '/../../themes/lavolta';
        $scanned = 0;
        $found = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($theme, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $scanned++;
            $source = (string) file_get_contents($file->getPathname());
            if ($file->getFilename() === 'functions.php') {
                // The one exception: the fallback shown when the plugin, and with it e(), is missing.
                $source = str_replace("esc_html__('Torniamo presto', 'lavolta')", '', $source);
            }
            if ($file->getFilename() === 'functions.php') {
                // The one script of the site, enqueued with WordPress: a file of the theme, deferred, without dependencies.
                $source = str_replace("wp_enqueue_script('lavolta', get_theme_file_uri('assets/site.js'), [], ", '', $source);
            }
            foreach ($this->violations($source) as $rule) {
                $found[] = $file->getFilename() . ': ' . $rule;
            }
        }

        self::assertGreaterThan(20, $scanned);
        self::assertSame([], $found);
    }

    /** What the guest writes about themselves must never end up in an address: neither in a GET form nor in a link. */
    public function testNoPersonalFieldIsSentOrLinkedThroughAnAddress(): void
    {
        $personal = '(first_name|last_name|email|phone|notes)';
        $theme = dirname(__DIR__, 2) . '/../../themes/lavolta';
        $getForms = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($theme, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $source = (string) file_get_contents($file->getPathname());
            preg_match_all('#<form\b[^\n]*method="get".*?</form>#s', $source, $forms);
            foreach ($forms[0] as $form) {
                $getForms++;
                // No personal name written in the form, and none built from a list of them.
                self::assertSame(0, preg_match('#name="' . $personal . '"|\'' . $personal . '\'#', $form), $file->getFilename());
            }
            self::assertSame(0, preg_match('#href="[^"]*[?&;]' . $personal . '=#', $source), $file->getFilename());
        }
        self::assertGreaterThanOrEqual(3, $getForms);
    }

    public function testTheGuardianCatchesEachKindOfViolation(): void
    {
        $bad = [
            'database' => '<?php global $wpdb;', 'services of the plugin' => '<?php new ApartmentRepository($x);',
            'script' => '<script src="a.js"></script>', 'inline style' => '<div style="color:red">',
            'event handler' => '<form onsubmit="return false">', 'request data' => '<?php $q = $_GET["q"];',
            'WordPress escaping of text' => '<?= esc_html($name) ?>',
        ];
        foreach ($bad as $rule => $source) {
            self::assertContains($rule, $this->violations($source), $source);
        }
        self::assertSame([], $this->violations('<a href="<?= e($url) ?>" rel="noopener">one</a>'));
    }
}
