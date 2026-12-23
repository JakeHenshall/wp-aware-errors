<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors\Tests;

use PHPUnit\Framework\TestCase;

final class DropInTest extends TestCase
{
    public function testDetailPageKeepsMessagesReadable(): void
    {
        $GLOBALS['wp_test_environment'] = 'local';
        $html = DropIn::render(['type' => E_ERROR, 'message' => 'Call to undefined function x()', 'file' => ABSPATH . 'wp-content/plugins/shop/a.php', 'line' => 3]);

        self::assertStringContainsString('Call to undefined function x()', $html);
        self::assertStringContainsString('wp-content/plugins/shop/a.php:3', $html);
        // The numbered-line grid has a 60px first column; a sentence does not fit in it.
        self::assertStringContainsString('<p class="note">Source display is disabled', $html);
        self::assertStringContainsString('box-sizing:border-box', $html);
        self::assertStringContainsString('white-space:pre', $html);
        self::assertStringContainsString('<html lang="en"', $html);
    }
}
