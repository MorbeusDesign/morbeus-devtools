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

* **Lint** (available) – read-only design system linter: WP-CLI command `wp devtools lint`, an *Analyse theme* button in the DevTools page and a Site Health test. It finds unknown presets, hard-coded values that match a preset, unused presets, `theme.json` schema issues and incomplete style variations. Table, JSON, CSV and summary output; exit codes 0 (no errors), 1 (errors) and 2 (invalid usage) for CI.
* **Alt-text guard** (available) – non-blocking block editor notice, pre-publish check and sidebar panel for Image, Cover and Media & Text blocks without alternative text, with a way to mark images as decorative (core's "Mark as decorative" on WordPress 7.1+). Read-only WP-CLI report `wp devtools alt-text report`. It warns, it never blocks publishing.
* **Site status** (available) – read-only report with the active theme, WordPress, PHP and database versions, debug flags, environment type and development mode, permalinks and caching, plus hints for settings that are risky in production, in the Site status tab of the DevTools page. Visible to administrators only (super admins on multisite); it never shows absolute paths or credentials.
* **Pre-launch check** (available) – one-click check before going live or after a migration, with a green, yellow or red light per check: search engine visibility, robots.txt and sitemap, the 8 keys and salts (never shown), file and folder permissions, debug.log, file editors, PHP version, OPcache, memory_limit, max_execution_time and upload size, templates changed in the Site Editor. Adds Site Health tests for the file editors and template overrides. Read-only; no paths shown.

The **Morbeus DevTools** dashboard widget is a traffic light: one score (the weakest area), one row per area (Site status, Lint, Pre-launch check) with a status label and a link to its tab. It only reads cached results, so the dashboard never runs a scan or an HTTP request. The details and the actions are on the DevTools page.

This is an early development release: the module framework, the four modules, the dashboard widget and the tabbed DevTools page (**Tools → Morbeus DevTools**) are in place; the 1.0 release is next.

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

= Unreleased =
* Site status: while `WP_DEBUG` is off, `WP_DEBUG_LOG` and `WP_DEBUG_DISPLAY` no longer look active: a value that is on is shown in a light pill as "On (WP_DEBUG is off)".
* Lint: `var(--wp--preset--…)` inside block attributes is recognised; slugs completed by PHP are no longer reported as unknown; blocks with PHP values outside quotes are checked. What cannot be verified is listed (`unverified` in JSON).
* Lint: a folder that cannot be read is listed as skipped instead of stopping the analysis; the CSV and summary formats warn about skipped files on STDERR.
* Pre-launch check: `Disallow: /*` and a robots.txt that starts with a byte order mark are recognised as blocking the site; a saved result of another address or environment is ignored after a migration.
* Lint: presets mentioned in CSS comments no longer count as references; an unused preset is reported on its own line, also when another preset type has the same slug.
* Lint: changing the presets you keep updates the saved analysis at once.
* Saved lint and pre-launch results in another language than yours are ignored; the result of a disabled module can be cleared in the settings.
* The release archive no longer contains the documentation images.
* DevTools settings: module toggles move out of the tabs into a Settings view, opened from a ⚙ Settings link at the right end of the tab bar and from the Plugins screen (old Modules tab links still work). New settings: presets allowed to stay unused by the lint (`lint.allowUnused` in `morbeus-devtools.json` takes precedence), minimum `memory_limit` of the pre-launch check, points per serious and minor finding for the site status and lint scores, saved results with their age and a Clear button, and whether deleting the plugin keeps the settings. Translated into German and Italian.
* Settings view, clearer: the Lint card lists the presets the last analysis found unused as checkboxes and shows an example in the text field; plain-language texts with examples for the minimum PHP memory and the score (worked example with the saved values); the Settings link is an outlined button that stands out in the tab bar.
* Start over: restore the default settings, clear all saved results and optionally turn off all modules, after a confirmation step that lists every change.
* Tab badges have one meaning on every tab: amber for warnings, red when any finding is an error or critical.
* Dashboard widget "Morbeus DevTools" replaces the site status widget: a gauge with the score of the weakest area, the area to start with, and one row per area (Site status, Lint, Pre-launch check) linking to its tab. It reads cached results only; disabled modules show an "Off" row with a link to the Modules tab, and with all three disabled there is no widget.
* DevTools page redesign: header with the environment type, finding badges on the tabs, toolbar cards with the main action, summary tiles, empty states, aligned card grids; the Modules tab shows one card per module. The Overview tab is now the Site status tab (old links still land on it).
* Lint tab: rule ids and file:line no longer wrap mid-word; file paths are shown relative to the active theme.
* Pre-launch check: the last result is kept for a week and shown when the tab opens; "To fix" filter; one shared grid for all rows. A loopback request that times out (robots.txt, sitemap) is an "Info" row outside production instead of a warning.
* DevTools page: Tools → Morbeus DevTools is now organised in tabs (Overview, Lint, Pre-launch check, Modules); each module adds its own tab. The dashboard widget links to it.
* Lint: "Analyse theme" button in the Lint tab (REST route `morbeus-devtools/v1/lint`, manage_options and REST nonce), last result cached for a day; Site Health test "Theme design system".
* Pre-launch check module: search engines (blog_public, robots.txt, sitemap through loopback requests), keys and salts, wp-config.php and folder permissions, debug.log, file editors, wp-content location, PHP version against its end of life, OPcache, memory_limit, max_execution_time and upload size; Site Health tests for the file editors and templates changed in the Site Editor. Translated into German and Italian.
* Alt-text guard: in German, the media modal's "Alt Text" label is shown as "Alt-Text" in wp-admin, so it no longer breaks in the middle of the word.
* Site status widget: dashboard widget with theme, versions, debug flags, environment type, development mode, permalinks and caching, and hints for risky settings; translated into German and Italian.
* Site status widget: compact layout that fits a dashboard column without scrolling: score gauge (inline SVG) with a rating, version tiles, debugging and caching flags as on/off pills in two columns, rows marked when a hint concerns them; styles moved to `includes/site-status/widget.css`.
* Translations: German (de_DE) and Italian (it_IT) for the admin screens, the block editor and WP-CLI output; `languages/morbeus-devtools.pot` for new languages.
* `wp devtools module` messages are now translatable.
* Alt-text guard: featured images whose attachment has no alt text are reported in the editor, the pre-publish panel and `wp devtools alt-text report` (block "featured-image").
* Alt-text guard: shortened titles and file names end with a single "…" character; the table shortens titles to 40 characters, JSON and CSV keep them whole.
* Alt-text guard module: editor notice, pre-publish panel and sidebar panel for images without alt text; decorative flag for Cover and Media & Text (and Image before WordPress 7.1), core's isDecorative respected on Image; `wp devtools alt-text report` with table, JSON, CSV and summary output and exit codes.
* Lint module: `wp devtools lint` with the rules schema, unknown-presets, hardcoded-values, unused-presets and style-variations.
* Optional per-theme configuration file `morbeus-devtools.json` (paths, ignore, rule levels).

= 0.1.0 =
* Plugin scaffold: bootstrap, module base class, module registry and loader.
* Settings screen under Tools to enable or disable modules.
* WP-CLI commands `wp devtools module list|enable|disable`.
* Stubs for the Lint, Alt-text guard and Site status modules.
