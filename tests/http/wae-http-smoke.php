<?php

declare(strict_types=1);

/**
 * Test-only MU-plugin used by tests/http/run.sh in a disposable WordPress
 * installation. It simulates a frontend exception and an administrator session.
 */

// An older WordPress would otherwise update itself in the background, in the middle of the tests.
add_filter('automatic_updater_disabled', '__return_true');

add_action('init', static function (): void {
    if (! isset($_GET['wae_http_smoke']) && ! isset($_GET['wae_http_wp_die_fatal'])) {
        return;
    }

    if (isset($_GET['wae_http_admin'])) {
        $user = get_user_by('login', 'admin');
        if ($user) {
            wp_set_current_user($user->ID);
        }
    }

    if (isset($_GET['wae_http_wp_die_fatal'])) {
        wp_die(new WP_Error('internal_server_error', 'HTTP wp_die fatal password=TEST_PASSWORD_123', [
            'error' => [
                'type' => E_ERROR,
                'message' => 'HTTP wp_die fatal password=TEST_PASSWORD_123',
                'file' => __FILE__,
                'line' => __LINE__,
            ],
        ]));
    }

    // A page that fails halfway through sending a file, inside a buffer that cannot be closed.
    if (isset($_GET['wae_http_partial'])) {
        ob_start(null, 0, 0);
        ob_start();
        header('Content-Length: 5');
        header('Content-Disposition: attachment; filename="report.csv"');
        echo 'HALF_FINISHED_PAGE';
    }
    // PHP prints native fatal errors itself when display_errors is on.
    if (isset($_GET['wae_http_native'])) {
        ini_set('memory_limit', '64M');
        str_repeat('x', 1024 * 1024 * 1024);
    }
    // Many small allocations leave no memory at all to build an error page with.
    if (isset($_GET['wae_http_oom'])) {
        ini_set('memory_limit', '64M');
        $objects = [];
        while (true) {
            $objects[] = new stdClass();
        }
    }

    throw new RuntimeException('HTTP smoke password=TEST_PASSWORD_123 token=TEST_TOKEN_123');
});
