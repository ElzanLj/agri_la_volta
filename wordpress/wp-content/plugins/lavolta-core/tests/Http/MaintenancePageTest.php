<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use DOMDocument;
use LaVolta\Tests\Support\Http\HttpTestCase;

/**
 * dropins/maintenance.php, shown by WordPress while it updates itself. The files of WordPress are shared with the
 * development site: the ".maintenance" written here is in force only where the database is the one of the tests.
 */
final class MaintenancePageTest extends HttpTestCase
{
    private const INSTALLED = '/var/www/html/wp-content/maintenance.php';
    private const FLAG = '/var/www/html/.maintenance';

    private ?string $before = null;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertFileDoesNotExist(self::FLAG, 'an update is running');
        $this->before = is_file(self::INSTALLED) ? (string) file_get_contents(self::INSTALLED) : null;
        self::assertTrue(copy(dirname(__DIR__, 2) . '/dropins/maintenance.php', self::INSTALLED));
    }

    protected function tearDown(): void
    {
        @unlink(self::FLAG);
        $this->before === null ? @unlink(self::INSTALLED) : file_put_contents(self::INSTALLED, $this->before);
        parent::tearDown();
    }

    private function startMaintenance(): void
    {
        file_put_contents(self::FLAG, "<?php \$upgrading = getenv('WORDPRESS_DB_NAME') === 'agriturismo_wp_http_test' ? time() : 0;\n");
    }

    public function testVisitorsSeeThePageOfTheSiteInTheirLanguage(): void
    {
        $this->startMaintenance();

        foreach (['/' => ['it', 'Torniamo presto'], '/en/contact' => ['en', 'We will be back soon']] as $path => [$language, $heading]) {
            $response = $this->client()->get($path);

            self::assertSame(503, $response->status, $path);
            self::assertSame('120', $response->header('Retry-After'), $path);
            self::assertStringContainsString('no-store', $response->headerLine('Cache-Control'), $path);
            self::assertSame('noindex', $response->header('X-Robots-Tag'), $path);
            self::assertSame('nosniff', $response->header('X-Content-Type-Options'), $path);
            self::assertStringContainsString("default-src 'self'", (string) $response->header('Content-Security-Policy'), $path);

            $document = new DOMDocument();
            @$document->loadHTML('<?xml encoding="UTF-8">' . $response->body);
            self::assertSame($language, $document->documentElement->getAttribute('lang'), $path);
            self::assertSame(1, $document->getElementsByTagName('h1')->length, $path);
            self::assertSame($heading, $document->getElementsByTagName('h1')->item(0)->textContent, $path);
            self::assertSame(1, $document->getElementsByTagName('main')->length, $path);
        }
    }

    public function testAskedDirectlyItShowsNothing(): void
    {
        foreach (['/wp-content/maintenance.php', '/wp-content/plugins/lavolta-core/dropins/maintenance.php'] as $path) {
            self::assertStringNotContainsString('Torniamo presto', $this->client()->get($path)->body, $path);
        }
    }

    public function testSiteHealthSaysThatItIsInPlace(): void
    {
        $output = $this->wp('eval', 'echo LaVolta\Wp\ProductionHealth::result("maintenance")["status"];');
        self::assertStringEndsWith('good', trim($output));

        unlink(self::INSTALLED);
        $output = $this->wp('eval', 'echo LaVolta\Wp\ProductionHealth::result("maintenance")["status"];');
        self::assertStringEndsWith('recommended', trim($output));
    }
}
