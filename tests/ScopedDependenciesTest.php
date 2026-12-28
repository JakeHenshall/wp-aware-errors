<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors\Tests;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The released plugin ships only the Strauss-scoped vendor-prefixed/ tree.
 * The unit suite also loads the unscoped vendor/ autoloader (for PHPUnit), so
 * an unscoped reference would pass here and then fatal in the release. This
 * test keeps plugin code on the prefixed namespaces.
 */
final class ScopedDependenciesTest extends TestCase
{
    private const VENDOR_NAMESPACES = ['Spatie', 'Illuminate', 'Symfony', 'Carbon', 'Doctrine', 'Psr', 'voku'];

    public function testPluginCodeOnlyReferencesScopedVendorNamespaces(): void
    {
        $root = dirname(__DIR__);
        $files = [$root . '/wp-aware-errors.php', $root . '/autoload.php', $root . '/uninstall.php', $root . '/freemius-init.php'];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src'));
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        $pattern = '/(?<![\\\\A-Za-z0-9_])\\\\?(?:' . implode('|', self::VENDOR_NAMESPACES) . ')\\\\[A-Za-z_]/';
        $offenders = [];
        foreach ($files as $path) {
            foreach (file($path) ?: [] as $number => $line) {
                if (preg_match($pattern, $line) === 1) {
                    $offenders[] = substr($path, strlen($root) + 1) . ':' . ($number + 1) . ': ' . trim($line);
                }
            }
        }

        self::assertSame([], $offenders, "Use Hensh\\WpAwareErrors\\Vendor\\… instead of unscoped vendor namespaces.");
    }

    public function testScopedIgnitionIsLoadable(): void
    {
        self::assertTrue(class_exists('Hensh\\WpAwareErrors\\Vendor\\Spatie\\Ignition\\Ignition'));
        self::assertFileExists(dirname(__DIR__) . '/vendor-prefixed/spatie/ignition/resources/compiled/ignition.js');
    }
}
