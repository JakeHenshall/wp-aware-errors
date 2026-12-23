<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors;

/**
 * Clean public error page. It must never contain exception details, request
 * data, file paths, stack traces or diagnostic context.
 */
final class GenericErrorPage
{
    private const CSS = ':root{color-scheme:dark}'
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

    public static function render(string $reference): void
    {
        ErrorOutput::begin(500, 'text/html; charset=UTF-8');
        echo self::html($reference);
    }

    public static function html(string $reference): string
    {
        $reference = ErrorReference::isValid($reference) ? $reference : ErrorReference::generate();
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $class = '';
        try {
            $class = Settings::htmlClass();
        } catch (\Throwable) {
        }
        $site = html_entity_decode(self::option('blogname'), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $home = self::option('home');

        // The text is English whatever the site's language is, so declare it as such.
        // dropins/fatal-error-handler.php carries a copy of this page.
        return '<!doctype html><html lang="en"' . $class . '>'
            . '<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
            . '<meta name="robots" content="noindex,nofollow">'
            . '<title>Something went wrong</title>'
            . '<style>' . self::CSS . '</style></head><body><main><div class="card">'
            . ($site !== '' ? '<p class="site" dir="auto">' . $e($site) . '</p>' : '')
            . '<h1>Something went wrong</h1>'
            . '<p>The website encountered an unexpected error. Please try again in a moment.</p>'
            . (preg_match('#^https?://#i', $home) === 1 ? '<a class="home" href="' . $e(rtrim($home, '/') . '/') . '">Go to the homepage</a>' : '')
            . '<p class="reference">If this keeps happening, contact the site and quote this reference:<br><code>' . $e($reference) . '</code></p>'
            . '</div></main></body></html>';
    }

    /** Reads a site setting without letting a second failure replace the error page. */
    private static function option(string $name): string
    {
        try {
            $value = function_exists('get_option') ? get_option($name, '') : '';
        } catch (\Throwable) {
            return '';
        }

        return is_string($value) ? trim($value) : '';
    }
}
