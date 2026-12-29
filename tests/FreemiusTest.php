<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Usage tracking: what Freemius is told, and that error handling does not depend on it. */
final class FreemiusTest extends TestCase
{
    /** @var list<string> */
    private array $trash = [];

    protected function tearDown(): void
    {
        foreach ($this->trash as $dir) {
            exec('rm -rf ' . escapeshellarg($dir));
        }
        unset($_GET['page']);
    }

    public function testTheProductIsFreeWithNothingToBuy(): void
    {
        $config = self::config();

        self::assertSame('51611', $config['id']);
        self::assertSame('wp-aware-errors', $config['slug']);
        self::assertSame('pk_ca9e6c3c7a5d176f774be16ac53be', $config['public_key']);
        foreach (['is_premium', 'has_premium_version', 'has_paid_plans', 'has_addons', 'is_org_compliant'] as $off) {
            self::assertFalse($config[$off], $off);
        }
        self::assertArrayNotHasKey('trial', $config);
        self::assertSame('wp-aware-errors', $config['menu']['slug']);
        self::assertSame('tools.php', $config['menu']['parent']['slug']);
        foreach (['account', 'pricing', 'contact', 'support', 'affiliation'] as $off) {
            self::assertFalse($config['menu'][$off], $off);
        }
    }

    public function testTheChoiceCanBeSkipped(): void
    {
        // Either option would take the Skip button, or the question, away.
        self::assertArrayNotHasKey('enable_anonymous', self::config());
        self::assertArrayNotHasKey('anonymous_mode', self::config());
    }

    public function testNoSecretKeyIsInThePlugin(): void
    {
        self::assertDoesNotMatchRegularExpression('/secret_key|\bsk_\w/', self::source('freemius-init.php'));
    }

    public function testTheSdkIsUnprefixedAndInItsOwnFolder(): void
    {
        $root = dirname(__DIR__);

        self::assertStringContainsString('function fs_dynamic_init(', self::source('freemius/start.php'));
        self::assertDirectoryDoesNotExist($root . '/vendor-prefixed/freemius');
        foreach (glob($root . '/vendor-prefixed/composer/autoload_*.php') ?: [] as $map) {
            self::assertStringNotContainsStringIgnoringCase('freemius', (string) file_get_contents($map), $map);
        }
        self::assertTrue(version_compare(self::sdkVersion(), '2.13.5', '>='), 'Older versions have a stored XSS.');
    }

    public function testTheHandlerIsRegisteredBeforeTheSdkLoads(): void
    {
        $main = self::source('wp-aware-errors.php');

        self::assertGreaterThan(strpos($main, 'Bootstrap::boot(__FILE__)'), strpos($main, 'freemius-init.php'));
        self::assertStringNotContainsStringIgnoringCase('freemius', self::source('dropins/fatal-error-handler.php'));
    }

    /** @return array<string, array{?string}> */
    public static function brokenSdks(): array
    {
        return [
            'no SDK' => [null],
            'an SDK that throws' => ['<?php throw new RuntimeException("sdk broken");'],
            'an SDK without its function' => ['<?php'],
            'an SDK with a syntax error' => ['<?php function ('],
        ];
    }

    #[DataProvider('brokenSdks')]
    public function testErrorsAreStillHandledWithoutAWorkingSdk(?string $start): void
    {
        $output = $this->runPlugin($start, 'plugins', true, 'throw new RuntimeException("later error");');

        self::assertStringContainsString("fs: false\n", $output);
        self::assertStringContainsString("handler: Hensh\\WpAwareErrors\\ErrorHandler\n", $output);
        self::assertStringNotContainsString('sdk broken', $output);
        self::assertMatchesRegularExpression('/WAE-[0-9A-F]+|later error/', substr($output, (int) strpos($output, 'handler:')));
    }

    public function testTheSdkLoadsForAPluginInTheAdminOnly(): void
    {
        $sdk = '<?php echo "sdk loaded\n";
            function fs_dynamic_init(array $config) { return new class { public function add_filter(...$a) { echo $a[0], "\n"; } }; }';

        $admin = $this->runPlugin($sdk, 'plugins', true, '');
        self::assertStringContainsString("sdk loaded\n", $admin);
        self::assertStringContainsString("show_admin_notice\n", $admin);
        self::assertStringContainsString("fs: object\n", $admin);

        self::assertStringNotContainsString('sdk loaded', $this->runPlugin($sdk, 'plugins', false, ''), 'A visitor\'s page view.');
        self::assertStringNotContainsString('sdk loaded', $this->runPlugin($sdk, 'mu-plugins', true, ''), 'In mu-plugins.');
        self::assertStringNotContainsString('sdk loaded', $this->runPlugin($sdk, 'themes/mine', true, ''), 'In a theme.');
    }

    public function testDeletingThePluginOnlyClearsUp(): void
    {
        self::assertFileDoesNotExist(dirname(__DIR__) . '/uninstall.php', 'Freemius refuses a plugin that has one.');

        $delete = static fn (string $copy): string => '
            function current_filter() { return "uninstall_' . $copy . '/wp-aware-errors.php"; }
            function remove_all_actions($hook) { echo "alone\\n"; }
            function delete_option($name) { echo "deleted $name\\n"; }
            wp_aware_errors_uninstall();
            echo class_exists("Hensh\\\\WpAwareErrors\\\\Bootstrap", false) ? "started" : "not started";';

        $own = $this->runPlugin(null, 'plugins', true, $delete('wp-aware-errors'), true);
        self::assertStringContainsString("alone\n", $own);
        self::assertSame(6, substr_count($own, 'deleted wp_aware_errors_'));
        self::assertStringEndsWith('not started', $own);

        $spare = $this->runPlugin(null, 'plugins', true, $delete('old-copy'), true);
        self::assertStringContainsString("alone\n", $spare);
        self::assertStringNotContainsString('deleted', $spare);
    }

    public function testNoRemindersOrOffers(): void
    {
        require_once dirname(__DIR__) . '/freemius-init.php';
        $done = ['id' => '', 'type' => 'success'];

        $_GET['page'] = 'wp-aware-errors';
        self::assertTrue(\wp_aware_errors_fs_shows_notice(true, $done));
        self::assertFalse(\wp_aware_errors_fs_shows_notice(false, $done));
        self::assertFalse(\wp_aware_errors_fs_shows_notice(true, ['id' => '', 'type' => 'update-nag']));
        self::assertFalse(\wp_aware_errors_fs_shows_notice(true, ['id' => 'trial_promotion', 'type' => 'promotion']));
        self::assertFalse(\wp_aware_errors_fs_shows_notice(true, ['id' => 'connect_account', 'type' => '']));

        unset($_GET['page']);
        self::assertFalse(\wp_aware_errors_fs_shows_notice(true, $done), 'On other screens.');
    }

    /** Runs the plugin's real files, with this SDK, in a process of its own. */
    private function runPlugin(?string $start, string $place, bool $admin, string $then, bool $deleting = false): string
    {
        $root = dirname(__DIR__);
        $content = sys_get_temp_dir() . '/wae-fs-' . bin2hex(random_bytes(6));
        $this->trash[] = $content;
        $dir = $content . '/' . $place . '/wp-aware-errors';
        mkdir($dir . '/freemius', 0777, true);
        foreach (['wp-aware-errors.php', 'freemius-init.php', 'autoload.php'] as $file) {
            copy($root . '/' . $file, $dir . '/' . $file);
        }
        exec('cp -R ' . escapeshellarg($root . '/src') . ' ' . escapeshellarg($dir . '/src'));
        if ($start !== null) {
            file_put_contents($dir . '/freemius/start.php', $start);
        }

        file_put_contents($content . '/run.php', '<?php
            ini_set("error_log", "/dev/null");
            define("ABSPATH", __DIR__ . "/");
            define("WP_CONTENT_DIR", __DIR__);
            define("WP_PLUGIN_DIR", __DIR__ . "/plugins");
            define("WPMU_PLUGIN_DIR", __DIR__ . "/mu-plugins");
            function is_admin() { return ' . var_export($admin, true) . '; }
            function wp_doing_cron() { return false; }
            function do_action() {}
            function add_action() { return true; }
            function plugin_basename($file) { return basename(dirname($file)) . "/" . basename($file); }
            function did_action() { return ' . (int) $deleting . '; }
            function add_filter() { return true; }
            function apply_filters($hook, $value) { return $value; }
            function get_theme_root() { return __DIR__ . "/themes"; }
            function wp_get_environment_type() { return "local"; }
            function get_option($name, $default = false) { return $default; }
            function update_option() { return true; }
            require ' . var_export($dir . '/wp-aware-errors.php', true) . ';
            ' . ($deleting ? $then : 'echo "fs: ", is_object(wp_aware_errors_fs()) ? "object" : "false", "\n";
            $handler = set_exception_handler(null);
            set_exception_handler($handler);
            $owner = is_array($handler) ? $handler[0] : $handler;
            echo "handler: ", is_object($owner) ? ($owner instanceof Closure ? (new ReflectionFunction($owner))->getClosureScopeClass()?->getName() : $owner::class) : (is_string($owner) ? $owner : "none"), "\n";
            ' . $then));

        return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($content . '/run.php') . ' 2>&1');
    }

    /**
     * The literal given to fs_dynamic_init(), as Freemius' deployment reads
     * it from the file.
     *
     * @return array<string, mixed>
     */
    private static function config(): array
    {
        self::assertSame(1, preg_match('/= fs_dynamic_init\((array\(.*?\n            \))\);/s', self::source('freemius-init.php'), $found), 'The call takes an array literal.');
        self::assertStringNotContainsString('$', $found[1]);

        return eval('return ' . $found[1] . ';');
    }

    private static function sdkVersion(): string
    {
        preg_match("/\\\$this_sdk_version = '([^']+)'/", self::source('freemius/start.php'), $found);

        return $found[1] ?? '0';
    }

    private static function source(string $file): string
    {
        return (string) file_get_contents(dirname(__DIR__) . '/' . $file);
    }
}
