<?php
/**
 * Optional WordPress fatal error handler drop-in for WP Aware Errors.
 *
 * Copy this file to: wp-content/fatal-error-handler.php
 *
 * WordPress loads this very early. It intentionally contains a tiny standalone
 * renderer so fatal errors can still be identified even when normal plugins do
 * not finish loading.
 */

declare(strict_types=1);

if (! defined('ABSPATH') || ! class_exists('WP_Fatal_Error_Handler')) {
    return null;
}

final class WP_Aware_Errors_Fatal_Handler extends WP_Fatal_Error_Handler
{
    private const DETAIL_CSS = '*{box-sizing:border-box}'
        . ':root{color-scheme:dark;--bg:#0b0d10;--panel:#11151a;--line:#252b33;--text:#edf2f7;--muted:#8e99a8;--accent:#ff5a36;--hot:rgba(255,90,54,.12)}'
        . ':root.theme-light{color-scheme:light;--bg:#f6f4f1;--panel:#fff;--line:#e6e0d8;--text:#1d1a17;--muted:#6f6862;--accent:#c2410c;--hot:rgba(194,65,12,.08)}'
        . 'body{margin:0;background:var(--bg);color:var(--text);font:15px/1.55 system-ui,sans-serif}'
        . 'main{min-height:100vh;min-height:100dvh;padding:32px 40px;display:flex;flex-direction:column}'
        . '.k{color:var(--accent);text-transform:uppercase;letter-spacing:.12em;font-size:11px;font-weight:800}'
        . 'h1{font-size:20px;margin:8px 0}'
        . '.m{margin:0;font-size:30px;line-height:1.2;font-weight:750;letter-spacing:-.025em;overflow-wrap:anywhere}'
        . '.s{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,280px),1fr));gap:12px;margin:24px 0}'
        . '.c{border:1px solid var(--line);background:var(--panel);border-radius:12px;padding:15px;overflow-wrap:anywhere}'
        . '.c span{display:block;color:var(--muted);font-size:11px;text-transform:uppercase}'
        . '.code{border:1px solid var(--line);background:var(--panel);border-radius:12px;padding:12px 0;font:13px/1.65 ui-monospace,monospace;overflow:auto}'
        . '.code:focus-visible{outline:2px solid var(--accent);outline-offset:2px}'
        . '.l{display:grid;grid-template-columns:60px auto;min-width:max-content;padding:0 16px}'
        . '.l b{color:var(--muted);text-align:right;padding-right:16px}'
        . '.l code{white-space:pre;font:inherit}'
        . '.l.hot{background:var(--hot);box-shadow:inset 3px 0 var(--accent)}'
        . '.l.hot b{color:var(--accent)}'
        . '.note{margin:0;border:1px solid var(--line);background:var(--panel);border-radius:12px;padding:15px;overflow-wrap:anywhere}'
        . '.n{color:var(--muted);margin-top:auto;padding-top:20px}'
        . '@media(max-width:600px){main{padding:20px 16px}'
        . '.m{font-size:22px}}';

    private const GENERIC_CSS = ':root{color-scheme:dark}'
        . '*{box-sizing:border-box}'
        . 'html,body{margin:0;min-height:100%;background:#0b0d10;color:#eef2f7;font:16px/1.55 ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}'
        . 'main{min-height:100vh;min-height:100dvh;display:grid;place-items:center;padding:32px 20px}'
        . '.card{width:min(620px,100%);padding:clamp(22px,5vw,36px);border:1px solid #252b33;border-radius:14px;background:#11151a;overflow-wrap:anywhere}'
        . '.site{margin:0;color:#a3adba;font-size:14px;font-weight:600}'
        . 'h1{font-size:clamp(26px,5vw,34px);line-height:1.15;margin:8px 0 12px}'
        . 'p{margin:0 0 20px;color:#c8d0da}'
        . 'code{color:#fff;font:14px ui-monospace,SFMono-Regular,Menlo,Consolas,monospace}'
        . '.home{display:inline-block;padding:10px 16px;border-radius:8px;background:#eef2f7;color:#11151a;font-weight:600;text-decoration:none}'
        . '.home:hover{background:#fff}'
        . '.home:focus-visible{outline:3px solid #ff8a72;outline-offset:3px}'
        . '.reference{margin:24px 0 0;padding-top:16px;border-top:1px solid #252b33;font-size:14px;color:#a3adba}'
        . 'html.theme-light{color-scheme:light}'
        . 'html.theme-light,html.theme-light body{background:#f6f4f1;color:#1d1a17}'
        . 'html.theme-light .card{background:#fff;border-color:#e6e0d8}'
        . 'html.theme-light p{color:#3f3a36}'
        . 'html.theme-light code{color:#1d1a17}'
        . 'html.theme-light .site,html.theme-light .reference{color:#6f6862}'
        . 'html.theme-light .reference{border-color:#e6e0d8}'
        . 'html.theme-light .home{background:#1d1a17;color:#fff}'
        . 'html.theme-light .home:hover{background:#000}'
        . 'html.theme-light .home:focus-visible{outline-color:#c2410c}';

    // A copy of the Sanitizer's constants, which cannot be assumed to load here.
    // SanitizerTest checks that the two are identical.

    /** Names that announce a secret. The lookbehinds spare words such as "bypass" and "spin". */
    private const SECRET_NAME = '(?:passwords?|passcodes?|passphrases?|passwd|(?<!by|com|tres|sur)pass\d*|pwd|secrets?|tokens?|api[_-]?keys?'
        . '|(?:private|consumer|access|licen[cs]e|encryption|activation|rp|logged[_-]in)[_-]?keys?|signatures?|authorization|authentication|auth'
        . '|cookies?(?!:\s[a-z]+\s)|phpsessid|wpnonce|nonces?|security|sessions?|salts?|card_number|cvv|otp|(?<!s)pin)(?:[_-]?(?:key|id|hash|salt)s?)?';

    /** A quoted value up to its real closing quote or the end of the text, a scheme and its token, or one word. */
    private const SECRET_VALUE = '(?:\\\\+"[^"]*"|"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+(?:"|\\\\?\z)|\'[^\'\\\\]*+(?:\\\\.[^\'\\\\]*+)*+(?:\'|\\\\?\z)'
        . '|(?:Bearer|Basic|Token|ApiKey)\s+[^\s&,;]+|Digest\s[^\r\n]+|[^\s&,;]+)';

    private const FILE_EXTENSION = '\.(?:php|phtml|js|css|json|xml|html?|txt|log|tmp|twig|map|zip|gz|png|jpe?g|gif|webp|svg|pdf|csv|sql|woff2?)\b';

    /**
     * Order matters: a scheme and its token ("Authorization: Bearer x") must be
     * consumed together.
     *
     * @var array<string,string>
     */
    private const SECRET_PATTERNS = [
        '/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?(?:-----END [A-Z ]*PRIVATE KEY-----|\z)/s' => '••••',
        // A password may hold "@", "#" or "?", so read up to the last "@" before the path.
        '~([a-z][a-z0-9+.\-]*://)[^/\s"\'<>]+@~i' => '$1••••@',
        '/\b(cookie:\s*)(?=[^\s=;]+=)[^\r\n]+/i' => '$1••••',
        '/((?:wordpress|wp-postpass)_[a-z_]*[a-f0-9]{32}=)[^\s;,"\']+/i' => '$1••••',
        // print_r() output has no quotes, so its values run to the next entry or line.
        '/(\[[^\]\r\n]{0,64}?' . self::SECRET_NAME . '\]\s*=>\s*)(?!["\'])[^\r\n]+?(?=\s+\[[^\]\r\n]*\]\s*=>|[\r\n]|\z)/i' => '$1••••',
        // name=value, name: value, "name":"value", [name] => value, name%3Dvalue and define('name', 'value').
        '/(' . self::SECRET_NAME . '(?:\\\\*(?:["\'`\]]|%5D)?\s*(?:=>|=|:(?!:)|%3D)|["\']\s*,(?=\s*["\']))\s*)' . self::SECRET_VALUE . '/is' => '$1••••',
        // Spare prose such as "Basic settings": a token is long, mixed-case or has digits.
        '/\b((?i:Bearer|Basic))\s+(?=[\w\-.~+\/]{6})(?=[\w\-.~+\/]*(?:[0-9=]|[a-z][A-Z]|[A-Z]{6})|[\w\-.~+\/]{16})[\w\-.~+\/]+=*/' => '$1 ••••',
        '/([?&](?:key|code|hash|sig|sid)=)[^&#\s"\']{6,}/i' => '$1••••',
        '/\b(?:sk|pk|rk)[-_](?:live|test)[-_][A-Za-z0-9_-]{4,}\b/i' => '••••',
        '/\bsk-[A-Za-z0-9_-]{8,}\b/i' => '••••',
        '/\beyJ[A-Za-z0-9_-]{8,}(?:\.[A-Za-z0-9_-]+){1,2}/' => '••••',
        '/\b(?:gh[pousr]_[A-Za-z0-9]{20,}|github_pat_\w{20,}|glpat-[\w-]{16,}|xox[a-z]-[A-Za-z0-9-]{10,}|whsec_[A-Za-z0-9]{16,}|c[ks]_[a-f0-9]{40}|A(?:KIA|SIA)[A-Z0-9]{16}|AIza[\w-]{30,})/' => '••••',
        '/\b(?:SG\.[\w-]{16,}\.[\w-]{16,}|npm_[A-Za-z0-9]{30,}|shp[a-z]{2}_[a-f0-9]{32}|GOCSPX-[\w-]{20,}|ya29\.[\w-]{20,}|(?:AC|SK)[a-f0-9]{32}\b)/' => '••••',
        '~(\bhooks\.slack\.com/\w+/|\bdiscord(?:app)?\.com/api/webhooks/)[^\s"\'<>]+~i' => '$1••••',
        // Password hashes, and the six groups of four that WordPress uses for application passwords.
        '~\$(?:P|H|wp|2[abxy]|argon2\w*|generic)\$[\w./$=,+\-]{20,}~' => '••••',
        '/\b(?=[A-Za-z0-9 ]{0,28}\d)(?=[A-Za-z0-9 ]{0,28}[A-Z])(?:[A-Za-z0-9]{4} ){5}[A-Za-z0-9]{4}\b/' => '••••',
        // Secrets with no name nearby: long hexadecimal strings, then long strings whose digits sit
        // between letters. Generated class names and cache file names look alike but are spared.
        '/(?<!\w)(?=[a-f]*\d)[a-f0-9]{32,}+(?!\w|' . self::FILE_EXTENSION . ')/i' => '••••',
        '/(?<!\w)(?=(?:[a-z0-9]*?[a-z]\d++(?=[a-z])){3})[a-z0-9]{32,}+(?!\w|' . self::FILE_EXTENSION . ')/' => '••••',
        '/(?<![\w\-])(?!Composer(?:Autoloader|Static)Init)(?=[\w\-]*[A-Z])(?=[\w\-]*[a-z])(?=(?:[\w\-]*?[A-Za-z]\d++(?=[A-Za-z])){2})(?:(?=(?:[\w\-]*?[A-Za-z]\d++(?=[A-Za-z])){3})[\w\-]{24,}+|[\w\-]{32,}+)(?!' . self::FILE_EXTENSION . ')/' => '••••',
    ];

    /** A query that touches a secret column. Its values are positional, so all are hidden. */
    private const SQL_QUERY = '/\b(?:SELECT\s[^;]*?\sFROM|INSERT\s+(?:\w+\s+)?INTO|REPLACE\s+INTO|UPDATE\s+(?:LOW_PRIORITY\s+)?(?:IGNORE\s+)?\S+\s+SET|DELETE\s+(?:\S+\s+)?FROM)\s/i';
    private const SQL_SECRET_COLUMN = '/passw|_pass\b|pwd|activation_key|private_key|consumer_key|access_key|encryption_key|licen[cs]e_key|api_?key|auth_key|secret|token|session|salt/i';
    /** MySQL quotes the rest of the query in a syntax error, unescaped. */
    private const SQL_ERROR_FRAGMENT = '/\bnear \'.*?(?=\' at line|\z)/s';
    /** Comments and quoted values. An apostrophe after a letter ("doesn't") opens nothing, or it would swap inside and outside. */
    private const SQL_LITERALS = '~/\*.*?(?:\*/|\z)|--\s[^\n]*|(?:(?<![a-z])|(?<=\b[nxb])|(?<=like|select|then|else|and|not))\'[^\'\\\\]*+(?:(?:\\\\.|\'\')[^\'\\\\]*+)*+(?:\'|\\\\?\z)|"[^"\\\\]*+(?:(?:\\\\.|"")[^"\\\\]*+)*+(?:"|\\\\?\z)~is';
    private const UNREADABLE = '[hidden: could not be redacted safely]';

    private bool $responding = false;

    public function __construct()
    {
        // With display_errors on, PHP prints native fatal errors, file paths included, to
        // every visitor. The full plugin turns it off too, but only once it has loaded.
        $disabled = defined('WP_AWARE_ERRORS_ENABLED') && ! $this->flag(WP_AWARE_ERRORS_ENABLED);
        if (PHP_SAPI !== 'cli' && ! $disabled && ! in_array($this->environment(), ['local', 'development'], true)) {
            @ini_set('display_errors', '0');
        }
    }

    public function handle(): void
    {
        // Building any page after running out of memory needs some room first.
        if (preg_match('/allowed memory size|memory exhausted/i', (string) (error_get_last()['message'] ?? '')) === 1) {
            $limit = @ini_parse_quantity((string) ini_get('memory_limit'));
            if ($limit > 0) {
                @ini_set('memory_limit', (string) ($limit + 32 * 1024 * 1024));
            }
        }

        parent::handle();
    }

    protected function display_error_template($error, $handled): void
    {
        $this->responding = true;
        parent::display_error_template($error, $handled);
    }

    protected function display_default_error_template($error, $handled): void
    {
        $disabled = defined('WP_AWARE_ERRORS_ENABLED') && ! $this->flag(WP_AWARE_ERRORS_ENABLED);
        if ($disabled || ! $this->wantsHtml()) {
            // WordPress answers AJAX, REST and XML requests in the format they expect. It
            // also prints the error it is given, path and arguments included, whenever
            // WP_DEBUG_DISPLAY is on, which is its default. Only the full plugin needs it.
            $pass = $disabled || $this->pluginAnswers() ? $error : [];
            parent::display_default_error_template($pass, $handled);
            return;
        }

        // Tell the full plugin (when active) that this fatal has already been rendered.
        if (! defined('WP_AWARE_ERRORS_FATAL_RENDERED')) {
            define('WP_AWARE_ERRORS_FATAL_RENDERED', true);
        }

        $reference = $this->reference();

        if (! $this->canShowDetails()) {
            $this->displayGeneric($reference);
            return;
        }

        $this->storeEarlyReference($reference);
        if (function_exists('error_log')) {
            error_log('WP Aware Errors fatal reference: ' . $reference);
        }

        $message = $this->redact(is_array($error) ? (string) ($error['message'] ?? 'Unknown fatal error') : 'Unknown fatal error');
        $path = is_array($error) ? (string) ($error['file'] ?? '') : '';
        $line = is_array($error) ? (int) ($error['line'] ?? 0) : 0;
        $file = $this->resolve($path);
        $relative = $file;
        if (defined('ABSPATH')) {
            $root = str_replace('\\', '/', rtrim((string) ABSPATH, '/\\')) . '/';
            if (str_starts_with($relative, $root)) {
                $relative = substr($relative, strlen($root));
            }
        }

        $this->begin(true);

        $source = $this->classify($file);
        $code = $this->sourceEnabled()
            ? $this->source($path, $line)
            : '<p class="note">Source display is disabled. Define WP_AWARE_ERRORS_SHOW_SOURCE=true to enable it for authorised administrators.</p>';
        $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        echo '<!doctype html><html lang="en"' . $this->themeClass() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<title>Fatal Error — WP Aware Errors</title><style>' . self::DETAIL_CSS . '</style></head><body>';
        echo '<main><div class="k">WP Aware Errors · early fatal handler</div><h1>PHP Fatal Error</h1><p class="m">' . $e($message) . '</p>';
        echo '<div class="s"><div class="c"><span>Likely source</span><strong>' . $e($source) . '</strong></div><div class="c"><span>Location</span><strong>' . $e($relative . ':' . $line) . '</strong></div></div>';
        echo $code . '<div class="n">This is the early WordPress fatal-error-handler drop-in. The full plugin screen may not be available because WordPress did not finish loading.<br>Reference: <code>' . $e($reference) . '</code></div></main></body></html>';
    }

    private function displayGeneric(string $reference = ''): void
    {
        if ($reference === '') {
            $reference = $this->reference();
        }

        $this->storeEarlyReference($reference);
        if (function_exists('error_log')) {
            error_log('WP Aware Errors fatal reference: ' . $reference);
        }

        $this->begin(false);

        $e = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $site = html_entity_decode($this->option('blogname'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $home = $this->option('home');

        // A copy of GenericErrorPage, which may not be loadable here.
        echo '<!doctype html><html lang="en"' . $this->themeClass() . '><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Something went wrong</title>';
        echo '<style>' . self::GENERIC_CSS . '</style></head><body><main><div class="card">';
        echo $site !== '' ? '<p class="site" dir="auto">' . $e($site) . '</p>' : '';
        echo '<h1>Something went wrong</h1><p>The website encountered an unexpected error. Please try again in a moment.</p>';
        echo preg_match('#^https?://#i', $home) === 1 ? '<a class="home" href="' . $e(rtrim($home, '/') . '/') . '">Go to the homepage</a>' : '';
        echo '<p class="reference">If this keeps happening, contact the site and quote this reference:<br><code>' . $e($reference) . '</code></p></div></main></body></html>';
    }

    /** Clears partial output and stale headers, as ErrorOutput does in the full plugin. */
    private function begin(bool $private): void
    {
        if (! headers_sent()) {
            header('HTTP/1.1 500 Internal Server Error', true, 500);
        }
        while ($this->responding && ($level = ob_get_level()) > 0) {
            try {
                @ob_end_clean();
            } catch (\Throwable) {
            }
            if (ob_get_level() >= $level) {
                break;
            }
        }
        if (headers_sent()) {
            return;
        }

        foreach (['Content-Length', 'Content-Encoding', 'Content-Disposition', 'Content-Range', 'ETag', 'Last-Modified'] as $name) {
            header_remove($name);
        }
        header('Content-Type: text/html; charset=UTF-8');
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        if ($private) {
            header('X-Frame-Options: SAMEORIGIN');
        }
    }

    /** Whether the full plugin has loaded and will take over WordPress's response, redacted. */
    private function pluginAnswers(): bool
    {
        return function_exists('has_filter')
            && has_filter('wp_die_json_handler', ['Hensh\\WpAwareErrors\\ErrorHandler', 'filterWpDieHandler']) !== false;
    }

    private function wantsHtml(): bool
    {
        if ((defined('REST_REQUEST') && REST_REQUEST) || (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST)) {
            return false;
        }
        foreach (['wp_doing_ajax', 'wp_is_json_request', 'wp_is_jsonp_request', 'wp_is_xml_request'] as $check) {
            if (function_exists($check) && $check()) {
                return false;
            }
        }

        return true;
    }

    private function themeClass(): string
    {
        return $this->option('wp_aware_errors_theme') === 'light' ? ' class="theme-light"' : '';
    }

    private function option(string $name): string
    {
        try {
            $value = function_exists('get_option') ? get_option($name, '') : '';
        } catch (\Throwable) {
            return '';
        }

        return is_string($value) ? trim($value) : '';
    }

    /** Maps the real path of a symlinked plugin back to the plugins directory. */
    private function resolve(string $file): string
    {
        $file = str_replace('\\', '/', $file);
        foreach ((array) ($GLOBALS['wp_plugin_paths'] ?? []) as $link => $target) {
            $target = rtrim(str_replace('\\', '/', (string) $target), '/');
            if ($target !== '' && str_starts_with($file, $target . '/')) {
                return rtrim(str_replace('\\', '/', (string) $link), '/') . substr($file, strlen($target));
            }
        }

        return $file;
    }

    private function canShowDetails(): bool
    {
        try {
            if (class_exists('Hensh\\WpAwareErrors\\AccessPolicy')) {
                return \Hensh\WpAwareErrors\AccessPolicy::canViewDetails();
            }
        } catch (\Throwable) {
        }

        try {
            $env = $this->environment();
            if ($this->isAuthorizedAdmin()) {
                if ($env === 'production') {
                    return $this->explicitEnabled() && $this->allowProduction();
                }
                if ($env === 'staging') {
                    return $this->explicitEnabled();
                }

                return in_array($env, ['local', 'development'], true);
            }

            return in_array($env, ['local', 'development'], true) && $this->anonymousAllowed();
        } catch (\Throwable) {
            return false;
        }
    }

    private function isAuthorizedAdmin(): bool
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

    private function sourceEnabled(): bool
    {
        return defined('WP_AWARE_ERRORS_SHOW_SOURCE') && $this->flag(WP_AWARE_ERRORS_SHOW_SOURCE);
    }

    /** Works as Sanitizer::text() does. */
    private function redact(string $value): string
    {
        if (strlen($value) > 2000) {
            $value = substr($value, 0, 2000) . '…';
        }

        if (preg_match(self::SQL_SECRET_COLUMN, $value) !== 0) {
            $value = preg_replace(self::SQL_ERROR_FRAGMENT, "near '••••", $value);
            if ($value !== null && preg_match(self::SQL_QUERY, $value) !== 0) {
                $value = preg_replace(self::SQL_LITERALS, "'••••'", $value);
            }
        }
        foreach (self::SECRET_PATTERNS as $pattern => $replacement) {
            if ($value === null) {
                break;
            }
            $value = preg_replace($pattern, $replacement, $value);
        }

        // A regex failure must hide the text, not let it through unredacted.
        return $value ?? self::UNREADABLE;
    }

    /**
     * Persist only the opaque reference and timestamp. This does not depend on
     * the full plugin being loaded and never stores exception text or paths.
     */
    private function storeEarlyReference(string $reference): void
    {
        try {
            if (class_exists('Hensh\\WpAwareErrors\\ErrorHistory')) {
                \Hensh\WpAwareErrors\ErrorHistory::addEarlyReference($reference);
                return;
            }

            if (! function_exists('get_option') || ! function_exists('update_option')) {
                return;
            }

            $references = get_option('wp_aware_errors_early_fatal_references', []);
            if (! is_array($references)) {
                $references = [];
            }
            $references[] = [
                'reference' => $reference,
                'time' => gmdate('c'),
            ];
            update_option('wp_aware_errors_early_fatal_references', array_slice($references, -10), false);
        } catch (\Throwable) {
        }
    }

    private function anonymousAllowed(): bool
    {
        $env = $this->environment();
        if (! in_array($env, ['local', 'development'], true)) {
            return false;
        }

        return defined('WP_AWARE_ERRORS_ALLOW_ANONYMOUS') && $this->flag(WP_AWARE_ERRORS_ALLOW_ANONYMOUS);
    }

    private function explicitEnabled(): bool
    {
        return defined('WP_AWARE_ERRORS_ENABLED') && $this->flag(WP_AWARE_ERRORS_ENABLED);
    }

    private function allowProduction(): bool
    {
        return defined('WP_AWARE_ERRORS_ALLOW_PRODUCTION') && $this->flag(WP_AWARE_ERRORS_ALLOW_PRODUCTION);
    }

    private function environment(): string
    {
        $env = function_exists('wp_get_environment_type')
            ? (string) wp_get_environment_type()
            : (defined('WP_ENVIRONMENT_TYPE') ? (string) WP_ENVIRONMENT_TYPE : 'production');
        $env = strtolower(trim($env));

        return in_array($env, ['local', 'development', 'staging', 'production'], true)
            ? $env
            : 'production';
    }

    private function reference(): string
    {
        try {
            return 'WAE-' . strtoupper(bin2hex(random_bytes(8)));
        } catch (\Throwable) {
            return 'WAE-' . strtoupper(substr(hash('sha256', uniqid('', true) . microtime(true)), 0, 16));
        }
    }

    private function flag(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }
        if (is_int($value) || is_float($value)) {
            return $value != 0;
        }
        if (is_string($value)) {
            return filter_var($value, FILTER_VALIDATE_BOOLEAN);
        }

        return (bool) $value;
    }

    private function classify(string $file): string
    {
        $file = str_replace('\\', '/', $file);
        $pluginDir = defined('WP_PLUGIN_DIR') ? str_replace('\\', '/', (string) WP_PLUGIN_DIR) : '';
        $muDir = defined('WPMU_PLUGIN_DIR') ? str_replace('\\', '/', (string) WPMU_PLUGIN_DIR) : '';
        $contentDir = defined('WP_CONTENT_DIR') ? str_replace('\\', '/', (string) WP_CONTENT_DIR) : '';

        if ($muDir !== '' && str_starts_with($file, rtrim($muDir, '/') . '/')) {
            $relative = ltrim(substr($file, strlen(rtrim($muDir, '/'))), '/');
            return 'MU Plugin: ' . (explode('/', $relative)[0] ?? 'unknown');
        }
        if ($pluginDir !== '' && str_starts_with($file, rtrim($pluginDir, '/') . '/')) {
            $relative = ltrim(substr($file, strlen(rtrim($pluginDir, '/'))), '/');
            return 'Plugin: ' . (explode('/', $relative)[0] ?? 'unknown');
        }
        if ($contentDir !== '' && str_starts_with($file, rtrim($contentDir, '/') . '/themes/')) {
            $relative = ltrim(substr($file, strlen(rtrim($contentDir, '/') . '/themes')), '/');
            return 'Theme: ' . (explode('/', $relative)[0] ?? 'unknown');
        }
        if (str_contains($file, '/wp-includes/') || str_contains($file, '/wp-admin/')) {
            return 'WordPress Core';
        }
        if (str_contains($file, '/vendor/')) {
            return 'Composer vendor';
        }
        return 'Application';
    }

    private function source(string $file, int $line): string
    {
        // wp-config.php holds the database password and the authentication keys.
        if ($file === '' || basename($file) === 'wp-config.php' || ! is_readable($file) || $line < 1) {
            return '<p class="note">Source file unavailable.</p>';
        }
        $size = @filesize($file);
        if ($size !== false && $size > 2 * 1024 * 1024) {
            return '<p class="note">Source file is too large to display.</p>';
        }

        $rows = @file($file, FILE_IGNORE_NEW_LINES);
        if (! is_array($rows)) {
            return '<p class="note">Source file unavailable.</p>';
        }

        $start = max(1, $line - 8);
        $end = min(count($rows), $line + 8);
        $html = '<div class="code" tabindex="0" role="region" aria-label="Source code">';
        for ($i = $start; $i <= $end; $i++) {
            $text = htmlspecialchars((string) ($rows[$i - 1] ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html .= '<div class="l' . ($i === $line ? ' hot' : '') . '"><b>' . $i . '</b><code>' . $text . '</code></div>';
        }
        return $html . '</div>';
    }
}

return new WP_Aware_Errors_Fatal_Handler();
