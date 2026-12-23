<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors;

/** Clears the way for an error response, whatever the failed page had already prepared. */
final class ErrorOutput
{
    /** Headers describing the page that failed. They would truncate, corrupt or download the error page. */
    private const STALE_HEADERS = ['Content-Length', 'Content-Encoding', 'Content-Disposition', 'Content-Range', 'ETag', 'Last-Modified'];

    /** @param bool $private Whether the response holds details meant only for an authorised viewer. */
    public static function begin(int $status, string $contentType, bool $private = false): void
    {
        // Set the status first: page-cache plugins read it when their buffer closes.
        self::status($status);
        self::discardBuffers();
        if (headers_sent()) {
            return;
        }

        foreach (self::STALE_HEADERS as $name) {
            header_remove($name);
        }
        header('Content-Type: ' . $contentType);
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('X-Content-Type-Options: nosniff');
        // The failing URL can hold a one-time key; keep it from linked sites.
        header('Referrer-Policy: same-origin');
        if ($private) {
            header('X-Frame-Options: SAMEORIGIN');
        }
    }

    /**
     * After a native fatal error PHP has already written a status line, and ignores
     * http_response_code() from then on. Only a new status line replaces it.
     */
    public static function status(int $status): void
    {
        if (headers_sent()) {
            return;
        }
        $protocol = (string) ($_SERVER['SERVER_PROTOCOL'] ?? '');
        $reason = [200 => 'OK', 400 => 'Bad Request', 500 => 'Internal Server Error'][$status] ?? '';
        header((preg_match('#^HTTP/[\d.]+$#D', $protocol) === 1 ? $protocol : 'HTTP/1.1') . ' ' . $status . ' ' . $reason, true, $status);
    }

    /** PHP 8.2 has no STDERR constant when a script is piped in, so the stream is opened by name. */
    public static function terminal(string $text): void
    {
        file_put_contents('php://stderr', $text);
    }

    /** Drops partial output. Some buffers refuse to close, so stop at the first that does. */
    public static function discardBuffers(): void
    {
        while (($level = ob_get_level()) > 0) {
            try {
                @ob_end_clean();
            } catch (\Throwable) {
                // Another plugin's output callback failed.
            }
            if (ob_get_level() >= $level) {
                return;
            }
        }
    }
}
