<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors;

use Throwable;

final class ErrorHandler
{
    /** @var null|callable */
    private static $previousExceptionHandler = null;

    /**
     * WordPress selects a wp_die() handler based on the request format. All of
     * them are wrapped so a fatal error reaches the single ErrorPresenter path
     * with the correct protocol response and access policy.
     *
     * @var list<string>
     */
    private const WP_DIE_HANDLERS = [
        'wp_die_handler',
        'wp_die_ajax_handler',
        'wp_die_json_handler',
        'wp_die_jsonp_handler',
        'wp_die_xml_handler',
        'wp_die_xmlrpc_handler',
    ];

    public static function register(): void
    {
        self::$previousExceptionHandler = set_exception_handler([self::class, 'handleException']);
        register_shutdown_function([self::class, 'handleShutdown']);

        // With display_errors on, PHP prints native fatal errors, file paths included,
        // to every visitor before any handler runs. PHP still logs them.
        if (PHP_SAPI !== 'cli' && ! in_array(Gate::environment(), ['local', 'development'], true)) {
            @ini_set('display_errors', '0');
        }

        // WordPress's fatal handler runs before this plugin's shutdown function.
        // Intercept its wp_die() call so the response is rendered once, not twice.
        if (function_exists('add_filter')) {
            foreach (self::WP_DIE_HANDLERS as $hook) {
                add_filter($hook, [self::class, 'filterWpDieHandler'], PHP_INT_MAX);
            }

            // If another plugin replaces a wp_die handler later, this marker lets
            // the shutdown fallback avoid appending a second error page.
            add_filter('wp_php_error_message', [self::class, 'markWordPressFatalOutput'], PHP_INT_MIN);

            // After a fatal error, WordPress still fires its shutdown hooks before
            // this plugin's turn. They would push out the hooks that led to the error.
            add_filter('shutdown', [self::class, 'freezeHooksAfterFatal'], PHP_INT_MIN);
        }
    }

    public static function handleException(Throwable $exception): void
    {
        if (self::wordPressIsTestingCode()) {
            // Rethrowing makes PHP record the native fatal error WordPress looks for.
            throw $exception;
        }
        if (Runtime::rendered() || Runtime::handling()) {
            self::delegate($exception);
            return;
        }

        self::present($exception, true);
        exit(1);
    }

    /**
     * WordPress test-runs code when it updates or activates a plugin and when a file
     * is edited. It reads PHP's own fatal error to undo the change or explain what
     * failed; an error page would hide the fault and leave broken code live.
     */
    private static function wordPressIsTestingCode(): bool
    {
        if (! defined('WP_SANDBOX_SCRAPING') || ! WP_SANDBOX_SCRAPING) {
            return false;
        }
        if (isset($_REQUEST['wp_scrape_key'])) {
            return true;
        }

        // Activating a plugin in the browser. Anyone allowed to see details still
        // gets the full page; everyone else gets WordPress's own explanation.
        return RequestKind::detect() === RequestKind::HTML && ! AccessPolicy::canViewDetails();
    }

    public static function handleShutdown(): void
    {
        if (! Gate::handlingEnabled() || Runtime::rendered()) {
            return;
        }
        if (defined('WP_AWARE_ERRORS_FATAL_RENDERED') && WP_AWARE_ERRORS_FATAL_RENDERED) {
            return;
        }
        if (Runtime::wordPressFatalOutput()) {
            return;
        }

        $error = error_get_last();
        $fatal = is_array($error) && self::isFatal((int) ($error['type'] ?? 0));

        // A fatal error occurred while the presenter was collecting diagnostics
        // or writing history. Emit a minimal generic page without re-entering the
        // full presenter or touching history again.
        if (Runtime::handling()) {
            if ($fatal) {
                self::giveHeadroom();
                self::presentMinimal();
            }
            return;
        }

        if (! $fatal || self::wordPressIsTestingCode()) {
            return;
        }

        self::giveHeadroom();
        self::present(self::exceptionFromError($error));
    }

    /**
     * Wraps every wp_die() handler. Only WordPress fatal errors are taken over;
     * ordinary wp_die() calls (nonces, permissions) delegate unchanged.
     */
    public static function filterWpDieHandler(mixed $handler): mixed
    {
        if (! is_callable($handler)) {
            return $handler;
        }

        return static function (mixed $message, mixed $title = '', mixed $args = []) use ($handler): mixed {
            if (! Runtime::rendered() && Gate::handlingEnabled()) {
                $error = self::fatalFromWpError($message);
                if ($error !== null) {
                    Runtime::clearWordPressFatalOutput();

                    if (Runtime::handling()) {
                        self::presentMinimal();
                    } else {
                        self::present(self::exceptionFromError($error));
                    }

                    // WordPress's fatal handler asks to carry on, so that later shutdown
                    // functions (caches, other plugins, error trackers) still run.
                    if (is_array($args) && ($args['exit'] ?? true) === false) {
                        return null;
                    }
                    exit(1);
                }
            }

            return call_user_func($handler, $message, $title, $args);
        };
    }

    /**
     * Marks that WordPress supplied a fatal-error template. If our wp_die wrapper
     * is reached, it clears this marker and takes over; otherwise the shutdown
     * handler stays out of the way and avoids duplicate output.
     */
    public static function markWordPressFatalOutput(mixed $message): mixed
    {
        // Before anything else: loading one more class could exhaust the memory again.
        self::giveHeadroom();
        Runtime::markWordPressFatalOutput();
        HookRecorder::stop();

        return $message;
    }

    public static function freezeHooksAfterFatal(mixed $value = null): mixed
    {
        if (self::isFatal((int) (error_get_last()['type'] ?? 0))) {
            HookRecorder::stop();
        }

        return $value;
    }

    private static function present(Throwable $exception, bool $reportToWordPress = false): void
    {
        try {
            ErrorPresenter::render($exception, $reportToWordPress);
        } catch (Throwable) {
            self::presentMinimal();
        }
    }

    /**
     * Last-resort safe response. It never includes exception details and avoids
     * all diagnostic collection.
     */
    private static function presentMinimal(): void
    {
        if (Runtime::rendered()) {
            return;
        }

        Runtime::markRendered();

        try {
            $kind = RequestKind::detect();
        } catch (Throwable) {
            $kind = RequestKind::HTML;
        }

        $reference = ErrorReference::generate();
        if (function_exists('error_log')) {
            error_log('WP Aware Errors minimal reference: ' . $reference);
        }

        try {
            ErrorResponse::send(ErrorResponse::generic($kind, $reference), $kind);
        } catch (Throwable) {
            // Plain HTML is the final fallback.
            if (! headers_sent()) {
                header('HTTP/1.1 500 Internal Server Error', true, 500);
                header('Content-Type: text/html; charset=UTF-8');
            }
            echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>Something went wrong</title></head><body><h1>Something went wrong</h1><p>Reference: <code>'
                . htmlspecialchars($reference, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '</code></p></body></html>';
        }
    }

    /** @return array<string,mixed>|null */
    private static function fatalFromWpError(mixed $message): ?array
    {
        if (! is_object($message) || ! is_a($message, 'WP_Error')) {
            return null;
        }
        if ($message->get_error_code() !== 'internal_server_error') {
            return null;
        }

        $data = $message->get_error_data();
        $error = is_array($data) ? ($data['error'] ?? null) : null;
        if (! is_array($error) || ! self::isFatal((int) ($error['type'] ?? 0))) {
            return null;
        }

        return $error;
    }

    /** @param array<string,mixed> $error */
    private static function exceptionFromError(array $error): \ErrorException
    {
        return new \ErrorException(
            (string) ($error['message'] ?? 'Unknown fatal error'),
            0,
            (int) ($error['type'] ?? E_ERROR),
            (string) ($error['file'] ?? ''),
            (int) ($error['line'] ?? 0)
        );
    }

    /** After running out of memory, raises the limit so that the error page can load. */
    private static function giveHeadroom(): void
    {
        if (preg_match('/allowed memory size|memory exhausted/i', (string) (error_get_last()['message'] ?? '')) !== 1) {
            return;
        }
        $limit = @ini_parse_quantity((string) ini_get('memory_limit'));
        if ($limit > 0) {
            @ini_set('memory_limit', (string) ($limit + 32 * 1024 * 1024));
        }
    }

    private static function isFatal(int $type): bool
    {
        return in_array($type, [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR], true);
    }

    private static function delegate(Throwable $exception): void
    {
        if (is_callable(self::$previousExceptionHandler)) {
            call_user_func(self::$previousExceptionHandler, $exception);
            return;
        }

        // Never write raw messages/traces to logs; they may contain secrets.
        error_log(sprintf(
            'WP Aware Errors: unhandled %s at %s:%d',
            $exception::class,
            FrameClassifier::relative($exception->getFile()),
            $exception->getLine()
        ));
    }
}
