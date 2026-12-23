=== WP Aware Errors ===
Contributors: hensh
Tags: debug, errors, developer, stack trace, woocommerce
Requires at least: 6.2
Requires PHP: 8.2
Stable tag: 0.3.4
License: GPLv2 or later

WordPress-aware exception debugging with hook arguments, component ownership, dependency intelligence, WooCommerce context, REST/AJAX identification and local error history.

== Description ==

WP Aware Errors provides an Ignition-inspired error experience specifically for WordPress developers. It attributes stack frames and hook callbacks to WordPress Core, plugins, themes, MU plugins and Composer vendor code, captures sanitised hook arguments, understands REST/AJAX requests, inspects plugin requirements, adds WooCommerce context and keeps a compact local error history.

The same package can be activated as a normal plugin or required from inside a theme; it detects its installation mode automatically.

== Installation ==

1. Upload and activate as a plugin, OR copy the folder into a theme and require `wp-aware-errors.php` from `functions.php`.
2. Use `WP_ENVIRONMENT_TYPE=local` or `development`, or enable `WP_DEBUG` outside production.
3. Optionally enable `SAVEQUERIES` while developing.

== Changelog ==

= Unreleased =
* Security: redaction now covers tokens after "Authorization: Bearer", logins inside URLs, private keys, JWTs, common vendor token formats, password-reset keys, whole Cookie headers, WordPress's new-password fields, secrets nested in encoded URLs, long random strings with no name next to them and every value in SQL that touches a secret column. Text that cannot be redacted safely is hidden.
* Security: arguments of hooks that carry credentials (logins, multisite sign-ups, invitations, recovery keys) are masked, and the contents of wp-config.php are never shown.
* Security: PHP no longer prints native fatal errors to visitors outside local and development. WP-CLI output is unchanged.
* Security: error responses send no-store, noindex and nosniff headers, and detailed pages cannot be framed by other sites.
* Fixed WordPress not sending its recovery mode email for uncaught exceptions.
* Fixed a blank page when PHP runs completely out of memory.
* Fixed uncaught exceptions missing from the PHP error log, and shutdown tasks of WordPress and other plugins being skipped after a fatal error.
* Fixed an empty message in Ignition, and history that could not be saved, when an error message contains invalid UTF-8.
* Fixed WordPress not detecting broken code during plugin activation, file edits and automatic updates, which prevented rollback.
* Fixed error pages being cut off, downloaded as a file or mixed with half-finished output, and a request that could hang on an output buffer that cannot be closed.
* Fixed error text not reaching the terminal on PHP 8.2 when a script is piped in.
* Fixed the hook list filling up with the plugin's own hooks, and wrong ownership for symlinked plugins.
* Fixed a second error when an AJAX request sends a malformed action.
* The early-fatal drop-in leaves AJAX, REST and XML requests to WordPress.
* The admin page shows error history first, works on small screens, and loads previews only when opened.
* The public error page shows the site's name and a homepage link instead of the plugin's name.
* The Ignition page no longer offers a "Save settings" button that said "Saved!" but saved nothing.
* Performance: recording a hook takes about half the time.
* Accessibility: the Ignition page shows the whole error message instead of the first two lines, works with a keyboard and has one main area, controls that say what they act on, readable contrast and a proper outline. Error pages declare their real language, English.
* Uninstalling on multisite removes the plugin's data from every site.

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
