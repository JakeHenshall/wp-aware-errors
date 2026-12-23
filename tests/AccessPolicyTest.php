<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors\Tests;

use Hensh\WpAwareErrors\AccessPolicy;
use PHPUnit\Framework\TestCase;

final class AccessPolicyTest extends TestCase
{
    public function testAdministratorsGetDetailsInLocalAndDevelopment(): void
    {
        self::assertTrue(AccessPolicy::decide('local', true, false, false, false, true));
        self::assertTrue(AccessPolicy::decide('development', true, false, false, false, true));
    }

    public function testStagingAdministratorsNeedExplicitEnablement(): void
    {
        self::assertFalse(AccessPolicy::decide('staging', true, false, false, false, true));
        self::assertTrue(AccessPolicy::decide('staging', true, true, false, false, true));
    }

    public function testProductionAdministratorsNeedBothOptIns(): void
    {
        self::assertFalse(AccessPolicy::decide('production', true, false, true, false, true));
        self::assertFalse(AccessPolicy::decide('production', true, true, false, false, true));
        self::assertTrue(AccessPolicy::decide('production', true, true, true, false, true));
    }

    public function testAnonymousVisitorsOnlyGetDetailsInLocalOrDevelopmentWithOptIn(): void
    {
        self::assertFalse(AccessPolicy::decide('local', false, true, false, false, true));
        self::assertTrue(AccessPolicy::decide('local', false, true, false, true, true));
        self::assertTrue(AccessPolicy::decide('development', false, false, false, true, true));
        self::assertFalse(AccessPolicy::decide('staging', false, true, true, true, true));
        self::assertFalse(AccessPolicy::decide('production', false, true, true, true, true));
    }

    public function testGateAndUnknownEnvironmentFailClosed(): void
    {
        self::assertFalse(AccessPolicy::decide('local', true, true, true, true, false));
        self::assertFalse(AccessPolicy::decide('weird', true, false, false, true, true));
        self::assertFalse(AccessPolicy::decide('weird', false, true, true, true, true));
    }

    public function testPlainVisitorsCarryNoCredentials(): void
    {
        self::assertFalse(AccessPolicy::carriesCredentials([], []));
        self::assertFalse(AccessPolicy::carriesCredentials(
            ['wordpress_test_cookie' => 'WP Cookie check', 'wp-settings-1' => 'x', 0 => 'y'],
            ['REQUEST_METHOD' => 'GET', 'HTTP_AUTHORIZATION' => '']
        ));
    }

    public function testLoginCookiesCountAsCredentials(): void
    {
        self::assertTrue(AccessPolicy::carriesCredentials(['wordpress_logged_in_abc123' => 'admin|1|x'], []));
        self::assertTrue(AccessPolicy::carriesCredentials(['my_custom_login' => 'admin|1|x'], [], 'my_custom_login'));
        self::assertFalse(AccessPolicy::carriesCredentials(['my_custom_login' => 'admin|1|x'], []));
    }

    public function testAuthorizationHeadersCountAsCredentials(): void
    {
        self::assertTrue(AccessPolicy::carriesCredentials([], ['HTTP_AUTHORIZATION' => 'Basic abc']));
        self::assertTrue(AccessPolicy::carriesCredentials([], ['REDIRECT_HTTP_AUTHORIZATION' => 'Basic abc']));
        self::assertTrue(AccessPolicy::carriesCredentials([], ['PHP_AUTH_USER' => 'admin']));
    }

    public function testCommandLineRequestsMayStillViewDetails(): void
    {
        // PHPUnit runs on the CLI, like `wp --user=admin`, which sends no cookie.
        self::assertTrue(AccessPolicy::mayViewDetailsLater());
    }
}
