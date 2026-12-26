<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Only src/Wp/ may use WordPress (AGENTS.md): no hook can then run inside a transaction of the booking logic,
 * and the logic stays testable without WordPress.
 */
final class WordPressBoundaryTest extends TestCase
{
    private const FUNCTIONS = '/^(do_action|apply_filters|add_action|add_filter|remove_action|remove_filter|wp_\w+|get_option|add_option|update_option|delete_option|(get|set|delete)_transient|esc_\w+|sanitize_\w+|__|_e|_x|_n|current_user_can|check_admin_referer|is_admin|add_query_arg|home_url|admin_url|plugins?_(url|dir_path|dir_url|basename)|register_\w+_hook)$/i';
    private const CLASSES = '/^\\\\?(wpdb|WP_\w+(\\\\\w+)*)$/';

    /** @return list<string> "name (line N)" */
    private function wordPressUses(string $source): array
    {
        $tokens = array_values(array_filter(
            \PhpToken::tokenize($source),
            static fn (\PhpToken $t): bool => !$t->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]),
        ));
        $found = [];
        foreach ($tokens as $i => $token) {
            $previous = $tokens[$i - 1] ?? null;
            $next = $tokens[$i + 1] ?? null;
            $isCall = $next?->text === '(' && !$previous?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW]);
            if (($token->is([T_STRING, T_NAME_FULLY_QUALIFIED]) && $isCall && preg_match(self::FUNCTIONS, ltrim($token->text, '\\')) === 1)
                || ($token->is([T_STRING, T_NAME_FULLY_QUALIFIED, T_NAME_QUALIFIED]) && preg_match(self::CLASSES, $token->text) === 1)
                || ($token->is(T_VARIABLE) && preg_match('/^\$(wpdb|wp|wp_\w+)$/', $token->text) === 1)) {
                $found[] = $token->text . ' (line ' . $token->line . ')';
            }
        }
        return $found;
    }

    public function testNothingOutsideSrcWpUsesWordPress(): void
    {
        $src = dirname(__DIR__, 2) . '/src';
        $found = [];
        $scanned = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', substr($file->getPathname(), strlen($src) + 1));
            if ($file->getExtension() !== 'php' || str_starts_with($path, 'Wp/')) {
                continue;
            }
            $scanned++;
            foreach ($this->wordPressUses((string) file_get_contents($file->getPathname())) as $use) {
                $found[] = $path . ': ' . $use;
            }
        }

        self::assertGreaterThan(80, $scanned);
        self::assertSame([], $found);
    }

    public function testTheGuardianCatchesEachKindOfUseAndIgnoresMethodsAndText(): void
    {
        $bad = $this->wordPressUses(<<<'PHP'
<?php
do_action('x');
apply_filters('x', 1);
\add_action('init', 'f');
wp_mail('a', 'b', 'c');
get_option('x');
update_option('x', 1);
echo esc_html($x);
echo __('Testo', 'lavolta');
_e('Testo', 'lavolta');
global $wpdb;
new WP_Error();
\WP_CLI::log('x');
PHP);
        self::assertCount(12, $bad, implode(', ', $bad));

        self::assertSame([], $this->wordPressUses(<<<'PHP'
<?php
// do_action('x') in a comment
$text = 'get_option($wpdb)';
$this->get_option('x');
Foo::wp_mail();
function wp_like_name() {}
register_shutdown_function(static fn () => null);
PHP));
    }
}
