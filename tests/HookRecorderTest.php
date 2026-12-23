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
