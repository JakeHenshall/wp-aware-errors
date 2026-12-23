<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors;

final class Admin
{
    /** Core admin screens (besides the plugin's own) that show the legacy-history notice. */
    private const NOTICE_SCREENS = ['index', 'plugins'];

    public static function register(): void
    {
        if (! function_exists('add_action')) return;
        add_action('admin_menu', [self::class, 'menu']);
        // The legacy migration and its notice each read a non-autoloaded option.
        // Only do that on the screens where the notice is shown, not on every
        // admin request. ErrorHistory::store() also migrates before writing.
        foreach (self::NOTICE_SCREENS as $screen) {
            add_action('load-' . $screen . '.php', [ErrorHistory::class, 'migrateLegacy']);
        }
        add_action('load-tools_page_wp-aware-errors', [ErrorHistory::class, 'migrateLegacy']);
        add_action('load-tools_page_wp-aware-errors-settings', [ErrorHistory::class, 'migrateLegacy']);
        add_action('admin_notices', [self::class, 'legacyNotice']);
        add_action('load-tools_page_wp-aware-errors', [self::class, 'maybeRenderPreview']);
        add_action('admin_post_wp_aware_errors_clear_history', [self::class, 'clearHistory']);
        add_action('admin_post_wp_aware_errors_clear_legacy_history', [self::class, 'clearLegacyHistory']);
        add_action('admin_post_wp_aware_errors_save_settings', [self::class, 'saveSettings']);
        if (Runtime::installation()->isPlugin()) {
            $pluginFile = defined('WP_AWARE_ERRORS_FILE') ? WP_AWARE_ERRORS_FILE : 'wp-aware-errors/wp-aware-errors.php';
            add_filter('plugin_action_links_' . (function_exists('plugin_basename') ? plugin_basename($pluginFile) : 'wp-aware-errors/wp-aware-errors.php'), [self::class, 'actionLinks']);
        }
    }

    public static function menu(): void
    {
        if (! function_exists('add_management_page')) return;
        add_management_page('WP Aware Errors', 'WP Aware Errors', 'manage_options', 'wp-aware-errors', [self::class, 'page']);
        add_management_page('Error screen appearance', 'Error appearance', 'manage_options', 'wp-aware-errors-settings', [self::class, 'settingsPage']);
    }

    /** @param array<int,string> $links @return array<int,string> */
    public static function actionLinks(array $links): array
    {
        if (function_exists('admin_url')) {
            array_unshift($links, '<a href="' . esc_url(admin_url('tools.php?page=wp-aware-errors-settings')) . '">Appearance</a>');
            array_unshift($links, '<a href="' . esc_url(admin_url('tools.php?page=wp-aware-errors&previews=1#wp-aware-previews')) . '">Previews</a>');
            array_unshift($links, '<a href="' . esc_url(admin_url('tools.php?page=wp-aware-errors')) . '">Errors</a>');
        }
        return $links;
    }

    public static function clearHistory(): void
    {
        if (! self::clearHistoryData()) {
            wp_die('Not allowed.', '', ['response' => 403]);
        }
        wp_safe_redirect(admin_url('tools.php?page=wp-aware-errors&cleared=1'));
        exit;
    }

    public static function clearLegacyHistory(): void
    {
        if (! self::clearLegacyHistoryData()) {
            wp_die('Not allowed.', '', ['response' => 403]);
        }
        wp_safe_redirect(admin_url('tools.php?page=wp-aware-errors&legacy_cleared=1'));
        exit;
    }

    public static function clearHistoryData(): bool
    {
        if (! current_user_can('manage_options')) {
            return false;
        }
        check_admin_referer('wp_aware_errors_clear_history');
        ErrorHistory::clear();

        return true;
    }

    public static function clearLegacyHistoryData(): bool
    {
        if (! current_user_can('manage_options')) {
            return false;
        }
        check_admin_referer('wp_aware_errors_clear_legacy_history');
        ErrorHistory::clearLegacy();

        return true;
    }

    public static function legacyNotice(): void
    {
        if (! current_user_can('manage_options') || ! self::isNoticeScreen() || ! ErrorHistory::hasLegacyNotice()) {
            return;
        }

        $quarantined = ErrorHistory::quarantinedCount();
        $detail = $quarantined > 0
            ? $quarantined . ' unreadable record(s) were quarantined; their raw data was discarded for security and only non-sensitive metadata remains.'
            : 'Known fields were sanitised in place.';

        echo '<div class="notice notice-warning"><p><strong>WP Aware Errors:</strong> '
            . 'Existing error history was created before the latest redaction rules. ' . esc_html($detail)
            . '</p>' . self::clearForm('wp_aware_errors_clear_legacy_history', 'Clear legacy error history', 'Delete the older error records? This cannot be undone.') . '</div>';
    }

    /** A POST form, so that nothing is deleted by following, prefetching or restoring a link. */
    private static function clearForm(string $action, string $label, string $question): string
    {
        return '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(this.dataset.confirm)" data-confirm="' . esc_attr($question) . '" style="margin:.75em 0">'
            . '<input type="hidden" name="action" value="' . esc_attr($action) . '">'
            . '<input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce($action)) . '">'
            . '<button type="submit" class="button">' . esc_html($label) . '</button></form>';
    }

    private static function isNoticeScreen(): bool
    {
        if (! function_exists('get_current_screen')) {
            return false;
        }
        $screen = get_current_screen();
        $id = is_object($screen) ? (string) ($screen->id ?? '') : '';

        return in_array($id, ['dashboard', 'plugins', 'plugins-network', 'tools_page_wp-aware-errors', 'tools_page_wp-aware-errors-settings'], true);
    }

    public static function maybeRenderPreview(): void
    {
        if (! current_user_can('manage_options')) {
            return;
        }
        $raw = $_GET['preview'] ?? '';
        $slug = is_string($raw) ? sanitize_key(wp_unslash($raw)) : '';
        if ($slug === '' || ! ErrorPreview::has($slug)) {
            return;
        }
        check_admin_referer('wp_aware_errors_preview');
        $frame = $_GET['frame'] ?? '';
        $framed = is_string($frame) && wp_unslash($frame) === '1';
        if (function_exists('nocache_headers')) {
            nocache_headers();
        }
        ErrorPreview::send($slug, $framed);
        exit;
    }

    public static function page(): void
    {
        if (! current_user_can('manage_options')) return;
        $history = ErrorHistory::all();
        $installation = Runtime::installation();
        $requestedRaw = $_GET['preview'] ?? '';
        $requested = is_string($requestedRaw) ? sanitize_key(wp_unslash($requestedRaw)) : '';
        echo '<div class="wrap"><h1>WP Aware Errors</h1>';
        $version = defined('WP_AWARE_ERRORS_VERSION') ? (string) WP_AWARE_ERRORS_VERSION : 'dev';
        echo '<p><strong>Running as:</strong> ' . esc_html($installation->label) . ' &nbsp; <strong>Version:</strong> ' . esc_html($version) . ' &nbsp; <a href="' . esc_url(admin_url('tools.php?page=wp-aware-errors-settings')) . '">Appearance</a></p>';
        if (isset($_GET['cleared'])) {
            echo '<div class="notice notice-success is-dismissible"><p>Error history cleared.</p></div>';
        }
        if (isset($_GET['legacy_cleared'])) {
            echo '<div class="notice notice-success is-dismissible"><p>Legacy error history cleared.</p></div>';
        }
        if ($requested !== '' && ! ErrorPreview::has($requested)) {
            echo '<div class="notice notice-warning"><p>That error preview does not exist.</p></div>';
        }
        echo '<style>
.wp-aware-history{table-layout:fixed;margin:12px 0}
.wp-aware-history th:first-child{width:40%}
.wp-aware-history th:nth-child(2){width:17%}
.wp-aware-history th:nth-child(4){width:20%}
.wp-aware-history td{overflow-wrap:anywhere}
.wp-aware-history code{padding:0;background:none;font-size:12px}
.wp-aware-history small{display:block;margin-top:4px;color:#50575e;font-size:12px}
@media screen and (max-width:782px){
.wp-aware-history,.wp-aware-history tbody,.wp-aware-history tr,.wp-aware-history td{display:block;width:auto}
.wp-aware-history thead{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)}
.wp-aware-history tr{padding:8px 0;border-bottom:1px solid #c3c4c7}
.wp-aware-history td{padding:4px 12px}
.wp-aware-history td::before{content:attr(data-label);display:block;color:#50575e;font-size:12px}
}
</style>';
        $earlyReferences = ErrorHistory::earlyReferences();
        self::recentErrors($history);
        self::earlyFatals($earlyReferences);
        if ($history !== [] || $earlyReferences !== []) {
            echo self::clearForm('wp_aware_errors_clear_history', 'Clear history', 'Delete all recorded errors and references? This cannot be undone.');
        }
        self::previews(isset($_GET['previews']));
        echo '</div>';
    }

    /** @param list<array<string,mixed>> $history */
    private static function recentErrors(array $history): void
    {
        echo '<h2>Recent errors</h2>';
        if (! ErrorHistory::enabled()) {
            echo '<div class="notice notice-info inline"><p>History is turned off by <code>WP_AWARE_ERRORS_HISTORY</code>. New errors are only written to the server error log as references.</p></div>';
        }
        if ($history === []) {
            if (ErrorHistory::enabled()) {
                echo '<p>No errors recorded yet. When a visitor reports a <code>WAE-…</code> reference, look it up here.</p>';
            }
            return;
        }

        echo '<p>Newest first. Only a short, redacted summary of each error is kept, in this site\'s own database.</p>';
        echo '<table class="widefat striped wp-aware-history" role="table"><caption class="screen-reader-text">Recent errors</caption><thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Error</th><th scope="col" role="columnheader">Source</th><th scope="col" role="columnheader">Request</th><th scope="col" role="columnheader">Time and reference</th></tr></thead><tbody role="rowgroup">';
        foreach ($history as $row) {
            // ErrorHistory::all() has already redacted every field.
            $request = trim((string) $row['method'] . ' ' . (string) $row['uri']);
            $location = (string) $row['file'] . ((int) $row['line'] > 0 ? ':' . (int) $row['line'] : '');
            echo '<tr role="row">'
                . self::cell('Error', '<strong>' . esc_html((string) $row['type']) . '</strong><br>' . esc_html((string) $row['message']) . '<small><code>' . esc_html($location) . '</code></small>')
                . self::cell('Source', esc_html(self::source($row)))
                . self::cell('Request', esc_html($request !== '' ? $request : '—')
                    . ($row['ajax_action'] !== '' ? '<small>AJAX ' . esc_html((string) $row['ajax_action']) . '</small>' : '')
                    . ($row['rest_route'] !== '' ? '<small>REST ' . esc_html((string) $row['rest_route']) . '</small>' : ''))
                . self::cell('Time and reference', self::time((string) $row['time']) . '<small><code>' . esc_html($row['reference'] !== '' ? (string) $row['reference'] : '—') . '</code></small>')
                . '</tr>';
        }
        echo '</tbody></table>';
    }

    /** @param list<array{reference:string,time:string}> $references */
    private static function earlyFatals(array $references): void
    {
        if ($references === []) {
            return;
        }

        echo '<h2>Early fatal references</h2>';
        echo '<p>These errors happened before the full plugin had loaded, so only a reference was kept. Search the server error log for the details.</p>';
        echo '<table class="widefat striped wp-aware-history" role="table"><caption class="screen-reader-text">Early fatal references</caption><thead role="rowgroup"><tr role="row"><th scope="col" role="columnheader">Reference</th><th scope="col" role="columnheader">Time</th></tr></thead><tbody role="rowgroup">';
        foreach ($references as $early) {
            echo '<tr role="row">' . self::cell('Reference', '<code>' . esc_html($early['reference']) . '</code>') . self::cell('Time', self::time($early['time'])) . '</tr>';
        }
        echo '</tbody></table>';
    }

    /**
     * Errors shown to visitors are stored without a source, because working it out
     * would slow down the public error page. The file is enough to do it here.
     *
     * @param array<string,mixed> $row
     */
    private static function source(array $row): string
    {
        $source = (string) $row['source'];
        $file = (string) $row['file'];
        if ($source !== 'Unknown' || $file === '') {
            return $source;
        }
        $absolute = str_starts_with($file, '/') || preg_match('#^[A-Za-z]:/#', $file) === 1;

        return (string) FrameClassifier::classify($absolute ? $file : ABSPATH . $file)['label'];
    }

    private static function cell(string $label, string $html): string
    {
        return '<td role="cell" data-label="' . esc_attr($label) . '">' . $html . '</td>';
    }

    /** Shows a stored UTC time in the site's own time zone and format. */
    private static function time(string $time): string
    {
        $timestamp = strtotime($time);
        if ($timestamp === false) {
            return esc_html($time !== '' ? $time : '—');
        }

        $format = get_option('date_format') . ' ' . get_option('time_format');
        return '<time datetime="' . esc_attr(gmdate('c', $timestamp)) . '">' . esc_html((string) wp_date($format, $timestamp)) . '</time>';
    }

    /** Each thumbnail loads a full error page, so they stay closed until asked for. */
    private static function previews(bool $open): void
    {
        echo '<h2 id="wp-aware-previews">Error page previews</h2>';
        echo '<p>See what administrators see when something breaks. Each preview throws a real PHP error and shows it with <a href="https://github.com/spatie/ignition" target="_blank" rel="noopener noreferrer">Spatie Ignition<span class="screen-reader-text"> (opens in a new tab)</span></a>. Previews are not added to the history.</p>';
        echo '<details class="wp-aware-previews-toggle"' . ($open ? ' open' : '') . '><summary>All previews</summary>';
        echo '<style>
.wp-aware-previews-toggle>summary{width:max-content;padding:6px 2px;color:#c2410c;font-weight:600;cursor:pointer}
.wp-aware-previews-toggle>summary:focus-visible{outline:2px solid #c2410c;outline-offset:2px}
.wp-aware-previews{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,300px),1fr));gap:16px;margin:16px 0 28px}
.wp-aware-preview{position:relative;display:flex;flex-direction:column;background:#fff;border:1px solid #c3c4c7;border-radius:8px;overflow:hidden;box-shadow:0 1px 1px rgba(0,0,0,.04)}
.wp-aware-preview:hover,.wp-aware-preview:focus-within{border-color:#c2410c;box-shadow:0 0 0 1px #c2410c}
.wp-aware-preview-shot{height:230px;overflow:hidden;background:#0b0d10;pointer-events:none}.wp-aware-preview-shot.is-light{background:#f6f4f1}
.wp-aware-preview-shot iframe{width:1440px;height:980px;border:0;transform:scale(.22);transform-origin:top left}
@supports (width:1cqw){.wp-aware-preview-shot{container-type:inline-size}.wp-aware-preview-shot iframe{transform:scale(calc(100cqw / 1440px))}}
.wp-aware-preview-body{padding:12px 14px 14px}
.wp-aware-preview-kicker{margin:0 0 4px;color:#c2410c;font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase}
.wp-aware-preview-body h3{margin:0 0 6px;font-size:15px}
.wp-aware-preview-body p{margin:0;color:#50575e}
.wp-aware-preview-go{display:inline-flex;align-items:center;gap:6px;margin-top:12px;color:#c2410c;font-size:13px;font-weight:600}
.wp-aware-preview-go:after{content:"\\2192"}
.wp-aware-preview:hover .wp-aware-preview-go,.wp-aware-preview:focus-within .wp-aware-preview-go{color:#9a3412}
.wp-aware-preview > a.wp-aware-preview-link,.wp-aware-preview > a.wp-aware-preview-link:hover,.wp-aware-preview > a.wp-aware-preview-link:focus,.wp-aware-preview > a.wp-aware-preview-link:active{position:absolute;inset:0;z-index:2;overflow:hidden;color:transparent;background:transparent;text-decoration:none;box-shadow:none;outline:none}
.wp-aware-preview:focus-within{outline:2px solid #c2410c;outline-offset:2px}
</style>';
        echo '<div class="wp-aware-previews">';
        foreach (ErrorPreview::catalog() as $item) {
            $url = add_query_arg([
                'preview' => $item['slug'],
                '_wpnonce' => wp_create_nonce('wp_aware_errors_preview'),
            ], admin_url('tools.php?page=wp-aware-errors'));
            $frame = add_query_arg('frame', '1', $url);
            echo '<article class="wp-aware-preview">';
            echo '<div class="wp-aware-preview-shot' . (Settings::theme() === 'light' ? ' is-light' : '') . '" aria-hidden="true" inert><iframe src="' . esc_url($frame) . '" loading="lazy" tabindex="-1" title="' . esc_attr('Preview: ' . $item['title']) . '" sandbox="allow-scripts allow-same-origin" referrerpolicy="no-referrer"></iframe></div>';
            echo '<div class="wp-aware-preview-body"><p class="wp-aware-preview-kicker">' . esc_html($item['kicker']) . '</p><h3>' . esc_html($item['title']) . '</h3><p>' . esc_html($item['summary']) . '</p><span class="wp-aware-preview-go">Open preview</span></div>';
            echo '<a class="wp-aware-preview-link" target="_blank" rel="noopener noreferrer" href="' . esc_url($url) . '"><span class="screen-reader-text">Open preview: ' . esc_html($item['title']) . ' (opens in a new tab)</span></a>';
            echo '</article>';
        }
        echo '</div></details>';
    }

    public static function settingsPage(): void
    {
        if (! current_user_can('manage_options')) return;
        $theme = Settings::theme();
        $preview = add_query_arg([
            'preview' => 'white-screen',
            '_wpnonce' => wp_create_nonce('wp_aware_errors_preview'),
        ], admin_url('tools.php?page=wp-aware-errors'));
        echo '<div class="wrap" style="max-width:680px">';
        echo '<h1>Error screen appearance</h1>';
        if (isset($_GET['updated'])) {
            echo '<div class="notice notice-success is-dismissible"><p>Saved. Live errors and previews use this appearance.</p></div>';
        }
        echo '<p>This applies to every error screen: the detailed page, its previews and the page visitors see. It does not change which errors are shown.</p>';
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('wp_aware_errors_save_settings');
        echo '<input type="hidden" name="action" value="wp_aware_errors_save_settings">';
        echo '<style>
.wp-aware-themes{display:flex;gap:12px;margin:16px 0;padding:0;border:0;flex-wrap:wrap}
.wp-aware-themes label{display:flex;gap:12px;align-items:center;flex:1;min-width:220px;margin:0;padding:12px;border:1px solid #c3c4c7;border-radius:8px;background:#fff;cursor:pointer}
.wp-aware-themes label:has(input:checked){border-color:#c2410c;box-shadow:0 0 0 1px #c2410c}
.wp-aware-themes label:focus-within{outline:2px solid #c2410c;outline-offset:2px}
.wp-aware-themes small{display:block;color:#50575e}
.wp-aware-themes .swatch{box-sizing:border-box;width:72px;height:48px;border:1px solid #c3c4c7;border-top:6px solid #e24a28;border-radius:6px;flex:none}
.wp-aware-themes .swatch.dark{background:#0b0d10}
.wp-aware-themes .swatch.light{background:#f6f4f1}
</style>';
        echo '<fieldset class="wp-aware-themes"><legend class="screen-reader-text">Error screen theme</legend>';
        foreach (['dark' => ['Dark', 'Default'], 'light' => ['Light', 'Same layout, light background']] as $value => $label) {
            echo '<label><input type="radio" name="wp_aware_errors_theme" value="' . esc_attr($value) . '"' . ($theme === $value ? ' checked' : '') . '>';
            echo '<span class="swatch ' . esc_attr($value) . '" aria-hidden="true"></span>';
            echo '<span><strong>' . esc_html($label[0]) . '</strong><small>' . esc_html($label[1]) . '</small></span></label>';
        }
        echo '</fieldset>';
        echo '<p><button class="button button-primary">Save appearance</button> ';
        echo '<a class="button" target="_blank" rel="noopener noreferrer" href="' . esc_url($preview) . '">Preview white screen<span class="screen-reader-text"> (opens in a new tab)</span></a></p>';
        echo '<p class="description">The preview uses the saved choice. Save first, then open it.</p>';
        echo '</form></div>';
    }

    public static function saveSettings(): void
    {
        if (! self::persistSettings()) {
            wp_die('Not allowed.', '', ['response' => 403]);
        }

        wp_safe_redirect(admin_url('tools.php?page=wp-aware-errors-settings&updated=1'));
        exit;
    }

    /**
     * Validates and persists the settings form. Kept separate from redirect/exit
     * so integration tests can verify nonce and persistence behaviour.
     */
    public static function persistSettings(): bool
    {
        if (! current_user_can('manage_options')) {
            return false;
        }

        check_admin_referer('wp_aware_errors_save_settings');

        $raw = $_POST['wp_aware_errors_theme'] ?? 'dark';
        $theme = is_string($raw) ? sanitize_key(wp_unslash($raw)) : 'dark';
        if (! in_array($theme, ['dark', 'light'], true)) {
            $theme = 'dark';
        }

        update_option(Settings::OPTION, $theme, false);

        return true;
    }
}
