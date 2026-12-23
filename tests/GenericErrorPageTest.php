<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors\Tests;

use Hensh\WpAwareErrors\GenericErrorPage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** The public page exists twice: in the plugin and in the standalone drop-in. */
final class GenericErrorPageTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wp_test_options'] = ['blogname' => 'Tom &amp; Ada <b>Shop</b>', 'home' => 'https://shop.example.test'];
        $GLOBALS['wp_test_environment'] = 'production';
    }

    protected function tearDown(): void
    {
        $GLOBALS['wp_test_options'] = [];
        $GLOBALS['wp_test_environment'] = 'local';
    }

    /** @return iterable<string,array{callable():string}> */
    public static function pages(): iterable
    {
        yield 'plugin' => [static fn (): string => GenericErrorPage::html('WAE-1234567890ABCDEF')];
        yield 'drop-in' => [static fn (): string => DropIn::render(['type' => E_ERROR, 'message' => 'secret detail', 'file' => '/srv/a.php', 'line' => 3])];
    }

    /** @param callable():string $page */
    #[DataProvider('pages')]
    public function testVisitorsSeeTheSiteAndAWayForwardRatherThanThePluginBrand(callable $page): void
    {
        $html = $page();

        self::assertStringContainsString('Tom &amp; Ada &lt;b&gt;Shop&lt;/b&gt;', $html);
        self::assertStringContainsString('href="https://shop.example.test/"', $html);
        self::assertMatchesRegularExpression('/<code>WAE-[A-F0-9]{16}<\/code>/', $html);
        self::assertStringNotContainsStringIgnoringCase('WP Aware Errors', $html);
        self::assertStringNotContainsString('secret detail', $html);
        self::assertStringNotContainsString('/srv/a.php', $html);
    }

    /** @param callable():string $page */
    #[DataProvider('pages')]
    public function testEnglishTextIsDeclaredAsEnglish(callable $page): void
    {
        // The site's own language would make screen readers mispronounce it.
        self::assertStringContainsString('<html lang="en"', $page());
    }

    /** @param callable():string $page */
    #[DataProvider('pages')]
    public function testNeverLinksToAnUnsafeOrMissingHomeUrl(callable $page): void
    {
        foreach (['javascript:alert(1)', ''] as $home) {
            $GLOBALS['wp_test_options']['home'] = $home;
            self::assertStringNotContainsString('<a ', $page());
        }
    }
}
