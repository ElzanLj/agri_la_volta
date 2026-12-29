<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use LaVolta\Config;
use LaVolta\Http\SecurityHeaders;
use LaVolta\Site\Contacts;
use LaVolta\Site\SettingsCache;
use LaVolta\Site\SiteSettings;
use LaVolta\Site\UnavailablePage;
use LaVolta\Support\Paths;
use PHPUnit\Framework\TestCase;

/** The answer given while WordPress has no database (dropins/db-error.php), and the security headers. */
final class UnavailablePageTest extends TestCase
{
    private string $previous = '';
    private string $storage = '';

    protected function setUp(): void
    {
        $this->previous = Paths::storage();
        $this->storage = sys_get_temp_dir() . '/lavolta-503-' . bin2hex(random_bytes(5));
        Paths::useStorage($this->storage);
    }

    protected function tearDown(): void
    {
        SettingsCache::delete();
        @rmdir($this->storage . '/cache');
        @rmdir($this->storage);
        Paths::useStorage($this->previous);
    }

    public function testTheLanguageComesFromThePathAlsoInASubfolder(): void
    {
        foreach ([
            ['/', '/index.php', 'it'], ['/contatti?x=/en', '/index.php', 'it'], ['/english', '/index.php', 'it'],
            ['/en', '/index.php', 'en'], ['/en/contact?a=1', '/index.php', 'en'], ['/sito/en/apartments', '/sito/index.php', 'en'],
            ['/sito/appartamenti', '/sito/index.php', 'it'], ['/wp-admin/index.php', '/wp-admin/index.php', 'it'],
        ] as [$uri, $script, $expected]) {
            self::assertSame($expected, UnavailablePage::locale($uri, $script), $uri);
        }
    }

    public function testTheHeadersSayToComeBackAndKeepNothing(): void
    {
        $headers = UnavailablePage::headers(new Config([]), false);

        self::assertSame('120', $headers['Retry-After']);
        self::assertStringContainsString('no-store', $headers['Cache-Control']);
        self::assertSame('noindex', $headers['X-Robots-Tag']);
        self::assertSame('text/html; charset=UTF-8', $headers['Content-Type']);
        preg_match('#<style>(.*)</style>#s', UnavailablePage::html('it', Contacts::fromConfig(new Config([]))), $style);
        $hash = "'sha256-" . base64_encode(hash('sha256', $style[1], true)) . "'";
        self::assertSame(str_replace("style-src 'self'", "style-src 'self' $hash", SecurityHeaders::CSP), $headers['Content-Security-Policy'], 'only that style');
        self::assertSame('DENY', $headers['X-Frame-Options']);
        self::assertSame('nosniff', $headers['X-Content-Type-Options']);
    }

    public function testThePageShowsTheContactsOfTheCacheInItsLanguageAsText(): void
    {
        SettingsCache::write(SiteSettings::fromArray([
            'phone_landline' => '+39 0524 111111', 'phone_mobile' => '<b>cell</b>', 'email' => 'info@example.test',
        ])->toArray());

        $it = UnavailablePage::html('it', UnavailablePage::contacts(new Config([]), 'it'));
        self::assertStringContainsString('<html lang="it">', $it);
        self::assertStringContainsString('<h1>Torniamo presto</h1>', $it);
        self::assertStringContainsString('<meta name="robots" content="noindex">', $it);
        self::assertStringContainsString('<a href="tel:+390524111111">+39 0524 111111</a>', $it);
        self::assertStringContainsString('<a href="mailto:info@example.test">info@example.test</a>', $it);
        self::assertStringContainsString('&lt;b&gt;cell&lt;/b&gt;', $it);
        self::assertStringNotContainsString('<b>', $it);
        self::assertStringNotContainsString('<script', $it);

        $en = UnavailablePage::html('en', UnavailablePage::contacts(new Config([]), 'en'));
        self::assertStringContainsString('<html lang="en">', $en);
        self::assertStringContainsString('<h1>We will be back soon</h1>', $en);
        self::assertStringContainsString('+39 0524 111111', $en);
    }

    public function testWithoutContactsNoListIsShown(): void
    {
        $html = UnavailablePage::html('it', Contacts::fromConfig(new Config([])));

        self::assertStringContainsString('<h1>Torniamo presto</h1>', $html);
        self::assertStringNotContainsString('<ul>', $html);
        self::assertStringNotContainsString('tel:', $html);
    }

    public function testTheDropInFailsOnTheCommandLineInsteadOfPrintingAPage(): void
    {
        $dropin = dirname(__DIR__, 2) . '/dropins/db-error.php';
        $code = 'define("ABSPATH", "/tmp/"); define("WP_CONTENT_DIR", "/tmp"); require ' . var_export($dropin, true) . '; echo "not here";';
        $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $out = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);

        self::assertSame(1, proc_close($process));
        self::assertSame('', $out);
        self::assertSame("Database non raggiungibile.\n", $error);
    }

    public function testThePublicPolicyAllowsNoScriptAndNoOtherSite(): void
    {
        self::assertSame(
            "default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; font-src 'self'; "
                . "frame-ancestors 'none'; form-action 'self'; base-uri 'self'; object-src 'none'",
            SecurityHeaders::CSP,
        );
        self::assertStringNotContainsString("'unsafe-inline'", SecurityHeaders::CSP);
        self::assertStringNotContainsString("'unsafe-eval'", SecurityHeaders::CSP);
    }

    public function testStrictTransportSecurityOnlyOverHttpsAndWhenConfigured(): void
    {
        $age = static fn (array $values, bool $https): ?string => SecurityHeaders::all(new Config($values), $https)['Strict-Transport-Security'] ?? null;

        self::assertNull($age([], true), 'nothing configured');
        self::assertNull($age(['LAVOLTA_HSTS_MAX_AGE' => '600'], false), 'never over plain HTTP');
        self::assertNull($age(['LAVOLTA_HSTS_MAX_AGE' => '0'], true));
        self::assertSame('max-age=600', $age(['LAVOLTA_HSTS_MAX_AGE' => '600'], true), 'no includeSubDomains, no preload');
    }
}
