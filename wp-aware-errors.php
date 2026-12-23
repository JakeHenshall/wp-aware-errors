<?php
/**
 * Plugin Name: WP Aware Errors
 * Plugin URI:  https://github.com/hensh/wp-aware-errors
 * Description: WordPress context on Spatie Ignition: component ownership, hooks, compatibility, WooCommerce, solutions and local error history.
 * Version:     0.3.4
 * Requires at least: 6.2
 * Requires PHP: 8.2
 * Author:      Hensh
 * License:     GPL-2.0-or-later
 * Text Domain: wp-aware-errors
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

if (! defined('WP_AWARE_ERRORS_VERSION')) {
    define('WP_AWARE_ERRORS_VERSION', '0.3.4');
}
if (! defined('WP_AWARE_ERRORS_FILE')) {
    define('WP_AWARE_ERRORS_FILE', __FILE__);
}
if (! defined('WP_AWARE_ERRORS_DIR')) {
    define('WP_AWARE_ERRORS_DIR', __DIR__);
}

if (class_exists('Hensh\\WpAwareErrors\\Bootstrap', false)) {
    return;
}

// Third-party libraries are scoped by Strauss into vendor-prefixed/ under the
// Hensh\WpAwareErrors\Vendor\ namespace, so they cannot clash with copies
// bundled by other plugins. The unscoped vendor/ directory is development-only.
// Only the detailed error page uses them, so their autoloader (a large classmap
// plus helper files) is loaded on first use, not on every request.
if (! defined('WP_AWARE_ERRORS_DISABLE_COMPOSER_AUTOLOAD')) {
    spl_autoload_register(static function (string $class): void {
        static $loaded = false;
        if ($loaded || ! str_starts_with($class, 'Hensh\\WpAwareErrors\\Vendor\\')) {
            return;
        }
        $loaded = true;

        $vendor = __DIR__ . '/vendor-prefixed/autoload.php';
        if (is_readable($vendor)) {
            (require $vendor)->loadClass($class);
        }
    });
}

require_once __DIR__ . '/autoload.php';

\Hensh\WpAwareErrors\Bootstrap::boot(__FILE__);
