<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors\Tests;

use ReflectionMethod;

/** Loads the standalone fatal handler without WordPress. */
final class DropIn
{
    private static ?object $handler = null;

    public static function handler(): object
    {
        if (! class_exists('WP_Fatal_Error_Handler', false)) {
            eval('class WP_Fatal_Error_Handler { protected function display_error_template($error, $handled) { $this->display_default_error_template($error, $handled); } protected function display_default_error_template($error, $handled) {} }');
        }

        return self::$handler ??= require dirname(__DIR__) . '/dropins/fatal-error-handler.php';
    }

    /** The drop-in's own patterns, which must work without the plugin's Sanitizer. */
    public static function redact(string $text): string
    {
        return (string) (new ReflectionMethod(self::handler(), 'redact'))->invoke(self::handler(), $text);
    }

    /** @param array<string,mixed> $error */
    public static function render(array $error): string
    {
        ob_start();
        (new ReflectionMethod(self::handler(), 'display_default_error_template'))->invoke(self::handler(), $error, false);

        return (string) ob_get_clean();
    }
}
