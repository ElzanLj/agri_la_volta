<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Guardians that stay active for the whole roadmap: they fail when a later change breaks a rule
 * the project relies on. Each check also has a "deliberate violation" test, to prove it can fail.
 * The guardians of the templates come back with the theme; "no WordPress outside src/Wp" is in WordPressBoundaryTest.
 */
final class ArchitectureGuardTest extends TestCase
{
    /** The project root, without ".." so that relative paths can be cut from absolute ones. */
    private static function root(): string
    {
        return (string) realpath(__DIR__ . '/../..');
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

    public function testTheTextsOfTheSiteLoadNothingFromOtherSites(): void
    {
        foreach (glob(self::root() . '/content/*.php') ?: [] as $file) {
            self::assertSame([], $this->externalAddresses((string) file_get_contents($file)), basename($file));
        }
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
        foreach (['bin', 'content', 'migrations', 'src', 'templates', 'tests'] as $folder) {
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
