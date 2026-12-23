<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors\Tests;

use Hensh\WpAwareErrors\Support\SafeIgnitionReport;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Hensh\WpAwareErrors\Vendor\Spatie\Ignition\Config\IgnitionConfig;
use Hensh\WpAwareErrors\Vendor\Spatie\Ignition\ErrorPage\ErrorPageViewModel;
use Hensh\WpAwareErrors\Vendor\Spatie\Ignition\ErrorPage\Renderer;
use Hensh\WpAwareErrors\Vendor\Spatie\Ignition\Ignition;

final class SafeIgnitionReportTest extends TestCase
{
    public function testReportRedactsMessagesContextAndDisablesSnippetsAndArguments(): void
    {
        $error = new RuntimeException('DB_PASSWORD=TEST_SECRET_123 sk-test-example-secret');
        [$safeThrowable, $report] = SafeIgnitionReport::create($error, [
            'request' => [
                'method' => 'POST',
                'uri' => 'https://example.test/?access_token=TEST_TOKEN_123',
                'headers' => [
                    'authorization' => 'Bearer TEST_TOKEN_123',
                    'cookie' => 'session=TEST_SECRET_123',
                    'user-agent' => 'Test Agent',
                ],
                'query' => ['password' => 'TEST_PASSWORD_123'],
                'post' => ['token' => 'TEST_TOKEN_123'],
            ],
        ], '/var/www/html');

        $array = $report->toArray();
        $encoded = json_encode($array, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        self::assertIsString($encoded);
        foreach (['TEST_SECRET_123', 'TEST_TOKEN_123', 'TEST_PASSWORD_123', 'sk-test-example-secret'] as $secret) {
            self::assertStringNotContainsString($secret, $encoded, $secret);
            self::assertStringNotContainsString($secret, $safeThrowable->getTraceAsString(), $secret);
        }

        self::assertStringNotContainsString('TEST_SECRET_123', (string) ($array['message'] ?? ''));
        self::assertSame('RuntimeException', $array['exception_class'] ?? null);
        self::assertIsArray($array['stacktrace'] ?? null);
        self::assertNotEmpty($array['stacktrace']);
        foreach ($array['stacktrace'] as $frame) {
            self::assertNull($frame['arguments'] ?? null);
            self::assertSame([], $frame['code_snippet'] ?? null);
        }
        self::assertSame([], $array['context']['cookies'] ?? null);
        self::assertSame([], $array['context']['session'] ?? null);
        self::assertStringNotContainsString('TEST_TOKEN_123', (string) ($array['context']['request']['url'] ?? ''));

        $viewModel = new ErrorPageViewModel(
            $safeThrowable,
            new IgnitionConfig(),
            $report,
            [],
            null,
            '',
            ''
        );
        $html = (new Renderer())->renderAsString(
            ['viewModel' => $viewModel],
            Ignition::viewPath('errorPage')
        );

        foreach (['TEST_SECRET_123', 'TEST_TOKEN_123', 'TEST_PASSWORD_123', 'sk-test-example-secret'] as $secret) {
            self::assertStringNotContainsString($secret, $html, $secret);
        }
        self::assertStringContainsString('window.data', $html);
        self::assertStringContainsString('"code_snippet":[]', $html);
    }

    public function testFramesAreShownRelativeToWordPress(): void
    {
        // ABSPATH ends in a slash. Ignition removes "{path}/", so it must not get two.
        [, $report] = SafeIgnitionReport::create(new RuntimeException('boom'), null, dirname(__DIR__) . '/');
        self::assertSame(dirname(__DIR__), $report->toArray()['application_path']);

        // PHP 8.4 puts the full file path into the name of a closure.
        $fail = static fn () => throw new RuntimeException('boom');
        try {
            $fail();
        } catch (RuntimeException $error) {
            [, $report] = SafeIgnitionReport::create($error, null, dirname(__DIR__) . '/');
            foreach ($report->toArray()['stacktrace'] as $frame) {
                self::assertStringNotContainsString(dirname(__DIR__), (string) $frame['method']);
            }
        }
    }
}
