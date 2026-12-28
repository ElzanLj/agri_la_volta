<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\MediaHttpTestCase;

/** The public folder of the photographs never runs or lists anything. */
final class UploadsHtaccessTest extends MediaHttpTestCase
{
    private const FILE = self::PUBLIC_DIR . '/.htaccess';

    public function testTheFileIsWrittenAtInstallationAndIsCompatibleWithPhpFpm(): void
    {
        $htaccess = (string) file_get_contents(self::FILE);

        self::assertStringNotContainsString('php_flag', $htaccess);
        self::assertStringNotContainsString('php_admin_flag', $htaccess);
        self::assertStringNotContainsString('php_value', $htaccess);
        self::assertStringContainsString('Options -ExecCGI -Indexes', $htaccess);
        self::assertMatchesRegularExpression('/<FilesMatch "[^"]*php\\\\d\?[^"]*phtml[^"]*phar[^"]*cgi[^"]*svg[^"]*">/', $htaccess);
        self::assertStringContainsString('Require all denied', $htaccess);
        self::assertStringContainsString('Deny from all', $htaccess, 'the fallback for old Apache');
    }

    public function testApacheDoesNotRunOrListWhatIsPutInTheFolder(): void
    {
        $directory = self::PUBLIC_DIR . '/zz';
        @mkdir($directory, 0755, true);
        $refused = ['evil.php', 'evil.phtml', 'evil.php5', 'evil.phar', 'evil.PHP', 'evil.php.jpg', 'evil.svg', 'evil.html'];
        try {
            foreach ($refused as $name) {
                file_put_contents($directory . '/' . $name, '<?php echo "EXECUTED-" . "MARKER";');
            }
            file_put_contents($directory . '/ok.jpg', 'image');

            foreach ($refused as $name) {
                $response = $this->client()->get(self::PUBLIC_URL . '/zz/' . $name);
                self::assertSame(403, $response->status, "$name must be refused");
                self::assertStringNotContainsString('EXECUTED', $response->body);
            }
            self::assertSame(200, $this->client()->get(self::PUBLIC_URL . '/zz/ok.jpg')->status, 'images are served');
            foreach (['/zz/', '/'] as $folder) {
                $listing = $this->client()->get(self::PUBLIC_URL . $folder);
                self::assertNotSame(200, $listing->status, "no directory listing at $folder");
                self::assertStringNotContainsString('ok.jpg', $listing->body);
            }
        } finally {
            foreach ([...$refused, 'ok.jpg'] as $name) {
                @unlink($directory . '/' . $name);
            }
            @rmdir($directory);
        }
    }

    public function testSiteHealthAndDoctorReportAChangedFileAndMigrateWritesItAgain(): void
    {
        $original = (string) file_get_contents(self::FILE);
        try {
            file_put_contents(self::FILE, "# emptied\n");

            [$code, $output] = $this->wpResult('lavolta', 'doctor');
            self::assertSame(1, $code, $output);
            self::assertStringContainsString('.htaccess che protegge uploads/lavolta', $output);

            unlink(self::FILE);
            $this->wp('lavolta', 'migrate');
            clearstatcache();
            self::assertStringEqualsFile(self::FILE, $original);
            [$code, $output] = $this->wpResult('lavolta', 'doctor');
            self::assertSame(0, $code, $output);
        } finally {
            file_put_contents(self::FILE, $original);
        }
    }
}
