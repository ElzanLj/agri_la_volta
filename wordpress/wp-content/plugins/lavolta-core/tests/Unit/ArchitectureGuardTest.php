<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Guardians that stay active for the whole roadmap: they fail when a later change breaks a rule
 * the project relies on. Each check also has a "deliberate violation" test, to prove it can fail.
 * "No WordPress outside src/Wp" is in WordPressBoundaryTest, "no data access in the theme" in ThemeBoundaryTest.
 */
final class ArchitectureGuardTest extends TestCase
{
    /** The project root, without ".." so that relative paths can be cut from absolute ones. */
    private static function root(): string
    {
        return (string) realpath(__DIR__ . '/../..');
    }

    // === Output escaping in the theme ===========================================

    private static function theme(): string
    {
        return (string) realpath(self::root() . '/../../themes/lavolta');
    }

    /** @return list<string> the PHP files of the theme, relative to its folder */
    private function themeFiles(): array
    {
        $files = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::theme(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen(self::theme()) + 1));
            }
        }
        sort($files);
        return $files;
    }

    /** Output that is safe without `e()`: values reviewed one by one. */
    private const SAFE_ECHO = [
        // helpers that escape (or build escaped markup) themselves
        '/^e\(/', '/^nl2br\(e\(/',
        // error message and ARIA attributes of a form field (src/Wp/Front/helpers.php): both escape what they print
        '/^field_error\(/', '/^invalid_attrs\(/',
        // href (and, for another site, target and rel) of a link written by the owner: escapes what it prints
        '/^link_attrs\(/',
        // a closure of _compare.php that escapes what it prints
        '/^\$cell\(/',
        // integers: heading level, counters
        '/^\(int\) \$[a-zA-Z_]+$/',
    ];

    /** Exceptions for one file only: none today. */
    private const SAFE_ECHO_BY_FILE = [];

    /**
     * Every `<?= expression ?>` that is not on the allowlist.
     *
     * @return list<string> "file: expression"
     */
    private function unsafeEchoes(string $file, string $source): array
    {
        preg_match_all('/<\?=\s*(.*?)\s*\?>/s', $source, $matches);
        $allowed = array_merge(self::SAFE_ECHO, self::SAFE_ECHO_BY_FILE[$file] ?? []);
        $bad = [];
        foreach ($matches[1] as $expression) {
            $expression = trim($expression);
            if ($this->isTernaryOfSafeValues($expression)) {
                continue;
            }
            foreach ($allowed as $pattern) {
                if (preg_match($pattern, $expression) === 1) {
                    continue 2;
                }
            }
            $bad[] = $file . ': ' . $expression;
        }
        return $bad;
    }

    /**
     * "condition ? A : B" where A and B can only be fixed text or escaped text: single-quoted literals,
     * `e(...)` calls, and their concatenations. Whatever the condition says, the output is safe.
     * Nested ternaries and anything else are not recognised (and so must be reviewed).
     */
    private function isTernaryOfSafeValues(string $expression): bool
    {
        $split = $this->splitTopLevel($expression, ['?', ':']);
        if ($split === null || count($split) !== 3) {
            return false;
        }
        foreach ([$split[1], $split[2]] as $branch) {
            $parts = $this->splitTopLevel(trim($branch), ['.']);
            if ($parts === null) {
                return false;
            }
            foreach ($parts as $part) {
                $part = trim($part);
                if (preg_match('/^\'(?:[^\'\\\\]|\\\\.)*\'$/s', $part) !== 1 && preg_match('/^e\(.*\)$/s', $part) !== 1) {
                    return false;
                }
            }
        }
        return true;
    }

    /**
     * Splits at the given single characters when they are outside quotes and brackets.
     *
     * @param list<string> $separators
     * @return list<string>|null the pieces, or null when quotes or brackets are not balanced
     */
    private function splitTopLevel(string $text, array $separators): ?array
    {
        $pieces = [];
        $current = '';
        $depth = 0;
        $quote = null;
        $length = strlen($text);
        for ($i = 0; $i < $length; $i++) {
            $char = $text[$i];
            if ($quote !== null) {
                $current .= $char;
                if ($char === '\\' && $i + 1 < $length) {
                    $current .= $text[++$i];
                } elseif ($char === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($char === "'" || $char === '"') {
                $quote = $char;
            } elseif (str_contains('([{', $char)) {
                $depth++;
            } elseif (str_contains(')]}', $char)) {
                $depth--;
            } elseif ($depth === 0 && in_array($char, $separators, true) && !($char === ':' && ($text[$i + 1] ?? '') === ':') && !($char === ':' && ($text[$i - 1] ?? '') === ':')) {
                // "??" and "?->" are not ternary separators
                if ($char === '?' && ($text[$i + 1] ?? '') === '?') {
                    $current .= '??';
                    $i++;
                    continue;
                }
                if ($char === '?' && ($text[$i + 1] ?? '') === '-') {
                    $current .= $char;
                    continue;
                }
                $pieces[] = $current;
                $current = '';
                continue;
            }
            $current .= $char;
        }
        $pieces[] = $current;
        return $quote === null && $depth === 0 ? $pieces : null;
    }

    public function testEveryOutputInTheThemeIsEscapedOrOnTheReviewedList(): void
    {
        $bad = [];
        $echoes = 0;
        foreach ($this->themeFiles() as $file) {
            $source = (string) file_get_contents(self::theme() . '/' . $file);
            $echoes += preg_match_all('/<\?=/', $source);
            array_push($bad, ...$this->unsafeEchoes($file, $source));
        }

        self::assertGreaterThan(150, $echoes, 'the scan must really read the outputs');
        self::assertSame([], $bad, "These outputs are not escaped with e() and are not on the reviewed list.\n"
            . 'Escape them, or review them and add a pattern to SAFE_ECHO with the reason.');
    }

    public function testTheOutputGuardianCatchesAnUnescapedValue(): void
    {
        $bad = $this->unsafeEchoes('x.php', '<p><?= $row[\'notes\'] ?></p><p><?= e($row[\'notes\']) ?></p><p><?= $_GET[\'q\'] ?></p><p><?= $icon ?></p>');

        self::assertSame(["x.php: \$row['notes']", "x.php: \$_GET['q']", 'x.php: $icon'], $bad);
    }

    public function testTheTernaryRuleAcceptsFixedValuesAndRefusesAnythingElse(): void
    {
        $bad = $this->unsafeEchoes('x.php', implode('', [
            "<?= \$a === 1 ? ' selected' : '' ?>",
            "<?= \$a ? e(\$b) : '' ?>",
            "<?= \$a ? ', ' . e(\$b) : '' ?>",
            "<?= \$a ? 'x' : \$b ?>",
            "<?= \$a ? \$b : 'x' ?>",
            "<?= \$a ? 'x' : (\$b ? 'y' : 'z') ?>",
            "<?= \$a ? 'x' . \$b : '' ?>",
            "<?= \$a ?? \$b ?>",
        ]));

        self::assertSame([
            "x.php: \$a ? 'x' : \$b",
            "x.php: \$a ? \$b : 'x'",
            "x.php: \$a ? 'x' : (\$b ? 'y' : 'z')",
            "x.php: \$a ? 'x' . \$b : ''",
            'x.php: $a ?? $b',
        ], $bad);
    }

    // === Functions that run commands or code ===================================

    private const DANGEROUS = ['exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'pcntl_exec', 'unserialize', 'create_function', 'assert'];

    /**
     * Calls of dangerous functions (not methods such as $pdo->exec()), eval and the backtick operator.
     *
     * @return list<string> "name (line N)"
     */
    private function dangerousCalls(string $source): array
    {
        $tokens = token_get_all($source);
        $found = [];
        $count = count($tokens);
        $insideBackticks = false;
        for ($i = 0; $i < $count; $i++) {
            $token = $tokens[$i];
            if ($token === '`') {
                if (!$insideBackticks) {
                    $found[] = 'backtick operator';
                }
                $insideBackticks = !$insideBackticks;
                continue;
            }
            if (!is_array($token)) {
                continue;
            }
            if ($token[0] === T_EVAL) {
                $found[] = 'eval (line ' . $token[2] . ')';
                continue;
            }
            if ($token[0] !== T_STRING || !in_array(strtolower($token[1]), self::DANGEROUS, true)) {
                continue;
            }
            $previous = $this->neighbour($tokens, $i, -1);
            $next = $this->neighbour($tokens, $i, 1);
            $isMethodOrDeclaration = is_array($previous) && in_array($previous[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW, T_CONST], true);
            if ($next === '(' && !$isMethodOrDeclaration) {
                $found[] = $token[1] . ' (line ' . $token[2] . ')';
            }
        }
        return $found;
    }

    /** @param list<array{int, string, int}|string> $tokens */
    private function neighbour(array $tokens, int $index, int $step): mixed
    {
        for ($i = $index + $step; isset($tokens[$i]); $i += $step) {
            if (is_array($tokens[$i]) && in_array($tokens[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                continue;
            }
            return $tokens[$i];
        }
        return null;
    }

    /** @return list<string> every PHP file of the plugin that runs on the server */
    private function codeFiles(): array
    {
        $files = [self::root() . '/bootstrap.php', self::root() . '/lavolta-core.php', self::root() . '/uninstall.php', self::root() . '/bin/send-queued-mail.php'];
        $files[] = self::root() . '/dropins/db-error.php';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::root() . '/src', \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        return $files;
    }

    public function testTheApplicationNeverRunsCommandsOrEvaluatesCode(): void
    {
        $files = $this->codeFiles();
        self::assertGreaterThan(80, count($files));

        $found = [];
        foreach ($files as $path) {
            foreach ($this->dangerousCalls((string) file_get_contents($path)) as $call) {
                $found[] = substr($path, strlen(self::root()) + 1) . ': ' . $call;
            }
        }

        self::assertSame([], $found, 'the plugin must not run commands, evaluate code or unserialize data');
    }

    public function testTheCodeGuardianCatchesEachKindOfViolationAndIgnoresMethodsAndText(): void
    {
        $violations = $this->dangerousCalls(<<<'PHP'
<?php
exec('ls');
shell_exec('ls');
system('ls');
passthru('ls');
proc_open('ls', [], $p);
popen('ls', 'r');
eval('1;');
unserialize($_POST['x']);
$out = `ls`;
PHP);
        self::assertCount(9, $violations, implode(', ', $violations));

        $fine = $this->dangerousCalls(<<<'PHP'
<?php
// exec('ls') in a comment, and "system(" in a string
$text = 'passthru(x) and eval(y)';
$pdo->exec('SET x');
$this->db->exec('SET y');
Foo::system();
function exec_something() {}
class A { public function exec() {} }
PHP);
        self::assertSame([], $fine);
    }

    // === No third-party address in the pages ====================================

    /** Addresses that are identifiers, not resources: XML/JSON-LD namespaces. */
    private const ALLOWED_ADDRESSES = ['http://www.w3.org/2000/svg', 'https://schema.org'];

    /** @return list<string> */
    private function externalAddresses(string $source): array
    {
        preg_match_all('#(?:https?:)?//[A-Za-z0-9][A-Za-z0-9.-]*\.[A-Za-z]{2,}[^\s"\'<>)]*#', $source, $m);
        return array_values(array_filter($m[0], static function (string $url): bool {
            foreach (self::ALLOWED_ADDRESSES as $allowed) {
                if (str_starts_with($url, $allowed)) {
                    return false;
                }
            }
            return true;
        }));
    }

    public function testTheTextsOfTheSiteAndTheThemeLoadNothingFromOtherSites(): void
    {
        foreach (glob(self::root() . '/content/*.php') ?: [] as $file) {
            self::assertSame([], $this->externalAddresses((string) file_get_contents($file)), basename($file));
        }
        $scanned = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::theme(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (in_array($file->getExtension(), ['php', 'css', 'svg', 'json'], true)) {
                $scanned++;
                // theme.json names its schema, read only by editors.
                $source = str_replace('https://schemas.wp.org/wp/6.6/theme.json', '', (string) file_get_contents($file->getPathname()));
                self::assertSame([], $this->externalAddresses($source), $file->getFilename());
            }
        }
        self::assertGreaterThan(30, $scanned);
    }

    public function testTheAddressGuardianCatchesExternalResourcesAndAcceptsNamespaces(): void
    {
        self::assertSame(
            ['https://cdn.example.com/x.js', '//fonts.example.org/a.css', 'http://tracker.example.net/p.gif'],
            $this->externalAddresses('<script src="https://cdn.example.com/x.js"></script><link href="//fonts.example.org/a.css"><img src=\'http://tracker.example.net/p.gif\'>'),
        );
        self::assertSame([], $this->externalAddresses('<svg xmlns="http://www.w3.org/2000/svg"></svg> {"@context": "https://schema.org"}'));
    }

    // === Folders that must never be served ======================================

    public function testEveryPrivateFolderHasADenialFileForApache22And24(): void
    {
        foreach (['bin', 'content', 'dropins', 'migrations', 'src', 'templates', 'tests'] as $folder) {
            $file = self::root() . "/$folder/.htaccess";
            self::assertFileExists($file, "$folder/ needs a denial .htaccess");
            $content = (string) file_get_contents($file);
            self::assertStringContainsString('Require all denied', $content, $folder);
            self::assertStringContainsString('Deny from all', $content, "$folder: fallback for servers without mod_authz_core");
        }
    }

    public function testThePrivateStorageIsDeniedToTheWeb(): void
    {
        $directory = sys_get_temp_dir() . '/lavolta-storage-test-' . bin2hex(random_bytes(5));
        $previous = \LaVolta\Support\Paths::storage();
        \LaVolta\Support\Paths::useStorage($directory);
        try {
            self::assertTrue(\LaVolta\Support\Paths::prepareStorage());
            self::assertStringContainsString('Require all denied', (string) file_get_contents($directory . '/.htaccess'));
            self::assertDirectoryExists($directory . '/logs');
        } finally {
            \LaVolta\Support\Paths::useStorage($previous);
            \LaVolta\Service\MediaService::removeDir($directory);
        }
    }

    public function testNoNodeComposerOrFrontendBuildIsNeededByThePlugin(): void
    {
        foreach (['composer.json', 'vendor', 'package.json', 'package-lock.json', 'yarn.lock', 'pnpm-lock.yaml', 'vite.config.js', 'webpack.config.js', 'node_modules'] as $name) {
            self::assertFileDoesNotExist(self::root() . '/' . $name, $name);
        }
    }
}
