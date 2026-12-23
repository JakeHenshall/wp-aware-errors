<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors;

use Throwable;

/**
 * Single presentation entry point for every handled exception and fatal error.
 * It generates the correlation reference, stores the sanitised internal record,
 * applies AccessPolicy and selects a protocol-appropriate response.
 */
final class ErrorPresenter
{
    /** @param bool $reportToWordPress Whether WordPress has not seen this error itself. */
    public static function render(Throwable $exception, bool $reportToWordPress = false): void
    {
        if (! Runtime::beginHandling()) {
            return;
        }
        HookRecorder::stop();

        try {
            $data = ExceptionData::fromThrowable($exception);
            $detailed = AccessPolicy::canViewDetails();
            $context = null;

            // Generic unauthorised errors deliberately collect no request, hook or
            // environment context. The internal record keeps only the sanitised error
            // summary needed to correlate the opaque reference.
            if ($detailed) {
                try {
                    $context = ContextCollector::collect($data);
                } catch (Throwable) {
                }
            }

            $reference = ErrorReference::generate();
            ErrorHistory::store($data, $context ?? [], $reference);
            if ($reportToWordPress) {
                self::log($exception, $reference);
                RecoveryMode::report($exception);
            }

            try {
                $kind = RequestKind::detect();
            } catch (Throwable) {
                $kind = RequestKind::HTML;
            }

            if ($kind === RequestKind::HTML) {
                if ($detailed) {
                    try {
                        if (IgnitionPage::available()) {
                            IgnitionPage::render($exception, $context, false, '', '', $reference);
                            Runtime::markRendered();
                            return;
                        }
                    } catch (Throwable) {
                    }

                    try {
                        Renderer::render($data, $context ?? [], $reference);
                        Runtime::markRendered();
                        return;
                    } catch (Throwable) {
                    }
                }

                GenericErrorPage::render($reference);
                Runtime::markRendered();
                return;
            }

            try {
                $response = ErrorResponse::build($kind, $detailed, $data, $context, $reference);
            } catch (Throwable) {
                $response = ErrorResponse::generic($kind, $reference);
            }

            Runtime::markRendered();
            ErrorResponse::send($response, $kind);
        } finally {
            Runtime::endHandling();
        }
    }

    /** PHP does not log exceptions that a handler catches, so write the line it would have written. */
    private static function log(Throwable $exception, string $reference): void
    {
        if (! filter_var(ini_get('log_errors'), FILTER_VALIDATE_BOOL)) {
            return;
        }

        error_log(sprintf(
            'PHP Fatal error:  Uncaught %s: %s in %s:%d (%s)',
            $exception::class,
            Sanitizer::text($exception->getMessage()),
            $exception->getFile(),
            $exception->getLine(),
            $reference
        ));
    }
}
