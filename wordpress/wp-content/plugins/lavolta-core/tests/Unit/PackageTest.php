<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * The ZIP that goes to the hosting, made as docs/WORDPRESS_INSTALLAZIONE.md says (git archive of the plugin or
 * theme folder): no tests, no local data, no tools. A throw-away repository in the temporary folder, so that the
 * files of the working copy are what is checked.
 */
final class PackageTest extends TestCase
{
    public function testThePluginPackageLeavesOutTestsAndLocalData(): void
    {
        $files = $this->package(dirname(__DIR__, 2));

        foreach (['lavolta-core.php', 'uninstall.php', 'dropins/db-error.php', 'dropins/maintenance.php', 'bin/send-queued-mail.php', 'src/.htaccess', 'migrations/CHECKSUMS'] as $needed) {
            self::assertContains($needed, $files);
        }
        foreach ($files as $file) {
            self::assertDoesNotMatchRegularExpression('#^(tests|storage|vendor)/|(^|/)phpunit[^/]*\.xml$|(^|/)\.(dev|env|git)#', $file);
        }
    }

    public function testTheThemePackageHasTheThemeOnly(): void
    {
        $files = $this->package(dirname(__DIR__, 4) . '/themes/lavolta');

        self::assertContains('style.css', $files);
        self::assertContains('functions.php', $files);
        foreach ($files as $file) {
            self::assertDoesNotMatchRegularExpression('#^(tests|storage|vendor|node_modules)/|(^|/)\.(dev|env|git)#', $file);
        }
    }

    /** @return list<string> the files of the archive of a folder */
    private function package(string $folder): array
    {
        $repository = sys_get_temp_dir() . '/lv-package-' . bin2hex(random_bytes(4));
        $copy = $repository . '/folder';
        mkdir($copy, 0700, true);
        try {
            $this->copy($folder, $copy);
            $git = 'git -C ' . escapeshellarg($repository) . ' -c user.name=test -c user.email=test@example.test -c core.autocrlf=false -c core.hooksPath=/dev/null ';
            $this->shell($git . 'init -q');
            $this->shell($git . 'add -A -f folder');
            $this->shell($git . 'commit -q -m package');
            $this->shell($git . 'archive --format=tar -o package.tar HEAD:folder');
            $listed = $this->shell('tar -tf ' . escapeshellarg($repository . '/package.tar'));
            return array_values(array_filter($listed, static fn (string $line): bool => !str_ends_with($line, '/')));
        } finally {
            $this->shell('rm -rf ' . escapeshellarg($repository));
        }
    }

    private function copy(string $from, string $to): void
    {
        foreach (array_diff((array) scandir($from), ['.', '..']) as $name) {
            if (is_dir("$from/$name")) {
                mkdir("$to/$name");
                $this->copy("$from/$name", "$to/$name");
            } else {
                copy("$from/$name", "$to/$name");
            }
        }
    }

    /** @return list<string> */
    private function shell(string $command): array
    {
        exec($command . ' 2>&1', $output, $code);
        self::assertSame(0, $code, implode("\n", $output));
        return $output;
    }
}
