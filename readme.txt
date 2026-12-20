=== Morbeus DevTools ===
Contributors: morbeusdesign
Tags: block theme, full site editing, theme.json, developer, wp-cli
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Modular, dependency-free developer tools for WordPress block themes (FSE).

== Description ==

Morbeus DevTools is a single plugin made of small, independently activatable modules for developers who build block themes with Full Site Editing.

The plugin is generic: it works with any block theme and reads its configuration from the active theme's `theme.json`, never from hard-coded paths, slugs or tokens.

Modules:

* **Lint** (available) – read-only WP-CLI command `wp devtools lint` that finds unknown presets, hard-coded values that match a preset, unused presets, `theme.json` schema issues and incomplete style variations. Table, JSON, CSV and summary output; exit codes 0 (no errors), 1 (errors) and 2 (invalid usage) for CI.
* **Alt-text guard** (planned) – non-blocking block editor notice and pre-publish check for images without alternative text.
* **Site status widget** (planned) – read-only dashboard widget with theme, versions, debug flags and caching hints.

This is an early development release: the module framework and the Lint module are in place; the other modules are not implemented yet.

Every module is disabled by default. Enable the ones you need from **Tools → Morbeus DevTools** or with WP-CLI:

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

= Does it add anything to the front end? =

No. Modules load only in the contexts they need (admin, editor, REST or WP-CLI).

= Does it change my files or database? =

Only the list of enabled modules is stored, in a single option. Commands that change anything show what will change and ask for confirmation first.

== Changelog ==

= Unreleased =
* Lint module: `wp devtools lint` with the rules schema, unknown-presets, hardcoded-values, unused-presets and style-variations.
* Optional per-theme configuration file `morbeus-devtools.json` (paths, ignore, rule levels).

= 0.1.0 =
* Plugin scaffold: bootstrap, module base class, module registry and loader.
* Settings screen under Tools to enable or disable modules.
* WP-CLI commands `wp devtools module list|enable|disable`.
* Stubs for the Lint, Alt-text guard and Site status modules.
