<?php

declare(strict_types=1);

namespace LaVolta\Tests\Http;

use LaVolta\Tests\Support\Http\HttpTestCase;

/** What "wp lavolta doctor" and Site Health say about the public site. */
final class SiteChecksTest extends HttpTestCase
{
    protected function tearDown(): void
    {
        $this->db->exec("UPDATE {{_}}options SET option_value = '1' WHERE option_name = 'blog_public'");
        $this->db->exec("UPDATE {{_}}options SET option_value = 'page' WHERE option_name = 'show_on_front'");
        parent::tearDown();
    }

    /** @return array{int, string} exit code and output */
    private function doctor(): array
    {
        $process = proc_open(['wp', '--path=/var/www/html', 'lavolta', 'doctor'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        return [proc_close($process), $output];
    }

    public function testAPreparedSiteHasNothingToReport(): void
    {
        [$code, $output] = $this->doctor();

        self::assertSame(0, $code, $output);
        self::assertStringNotContainsString('Warning', $output);
    }

    public function testAHiddenSiteIsAWarningAndAWrongHomePageAProblem(): void
    {
        $this->db->exec("UPDATE {{_}}options SET option_value = '0' WHERE option_name = 'blog_public'");
        [$code, $output] = $this->doctor();
        self::assertSame(0, $code, $output);
        self::assertStringContainsString('non indicizzarlo', $output);

        $this->db->exec("UPDATE {{_}}options SET option_value = 'posts' WHERE option_name = 'show_on_front'");
        [$code, $output] = $this->doctor();
        self::assertSame(1, $code, $output);
        self::assertStringContainsString('wp lavolta pages install', $output);
    }

    public function testSiteHealthHasEveryCheckOfThePublicSite(): void
    {
        $output = $this->wp('eval', 'require_once ABSPATH . "wp-admin/includes/admin.php";
            foreach (apply_filters("site_status_tests", ["direct" => [], "async" => []])["direct"] as $name => $test) {
                if (str_starts_with($name, "lavolta_") && is_callable($test["test"])) {
                    $result = call_user_func($test["test"]);
                    echo $result["test"], "=", $result["status"], " ";
                }
            }');

        foreach (['uploads', 'permalinks', 'pages', 'theme', 'dropin', 'indexing'] as $name) {
            self::assertStringContainsString("lavolta_$name=good", $output);
        }
    }

    public function testTheDropInOfTheSiteIsTheOneOfThePluginAndAnswersNothingWhenAskedDirectly(): void
    {
        self::assertFileEquals(dirname(__DIR__, 2) . '/dropins/db-error.php', '/var/www/html/wp-content/db-error.php');
        foreach (['/wp-content/db-error.php', '/wp-content/plugins/lavolta-core/dropins/db-error.php'] as $path) {
            $response = $this->client()->get($path);
            self::assertStringNotContainsString('Torniamo presto', $response->body, $path);
            self::assertStringNotContainsString('<html', $response->status === 200 ? $response->body : '', $path);
        }
    }
}
