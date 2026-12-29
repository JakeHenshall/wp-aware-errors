<?php
/**
 * Plugin Name: WP Aware Errors
 * Plugin URI:  https://nought.digital/suite/wp-aware-errors
 * Description: WordPress context on Spatie Ignition: component ownership, hooks, compatibility, WooCommerce, solutions and local error history.
 * Version:     0.3.5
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

// Clearing up when the plugin is deleted. There is no uninstall.php, because Freemius refuses a plugin that has one.
if (! function_exists('wp_aware_errors_uninstall')) {
    /** What WordPress runs when the plugin is deleted. */
    function wp_aware_errors_uninstall(): void
    {
        // Nothing else runs for this: Freemius' own callback is a fatal error where Freemius is not loaded.
        $action = (string) current_filter();
        remove_all_actions($action);

        // Deleting a spare copy in another folder must leave the settings of the one in use.
        if ($action !== 'uninstall_' . plugin_basename(__FILE__)) {
            return;
        }

        delete_option('wp_aware_errors_theme');
        delete_option('wp_aware_errors_history_v1');
        delete_option('wp_aware_errors_history_schema');
        delete_option('wp_aware_errors_history_legacy_notice');
        delete_option('wp_aware_errors_history_quarantine');
        delete_option('wp_aware_errors_early_fatal_references');
    }

    /** Tells WordPress to run it. */
    function wp_aware_errors_register_uninstall(): void
    {
        // On a network, plugins are deleted from the main site, so WordPress looks there.
        $elsewhere = is_multisite() && ! is_main_site();
        if ($elsewhere) {
            switch_to_blog(get_main_site_id());
        }
        register_uninstall_hook(__FILE__, 'wp_aware_errors_uninstall');
        if ($elsewhere) {
            restore_current_blog();
        }
    }
}
// Priority 100: after Freemius, which drops the record on activation and writes its own on deactivation.
add_action('activate_' . plugin_basename(__FILE__), 'wp_aware_errors_register_uninstall', 100);
add_action('deactivate_' . plugin_basename(__FILE__), 'wp_aware_errors_register_uninstall', 100);
// Whatever the record says, WordPress loads this file and then does this action.
add_action('uninstall_' . plugin_basename(__FILE__), 'wp_aware_errors_uninstall', 1);
if (did_action('pre_uninstall_plugin')) {
    return; // Being deleted, so nothing else may start, or write back what is about to go.
}

if (! defined('WP_AWARE_ERRORS_VERSION')) {
    define('WP_AWARE_ERRORS_VERSION', '0.3.5');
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
$vendor = __DIR__ . '/vendor-prefixed/autoload.php';
if (! defined('WP_AWARE_ERRORS_DISABLE_COMPOSER_AUTOLOAD') && is_readable($vendor)) {
    require_once $vendor;
}

require_once __DIR__ . '/autoload.php';

\Hensh\WpAwareErrors\Bootstrap::boot(__FILE__);

// Last, so that errors are handled whatever happens in here.
require_once __DIR__ . '/freemius-init.php';
wp_aware_errors_fs();
