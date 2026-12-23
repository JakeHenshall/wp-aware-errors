<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Runs in a child process: these cases close every output buffer, end the request
 * or, when broken, never return.
 */
final class ErrorOutputTest extends TestCase
{
    /** @return iterable<string,array{string}> */
    public static function buffers(): iterable
    {
        yield 'ordinary nested buffers' => ["ob_start(); echo 'PARTIAL'; ob_start(); echo 'PARTIAL';"];
        yield 'a buffer that refuses to be removed' => ["ob_start(null, 0, 0); ob_start(); echo 'PARTIAL';"];
        yield 'a callback that throws' => ["ob_start(static function () { throw new RuntimeException('callback'); }); echo 'PARTIAL';"];
    }

    #[DataProvider('buffers')]
    public function testDiscardsPartialOutputWithoutHanging(string $setup): void
    {
        [$output, $errors, $exit] = self::php($setup . "
            \\Hensh\\WpAwareErrors\\ErrorOutput::discardBuffers();
            echo 'ERROR PAGE';
        ");

        self::assertSame('ERROR PAGE', $output, $errors);
        self::assertSame(0, $exit, $errors);
    }

    public function testWordPressStillSeesTheFatalWhileItTestsUpdatedCode(): void
    {
        // WordPress decides whether to roll back a plugin update or a file edit by
        // reading error_get_last() in its own shutdown function.
        [$output] = self::php("
            \$_REQUEST['wp_scrape_key'] = 'abc';
            define('WP_SANDBOX_SCRAPING', true);
            register_shutdown_function(static function () { echo 'type=' . (error_get_last()['type'] ?? 'none'); });
            require \$argv[1] . '/wp-aware-errors.php';
            throw new RuntimeException('broken update');
        ");

        self::assertStringEndsWith('type=' . E_ERROR, $output);
        self::assertStringNotContainsString('WAE-', $output);
    }

    public function testOrdinaryExceptionsAreStillHandled(): void
    {
        [, $errors, $exit] = self::php("
            require \$argv[1] . '/wp-aware-errors.php';
            throw new RuntimeException('boom');
        ");

        self::assertStringContainsString('Reference: WAE-', $errors);
        self::assertSame(1, $exit);
    }

    /** WordPress asks for this, so that caches, other plugins and error trackers can finish. */
    public function testShutdownContinuesAfterAFatalErrorPage(): void
    {
        $code = "
            require \$argv[1] . '/wp-aware-errors.php';
            class WP_Error {
                public function get_error_code() { return 'internal_server_error'; }
                public function get_error_data() { return ['error' => ['type' => E_ERROR, 'message' => 'x', 'file' => 'a.php', 'line' => 1]]; }
            }
            \$handler = Hensh\\WpAwareErrors\\ErrorHandler::filterWpDieHandler(static function () { echo 'WORDPRESS PAGE'; });
            \$handler(new WP_Error(), '', %s);
            echo 'CONTINUED';
        ";

        self::assertSame('CONTINUED', self::php(sprintf($code, "['exit' => false]"))[0]);
        self::assertSame('', self::php(sprintf($code, '[]'))[0]);
    }

    public function testUncaughtExceptionsReachThePhpErrorLogWithoutSecrets(): void
    {
        $log = tempnam(sys_get_temp_dir(), 'wae-log-');
        self::assertIsString($log);
        try {
            self::php("
                ini_set('log_errors', '1');
                ini_set('error_log', '{$log}');
                require \$argv[1] . '/wp-aware-errors.php';
                throw new RuntimeException('Login failed: password=hunter2');
            ");
            $written = (string) file_get_contents($log);
        } finally {
            unlink($log);
        }

        self::assertMatchesRegularExpression('/PHP Fatal error:  Uncaught RuntimeException: Login failed: password=\S+ in .+:\d+ \(WAE-[0-9A-F]{16}\)/', $written);
        self::assertStringNotContainsString('hunter2', $written);
    }

    /** WordPress reports nothing while it test-runs a plugin: activating it simply fails. */
    public function testFailedActivationsDoNotTriggerRecoveryMode(): void
    {
        $code = "
            function wp_is_maintenance_mode() { return false; }
            function wp_recovery_mode() {
                return new class {
                    public function is_initialized() { return true; }
                    public function handle_error() { echo 'REPORTED'; }
                };
            }
            define('WP_SANDBOX_SCRAPING', %s);
            Hensh\\WpAwareErrors\\RecoveryMode::report(new RuntimeException('x'));
        ";

        self::assertSame('REPORTED', self::php(sprintf($code, 'false'))[0]);
        self::assertSame('', self::php(sprintf($code, 'true'))[0]);
    }

    /** tests/http/run.sh covers web requests, where production visitors must not see it. */
    public function testCommandLineErrorsStayVisible(): void
    {
        [$output, $errors] = self::php("
            ini_set('display_errors', '1');
            define('WP_ENVIRONMENT_TYPE', 'production');
            require \$argv[1] . '/wp-aware-errors.php';
            echo 'display=' . ini_get('display_errors');
        ");

        self::assertSame('display=1', $output, $errors);
    }

    /** @return array{string,string,int} */
    private static function php(string $code): array
    {
        // Read from stdin rather than `php -r`, which skips exception handlers.
        $process = proc_open(
            [PHP_BINARY, '-d', 'max_execution_time=5', '-d', 'display_errors=0', '-d', 'log_errors=0', '--', dirname(__DIR__)],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        self::assertIsResource($process);
        fwrite($pipes[0], "<?php define('ABSPATH', '/nonexistent/'); require \$argv[1] . '/autoload.php';" . $code);
        fclose($pipes[0]);
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);

        return [$output, $errors, proc_close($process)];
    }
}
