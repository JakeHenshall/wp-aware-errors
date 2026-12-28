<?php
/**
 * Freemius: optional usage tracking, off until an administrator allows it.
 *
 * Loaded by wp-aware-errors.php after the error handler is registered, and
 * never needed by it: without the SDK, or if it fails, the plugin works as it
 * always has. The drop-in (dropins/fatal-error-handler.php) does not load it.
 *
 * The SDK is in freemius/ and not in vendor-prefixed/: copies of it in
 * different plugins agree through global names on the newest one to load, so
 * it must not be prefixed.
 *
 * No namespace, so that the functions can be called from anywhere.
 */

declare(strict_types=1);

if (! defined('ABSPATH')) {
    exit;
}

if (! function_exists('wp_aware_errors_fs_is_needed')) {
    /**
     * Only for a normal plugin (the SDK looks it up among the installed
     * plugins, where a copy in a theme or mu-plugins is not), and only in
     * wp-admin, scheduled tasks and WP-CLI. Visitors' page views do not load it.
     */
    function wp_aware_errors_fs_is_needed(): bool
    {
        if (! \Hensh\WpAwareErrors\Runtime::installation()->isPlugin()) {
            return false;
        }

        return is_admin()
            || wp_doing_cron()
            || (defined('WP_CLI') && WP_CLI)
            // Scheduled tasks then run inside a page view.
            || (defined('ALTERNATE_WP_CRON') && ALTERNATE_WP_CRON);
    }
}

if (! function_exists('wp_aware_errors_fs')) {
    /**
     * The plugin's Freemius instance, or false where the SDK is not loaded.
     *
     * @return \Freemius|false
     */
    function wp_aware_errors_fs()
    {
        global $wp_aware_errors_fs;

        if (isset($wp_aware_errors_fs)) {
            return $wp_aware_errors_fs;
        }

        // Set first: an error while the SDK loads can lead back here.
        $wp_aware_errors_fs = false;

        try {
            $start = __DIR__ . '/freemius/start.php';
            if (! wp_aware_errors_fs_is_needed() || ! is_file($start)) {
                return false;
            }

            require_once $start;

            // Freemius' deployment rewrites this call: keep the array literal.
            // The public key is meant to be public; never add a secret key.
            $fs = fs_dynamic_init(array(
                'id'                  => '51611',
                'slug'                => 'wp-aware-errors',
                'type'                => 'plugin',
                'public_key'          => 'pk_ca9e6c3c7a5d176f774be16ac53be',
                'is_premium'          => false,
                'has_premium_version' => false,
                'has_paid_plans'      => false,
                'has_addons'          => false,
                'is_org_compliant'    => false,
                'menu'                => array(
                    'slug'        => 'wp-aware-errors',
                    'first-path'  => 'tools.php?page=wp-aware-errors',
                    'account'     => false,
                    'pricing'     => false,
                    'contact'     => false,
                    'support'     => false,
                    'affiliation' => false,
                    'parent'      => array(
                        'slug' => 'tools.php',
                    ),
                ),
            ));

            // The plugin is free. The question whether to share usage data is
            // asked once, where the plugin's page opens, and can be skipped.
            $fs->add_filter('redirect_on_activation', '__return_false');
            $fs->add_filter('show_deactivation_feedback_form', '__return_false');
            $fs->add_filter('show_affiliate_program_notice', '__return_false');
            $fs->add_filter('show_trial', '__return_false');
            $fs->add_filter('show_admin_notice', 'wp_aware_errors_fs_shows_notice', 10, 2);

            $wp_aware_errors_fs = $fs;
            do_action('wp_aware_errors_fs_loaded');
        } catch (\Throwable $e) {
            // The error handler is already running. Do not hand it an error
            // that only concerns usage tracking.
            if (defined('WP_DEBUG') && WP_DEBUG) {
                error_log('WP Aware Errors usage tracking: ' . $e->getMessage());
            }
        }

        return $wp_aware_errors_fs;
    }
}

if (! function_exists('wp_aware_errors_fs_shows_notice')) {
    /**
     * Freemius' messages appear on the plugin's own pages, as the answer to
     * something done there, and never as a reminder or an offer.
     *
     * @param mixed $show
     * @param mixed $message
     */
    function wp_aware_errors_fs_shows_notice($show, $message = array()): bool
    {
        $id = is_array($message) ? (string) ($message['id'] ?? '') : '';
        $type = is_array($message) ? (string) ($message['type'] ?? '') : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Reads which page is open; changes nothing.
        $page = isset($_GET['page']) && is_string($_GET['page']) ? $_GET['page'] : '';

        return $show === true
            && str_starts_with($page, 'wp-aware-errors')
            && ! in_array($type, array('update-nag', 'promotion'), true)
            && ! in_array($id, array('connect_account', 'trial_promotion', 'affiliate_program'), true);
    }
}
