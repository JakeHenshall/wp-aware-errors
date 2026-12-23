<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors;

use Throwable;

// Imported so that PHP compiles them to single instructions: record() runs on every hook.
use function count;
use function is_array;
use function is_bool;
use function is_float;
use function is_int;
use function is_object;
use function is_scalar;
use function is_string;
use function strlen;

final class HookRecorder
{
    /** @var array<int,array{string,float,list<mixed>,bool}> Name, time, first arguments, whether there were more. */
    private static array $history = [];
    private static int $limit = 50;
    private static bool $recording = false;
    private static bool $captureArgs = true;
    private static bool $stopped = false;
    private static int $operations = 0;
    /** Total hooks written; the next ring-buffer slot is $cursor % $limit. */
    private static int $cursor = 0;
    private static ?bool $argumentsConfigured = null;

    /** Hooks whose payloads are routinely huge (options trees, query results, REST bodies). */
    private const FAT_HOOKS = [
        'alloptions' => true,
        'pre_wp_load_alloptions' => true,
        'pre_update_option' => true,
        'pre_update_option_active_plugins' => true,
        'rewrite_rules_array' => true,
        'posts_results' => true,
        'the_posts' => true,
        'found_posts' => true,
        'posts_pre_query' => true,
        'the_content' => true,
        'content_save_pre' => true,
        'content_filtered_save_pre' => true,
        'rest_pre_echo_response' => true,
        'rest_post_dispatch' => true,
        'rest_pre_dispatch' => true,
        'wp_insert_post_data' => true,
        'wp_insert_attachment_data' => true,
        'pre_post_update' => true,
        'attachment_fields_to_save' => true,
        'customize_changeset_save_data' => true,
        'widget_update_callback' => true,
        'pre_update_option_rewrite_rules' => true,
        'pre_set_theme_mod_nav_menu_locations' => true,
    ];

    /**
     * WordPress hooks that pass a password or one-time key although their name does
     * not say so: signing in, multisite sign-up and invitations, recovery mode.
     */
    private const SECRET_HOOKS = '/^(?:wp_)?authenticate(?:_|$)'
        . '|^(?:wpmu_(?:activate|welcome|signup)|after_signup|signup_(?:user|site)|update_welcome)_'
        . '|^(?:invite_user|generate_recovery_mode_key|recovery_mode_begin_url)$/';

    public static function register(): void
    {
        if (! function_exists('add_filter')) return;
        add_filter('all', [self::class, 'record'], PHP_INT_MIN, 4);

        // Listening to 'all' slows down every hook, so stop as soon as WordPress
        // knows the user cannot see the result. The user can change mid-request
        // (REST application passwords, XML-RPC, `wp --user`), so this can also
        // resume recording. 'init' catches capability filters added late.
        add_action('set_current_user', [self::class, 'followCurrentUser'], PHP_INT_MAX);
        add_action('init', [self::class, 'followCurrentUser'], PHP_INT_MAX);
    }

    /**
     * Freezes the history when an error is being handled. Building the error page
     * fires dozens of hooks, which would push out the ones that led to the error.
     */
    public static function stop(): void
    {
        self::$stopped = true;
        if (function_exists('remove_filter')) {
            remove_filter('all', [self::class, 'record'], PHP_INT_MIN);
        }
    }

    public static function followCurrentUser(): void
    {
        if (self::$stopped) {
            return;
        }
        if (AccessPolicy::canViewDetails()) {
            add_filter('all', [self::class, 'record'], PHP_INT_MIN, 4);
        } else {
            remove_filter('all', [self::class, 'record'], PHP_INT_MIN);
        }
    }

    public static function record(mixed ...$args): mixed
    {
        $first = $args[0] ?? null;
        if (self::$recording || self::$stopped) {
            return $first;
        }

        self::$recording = true;
        try {
            $name = (string) current_filter();
            if ($name === '' || $name === 'all') {
                // Some WordPress paths report the aggregate hook instead of the real one.
                $name = is_string($first) ? $first : '';
            }
            if ($name === '') {
                return $first;
            }

            // Checking ini_get()/memory_get_usage() on every hook is measurable overhead
            // on hook-heavy requests, so sample the pressure every 25 hooks.
            if ((self::$operations++ % 25) === 0) {
                $pressure = self::memoryPressure();
                if ($pressure >= 2) {
                    self::$stopped = true;
                    return $first;
                }
                if ($pressure >= 1) {
                    self::$captureArgs = false;
                }
            }

            self::$argumentsConfigured ??= ! defined('WP_AWARE_ERRORS_CAPTURE_HOOK_ARGUMENTS')
                || Gate::toBool(WP_AWARE_ERRORS_CAPTURE_HOOK_ARGUMENTS);

            $kept = [];
            $more = false;
            if (self::$captureArgs && self::$argumentsConfigured && ! isset(self::FAT_HOOKS[$name])) {
                // WordPress passes the hook name itself as the first argument to 'all'
                // callbacks; skip it so arg0 is the hook's real first argument.
                $start = $first === $name ? 1 : 0;
                $count = count($args);
                $more = $count > $start + 4;
                for ($i = $start, $end = $more ? $start + 4 : $count; $i < $end; $i++) {
                    $arg = $args[$i];
                    // Most arguments are short text or numbers, which need no summary.
                    $kept[] = $arg === null || (is_string($arg) ? ! isset($arg[400]) : is_scalar($arg)) ? $arg : self::summarize($arg);
                }
            }

            // Fixed-size ring buffer: overwriting one slot is O(1), unlike
            // re-slicing the whole history on every one of thousands of hooks.
            self::$history[self::$cursor++ % self::$limit] = [$name, microtime(true), $kept, $more];
        } catch (Throwable) {
        } finally {
            self::$recording = false;
        }

        return $first;
    }

    /** @return list<string> */
    public static function recentNames(int $limit = 12): array
    {
        $names = array_map(static fn(array $item): string => (string) $item['name'], self::ordered());
        return array_values(array_slice($names, -$limit));
    }

    /** @return list<array<string,mixed>> */
    public static function recentDetailed(int $limit = 8): array
    {
        $items = array_values(array_slice(self::ordered(), -$limit));
        // Redaction is deferred until the snapshot is actually read, so the hot
        // recording path never runs the secret checks.
        foreach ($items as &$item) {
            $args = (array) ($item['args'] ?? []);
            $secret = self::carriesSecrets((string) $item['name'], $args);
            foreach ($args as $key => $arg) {
                if ($key === '…') {
                    continue;
                }
                if ($secret && (is_string($arg) || is_int($arg) || is_float($arg))) {
                    $item['args'][$key] = '••••••••';
                } elseif (is_string($arg)) {
                    $arg = Sanitizer::text($arg);
                    $item['args'][$key] = strlen($arg) > 120 ? substr($arg, 0, 120) . '…' : $arg;
                }
            }
        }
        unset($item);

        return $items;
    }

    /**
     * Hook arguments are positional, so a bare password, auth salt or login cookie
     * has no label that redaction could match. Judge the whole call instead: by the
     * hook's name, or by an argument naming a secret (update_option('api_key', …)).
     *
     * @param array<array-key,mixed> $args
     */
    private static function carriesSecrets(string $hook, array $args): bool
    {
        if (preg_match(self::SECRET_HOOKS, $hook) === 1 || Sanitizer::isSensitiveName($hook)) {
            return true;
        }
        foreach ($args as $arg) {
            if (is_string($arg) && preg_match('/^[\w-]{1,64}$/', $arg) === 1 && Sanitizer::isSensitiveName($arg)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<array{name:string,time:float,args:array<string,mixed>}> Oldest first. */
    private static function ordered(): array
    {
        $history = self::$history;
        if (self::$cursor > self::$limit) {
            $start = self::$cursor % self::$limit;
            $history = array_merge(array_slice($history, $start), array_slice($history, 0, $start));
        }

        $items = [];
        foreach ($history as [$name, $time, $kept, $more]) {
            $args = [];
            foreach ($kept as $i => $arg) {
                $args['arg' . $i] = $arg;
            }
            if ($more) {
                $args['…'] = '[additional arguments omitted]';
            }
            $items[] = ['name' => $name, 'time' => $time, 'args' => $args];
        }

        return $items;
    }

    /** @return list<string> */
    public static function activeStack(): array
    {
        global $wp_current_filter;
        return is_array($wp_current_filter) ? array_values(array_map('strval', $wp_current_filter)) : [];
    }

    private static function summarize(mixed $value): mixed
    {
        if ($value === null || is_bool($value) || is_int($value) || is_float($value)) {
            return $value;
        }
        if (is_string($value)) {
            // Keep enough context for redaction patterns to match; recentDetailed()
            // redacts and clips to the display length.
            return strlen($value) > 400 ? substr($value, 0, 400) : $value;
        }
        if (is_array($value)) {
            $keys = [];
            $n = 0;
            foreach ($value as $key => $_) {
                if ($n++ >= 8) {
                    break;
                }
                $label = (string) $key;
                $keys[] = strlen($label) > 40 ? substr($label, 0, 40) . '…' : $label;
            }
            return [
                '__type' => 'array',
                'count' => count($value),
                'keys' => $keys,
            ];
        }
        if (is_object($value)) {
            $class = $value::class;
            if ($class === 'WP_Post') {
                return ['__class' => $class, 'ID' => (int) ($value->ID ?? 0), 'post_type' => (string) ($value->post_type ?? '')];
            }
            if ($class === 'WP_REST_Request' && method_exists($value, 'get_route')) {
                try {
                    return [
                        '__class' => $class,
                        'route' => (string) $value->get_route(),
                        'method' => method_exists($value, 'get_method') ? (string) $value->get_method() : '',
                    ];
                } catch (Throwable) {
                }
            }
            if (str_contains($class, 'WC_Order') && method_exists($value, 'get_id')) {
                try {
                    return ['__class' => $class, 'id' => (int) $value->get_id()];
                } catch (Throwable) {
                }
            }
            return ['__class' => $class];
        }
        if (is_resource($value)) {
            return '[resource]';
        }
        return gettype($value);
    }

    /** 0 = ok, 1 = drop argument snapshots, 2 = stop recording. */
    private static function memoryPressure(): int
    {
        $limit = self::memoryLimitBytes();
        if ($limit <= 0) {
            return 0;
        }
        $used = memory_get_usage(true);
        $free = $limit - $used;
        if ($used >= (int) ($limit * 0.80) || $free < 8 * 1024 * 1024) {
            return 2;
        }
        if ($used >= (int) ($limit * 0.60)) {
            return 1;
        }
        return 0;
    }

    private static function memoryLimitBytes(): int
    {
        $raw = trim((string) ini_get('memory_limit'));
        if ($raw === '' || $raw === '-1' || ! preg_match('/^(\d+(?:\.\d+)?)\s*([kmg])?/i', $raw, $matches)) {
            return -1;
        }
        $value = (float) $matches[1];
        return (int) match (strtolower($matches[2] ?? '')) {
            'g' => $value * 1024 * 1024 * 1024,
            'm' => $value * 1024 * 1024,
            'k' => $value * 1024,
            default => $value,
        };
    }
}
