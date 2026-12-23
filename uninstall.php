<?php

declare(strict_types=1);

if (! defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

(static function (): void {
    $deleteOptions = static function (): void {
        delete_option('wp_aware_errors_theme');
        delete_option('wp_aware_errors_history_v1');
        delete_option('wp_aware_errors_history_schema');
        delete_option('wp_aware_errors_history_legacy_notice');
        delete_option('wp_aware_errors_history_quarantine');
        delete_option('wp_aware_errors_early_fatal_references');
    };

    if (! is_multisite()) {
        $deleteOptions();
        return;
    }

    // Every site in a network keeps its own history and appearance.
    foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $siteId) {
        switch_to_blog((int) $siteId);
        $deleteOptions();
        restore_current_blog();
    }
})();
