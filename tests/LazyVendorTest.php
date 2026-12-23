<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors\Tests;

use PHPUnit\Framework\TestCase;

/**
 * The scoped libraries are only needed by the detailed error page, so a normal
 * request must not pay for loading them. Runs in a separate process because the
 * unit bootstrap loads vendor-prefixed/ itself.
 */
final class LazyVendorTest extends TestCase
{
    public function testBundledLibrariesLoadOnFirstUseInsteadOfOnBoot(): void
    {
        $script = <<<'PHP'
            define('ABSPATH', '/nonexistent/');
            $vendorFiles = static fn (): int => count(array_filter(
                get_included_files(),
                static fn (string $file): bool => str_contains($file, '/vendor-prefixed/')
            ));
            require $argv[1] . '/wp-aware-errors.php';
            $afterBoot = $vendorFiles();
            $available = \Hensh\WpAwareErrors\IgnitionPage::available();
            echo json_encode([$afterBoot, $available, $vendorFiles() > 0, function_exists('hensh_wpawareerrors_collect')]);
            PHP;

        $process = proc_open(
            [PHP_BINARY, '-r', $script, '--', dirname(__DIR__)],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        self::assertIsResource($process);
        $output = (string) stream_get_contents($pipes[1]);
        $errors = (string) stream_get_contents($pipes[2]);
        proc_close($process);

        self::assertSame('[0,true,true,true]', $output, $errors);
    }
}
