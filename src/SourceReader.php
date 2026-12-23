<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors;


final class SourceReader
{
    /** @return list<array{line:int,text:string,active:bool}> */
    public static function around(string $file, int $line, int $radius = 9): array
    {
        // wp-config.php holds the database password and the authentication keys.
        if ($file === '' || basename($file) === 'wp-config.php' || ! is_readable($file) || $line < 1) {
            return [];
        }
        $size = @filesize($file);
        if ($size !== false && $size > 2 * 1024 * 1024) {
            return [];
        }
        $lines = @file($file, FILE_IGNORE_NEW_LINES);
        if (! is_array($lines)) return [];
        $start = max(1, $line - $radius);
        $end = min(count($lines), $line + $radius);
        $result = [];
        for ($i = $start; $i <= $end; $i++) {
            $result[] = ['line' => $i, 'text' => (string) ($lines[$i - 1] ?? ''), 'active' => $i === $line];
        }
        return $result;
    }
}
