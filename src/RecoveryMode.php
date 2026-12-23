<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors;

use Throwable;

/**
 * Keeps WordPress recovery mode working. WordPress emails the administrator a
 * recovery link, or pauses the broken plugin, from its own shutdown handler. That
 * handler never sees exceptions caught by ErrorHandler, so they are passed on here.
 */
final class RecoveryMode
{
    /** Does not return when recovery mode pauses the plugin and reloads the page. */
    public static function report(Throwable $exception): void
    {
        // A failed plugin activation is not a broken site. WordPress reports nothing then.
        if (defined('WP_SANDBOX_SCRAPING') && WP_SANDBOX_SCRAPING) {
            return;
        }

        try {
            if (! function_exists('wp_recovery_mode') || ! wp_recovery_mode()->is_initialized() || wp_is_maintenance_mode()) {
                return;
            }

            wp_recovery_mode()->handle_error([
                'type' => E_ERROR,
                'message' => 'Uncaught ' . $exception::class . ': ' . Sanitizer::text($exception->getMessage()),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);
        } catch (Throwable) {
            // The error page matters more than the notification.
        }
    }
}
