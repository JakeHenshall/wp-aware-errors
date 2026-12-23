<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors\Tests;

use Hensh\WpAwareErrors\HookRecorder;
use PHPUnit\Framework\TestCase;

final class HookRecorderTest extends TestCase
{
    protected function setUp(): void
    {
        State::resetHookRecorder();
        $GLOBALS['wp_current_filter'] = [];
        $GLOBALS['wp_test_current_filter'] = '';
        $GLOBALS['wp_test_hooks'] = [];
        $GLOBALS['wp_test_is_admin'] = true;
    }

    protected function tearDown(): void
    {
        State::resetHookRecorder();
        $GLOBALS['wp_current_filter'] = [];
        $GLOBALS['wp_test_current_filter'] = '';
        $GLOBALS['wp_test_hooks'] = [];
        $GLOBALS['wp_test_is_admin'] = true;
    }

    public function testKeepsOnlyTheMostRecentHooks(): void
    {
        $GLOBALS['wp_test_current_filter'] = 'init';

        for ($i = 0; $i < 60; $i++) {
            self::assertSame('value-' . $i, HookRecorder::record('value-' . $i));
        }

        self::assertCount(50, HookRecorder::recentDetailed(50));
        self::assertSame(['init', 'init', 'init'], HookRecorder::recentNames(3));
        self::assertSame('value-59', HookRecorder::recentDetailed(1)[0]['args']['arg0']);
    }

    public function testRingBufferKeepsChronologicalOrderAfterWrapping(): void
    {
        $GLOBALS['wp_test_current_filter'] = 'init';

        for ($i = 0; $i < 137; $i++) {
            HookRecorder::record('value-' . $i);
        }

        $recent = HookRecorder::recentDetailed(50);
        self::assertCount(50, $recent);
        self::assertSame('value-87', $recent[0]['args']['arg0']);
        self::assertSame('value-136', $recent[49]['args']['arg0']);
    }

    public function testDropsTheHookNameWordPressPassesToAllCallbacks(): void
    {
        // apply_filters('the_title', 'Hello', 42) calls 'all' callbacks with
        // ('the_title', 'Hello', 42) while current_filter() is 'the_title'.
        $GLOBALS['wp_test_current_filter'] = 'the_title';
        HookRecorder::record('the_title', 'Hello', 42);

        $args = HookRecorder::recentDetailed(1)[0]['args'];
        self::assertSame(['arg0' => 'Hello', 'arg1' => 42], $args);
    }

    public function testSkipsArgumentsForFatHooks(): void
    {
        $GLOBALS['wp_test_current_filter'] = 'alloptions';
        HookRecorder::record('huge-options-tree');

        $recent = HookRecorder::recentDetailed(1);
        self::assertSame('alloptions', $recent[0]['name']);
        self::assertSame([], $recent[0]['args']);
    }

    public function testRedactsSecretsInStringArguments(): void
    {
        $GLOBALS['wp_test_current_filter'] = 'init';
        HookRecorder::record('password=hunter2');

        $recent = HookRecorder::recentDetailed(1);
        self::assertStringNotContainsString('hunter2', (string) $recent[0]['args']['arg0']);
        self::assertStringContainsString('password=••••', (string) $recent[0]['args']['arg0']);
    }

    public function testFallsBackToTheAggregateHookArgument(): void
    {
        $GLOBALS['wp_test_current_filter'] = 'all';
        HookRecorder::record('the_content', 'value');

        $recent = HookRecorder::recentDetailed(1);
        self::assertSame('the_content', $recent[0]['name']);
    }

    public function testActiveStackUsesWordPressFilterStack(): void
    {
        $GLOBALS['wp_current_filter'] = ['init', 'save_post', 'save_post'];

        self::assertSame(['init', 'save_post', 'save_post'], HookRecorder::activeStack());
    }

    public function testKeepsRecordingForUsersWhoCanViewDetails(): void
    {
        HookRecorder::register();
        self::fire('set_current_user');

        self::assertTrue(self::isRecording());
    }

    public function testStopsRecordingOnceTheUserCannotViewDetails(): void
    {
        HookRecorder::register();
        self::assertTrue(self::isRecording());

        $GLOBALS['wp_test_is_admin'] = false;
        self::fire('set_current_user');

        self::assertFalse(self::isRecording());
    }

    public function testResumesRecordingWhenTheRequestSwitchesToAnAdministrator(): void
    {
        // REST application passwords, XML-RPC and `wp --user` authenticate late.
        HookRecorder::register();
        $GLOBALS['wp_test_is_admin'] = false;
        self::fire('set_current_user');
        self::assertFalse(self::isRecording());

        $GLOBALS['wp_test_is_admin'] = true;
        self::fire('set_current_user');

        self::assertTrue(self::isRecording());
    }

    public function testChecksAgainAfterInitInCaseCapabilitiesWereFilteredLate(): void
    {
        // A theme can add a wp_aware_errors_view_capability filter after an early
        // plugin has already caused WordPress to set the current user.
        HookRecorder::register();
        $GLOBALS['wp_test_is_admin'] = false;
        self::fire('set_current_user');
        self::assertFalse(self::isRecording());

        $GLOBALS['wp_test_is_admin'] = true;
        self::fire('init');

        self::assertTrue(self::isRecording());
    }

    public function testNeverShowsArgumentsOfHooksThatCarrySecrets(): void
    {
        // Real WordPress hooks: the auth salts, a plaintext login password, a
        // new password, a login cookie and a reset key are plain string arguments.
        foreach ([
            ['salt', 'Zx9kQ2mLr7', 'nonce'],
            ['authenticate', null, 'ada', 'Zx9kQ2mLr7'],
            ['wp_authenticate', 'ada', 'Zx9kQ2mLr7'],
            ['check_password', true, 'Zx9kQ2mLr7', 'Zx9kQ2mLr7', 1],
            ['random_password', 'Zx9kQ2mLr7', 12],
            ['after_password_reset', new \stdClass(), 'Zx9kQ2mLr7'],
            ['wp_set_password', 'Zx9kQ2mLr7', 1],
            ['retrieve_password_key', 'ada', 'Zx9kQ2mLr7'],
            ['auth_cookie', 'Zx9kQ2mLr7', 1],
            ['set_logged_in_cookie', 'Zx9kQ2mLr7', 1],
            ['option_mailserver_pass', 'Zx9kQ2mLr7'],
            ['option_acme_license_key', 'Zx9kQ2mLr7'],
            ['update_option', 'acme_api_key', 'Zx9kQ2mLr7', 'Zx9kQ2mLr7'],
            ['updated_option', 'acme_encryption_key', '', 'Zx9kQ2mLr7'],
            // Multisite passes a new user's password or activation key without a label.
            ['wpmu_activate_user', 7, 'Zx9kQ2mLr7', []],
            ['wpmu_activate_blog', 3, 7, 'Zx9kQ2mLr7', 'My site'],
            ['wpmu_welcome_user_notification', 7, 'Zx9kQ2mLr7', []],
            ['wpmu_signup_user_notification', 'ada', 'ada@example.test', 'Zx9kQ2mLr7'],
            ['after_signup_user', 'ada', 'ada@example.test', 'Zx9kQ2mLr7'],
            ['signup_user_meta', [], 'ada', 'ada@example.test', 'Zx9kQ2mLr7'],
            ['update_welcome_user_email', 'Welcome', 7, 'Zx9kQ2mLr7', []],
            ['invite_user', 7, [], 'Zx9kQ2mLr7'],
            ['generate_recovery_mode_key', 'abc', 'Zx9kQ2mLr7'],
            ['recovery_mode_begin_url', 'https://example.test/', 'abc', 'Zx9kQ2mLr7'],
        ] as $call) {
            State::resetHookRecorder();
            $GLOBALS['wp_test_current_filter'] = $call[0];
            HookRecorder::record(...$call);

            $recent = HookRecorder::recentDetailed(1);
            self::assertSame($call[0], $recent[0]['name']);
            self::assertStringNotContainsString('Zx9kQ2mLr7', (string) json_encode($recent), $call[0]);
        }
    }

    public function testKeepsArgumentsOfOrdinaryHooks(): void
    {
        foreach ([['the_author', 'Ada'], ['sanitize_key', 'my-key'], ['option_blogname', 'My site']] as $call) {
            State::resetHookRecorder();
            $GLOBALS['wp_test_current_filter'] = $call[0];
            HookRecorder::record(...$call);

            self::assertSame(['arg0' => $call[1]], HookRecorder::recentDetailed(1)[0]['args']);
        }
    }

    public function testKeepsTheFirstFourArgumentsInShortForm(): void
    {
        $GLOBALS['wp_test_current_filter'] = 'save_post';
        HookRecorder::record('save_post', 7, null, str_repeat('x', 5000), ['a' => 1, 'b' => 2], 'fifth');

        $args = HookRecorder::recentDetailed(1)[0]['args'];
        self::assertSame(['arg0', 'arg1', 'arg2', 'arg3', '…'], array_keys($args));
        self::assertSame([7, null], [$args['arg0'], $args['arg1']]);
        self::assertSame(str_repeat('x', 120) . '…', $args['arg2']);
        self::assertSame(['__type' => 'array', 'count' => 2, 'keys' => ['a', 'b']], $args['arg3']);
    }

    public function testStopFreezesTheHistoryAtTheMomentOfTheError(): void
    {
        $GLOBALS['wp_test_current_filter'] = 'woocommerce_checkout';
        HookRecorder::record('before the error');
        HookRecorder::stop();

        // Building the error page fires hooks of its own.
        $GLOBALS['wp_test_current_filter'] = 'pre_kses';
        HookRecorder::record('noise');

        self::assertSame(['woocommerce_checkout'], HookRecorder::recentNames());
    }

    private static function fire(string $hook): void
    {
        foreach ($GLOBALS['wp_test_hooks'][$hook] ?? [] as [$callback]) {
            $callback();
        }
    }

    private static function isRecording(): bool
    {
        return in_array([HookRecorder::class, 'record'], array_column($GLOBALS['wp_test_hooks']['all'] ?? [], 0), true);
    }
}
