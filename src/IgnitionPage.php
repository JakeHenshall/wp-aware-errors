<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors;

use Hensh\WpAwareErrors\Support\SafeIgnitionReport;
use Hensh\WpAwareErrors\Vendor\Spatie\ErrorSolutions\SolutionProviderRepository;
use Hensh\WpAwareErrors\Vendor\Spatie\Ignition\Ignition;
use Throwable;

/**
 * Renders with Spatie Ignition.
 *
 * Ignition::register() is intentionally not used. That handler turns every
 * PHP warning into an exception, which breaks WordPress. This plugin still
 * decides which throwables and fatals reach the page.
 */
final class IgnitionPage
{
    public static function available(): bool
    {
        return class_exists(Ignition::class);
    }

    /** @param array<string,mixed>|null $context */
    public static function render(Throwable $throwable, ?array $context = null, bool $preview = false, string $previewTitle = '', string $backUrl = '', string $reference = ''): void
    {
        // Defence in depth for direct callers. The central ErrorPresenter already
        // applies this policy; previews are admin/nonce-gated by Admin.
        if ($preview && ! AccessPolicy::isAuthorizedAdmin()) {
            GenericErrorPage::render($reference !== '' ? $reference : ErrorReference::generate());
            return;
        }
        if (! $preview && ! AccessPolicy::canViewDetails()) {
            GenericErrorPage::render($reference !== '' ? $reference : ErrorReference::generate());
            return;
        }

        // Only use our sanitising bridge. Ignition's built-in Laravel/PHP solution
        // providers may echo exception text or filesystem paths we cannot audit.
        $solutions = new SolutionProviderRepository([new IgnitionSolutionBridge($context)]);
        $ignition = Ignition::make()
            ->shouldDisplayException(true)
            ->runningInProductionEnvironment(false)
            ->setTheme(Settings::theme() === 'light' ? 'light' : 'dark')
            ->setSolutionProviderRepository($solutions);

        if (defined('ABSPATH')) {
            $ignition->applicationPath((string) ABSPATH);
        }

        // Ignition's own report is never allowed to carry raw request/source data.
        // External reporting is disabled unless a future explicit integration is added.
        $ignition->sendToFlare(null);
        $ignition->configureFlare(static function ($flare): void {
            if (is_object($flare) && method_exists($flare, 'withStackFrameArguments')) {
                $flare->withStackFrameArguments(false);
            }
            if (is_object($flare) && method_exists($flare, 'setApiToken')) {
                $flare->setApiToken('');
            }
        });

        $ignition->addCustomHtmlToHead('<style>' . self::asset('ignition-page.css') . '</style><script>' . self::asset('ignition-head.js') . '</script>');
        if ($context !== null) {
            $ignition->addCustomHtmlToBody(self::contextPanel($context, $reference));
        }

        if ($preview && $previewTitle !== '') {
            $ignition->addCustomHtmlToBody(self::banner($previewTitle, $backUrl));
        }
        $ignition->addCustomHtmlToBody('<script>' . self::asset('ignition-page.js') . '</script>');

        [$safeThrowable, $safeReport] = SafeIgnitionReport::create(
            $throwable,
            $context,
            defined('ABSPATH') ? (string) ABSPATH : ''
        );
        ErrorOutput::begin($preview ? 200 : 500, 'text/html; charset=UTF-8', true);
        $ignition->renderException($safeThrowable, $safeReport);
    }

    /** @param array<string,mixed> $context */
    private static function contextPanel(array $context, string $reference = ''): string
    {
        $installation = (array) ($context['installation'] ?? []);
        $environment = (array) ($context['environment'] ?? []);
        $request = (array) ($context['request'] ?? []);
        $hooks = (array) ($context['hooks'] ?? []);
        $source = (array) ($context['likely_source'] ?? []);
        $woo = (array) ($context['woocommerce'] ?? []);
        $compat = (array) ($context['compatibility'] ?? []);
        $theme = $environment['theme'] ?? null;
        $themeName = is_array($theme) ? (string) ($theme['name'] ?? '') : '';

        $rows = [
            'Likely source' => (string) ($source['label'] ?? 'Unknown'),
            'Hook' => implode(' > ', array_map('strval', array_slice((array) ($hooks['active'] ?? []), -10))),
            'Request' => trim((string) ($request['method'] ?? '') . ' ' . (string) Sanitizer::value('uri', $request['uri'] ?? '')),
        ];
        if ($reference !== '') {
            $rows['Reference'] = $reference;
        }
        $rows += [
            'WordPress' => (string) ($environment['wordpress'] ?? 'unknown'),
            'PHP' => (string) ($environment['php'] ?? PHP_VERSION),
            'Environment' => (string) ($environment['environment_type'] ?? 'unknown'),
            'Theme' => $themeName,
        ];
        if (! empty($woo['active'])) {
            $rows['WooCommerce'] = (string) ($woo['version'] ?? 'unknown');
            $rows['HPOS'] = isset($woo['hpos']) && $woo['hpos'] !== null ? ($woo['hpos'] ? 'Enabled' : 'Disabled') : 'Unknown';
        }
        $rows['WP Aware Errors runs as'] = (string) ($installation['label'] ?? 'Unknown');

        $html = '<section id="wp-aware-context" aria-labelledby="wp-aware-context-title">'
            . '<h2 id="wp-aware-context-title">WordPress context</h2><dl>';
        foreach ($rows as $label => $value) {
            $html .= '<div><dt>' . self::e($label) . '</dt><dd>' . self::e(self::text($value === '' ? '—' : $value)) . '</dd></div>';
        }
        $html .= '</dl>';

        $issues = array_slice((array) ($compat['issues'] ?? []), 0, 5);
        if ($issues !== []) {
            $html .= '<h3>Compatibility</h3><ul>';
            foreach ($issues as $issue) {
                $issue = (array) $issue;
                $html .= '<li>' . self::e(ucfirst((string) ($issue['severity'] ?? 'info'))) . ': '
                    . self::e((string) ($issue['plugin'] ?? '')) . ' — ' . self::e(self::text((string) ($issue['message'] ?? ''))) . '</li>';
            }
            $html .= '</ul>';
        }

        $recent = array_slice((array) ($hooks['recent'] ?? []), -5);
        if ($recent !== []) {
            $recent = Sanitizer::value('recent', $recent);
            $html .= '<details><summary>Recent hook arguments</summary><pre>' . self::e(self::json($recent)) . '</pre></details>';
        }

        return $html . '</section>';
    }

    /** The page is a single self-contained response, so its styles and script are printed inline. */
    private static function asset(string $name): string
    {
        return (string) @file_get_contents(__DIR__ . '/assets/' . $name);
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function text(string $value): string
    {
        return Sanitizer::text($value);
    }

    private static function json(mixed $value): string
    {
        $json = json_encode(
            $value,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
                | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR
        );

        return $json === false ? '"[unencodable value]"' : $json;
    }

    private static function banner(string $title, string $backUrl): string
    {
        $title = htmlspecialchars($title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeBack = function_exists('esc_url_raw') ? esc_url_raw($backUrl) : $backUrl;
        $back = $safeBack !== ''
            ? '<a href="' . htmlspecialchars($safeBack, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '">Back to WP Aware Errors</a>'
            : '';

        return '<aside id="wp-aware-preview" aria-label="Preview">'
            . '<div><strong>Sample preview</strong> · ' . $title . '. A real PHP error, thrown on purpose. It was not saved to the history.</div>'
            . $back
            . '</aside>';
    }
}
