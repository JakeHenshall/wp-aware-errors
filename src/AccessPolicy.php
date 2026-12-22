<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors;

/**
 * Central access policy for detailed error information.
 *
 * Rules:
 * - Detailed pages are for authenticated administrators by default.
 * - Local/development administrators keep the convenient default.
 * - Staging administrators require an explicit WP_AWARE_ERRORS_ENABLED opt-in.
 * - Production administrators require both explicit enablement and production opt-in.
 * - Anonymous visitors never get details on staging/production.
 * - Anonymous local/development debugging requires WP_AWARE_ERRORS_ALLOW_ANONYMOUS=true.
 * - WP_DEBUG alone never grants detailed access.
 * - Any failure or unknown state fails closed.
 */
final class AccessPolicy
{
    public static function environment(): string
    {
        try {
            return Gate::environment();
        } catch (\Throwable) {
            return 'production';
        }
    }

    public static function isAuthorizedAdmin(): bool
    {
        try {
            if (! function_exists('is_user_logged_in') || ! is_user_logged_in()) {
                return false;
            }
            if (! function_exists('current_user_can')) {
                return false;
            }

            $capability = function_exists('apply_filters')
                ? apply_filters('wp_aware_errors_view_capability', 'manage_options')
                : 'manage_options';
            if (! is_string($capability) || $capability === '') {
                return false;
            }

            return (bool) current_user_can($capability);
        } catch (\Throwable) {
            return false;
        }
    }

    public static function anonymousDebuggingEnabled(): bool
    {
        $environment = self::environment();
        if (! in_array($environment, ['local', 'development'], true)) {
            return false;
        }
        if (! defined('WP_AWARE_ERRORS_ALLOW_ANONYMOUS')) {
            return false;
        }

        return Gate::toBool(WP_AWARE_ERRORS_ALLOW_ANONYMOUS);
    }

    /**
     * Cheap early check, made before WordPress knows the current user: could this
     * request turn out to be allowed to see details? It only decides whether hook
     * recording is worth its cost and never grants access; canViewDetails() does.
     */
    public static function mayViewDetailsLater(): bool
    {
        if (self::anonymousDebuggingEnabled()) {
            return true;
        }
        // WP-CLI (--user) and XML-RPC (credentials in the body) send no cookie.
        if (PHP_SAPI === 'cli' || (defined('WP_CLI') && WP_CLI) || (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST)) {
            return true;
        }

        return self::carriesCredentials(
            $_COOKIE,
            $_SERVER,
            defined('LOGGED_IN_COOKIE') ? (string) LOGGED_IN_COOKIE : ''
        );
    }

    /**
     * Whether a request carries a login cookie or authorization header. Presence
     * only: nothing is validated here.
     *
     * @param array<array-key,mixed> $cookies
     * @param array<array-key,mixed> $server
     */
    public static function carriesCredentials(array $cookies, array $server, string $loginCookie = ''): bool
    {
        foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION', 'PHP_AUTH_USER'] as $key) {
            if (($server[$key] ?? '') !== '') {
                return true;
            }
        }
        if ($loginCookie !== '' && isset($cookies[$loginCookie])) {
            return true;
        }
        // LOGGED_IN_COOKIE is not defined yet when running as an MU plugin.
        foreach ($cookies as $name => $_) {
            if (str_starts_with((string) $name, 'wordpress_logged_in')) {
                return true;
            }
        }

        return false;
    }

    public static function canViewDetails(): bool
    {
        try {
            return self::decide(
                self::environment(),
                self::isAuthorizedAdmin(),
                Gate::explicitlyEnabled(),
                Gate::productionAllowed(),
                self::anonymousDebuggingEnabled(),
                Gate::enabled()
            );
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Pure policy decision used by unit tests.
     */
    public static function decide(
        string $environment,
        bool $authorizedAdmin,
        bool $explicitlyEnabled,
        bool $allowProduction,
        bool $anonymousOptIn,
        bool $gateEnabled
    ): bool {
        if (! $gateEnabled) {
            return false;
        }

        $environment = in_array($environment, ['local', 'development', 'staging', 'production'], true)
            ? $environment
            : 'production';

        if ($authorizedAdmin) {
            if ($environment === 'production') {
                return $explicitlyEnabled && $allowProduction;
            }
            if ($environment === 'staging') {
                return $explicitlyEnabled;
            }

            return in_array($environment, ['local', 'development'], true);
        }

        if (! in_array($environment, ['local', 'development'], true)) {
            return false;
        }

        return $anonymousOptIn;
    }
}
