=== WP Aware Errors ===
Contributors: hensh
Tags: debug, errors, developer, stack trace, woocommerce
Requires at least: 6.2
Requires PHP: 8.2
Stable tag: 0.3.5
License: GPLv2 or later

WordPress-aware exception debugging with hook arguments, component ownership, dependency intelligence, WooCommerce context, REST/AJAX identification and local error history.

== Description ==

WP Aware Errors provides an Ignition-inspired error experience specifically for WordPress developers. It attributes stack frames and hook callbacks to WordPress Core, plugins, themes, MU plugins and Composer vendor code, captures sanitised hook arguments, understands REST/AJAX requests, inspects plugin requirements, adds WooCommerce context and keeps a compact local error history.

The same package can be activated as a normal plugin or required from inside a theme; it detects its installation mode automatically.

== Installation ==

1. Upload and activate as a plugin, OR copy the folder into a theme and require `wp-aware-errors.php` from `functions.php`.
2. Use `WP_ENVIRONMENT_TYPE=local` or `development`, or enable `WP_DEBUG` outside production.
3. Optionally enable `SAVEQUERIES` while developing.

== External services ==

WP Aware Errors is free. There is no paid version, licence or trial. Handling errors needs no account and no external service.

The plugin includes Freemius (freemius.com) for optional usage tracking. It is off by default. **Tools > WP Aware Errors** asks once whether to allow it, and **Skip** declines: nothing is sent to Freemius then, and every feature works the same.

If you choose **Allow & Continue**, Freemius receives:

* your WordPress user's name and email address
* the site address, title and language, and the WordPress and PHP versions
* the plugin and SDK versions, and whether the plugin is active
* the names and versions of installed plugins and themes, and whether they are active

You can leave out parts of this on the same screen, and opt out later with the **Opt Out** link under the plugin on the Plugins screen. Errors, stack traces and the error history are never sent.

Copies used in a theme or as an MU plugin do not load Freemius.

Terms of service: https://freemius.com/terms/
Privacy policy: https://freemius.com/privacy/

== Changelog ==

= 0.3.5 =
* Added optional usage tracking through Freemius. It is off unless you allow it, can be skipped, and is not needed for any feature. See "External services" for what it sends.
* Deleting a second copy of the plugin no longer removes the settings and error history of the copy in use.
* The plugin's page is now https://nought.digital/suite/wp-aware-errors.

= 0.3.4 =
* Bundled dependencies (Spatie Ignition and the parts of Laravel, Symfony and Carbon it uses) are now scoped under the plugin's own namespace, so they cannot clash with different versions bundled by other plugins.
* Release zips no longer contain the unscoped vendor/ directory.

= 0.3.3 =
* Security: JSONP responses are always generic. Any site can read a JSONP response cross-origin, so error details never travel over it, even to authorised administrators.
* Fixed admin preview thumbnails rendering Ignition's plain-text fallback instead of the error page.
* Fixed captured hook arguments being shifted by one (WordPress passes the hook name to 'all' callbacks).
* Performance: the hook recorder uses a fixed-size ring buffer and defers secret redaction until snapshots are read.
* Performance: the legacy-history migration and notice no longer query the database on every admin request.
* Accessibility: new-tab links are announced to screen readers, preview frames are inert, and the drop-in's generic page supports right-to-left languages.

= 0.3.2 =
* Security: central access policy for detailed error pages; administrators only by default, with explicit local anonymous opt-in.
* Security: sanitised Ignition reports disable frame arguments, source snippets, raw request context and external reporting.
* Security: legacy history migration sanitises readable records, discards raw unreadable data, keeps only non-sensitive quarantine metadata and adds an administrator clear action.
* Added opaque `WAE-` correlation references to generic pages, early fatal references and history.
* Added generic production/staging handling with diagnostics gated to authorised contexts; `WP_AWARE_ERRORS_ENABLED=false` keeps WordPress native handling.
* Added `wp_die()` fatal-handler wrappers, a WordPress-fatal-output marker and a memory-exhaustion minimal fallback.
* Added early-fatal reference storage and drop-in credential redaction.
* Added opt-in source snippets (`WP_AWARE_ERRORS_SHOW_SOURCE`), disabled by default.
* Added protocol-specific responses for HTML, REST/AJAX JSON, XML-RPC, XML, JSONP, CLI and unknown requests.
* Refactored the custom renderer into smaller presentation helpers.
* Added WordPress integration tests with `WP_UnitTestCase` alongside the PHPUnit unit suite.

= 0.3.1 =
* Security: redact secrets in URLs, request values, hook arguments, SQL and error messages.
* Fixed duplicate fatal-error rendering when WordPress's fatal handler runs first.
* Fixed duplicate history entries and added JSON error responses for AJAX/REST/XML.
* Performance: lazy plugin/theme indexing, bounded source reads and sampled memory checks.
* Accessibility: language attributes, focus styles, contrast fixes, copy status announcements and labelled controls.
* Added PHPUnit coverage and updated dependencies with known advisories fixed.

= 0.3.0 =
* Refactored the monolithic runtime into PSR-4-style one-class-per-file source files.
* Added a dependency-free PSR-4 autoloader plus Composer autoload metadata.
* Preserved unified plugin/theme/MU-plugin auto-detection and all v0.2 diagnostics.

= 0.2.0 =
* Unified plugin/theme/MU-plugin bootstrap and automatic mode detection.
* Hook argument inspection and callback component ownership.
* Plugin dependency / WordPress / PHP compatibility intelligence.
* WooCommerce compatibility and runtime context.
* AJAX/REST route identification.
* Provider-based solutions.
* Persistent local error history and Tools screen.

= 0.1.0 =
* Initial WordPress-aware exception renderer.
