<?php

declare(strict_types=1);

namespace LaVolta\Tests\Unit;

use LaVolta\Config;
use LaVolta\Http\ClientAddress;
use LaVolta\Support\DeferredWork;
use LaVolta\Support\Logger;
use PHPUnit\Framework\TestCase;

/** Small hardening fixes of phase 15: APP_ENV, logs, deferred work, client address. (Request input: see the HTTP tests.) */
final class HardeningUnitTest extends TestCase
{
    private ?string $savedEnv = null;

    protected function setUp(): void
    {
        $saved = getenv('APP_ENV');
        $this->savedEnv = $saved === false ? null : $saved;
        putenv('APP_ENV'); // the test runner sets it: only the values given to Config count here
    }

    protected function tearDown(): void
    {
        $this->savedEnv === null ? putenv('APP_ENV') : putenv('APP_ENV=' . $this->savedEnv);
        DeferredWork::reset();
    }

    // === APP_ENV ===============================================================

    /** @return array<string, array{string}> */
    public static function notProductionValues(): array
    {
        return ['development' => ['development'], 'testing' => ['testing']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('notProductionValues')]
    public function testOnlyTheExactAllowedValuesAreNotProduction(string $value): void
    {
        $config = new Config(['APP_ENV' => $value]);

        self::assertFalse($config->isProduction());
        self::assertSame($value, $config->environment());
        self::assertTrue($config->environmentIsRecognised());
    }

    /** @return array<string, array{string}> */
    public static function productionValues(): array
    {
        return [
            'production' => ['production'],
            'typo' => ['prod'],
            'upper case' => ['PRODUCTION'],
            'upper case development' => ['Development'],
            'leading space' => [' production'],
            'space after dev' => ['development '],
            'staging' => ['staging'],
            'local' => ['local'],
            'digit' => ['0'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('productionValues')]
    public function testAnythingElseIsProductionSoProtectionsStayOn(string $value): void
    {
        $config = new Config(['APP_ENV' => $value, 'APP_DEBUG' => 'true']);

        self::assertTrue($config->isProduction(), json_encode($value));
        self::assertSame('production', $config->environment());
        self::assertFalse($config->isDebug(), 'debug output is never enabled in production');
    }

    public function testAnUnsetOrEmptyEnvironmentIsProduction(): void
    {
        foreach ([new Config([]), new Config(['APP_ENV' => ''])] as $config) {
            self::assertTrue($config->isProduction());
            self::assertTrue($config->environmentIsRecognised(), 'nothing set is not a mistake');
        }
    }

    public function testAMistypedEnvironmentIsReportedAsUnrecognised(): void
    {
        self::assertFalse((new Config(['APP_ENV' => 'prod']))->environmentIsRecognised());
        self::assertFalse((new Config(['APP_ENV' => 'PRODUCTION']))->environmentIsRecognised());
        self::assertTrue((new Config(['APP_ENV' => 'production']))->environmentIsRecognised());
    }

    // === Where the values come from ============================================

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess] // constants cannot be undefined again
    public function testAConstantWinsOverTheEnvironmentWhichWinsOverTheFile(): void
    {
        $config = new Config(['APP_ENV' => 'testing', 'SMTP_HOST' => 'file.example.test', 'DB_NAME' => 'from_file']);
        self::assertSame('file.example.test', $config->string('SMTP_HOST'));

        putenv('SMTP_HOST=env.example.test');
        self::assertSame('env.example.test', $config->string('SMTP_HOST'));

        define('LAVOLTA_SMTP_HOST', 'constant.example.test');
        define('LAVOLTA_ENV', 'development');
        define('LAVOLTA_TIMEZONE', 'Europe/Paris');
        define('DB_NAME', 'from_wp_config');

        self::assertSame('constant.example.test', $config->string('SMTP_HOST'));
        self::assertSame('development', $config->environment(), 'APP_ENV is LAVOLTA_ENV as a constant');
        self::assertSame('Europe/Paris', $config->string('LAVOLTA_TIMEZONE'));
        self::assertSame('from_wp_config', $config->string('DB_NAME'), 'the WordPress constant, so the derived secret is not guessable');
        putenv('SMTP_HOST');
    }

    #[\PHPUnit\Framework\Attributes\RunInSeparateProcess] // defines a WordPress constant
    public function testInWordPressTheStorageIsOutsideThePluginAsSoonAsTheCodeIsLoaded(): void
    {
        define('WP_CONTENT_DIR', sys_get_temp_dir() . '/wp-content-test');
        require dirname(__DIR__, 2) . '/bootstrap.php';

        self::assertSame(WP_CONTENT_DIR . '/lavolta-storage', \LaVolta\Support\Paths::storage());
    }

    // === Logs ===================================================================

    private function logDir(): string
    {
        $dir = sys_get_temp_dir() . '/lavolta-logger-test-' . bin2hex(random_bytes(5));
        mkdir($dir);
        register_shutdown_function(static function () use ($dir): void {
            foreach (glob($dir . '/*') ?: [] as $file) {
                @unlink($file);
            }
            @rmdir($dir);
        });
        return $dir;
    }

    private function logContents(string $dir): string
    {
        return implode("\n", array_map(static fn (string $f): string => (string) file_get_contents($f), glob($dir . '/*.log') ?: []));
    }

    public function testADatabaseExceptionIsLoggedWithSqlstateAndCodeOnly(): void
    {
        $dir = $this->logDir();
        $e = new \PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'mario.rossi@example.test' for key 'uq_x'; connection to db.internal.example with user app_user");
        $e->errorInfo = ['23000', 1062, "Duplicate entry 'mario.rossi@example.test' for key 'uq_x'"];

        (new Logger($dir))->error('Unhandled exception', ['exception' => $e, 'path' => '/x']);

        $log = $this->logContents($dir);
        self::assertStringContainsString('PDOException: SQLSTATE 23000, driver code 1062', $log);
        self::assertStringNotContainsString('mario.rossi', $log);
        self::assertStringNotContainsString('example.test', $log);
        self::assertStringNotContainsString('db.internal', $log);
        self::assertStringNotContainsString('app_user', $log);
        self::assertStringNotContainsString('Duplicate entry', $log);
    }

    public function testADatabaseExceptionWithoutErrorInfoStillLogsNoMessage(): void
    {
        $dir = $this->logDir();

        (new Logger($dir))->error('x', ['exception' => new \PDOException('could not connect to secret-host as secret-user', 2002)]);

        $log = $this->logContents($dir);
        self::assertStringContainsString('PDOException: SQLSTATE unknown', $log);
        self::assertStringNotContainsString('secret-host', $log);
        self::assertStringNotContainsString('secret-user', $log);
    }

    public function testOtherExceptionsKeepTheirMessage(): void
    {
        $dir = $this->logDir();

        (new Logger($dir))->error('x', ['exception' => new \RuntimeException('something specific broke')]);

        self::assertStringContainsString('RuntimeException: something specific broke', $this->logContents($dir));
    }

    public function testAnUnwritableLogFolderFallsBackToThePhpErrorLog(): void
    {
        $target = sys_get_temp_dir() . '/lavolta-error-log-' . bin2hex(random_bytes(5));
        $previous = ini_set('error_log', $target);
        try {
            (new Logger('/nonexistent/folder/for/logs'))->warning('Fallback works', ['path' => '/x']);
        } finally {
            ini_set('error_log', $previous === false ? '' : $previous);
        }

        self::assertFileExists($target);
        self::assertStringContainsString('Fallback works', (string) file_get_contents($target));
        @unlink($target);
    }

    public function testALogFileThatCannotBeWrittenNeverBreaksThePage(): void
    {
        // The folder is writable but today's file is not (for example it was created by another user,
        // such as root running the tests or a command line script). A directory with that name fails
        // for every user, root included. Writing a log line must never turn into a fatal error.
        $dir = $this->logDir();
        mkdir($dir . '/app-' . gmdate('Y-m-d') . '.log');
        $target = sys_get_temp_dir() . '/lavolta-error-log-' . bin2hex(random_bytes(5));
        $previous = ini_set('error_log', $target);
        try {
            $logger = new Logger($dir);
            $logger->warning('Admin login failed');
            $logger->error('Unhandled exception', ['exception' => new \RuntimeException('boom')]);
        } finally {
            ini_set('error_log', $previous === false ? '' : $previous);
        }

        self::assertFileExists($target);
        $fallback = (string) file_get_contents($target);
        self::assertStringContainsString('Admin login failed', $fallback);
        self::assertStringContainsString('Unhandled exception', $fallback);
        @unlink($target);
        @rmdir($dir . '/app-' . gmdate('Y-m-d') . '.log');
    }

    // === Deferred work ==========================================================

    public function testTheFinishFunctionIsFoundForPhpFpmOrLiteSpeed(): void
    {
        self::assertSame('fastcgi_finish_request', DeferredWork::finishFunction(static fn (string $f): bool => $f === 'fastcgi_finish_request'));
        self::assertSame('litespeed_finish_request', DeferredWork::finishFunction(static fn (string $f): bool => $f === 'litespeed_finish_request'));
        self::assertSame('fastcgi_finish_request', DeferredWork::finishFunction(static fn (string $f): bool => true), 'FPM wins when both exist');
        self::assertNull(DeferredWork::finishFunction(static fn (string $f): bool => false));
    }

    public function testJobsRunEvenIfTheVisitorLeavesAndEvenIfClosingTheConnectionFails(): void
    {
        $previous = ignore_user_abort(false);
        try {
            $ran = [];
            DeferredWork::defer(static function () use (&$ran): void {
                $ran[] = 'first';
            });
            DeferredWork::defer(static function () use (&$ran): void {
                $ran[] = 'second';
            });

            DeferredWork::flush(static function (): void {
                throw new \RuntimeException('connection already closed');
            });

            self::assertSame(['first', 'second'], $ran);
            self::assertSame(1, ignore_user_abort(), 'a closed page must not stop the e-mail that is being sent');
        } finally {
            ignore_user_abort((bool) $previous);
        }
    }

    // === Client address =========================================================

    public function testTheClientAddressIsAlwaysTheConnectionAddress(): void
    {
        $server = [
            'REMOTE_ADDR' => '203.0.113.5',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.99',
            'HTTP_CF_CONNECTING_IP' => '198.51.100.98',
            'HTTP_X_REAL_IP' => '198.51.100.97',
            'HTTP_FORWARDED' => 'for=198.51.100.96',
            'HTTP_CLIENT_IP' => '198.51.100.95',
        ];

        self::assertSame('203.0.113.5', ClientAddress::of($server));
        unset($server['REMOTE_ADDR']);
        self::assertSame('', ClientAddress::of($server), 'no header stands in for the connection');
        self::assertSame('', ClientAddress::of(['REMOTE_ADDR' => ['203.0.113.5']]));
    }
}
