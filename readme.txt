=== Morbeus DevTools ===
Contributors: morbeusdesign
Tags: block theme, full site editing, theme.json, developer, wp-cli
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Modular, dependency-free developer tools for WordPress block themes (FSE).

== Description ==

Morbeus DevTools is a single plugin made of small, independently activatable modules for developers who build block themes with Full Site Editing.

The plugin is generic: it works with any block theme and reads its configuration from the active theme's `theme.json`, never from hard-coded paths, slugs or tokens.

Modules:

* **Lint** – read-only design system linter: WP-CLI command `wp devtools lint`, an *Analyse theme* button in the DevTools page and a Site Health test. It finds unknown presets, hard-coded values that match a preset, unused presets, `theme.json` schema issues and incomplete style variations. Table, JSON, CSV and summary output; exit codes 0 (no errors), 1 (errors) and 2 (invalid usage) for CI.
* **Alt-text guard** – non-blocking block editor notice, pre-publish check and sidebar panel for Image, Cover and Media & Text blocks without alternative text, with a way to mark images as decorative (core's "Mark as decorative" on WordPress 7.1+). Read-only WP-CLI report `wp devtools alt-text report`. It warns, it never blocks publishing.
* **Site status** – read-only report with the active theme, WordPress, PHP and database versions, debug flags, environment type and development mode, permalinks and caching, plus hints for settings that are risky in production, in the Site status tab of the DevTools page. Visible to administrators only (super admins on multisite); it never shows absolute paths or credentials.
* **Pre-launch check** – one-click check before going live or after a migration, with a green, yellow or red light per check: search engine visibility, robots.txt and sitemap, the 8 keys and salts (never shown), file and folder permissions, debug.log, file editors, PHP version, OPcache, memory_limit, max_execution_time and upload size, templates changed in the Site Editor. Adds Site Health tests for the file editors and template overrides. Read-only; no paths shown.

The **Morbeus DevTools** dashboard widget is a traffic light: one score (the weakest area), one row per area (Site status, Lint, Pre-launch check) with a status label and a link to its tab. It only reads cached results, so the dashboard never runs a scan or an HTTP request. The details and the actions are on the DevTools page.

Every module is disabled by default. Enable the ones you need from **Tools → Morbeus DevTools → Settings** or with WP-CLI:

`wp devtools module list`
`wp devtools module enable lint`
`wp devtools lint`

Developed by MorbeusDesign: [morbeusdevelopment.com](https://www.morbeusdevelopment.com).

== Installation ==

1. Upload the `morbeus-devtools` folder to `/wp-content/plugins/`, or install the ZIP from **Plugins → Add New → Upload Plugin**.
2. Activate the plugin through the **Plugins** screen.
3. Enable modules from **Tools → Morbeus DevTools**.

No Composer or npm install is required.

== Frequently Asked Questions ==

= Does the Alt-text guard block publishing? =

No. It shows a notice and a pre-publish checklist item; publishing always works.

= Does it add anything to the front end? =

No. Modules load only in the contexts they need (admin, editor, REST or WP-CLI).

= Who can see the dashboard widget and the Site status tab? =

Users with the `manage_options` capability on a single site; on multisite, super admins only, because PHP, database and debug details concern the whole network.

= Does it change my files or database? =

Only the list of enabled modules and the DevTools settings are stored, in two options, plus the last lint result (a day) and the last pre-launch check result (a week) in transients, which you can clear in the settings. Commands that change anything show what will change and ask for confirmation first.

== Changelog ==

= 1.0.0 =
First public release.

* Lint module: `wp devtools lint`, an *Analyse theme* button in the DevTools page and a Site Health test. Rules: `theme.json` schema, unknown presets, hard-coded values that match a preset, unused presets and incomplete style variations. Table, JSON, CSV and summary output, exit codes for CI, and an optional `morbeus-devtools.json` file per theme.
* Alt-text guard module: editor notice, pre-publish check and sidebar panel for images without alternative text, featured images included; decorative images can be marked as such. Read-only report `wp devtools alt-text report`.
* Site status module: theme, versions, debug flags, environment, permalinks and caching, with a score and hints for settings that are risky in production.
* Pre-launch check module: search engines, keys and salts, permissions, debug.log, file editors, PHP version and limits, and templates changed in the Site Editor. Two Site Health tests.
* DevTools page (Tools → Morbeus DevTools) with a tab per module and a Settings view; dashboard widget with one score and one row per area.
* `wp devtools module list|enable|disable` to manage the modules from the command line.
* German and Italian translations.
