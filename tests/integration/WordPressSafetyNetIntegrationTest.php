<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors\Tests\Integration;

use Hensh\WpAwareErrors\RecoveryMode;
use Hensh\WpAwareErrors\Settings;
use ReflectionMethod;
use WP_UnitTestCase;

/** The plugin must not switch off what WordPress does on its own when something breaks. */
final class WordPressSafetyNetIntegrationTest extends WP_UnitTestCase
{
    public function testUncaughtExceptionsStillSendTheRecoveryModeEmail(): void
    {
        if (is_multisite()) {
            self::markTestSkipped('WordPress has no recovery mode on multisite.');
        }
        self::assertTrue(wp_recovery_mode()->is_initialized());
        delete_option('recovery_mode_email_last_sent');
        delete_option('recovery_keys');
        reset_phpmailer_instance();
        add_filter('is_protected_endpoint', '__return_true');

        // The email names the plugin, so it has to exist.
        $directory = WP_PLUGIN_DIR . '/wae-broken-test';
        wp_mkdir_p($directory);
        file_put_contents($directory . '/wae-broken-test.php', "<?php\n/* Plugin Name: Broken Test\nVersion: 1.0 */\n");
        wp_cache_delete('plugins', 'plugins');
        try {
            RecoveryMode::report(new \ErrorException('Broken password=hunter2', 0, E_ERROR, $directory . '/wae-broken-test.php', 3));
        } finally {
            unlink($directory . '/wae-broken-test.php');
            rmdir($directory);
            wp_cache_delete('plugins', 'plugins');
        }

        self::assertNotFalse(get_option('recovery_mode_email_last_sent'));
        $mail = tests_retrieve_phpmailer_instance()->get_sent();
        self::assertNotFalse($mail);
        self::assertStringNotContainsString('hunter2', quoted_printable_decode($mail->body));
    }

    public function testDropInLetsWordPressAnswerAjaxRequestsInTheirOwnFormat(): void
    {
        if (! class_exists('WP_Fatal_Error_Handler')) {
            require_once ABSPATH . WPINC . '/class-wp-fatal-error-handler.php';
        }
        $GLOBALS['wae_fatal_handler'] ??= require dirname(__DIR__, 2) . '/dropins/fatal-error-handler.php';
        $wantsHtml = new ReflectionMethod($GLOBALS['wae_fatal_handler'], 'wantsHtml');

        self::assertTrue($wantsHtml->invoke($GLOBALS['wae_fatal_handler']));
        add_filter('wp_doing_ajax', '__return_true');
        self::assertFalse($wantsHtml->invoke($GLOBALS['wae_fatal_handler']));
        remove_filter('wp_doing_ajax', '__return_true');

        $_SERVER['HTTP_ACCEPT'] = 'application/json';
        self::assertFalse($wantsHtml->invoke($GLOBALS['wae_fatal_handler']));
        unset($_SERVER['HTTP_ACCEPT']);
    }

    /** WordPress prints the error it is given in JSON whenever WP_DEBUG_DISPLAY is on, which is its default. */
    public function testDropInKeepsDetailsOutOfJsonUnlessThePluginAnswers(): void
    {
        if (! class_exists('WP_Fatal_Error_Handler')) {
            require_once ABSPATH . WPINC . '/class-wp-fatal-error-handler.php';
        }
        $GLOBALS['wae_fatal_handler'] ??= require dirname(__DIR__, 2) . '/dropins/fatal-error-handler.php';
        $error = ['type' => E_ERROR, 'message' => 'login("hunter2")', 'file' => '/srv/secret.php', 'line' => 3];
        $passedOn = static function () use ($error): mixed {
            $data = null;
            add_filter('wp_php_error_args', static function (array $args, $given) use (&$data): array {
                $data = $given;
                throw new \RuntimeException('stop before wp_die()');
            }, 10, 2);
            try {
                (new ReflectionMethod($GLOBALS['wae_fatal_handler'], 'display_default_error_template'))->invoke($GLOBALS['wae_fatal_handler'], $error, false);
            } catch (\RuntimeException) {
            }
            remove_all_filters('wp_php_error_args');

            return $data;
        };

        $_SERVER['HTTP_ACCEPT'] = 'application/json';
        try {
            // The full plugin redacts the error itself, and needs it.
            $ours = [\Hensh\WpAwareErrors\ErrorHandler::class, 'filterWpDieHandler'];
            $registered = has_filter('wp_die_json_handler', $ours);
            add_filter('wp_die_json_handler', $ours, PHP_INT_MAX);
            self::assertSame($error, $passedOn());

            remove_filter('wp_die_json_handler', $ours, PHP_INT_MAX);
            self::assertSame([], $passedOn());
            if ($registered !== false) {
                add_filter('wp_die_json_handler', $ours, $registered);
            }
        } finally {
            unset($_SERVER['HTTP_ACCEPT']);
        }
    }

    public function testUninstallRemovesEveryOptionOnEverySite(): void
    {
        $sites = is_multisite() ? [get_current_blog_id(), self::factory()->blog->create()] : [0];
        $set = static function (int $site, callable $work): mixed {
            if ($site === 0) {
                return $work();
            }
            switch_to_blog($site);
            try {
                return $work();
            } finally {
                restore_current_blog();
            }
        };
        foreach ($sites as $site) {
            $set($site, static fn () => update_option(Settings::OPTION, 'light'));
        }

        if (! defined('WP_UNINSTALL_PLUGIN')) {
            define('WP_UNINSTALL_PLUGIN', 'wp-aware-errors/wp-aware-errors.php');
        }
        require dirname(__DIR__, 2) . '/uninstall.php';

        foreach ($sites as $site) {
            self::assertFalse($set($site, static fn () => get_option(Settings::OPTION)));
        }
    }
}
