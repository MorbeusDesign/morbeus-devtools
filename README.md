<p align="center">
  <img src=".github/assets/morbeus-devtools-poster.png" alt="Morbeus DevTools: dependency-free developer tools for WordPress block themes. Modules: Lint, Alt-text guard, Site status, Pre-launch check." width="100%">
</p>

# Morbeus DevTools

> A modular, dependency-free toolkit for developers building WordPress **block themes** with Full Site Editing (FSE).

Morbeus DevTools is a single WordPress plugin made of small, independently activatable **modules**. Each module solves one recurring problem in block theme development: checking that `theme.json` design tokens are actually used, keeping image `alt` text from being forgotten, giving a quick overview of the site's technical health, and checking the site before it goes live.

The plugin is **generic**: it is not tied to any specific theme. Every check reads its configuration from the active theme's `theme.json` or from an optional configuration file, never from hard-coded paths, slugs or tokens.

> **Status:** version 1.0.0, the first public release. It includes four modules: **Lint** (`wp devtools lint` and its admin tab), **Alt-text guard** (editor checks and `wp devtools alt-text report`), **Site status** and **Pre-launch check**, together with the [DevTools page](#the-devtools-page), its settings and the [dashboard widget](#the-dashboard-widget). To install it, see [Installation](#installation).

---

## Table of contents

- [Why](#why)
- [Modules](#modules)
  - [Lint (WP-CLI)](#1-lint-wp-cli)
  - [Alt-text guard](#2-alt-text-guard)
  - [Site status](#3-site-status)
  - [Pre-launch check](#4-pre-launch-check)
- [The DevTools page](#the-devtools-page)
  - [Settings](#settings)
- [The dashboard widget](#the-dashboard-widget)
- [How it works](#how-it-works)
- [Design principles](#design-principles)
- [Requirements](#requirements)
- [Installation](#installation)
- [Enabling modules](#enabling-modules)
- [WP-CLI usage](#wp-cli-usage)
- [Configuration](#configuration)
- [Writing a module](#writing-a-module)
- [Project structure](#project-structure)
- [Translations](#translations)
- [Development](#development)
- [Roadmap](#roadmap)
- [Contributing](#contributing)
- [Security](#security)
- [Author](#author)
- [License](#license)

---

## Why

Block themes move most of the design system into `theme.json`: colours, typography, spacing, layout and per-block styles. This is powerful, but it also creates new kinds of drift:

- templates and patterns that use hard-coded values instead of presets (`#1a1a1a` instead of `var:preset|color|contrast`);
- presets defined in `theme.json` that nothing uses any more;
- references to presets that do not exist (typos, renamed slugs);
- images inserted without alternative text;
- configuration details (debug mode, caching, permalinks, theme version) that are easy to forget during development.

Morbeus DevTools aims to catch these problems early, from the command line or from the admin, without adding weight to the front end.

---

## Modules

Each module can be enabled or disabled independently, and every module is **off by default**. A disabled module loads no code beyond its registration.

<p align="center"><img src="docs/images/modules-overview.svg" alt="Overview of the four modules: Lint runs in WP-CLI, the admin and REST and ships in 0.2, with its admin tab in 0.5; Alt-text guard runs in the admin and WP-CLI and ships in 0.3; Site status runs in the admin and ships in 0.4, with its own tab in 0.5; Pre-launch check runs in the admin and REST and ships in 0.5." width="760"></p>

| Module | Id | Runs in | Milestone | State |
| --- | --- | --- | --- | --- |
| Lint | `lint` | `cli`, `admin`, `rest` | 0.2 (admin tab 0.5) | Implemented |
| Alt-text guard | `alt-text` | `admin`, `cli` | 0.3 | Implemented |
| Site status | `site-status` | `admin` | 0.4 (own tab 0.5) | Implemented |
| Pre-launch check | `pre-launch` | `admin`, `rest` | 0.5 | Implemented |

### 1. Lint (WP-CLI)

**Status:** implemented (0.2); admin tab and Site Health test since 0.5.

A read-only design system linter for block themes, exposed as a WP-CLI command (`wp devtools lint`), as the **Lint** tab of the [DevTools page](#the-devtools-page) and as a Site Health test. It reads the theme's files as text (pattern files are never executed), compares them with the presets defined in `theme.json`, and never changes theme files. The linter classes are loaded only when an analysis runs: other admin screens and the front end never load them.

**In wp-admin.** The **Lint** tab has an **Analyse theme** button that runs the same engine, rules and `morbeus-devtools.json` settings as `wp devtools lint` on the active theme, through `POST /wp-json/morbeus-devtools/v1/lint`. The result (counts, and up to 1,000 findings with file paths relative to the themes folder) is kept for a day in the `morbeus_devtools_lint` transient, so the tab shows the last analysis without linting again on every visit; a result of another theme (after a theme switch) or in another language than yours is ignored, and saving a different list of presets you keep updates it. Findings can be filtered by level. Site Health gets an asynchronous test, *Theme design system*, that reuses a result less than a day old or lints once, and reports lint errors as *recommended*. The Pre-launch check shows the last result as one row.

<p align="center"><img src="docs/images/lint-tab.png" alt="The Lint tab of the DevTools page: an Analyse theme button, three tiles with 0 errors, 2 warnings and 96 files checked, filter buttons All, Errors and Warnings, and a table of two unused-presets warnings in theme.json." width="760"></p>

| Rule | What it finds | Default level |
| --- | --- | --- |
| `schema` | Missing `$schema`, missing, outdated or unsupported `version`, and keys in `theme.json` that the running WordPress version does not recognise (top level, `settings` and `styles`, two levels deep). A `theme.json` that is not valid JSON is always an error. | warning (errors for `version` problems) |
| `unknown-presets` | References whose slug no `theme.json` defines: `var:preset\|color\|brand`, `var(--wp--preset--color--brand)` and slug attributes such as `"textColor":"brand"` or `"fontSize":"huge"`. Checked in templates, parts and patterns, in every CSS file of the theme, in `theme.json` and in style variations. | error |
| `hardcoded-values` | Colours, font sizes and spacing values in block attributes (`style.color.*`, `style.typography.fontSize`, `style.spacing.*`) that are equal to a preset of the theme, with the reference to use instead. | warning |
| `unused-presets` | Presets defined in the theme's own `theme.json` that no file of the theme (or of its parent) references: templates, parts, patterns, CSS, JSON or scripts. Class names such as `has-brand-color` count as a use. | warning |
| `style-variations` | Style variations in `styles/` that redefine the colour or gradient presets but leave out ones the theme uses: with that variation those presets keep their `theme.json` values, which usually clashes with the variation's colour scheme. Variation files that are not valid JSON are errors. | warning |

What counts as "defined":

- presets of the linted theme's `theme.json`, root and per block (`settings.blocks.*`);
- presets of the parent theme, for child themes;
- WordPress core default presets (for example the `medium` font size or the spacing sizes `20` to `80`), because they are valid references;
- in a style variation file, also the presets that the variation itself defines.

Presets are read through core's `WP_Theme_JSON`, so the list of preset types, schema migrations and spacing sizes generated from `spacingScale` follow the WordPress version the command runs on. Slugs are compared in kebab case, as core does when it builds CSS variables (`fontPrimary` and `font-primary` are the same preset).

Limits worth knowing:

- Only theme files are checked. Templates customised in the Site Editor (stored in the database) and presets added in the global styles (user origin) are not.
- PHP in patterns is never run. A slug that PHP completes (`accent-<?php echo $n; ?>`) cannot be checked: it is listed as *not verified*, and presets that begin the same way (`accent-1`) are not reported as unused. Blocks whose attributes are not valid JSON even without their PHP tags are listed as *not verified* too.
- Files and folders that cannot be read are listed as skipped. Neither list changes the exit code; with `--format=csv` and `--format=summary` both go to STDERR, with `--format=json` they are the `skipped` and `unverified` keys.
- Folders whose name starts with a dot, `node_modules`, `vendor`, symbolic links and files larger than 1 MB are not read.
- Hard-coded values are compared exactly (after lowercasing, removing spaces and expanding `#abc` to `#aabbcc`): `#fff` matches `#FFFFFF`, but `rgb(255,255,255)` or `16px` against `1rem` do not.

### 2. Alt-text guard

**Status:** implemented (0.3).

Helps authors avoid publishing images without alternative text. It **warns, it never blocks**: saving and publishing always work, and the final decision stays with the author.

<p align="center"><img src="docs/images/alt-text-editor.png" alt="The block editor with a yellow notice at the top: 3 images have no alternative text, with a Show the first one button. A Cover block is selected and the sidebar shows the Alternative text check panel with a warning and a Decorative image toggle." width="760"></p>

In the block editor (post editor only, for any post type that uses it):

- **Editor notice.** A dismissible warning at the top of the editor counts the images without alt text, with a button that selects the first one. A dismissed notice stays hidden until the count changes.
- **Pre-publish check.** A panel in the pre-publish checklist lists every image without alt text (block, position and file name); clicking an entry selects the block. On posts that are already published, the editor notice does the same job on update.
- **Featured image.** The featured image block prints the alt text stored on the attachment, so a featured image whose attachment has no alt text is counted too. The pre-publish panel lists it with an *Edit its alternative text* link to the attachment in the Media Library (new tab). The guard reads the attachment again when you come back to the editor tab and each time the pre-publish panel opens, so a fix made in the Media Library or in the media modal shows up without reloading.
- **Sidebar panel.** When a block with an image is selected, an *Alternative text check* panel shows a warning if the alt is missing. On WordPress 7.0 and later it sits in the block's *Content* tab, next to the media controls.
- **Decorative images.** An empty alt is valid under WCAG for images that carry no information (ornaments, dividers, background textures). Marking an image as decorative tells the guard that the empty alt is deliberate:
  - **Image** block on WordPress 7.1 and later: core's own *Mark as decorative* option is used (core attribute `isDecorative`, saved with `role="none"`). The guard adds no second toggle.
  - **Cover** and **Media & Text** blocks, and the Image block before 7.1: the guard adds a *Decorative image* toggle, stored in the block comment as `"morbeusDevtoolsDecorative":true`. The toggle is disabled while the image has alt text, so turning it on never deletes a description; typing an alt text later removes the flag.
  - An Image block flagged by the guard on an older WordPress keeps its flag after an update to 7.1 and offers a *Use the WordPress option* button that moves it to core's attribute.

<p align="center"><img src="docs/images/alt-text-prepublish.png" alt="The pre-publish panel titled 3 images have no alternative text, with a short explanation and links to Cover 1 (hero-background.jpg), Image 2 (mountain-lake.jpg) and Media and Text 3 (team-photo.jpg)." width="320"></p>

What counts as an image without alt text:

| Block | Checked when | Not checked |
| --- | --- | --- |
| Image (`core/image`), also inside a Gallery | The block has an image URL | Placeholders without an image |
| Cover (`core/cover`) | The background is an image printed as an `<img>` element | Video backgrounds, the featured image, fixed (parallax) and repeated backgrounds, which are CSS backgrounds without an alt |
| Media & Text (`core/media-text`) | The media is an image | Videos and the featured image |
| Featured image | The post has a featured image and its attachment has no alt text | Featured images that are not images |

An alt that contains only spaces counts as missing. Blocks nested in groups, columns and other containers are checked; synced patterns are stored in their own post and are checked only by the CLI report with `--post_type=wp_block`. Classic content (Classic block, Custom HTML) is not checked, because an empty `alt=""` there cannot be told apart from a forgotten one.

The editor part is one plain script (`includes/alt-text/editor.js`) that uses the `wp.*` globals: no build step. It loads only in the post editor, for users who can edit that post type, and registers no AJAX, REST or form handler. The same rules are implemented in PHP (`Alt_Text_Scanner`) for the CLI report, and both are tested on the same fixture.

**German media label.** In the media modal's attachment sidebar core uses the short label *Alt Text*, which German translates as *Alternativtext*: in that narrow column (30% wide, `word-wrap: break-word`) it can break in the middle of the word, as *Alternativtex / t*, depending on the font. While the module is enabled, a `gettext_default` filter shows that one core string as **Alt-Text** in German locales (`de_*`) in wp-admin. The longer *Alternative Text* on the wider screens and every other language keep core's wording; the filter compares the string first and reads the locale only on a match.

Data left behind: the decorative flag is a block attribute saved in the post content. Disabling or deleting the plugin leaves it in place, where it does nothing; the plugin never edits posts on its own.

### 3. Site status

**Status:** implemented (0.4); own tab since 0.5, dashboard summary in the DevTools widget.

A read-only report on the technical state of the site that points out settings that are risky in production or easy to forget during development. The full report is the **Site status** tab of the [DevTools page](#the-devtools-page); the [dashboard widget](#the-dashboard-widget) shows only its score and the number of warnings.

<p align="center"><img src="docs/images/site-status-tab.png" alt="The Site status tab of the DevTools page on a local site. First row: a card with a half-circle gauge at 75 out of 100, rated Needs attention, 1 warning, environment type local, development mode not set; next to it the card What to look at with one amber hint: plain permalinks are in use, with a Change it link. Second row, three cards: Versions and theme (WordPress 7.2, PHP 8.3.6, SQLite 3.45.1; theme Ipsum 1.0, block theme, theme.json version 3), Debugging (WP_DEBUG, WP_DEBUG_LOG and SCRIPT_DEBUG are Off, WP_DEBUG_DISPLAY has a light pill that says On, WP_DEBUG is off) and Permalinks and caching, where the Permalinks row is marked amber with the value Plain." width="760"></p>

The tab is a grid of cards that adapts to the width of the page (container queries: three columns on a wide screen, two or one on smaller ones):

- **Score.** A half-circle gauge with a score from 0 to 100 and a rating: *Good* (80 and up), *Needs attention* (50 to 79) or *Critical* (below 50). Every warning takes 25 points and every note 5, so one warning is enough to leave *Good* while a few notes are not. The score only summarises the hints; it is not a benchmark. The gauge is an inline SVG hidden from screen readers, which read the score and the rating as text.
- **What to look at.** The hints, warnings first; when there is none, an empty state says so.
- **Versions and theme**, **Debugging**, **Permalinks and caching**: label and value rows with on/off pills. A row that a hint is about gets a coloured bar, amber for a warning and blue for a note, and a text for screen readers.

The styles are a plain stylesheet, `includes/site-status/site-status.css`, loaded on that tab only: no JavaScript, no chart library, no build step.

| Section | What it shows |
| --- | --- |
| Summary | Score, rating, number of warnings and notes, environment type (`wp_get_environment_type()`) and development mode (`WP_DEVELOPMENT_MODE`). |
| Versions | WordPress, PHP and database (MySQL, MariaDB, or SQLite with the SQLite Database Integration plugin). |
| Theme | Active theme and version, parent theme for child themes, block or classic theme, `version` of the theme's `theme.json` (the child's file wins, as in core). |
| Debugging | `WP_DEBUG`, `WP_DEBUG_LOG`, `WP_DEBUG_DISPLAY`, `SCRIPT_DEBUG`. WordPress reads `WP_DEBUG_LOG` and `WP_DEBUG_DISPLAY` together with `WP_DEBUG`: while that is off, a value that is on appears in a light pill as *On (WP_DEBUG is off)*. |
| Permalinks and caching | Permalink structure, persistent object cache, page cache drop-in (`WP_CACHE` and `advanced-cache.php`) and PHP OPcache. |

The hints explain what deserves attention. Warnings come first, then notes; when nothing is wrong the summary says *No problems found*.

| Hint | Level | When |
| --- | --- | --- |
| Debug mode in production | warning | `WP_DEBUG` is on and the environment type is `production`. |
| Errors shown to visitors | warning | In production, `WP_DEBUG` is on and `WP_DEBUG_DISPLAY` is not `false`. |
| Public debug log | warning in production, note elsewhere | `WP_DEBUG` is on and `WP_DEBUG_LOG` writes to the default `wp-content/debug.log`, which the web server may serve to anyone. |
| Development mode in production | warning | `WP_DEVELOPMENT_MODE` is set in production. |
| `SCRIPT_DEBUG` in production | warning | Unminified scripts and styles are loaded in production. |
| Plain permalinks | warning | No permalink structure is set; links to **Settings → Permalinks**. |
| Page cache drop-in not loaded | warning | `WP_CACHE` is on without `advanced-cache.php`, or the drop-in exists while `WP_CACHE` is off. |
| Page cache outside production | note | A page cache drop-in is active on a non-production site: clear it after changing templates or styles. |
| No persistent object cache | note | Production only. Small sites do fine without one. |
| OPcache off | note | Production only. |
| Classic theme | note | The active theme is not a block theme, so the Lint module cannot check it. |

What the report does **not** do:

- It writes nothing (no options, transients or files) and makes no HTTP request, so it adds no load beyond reading a few constants and the active theme's `theme.json`. Core's Site Health runs the slower checks, such as the page cache test through a loopback request; the tab links to it.
- Caches outside WordPress (server cache, reverse proxy, CDN) cannot be detected from PHP; the tab says so.
- It never prints absolute paths, database host, name or user, or the value of a custom `WP_DEBUG_LOG` path (shown as *custom file*).

Who sees it: on a single site, users with the `manage_options` capability. On multisite, the PHP, database and debug details concern the whole network, so only super admins see the report, as with Site Health. The module registers no AJAX, REST or form handler.

### 4. Pre-launch check

**Status:** implemented (0.5).

A one-click check to run before going live and after every migration: the **Pre-launch check** tab of the [DevTools page](#the-devtools-page). Each check gets a light: green (*OK*), yellow (*Check*), red (*Critical*) or grey (*Info*), always with its text label, never colour alone. Some checks are stricter when the environment type is `production`.

<p align="center"><img src="docs/images/pre-launch-check.png" alt="The Pre-launch check tab on a local site: tiles with 0 critical, 2 to check, 12 passed and 2 notes, then cards for Search engines, Security keys and salts, Files and permissions, PHP and server, and Theme, each row with a coloured light and an explanation." width="760"></p>

| Group | Check | Lights |
| --- | --- | --- |
| Search engines | *Discourage search engines* (`blog_public`) | red when discouraged in production; yellow when indexable outside production. |
| | `/robots.txt` (requested from the site itself) | yellow if it does not answer 200; red if it blocks every crawler (`User-agent: *` + `Disallow: /`, without `Allow: /`) in production. A `Disallow: /` for one named bot is fine. |
| | Sitemap index (core's `wp-sitemap.xml`) | yellow if it does not answer 200; grey when core sitemaps are off (discouraged site, or an SEO plugin that provides its own). |
| Security keys and salts | The 8 `AUTH_*`, `SECURE_AUTH_*`, `LOGGED_IN_*`, `NONCE_*` keys and salts | red if one is missing or still *put your unique phrase here*; yellow if shorter than 64 characters or used twice. Values are never shown, only constant names. When and how they were generated cannot be known, so "freshness" is not checked. |
| Files and permissions | `wp-config.php` | red if world-writable; yellow if writable by the web server in production (grey elsewhere). Says when it sits one folder above WordPress. |
| | WordPress, `wp-content`, plugins, themes and uploads folders | yellow if world-writable (777). Not checked on Windows. |
| | `wp-content/debug.log` | yellow if present in production (grey elsewhere). |
| | `wp-content` location | standard or custom (`WP_CONTENT_DIR`), without showing any path. |
| | File editors | yellow if `DISALLOW_FILE_EDIT` (or `DISALLOW_FILE_MODS`) is off in production. |
| PHP and server | PHP version | red after the end of security support in production, yellow within 90 days of it (dates from php.net). |
| | OPcache | yellow if off in production. |
| | `memory_limit`, `max_execution_time`, largest upload (`upload_max_filesize` and `post_max_size`) | yellow below 256M, 30 s and 16 MB. The thresholds can be changed with the `morbeus_devtools_pre_launch_thresholds` filter. |
| Theme | Templates and template parts changed in the Site Editor | yellow when database copies override the theme files (edits to those files no longer show), with their slugs. |
| | Theme lint | the last Lint result, when the Lint module is on. |

HTTPS, available updates, `WP_DEBUG` display, cron and the persistent object cache are already Site Health tests, so they are not repeated. The other way round, two checks that core lacks are added to **Tools → Site Health**: *Theme and plugin file editors* (recommended in production) and *Templates changed in the Site Editor*.

How it stays safe:

- **Read-only.** It reads options, constants and file permissions and stores nothing. Fixes are links (Reading settings, Site Editor, the WordPress.org key generator), never automatic changes.
- **Loopback requests.** robots.txt and the sitemap are requested from the site itself with `wp_remote_get()`, without cookies, as a crawler sees them, with a 5-second timeout and a 256 KB limit. A timeout or a failed request says nothing about the file itself (local servers often answer their own requests slowly), so outside production it is a grey *Info* row that asks you to open the file in the browser; in production it stays yellow. The message is generic: the error text is not shown, because it can name hosts or paths. Site Health has a loopback test with details.
- **Last result.** The last result is kept for a week in the `morbeus_devtools_pre_launch` transient, so the tab shows it on load, with its age, and the dashboard widget can summarise it (for example *10/12 OK · 2 to check*) without running anything. It holds the same labels and messages the tab shows, never a path or a key value. A result of another site address or environment type, as after a migration, is ignored: the tab and the widget say *Not run yet* until you run the check again. A *To fix* filter shows only the rows that need action.
- **No paths, no secrets.** Messages never contain `ABSPATH`, `WP_CONTENT_DIR` or any other absolute path, nor key or salt values.
- **Access.** `POST /wp-json/morbeus-devtools/v1/pre-launch` needs `manage_options` (super admin on multisite) and the REST cookie nonce, which `wp.apiFetch` sends.

Other modules can add rows with the `morbeus_devtools_pre_launch_checks` filter (the Lint module does).

---

## The DevTools page

**Tools → Morbeus DevTools** is where the details and the actions are. A header with the environment type sits above the tabs; each module adds its own tab when it is enabled. Configuration is kept apart from the daily work: a **⚙ Settings** button at the right end of the tab bar opens the [Settings view](#settings). A tab with something to look at shows a badge with the number of findings, coloured by the most serious one, the same way on every tab: **amber** for warnings, **red** when any finding is an error or critical. A text for screen readers says the same.

| Tab | Module | What it does |
| --- | --- | --- |
| Site status | Site status | The full site status report. |
| Lint | Lint | Analyse the active theme and browse the findings. |
| Pre-launch check | Pre-launch check | Run the go-live checks; the last result is shown on load. |

The tab of a disabled module disappears; with every module disabled, the page opens on the Settings view.

### Settings

The **⚙ Settings** button at the right end of the tab bar (also **Settings** under the plugin on the Plugins screen) opens one view with everything that is set once rather than used every day. Only users with `manage_options` open it.

<p align="center"><img src="docs/images/settings-screen.png" alt="The Settings view of Tools > Morbeus DevTools: tabs Site status, Lint and Pre-launch check, and an outlined Settings button at the right end of the tab bar. Below, a Modules card with one card per module; a Lint card listing the presets the last analysis found unused as checkboxes, above a text field with an example; Pre-launch check (minimum PHP memory with examples); Score (points per serious and minor finding with a worked example); When the plugin is deleted; Save Changes; Saved results with a Clear button each; and Start over with three choices and a Review the reset button." width="760"></p>

| Section | Setting | Default |
| --- | --- | --- |
| Modules | Enable or disable each module, one card each. | all off |
| Lint | **Presets you keep**: presets that may stay unused, so `unused-presets` no longer reports them. The presets the last analysis found unused are listed as checkboxes, ready to tick; others go in the text field, one per line: a slug (`warning`, any type) or `type\|slug` (`color\|warning`). If the theme's `morbeus-devtools.json` sets [`lint.allowUnused`](#configuration), the file wins for that theme (even an empty list), and the view says so. | none |
| Pre-launch check | **Minimum PHP memory** (`memory_limit`): a lower limit is a warning. Bytes, or a number with `K`, `M` or `G`; for example `128M` for a small site, `512M` for shops and page builders. The `morbeus_devtools_pre_launch_thresholds` filter still has the last word. | `256M` |
| Score | Points a **serious finding** (site status warning, lint error) and a **minor finding** (site status note, lint warning) take off, from 0 to 100. Scores start at 100; 80 or more is good, 50 or more needs attention. A worked example under the fields uses the saved values. | `25`, `5` |
| When the plugin is deleted | **Delete all plugin data** or **Keep the settings** (for a reinstall). Saved results are always deleted. | delete |

**Start over** puts the plugin back to a clean state, for example before testing again: restore the default settings, clear all saved results and, if you tick it, turn off every module. **Review the reset…** first shows a table of every change (what, now, after the reset) and nothing happens until **Reset now** is pressed; theme files are never touched.

Below the form, **Saved results** lists the last lint analysis and pre-launch check with their age (and the theme, for lint), each with a **Clear** button: useful after a theme switch or a migration, since the widget and the tabs show the last result until the check runs again.

Under the hood:

- The settings are **one option**, `morbeus_devtools_settings`, saved through the Settings API together with `morbeus_devtools_modules` (nonce and capability checked by `options.php`). `Options::sanitize()` starts from the stored values: an invalid value is refused with an error message and the previous one is kept, unknown keys are dropped, and the list of presets keeps only valid slugs. Values are always read through `Options::get()`, which falls back to the default.
- **Clear** posts its own small form to `admin-post.php` (`morbeus_devtools_clear_result`) with a nonce, and checks `manage_options` plus the Site Health rule on multisite. Cached results are listed with the `morbeus_devtools_saved_results` filter. Those of Lint and Pre-launch check are always included, so a result left by a module you disabled can still be cleared; without a result, a disabled module has no row.
- **Start over** posts to `admin-post.php` (`morbeus_devtools_reset`) twice, each time with a nonce and `manage_options`: the first post only redirects to the confirmation table, the second one applies it. Clearing saved results there also follows the Site Health rule on multisite.
- The lint stores the presets it found unused (`type|slug`, never a path) with its cached result, so the Settings view can list them.
- Old links to the former Modules tab (`?tab=modules`) open the Settings view.

The Lint and Pre-launch check tabs share one layout: a toolbar card that says what the tab does with the main button on the right, summary tiles, then the results in cards. Before the first run an empty state explains what the button does. In the Lint table, rule ids and `file:line` never wrap; the file is shown relative to the active theme (the full path relative to the themes folder is in its tooltip) and the message column takes the remaining width. Pre-launch checks are listed in one card per group on a shared grid (status, check, message), so every row lines up.

Tabs are plain links (`?tab=lint`), so switching tab is an ordinary page load that changes nothing. Only administrators open the page; the Site status, Lint and Pre-launch check tabs follow the same rule as Site Health on multisite (super admins only). Each tab loads its own small script, written in plain JavaScript with core's `wp.apiFetch` and `wp.i18n`: no build step, no chart library. Results are inserted as text, never as HTML, so text that comes from theme files cannot inject markup.

A module adds a tab with the `morbeus_devtools_admin_tabs` filter (optionally with a `badge`) and loads its assets on the `morbeus_devtools_admin_enqueue_{tab}` action, which fires only on the DevTools page when that tab is shown.

## The dashboard widget

The **Morbeus DevTools** dashboard widget is a traffic light: it tells you at a glance whether something needs attention and where, and leaves the details to the DevTools page.

<p align="center"><img src="docs/images/dashboard-widget.png" alt="The Morbeus DevTools dashboard widget. A half-circle gauge at 75 out of 100 with the verdict Needs attention, Start with Site status. Below, three rows, each a link with a status label: Site status, Check, Score 75/100, 1 warning; Lint, OK, 0 errors, 2 warnings; Pre-launch check, Check, 12/14 OK, 2 to check, each with the age of the result. At the bottom the environment type local with WordPress and PHP versions, and an Open DevTools link." width="420"></p>

- **One score.** The gauge shows the score of the weakest area, so one critical area cannot be hidden by two good ones, and the verdict names the area to start with.
- **One row per area** (Site status, Lint, Pre-launch check), each a link to its tab, with a status label (*OK*, *Check*, *Critical*, *Not run*) that is text, not only colour, and a short summary such as *0 errors, 2 warnings · 3 hours ago*.
- **Only cached results.** The dashboard loads at every login, so the widget never lints and never makes an HTTP request: Lint and Pre-launch rows read the last saved result, and say *Not analysed yet* / *Not run yet* until you run them on the DevTools page.
- **Disabled modules** keep their row, marked *Off*, with a link to the DevTools settings. With all three disabled, there is no widget at all.

Who sees it: the same users who may see the Site status report. A module joins the widget by returning `true` from `Module::has_dashboard_summary()` and a short array from `get_dashboard_summary()` (score, count, optional critical count for the red badge, value, detail, url). Like any dashboard widget it can be moved or hidden from **Screen Options**.

---

## How it works

The plugin is a **container**: it finds modules, remembers which ones are enabled and boots each enabled module only in the kind of request it declares. Features live inside modules, so adding one never touches the core, and a disabled module costs nothing at runtime.

### Request lifecycle

<p align="center"><img src="docs/images/request-lifecycle.svg" alt="Request lifecycle: the main plugin file hooks Plugin::boot() to plugins_loaded; boot registers the modules, the settings screen in the admin and the CLI command under WP-CLI; boot_enabled() reads the enabled modules and boots each one now for cli, admin or frontend, or on rest_api_init for REST." width="760"></p>

1. **`morbeus-devtools.php`** defines the constants (`MORBEUS_DEVTOOLS_VERSION`, `_FILE`, `_DIR`, `_URL`), loads the classes (the CLI command class only under WP-CLI) and hooks `Plugin::instance()->boot()` to `plugins_loaded`.
2. **Why `plugins_loaded`?** By then every plugin has been loaded, so any `add_filter( 'morbeus_devtools_modules', … )` from another plugin is already in place.
3. **`Plugin::boot()`** runs once. It hooks translations to `init`, registers the core modules plus any added through the filter, calls `Module_Registry::boot_enabled()`, then registers the DevTools page with its settings and the dashboard widget (admin only) and the `wp devtools module` command (WP-CLI only).
4. **`boot_enabled()`** reads the enabled ids, detects the request context and calls `boot()` on every matching module, at most once per request. The `morbeus_devtools_module_booted` action fires after each one.

### Contexts

| Context | Matches when | `boot()` runs |
| --- | --- | --- |
| `cli` | `WP_CLI` is defined and true | Immediately, on `plugins_loaded` |
| `admin` | `is_admin()`: dashboard, block editor, `admin-ajax.php`, `admin-post.php` | Immediately, on `plugins_loaded` |
| `frontend` | Not CLI, not admin, not cron | Immediately, on `plugins_loaded` |
| `rest` | A REST API request | Deferred to `rest_api_init` |

On `plugins_loaded` WordPress does not know yet whether the request is a REST request (`REST_REQUEST` is defined later, while the request is parsed). Instead of guessing, the registry hooks the module's `boot()` to `rest_api_init`, which fires only when the REST API is actually served. Cron requests boot no module. A REST request is not an admin request, so a `frontend` module also boots on REST requests.

> **Security:** a context says where a module *loads*, not who may use it. `admin-ajax.php` and `admin-post.php` are admin requests even when an anonymous visitor calls them, so an `admin` module also boots for logged-out users. See [Security rules for modules](#security-rules-for-modules).

### Architecture

<p align="center"><img src="docs/images/architecture.svg" alt="Architecture: Plugin owns Module_Registry, Settings and CLI_Module_Command; Settings and the CLI command use the registry; the registry reads and writes the morbeus_devtools_modules option and boots the modules, which all extend the abstract Module class." width="760"></p>

- **`Plugin`** (`includes/class-plugin.php`) is a singleton that wires everything together. It keeps no logic of its own beyond that.
- **`Module_Registry`** (`includes/class-module-registry.php`) is the only piece that knows about modules: registration with id validation, enabled state, sanitisation and context-aware booting. It is a plain class, so it can be instantiated on its own in tests.
- **`Settings`** and **`CLI_Module_Command`** are two front ends on the same registry: one for the admin, one for the terminal.
- **`Module`** (`includes/class-module.php`) is the abstract base class every module extends.

```mermaid
classDiagram
    class Module {
        <<abstract>>
        +CONTEXT_ADMIN
        +CONTEXT_CLI
        +CONTEXT_REST
        +CONTEXT_FRONTEND
        +get_id() string
        +get_name() string
        +get_description() string
        +get_contexts() string[]
        +boot() void
        +is_enabled_by_default() bool
        +has_dashboard_summary() bool
        +get_dashboard_summary() array
    }
    class Module_Registry {
        +register(Module) bool
        +all() Module[]
        +get(id) Module
        +is_enabled(id) bool
        +get_enabled_ids() string[]
        +sanitize_ids(ids) string[]
        +save_enabled_ids(ids) bool
        +boot_enabled() void
    }
    Module <|-- Lint_Module
    Module <|-- Alt_Text_Module
    Module <|-- Site_Status_Module
    Module <|-- Pre_Launch_Module
    Module_Registry o-- Module : registers and boots
```

---

## Design principles

These rules apply to every module and every contribution.

1. **Read-only by default.** No command or screen changes files or the database unless explicitly asked to. Any command that writes first shows **what will change** and asks for confirmation (in WP-CLI a prompt, skippable with `--yes`).
2. **Generic and configurable.** No theme-specific paths, slugs or tokens in the code. Everything is read from `theme.json` or from the configuration file.
3. **No external dependencies.** No runtime Composer packages, no build step unless it becomes truly unavoidable. Plain PHP and, where needed, plain JavaScript that runs directly in the editor.
4. **WordPress Coding Standards.** Code follows [WPCS](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/). Output is escaped late, input is sanitised early, every form and AJAX/REST action is protected by a nonce and a capability check, and every PHP file starts with an `ABSPATH` guard.
5. **Translatable.** All user-facing strings use the `morbeus-devtools` text domain. Code comments are in English.
6. **Lightweight.** Modules load only where they are needed (admin, editor or WP-CLI) and add nothing to the public front end.

---

## Requirements

Minimum versions declared in the plugin header; the tests run on them on every pull request:

| Component | Version |
| --- | --- |
| WordPress | 6.5 or later |
| PHP | 7.4 or later |
| WP-CLI | 2.x (only for the Lint module and CLI reports) |
| Theme | Any block theme with a `theme.json` (version 2 or 3) |

Tested up to WordPress 7.2.

---

## Installation

**From a release ZIP**

1. Download `morbeus-devtools-<version>.zip` from the [latest release](../../releases/latest). Do not use GitHub's automatic "Source code" archives: their folder name contains the version, so WordPress would install each version as a separate plugin.
2. In the WordPress admin, go to **Plugins → Add New → Upload Plugin** and upload the ZIP.
3. Activate **Morbeus DevTools**.

**From source (development)**

```bash
cd wp-content/plugins
git clone https://github.com/MorbeusDesign/morbeus-devtools.git
wp plugin activate morbeus-devtools
```

No `composer install` or `npm install` is required to run the plugin.

---

## Enabling modules

Every module is disabled after activation, so installing the plugin changes nothing until you opt in. Only users with the `manage_options` capability can change the list.

### From the admin

Go to **Tools → Morbeus DevTools → ⚙ Settings** (or click **Settings** under the plugin on the Plugins screen), tick the modules you need in the Modules card and click **Save Changes**. See [Settings](#settings) for the other settings on the same view.

Under the hood:

- The screen uses the **Settings API**: `settings_fields()` prints the nonce, the form posts to `options.php`, and WordPress checks the nonce and the capability before saving.
- Submitted values go through `Module_Registry::sanitize_ids()`, which keeps only ids of registered modules and drops duplicates. A forged value never reaches the database.
- A hidden empty field makes sure the option is saved even when every box is unchecked.
- The whole state is **one option**, `morbeus_devtools_modules`, an array of ids such as `["lint","site-status"]`, autoloaded because it is read on every request.
- Before anything is saved, each module's default applies (all `false`). Ids of modules that are no longer registered, for example because the plugin that added them was deactivated, are ignored silently.

### From WP-CLI

See [WP-CLI usage](#wp-cli-usage).

---

## WP-CLI usage

Run the commands from the WordPress root, or add `--path=<wordpress-root>`.

### Available now: `wp devtools module`

| Command | What it does | Writes to the database |
| --- | --- | --- |
| `wp devtools module list` | Lists modules with id, name, status, contexts and description | No |
| `wp devtools module list --format=json` | Same list as JSON (also `csv`, `yaml`) | No |
| `wp devtools module enable <id>...` | Enables one or more modules after confirmation | Yes |
| `wp devtools module disable <id>...` | Disables one or more modules after confirmation | Yes |
| `--yes` | Skips the confirmation prompt (scripts, CI) | n/a |

```console
$ wp devtools module list
+-------------+------------------+----------+----------------+--------------------------------------------------+
| id          | name             | status   | contexts       | description                                      |
+-------------+------------------+----------+----------------+--------------------------------------------------+
| site-status | Site status      | disabled | admin          | Theme, versions, debug flags and caching hint... |
| lint        | Lint             | disabled | cli,admin,rest | Checks theme.json presets against templates, ... |
| pre-launch  | Pre-launch check | disabled | admin,rest     | One-click check before going live or after a ... |
| alt-text    | Alt-text guard   | disabled | admin,cli      | Non-blocking editor notice and pre-publish ch... |
+-------------+------------------+----------+----------------+--------------------------------------------------+

$ wp devtools module enable lint site-status
Will enable: lint, site-status
Save this change? [y/n] y
Success: Enabled: lint, site-status

$ wp devtools module disable lint --yes
Will disable: lint
Success: Disabled: lint

$ wp devtools module enable site-status
Success: Nothing to change.

$ wp devtools module enable lnt
Error: Unknown module(s): lnt
```

Descriptions are shortened here; the real output prints them in full.

Every command that writes follows the same path: it works out the change, prints it, asks for confirmation, and only then saves.

```mermaid
sequenceDiagram
    actor Dev as Developer
    participant CLI as wp devtools module
    participant Reg as Module_Registry
    participant DB as wp_options
    Dev->>CLI: enable lint site-status
    CLI->>Reg: unknown ids?
    alt an id is unknown
        CLI-->>Dev: Error, exit code 2, nothing saved
    else all ids are known
        CLI->>Reg: get_enabled_ids()
        Reg->>DB: get_option()
        CLI->>CLI: compute the change
        alt nothing changes
            CLI-->>Dev: Success: Nothing to change.
        else something changes
            CLI-->>Dev: Will enable: lint, site-status
            CLI->>Dev: Save this change? [y/n] (skipped with --yes)
            Dev->>CLI: y
            CLI->>Reg: save_enabled_ids()
            Reg->>DB: update_option()
            CLI-->>Dev: Success: Enabled: lint, site-status
        end
    end
```

Exit codes: `0` success, `1` error or aborted (answering `n` at the prompt, or closing the input, saves nothing and exits with `1`), `2` invalid usage such as an unknown module id. `wp devtools lint` uses the same convention, so CI scripts can tell the cases apart.

### Available now: `wp devtools lint`

Registered only while the Lint module is enabled (`wp devtools module enable lint`).

| Option | What it does |
| --- | --- |
| `--theme=<theme>` | Lints another installed theme, by directory name. Defaults to the active theme. |
| `--only=<rules>` | Runs only the listed rules, comma-separated. A rule listed here runs even if the configuration file turns it off. |
| `--format=<format>` | `table` (default), `json`, `csv` or `summary` (only the totals line). |

```console
$ wp devtools lint --theme=lint-fixture --only=unknown-presets,hardcoded-values,unused-presets
+---------+------------------+-----------------------------------+------+-------------------------------------------------------------------------------------------------------------+
| level   | rule             | file                              | line | message                                                                                                     |
+---------+------------------+-----------------------------------+------+-------------------------------------------------------------------------------------------------------------+
| error   | unknown-presets  | lint-fixture/patterns/hero.php    | 12   | Unknown color preset "nope": no theme.json defines it.                                                      |
| error   | unknown-presets  | lint-fixture/style.css            | 15   | Unknown color preset "ghost": no theme.json defines it.                                                     |
| error   | unknown-presets  | lint-fixture/templates/index.html | 3    | Unknown color preset "missing-slug": no theme.json defines it.                                              |
| warning | hardcoded-values | lint-fixture/templates/index.html | 5    | core/paragraph style.color.text uses "#FFF", which matches a preset: use var:preset|color|base.             |
| warning | hardcoded-values | lint-fixture/templates/index.html | 9    | core/heading style.typography.fontSize uses "2rem", which matches a preset: use var:preset|font-size|large. |
| warning | hardcoded-values | lint-fixture/templates/index.html | 13   | core/group style.spacing.padding.top uses "1rem", which matches a preset: use var:preset|spacing|40.        |
| error   | unknown-presets  | lint-fixture/templates/index.html | 13   | Unknown spacing preset "99": no theme.json defines it. (2 occurrences)                                      |
| warning | unused-presets   | lint-fixture/theme.json           | 12   | The color preset "unused-color" is not used by any template, part, pattern, style or script.                |
| warning | unused-presets   | lint-fixture/theme.json           | 18   | The font-size preset "large" is not used by any template, part, pattern, style or script.                   |
| warning | unused-presets   | lint-fixture/theme.json           | 23   | The spacing preset "40" is not used by any template, part, pattern, style or script.                        |
+---------+------------------+-----------------------------------+------+-------------------------------------------------------------------------------------------------------------+
Error: lint-fixture: 4 error(s), 6 warning(s), 7 file(s) checked.

$ wp devtools lint --theme=lint-fixture --format=summary
lint-fixture: 5 error(s), 9 warning(s), 7 file(s) checked.
```

This is the real output on the test fixture theme shipped in `tests/fixtures/lint-fixture`. In a narrow terminal WP-CLI wraps the columns; when the output is piped, the table becomes tab-separated.

Each unknown slug is reported once per file, at its first line, with the number of occurrences. File paths start with the theme's directory name and never include the local path of the site.

The JSON format is meant for scripts:

```json
{
    "theme": "my-theme",
    "files_checked": 24,
    "errors": 1,
    "warnings": 2,
    "skipped": [],
    "unverified": [],
    "findings": [
        { "level": "error", "rule": "unknown-presets", "file": "my-theme/templates/index.html", "line": 3, "message": "Unknown color preset \"brand\": no theme.json defines it." }
    ]
}
```

Exit codes: `0` no errors (warnings are allowed), `1` errors found, `2` invalid usage or configuration (unknown option value, unknown rule, missing theme, theme without `theme.json`, invalid `morbeus-devtools.json`). In CI, `wp devtools lint --format=summary` fails the job only on errors; set a rule to `"error"` in the configuration file to make its findings blocking.

### Available now: `wp devtools alt-text report`

Registered only while the Alt-text guard module is enabled (`wp devtools module enable alt-text`). Read-only: it reads post content and never changes it.

| Option | What it does |
| --- | --- |
| `--post_type=<types>` | Post types to check, comma-separated. Defaults to every public post type that uses the editor, except attachments. Add `wp_block` to check synced patterns. |
| `--post_status=<statuses>` | Post statuses to check, comma-separated. Defaults to `publish,future,draft,pending,private`. |
| `--format=<format>` | `table` (default), `json`, `csv` or `summary` (only the totals line). |

```console
$ wp devtools alt-text report --post_type=post,page
+---------+-----------+-------------+--------------------------+-----------------+-------------------+
| post_id | post_type | post_status | title                    | block           | image             |
+---------+-----------+-------------+--------------------------+-----------------+-------------------+
| 231     | post      | draft       | Spring trip to the lakes | core/cover      | #224              |
| 231     | post      | draft       | Spring trip to the lakes | core/image      | #225              |
| 231     | post      | draft       | Spring trip to the lakes | core/media-text | #227              |
| 232     | page      | publish     | About us                 | core/image      | team-portrait.jpg |
+---------+-----------+-------------+--------------------------+-----------------+-------------------+
Error: 4 image(s) without alt text in 2 post(s), 6 post(s) checked.

$ wp devtools alt-text report --format=summary
4 image(s) without alt text in 2 post(s), 6 post(s) checked.
```

This is real output from a test site; the decorative image of the first post is not listed. When the output is piped, the table becomes tab-separated.

The `image` column shows the attachment id (`#224`) when the block has one, otherwise the file name from the URL. A featured image without alt text appears with `featured-image` in the `block` column and its attachment id. In the table, titles longer than 40 characters are shortened with a single `…` character; JSON and CSV keep the whole title. Posts are read in batches of 100, so the command also works on large sites. In CSV output, cells that start with `=`, `+`, `-` or `@` get a leading apostrophe, so that a post title cannot run as a spreadsheet formula.

Exit codes: `0` no image without alt text, `1` images without alt text found, `2` invalid usage (unknown post type, status or format). In CI, `wp devtools alt-text report --format=summary` fails the job when an image needs a description.

---

## Configuration

Checks can be tuned per theme with an optional `morbeus-devtools.json` file in the root of the linted theme. Without the file, the defaults below apply.

```json
{
  "lint": {
    "paths": ["templates", "parts", "patterns"],
    "ignore": ["patterns/legacy-*.php"],
    "rules": {
      "hardcoded-values": "error",
      "unknown-presets": "error",
      "unused-presets": "off"
    },
    "allowUnused": ["warning", "color|error"]
  }
}
```

| Key | Default | Meaning |
| --- | --- | --- |
| `lint.paths` | `["templates", "parts", "patterns"]` | Folders, relative to the theme root, whose `.html` and `.php` files hold block markup. Absolute paths and `..` are refused. |
| `lint.ignore` | `[]` | Files to skip, relative to the theme root. Shell wildcards (`*` also crosses folders); a folder name skips everything inside it. |
| `lint.rules` | every rule at its default level | `"error"`, `"warning"` or `"off"` for each rule id. A level set here applies to all the findings of that rule. |
| `lint.allowUnused` | the list in the [DevTools settings](#settings) | Presets that may stay unused, as `"slug"` (any type) or `"type\|slug"`; `unused-presets` skips them. When the key is present, even as an empty list, it replaces the list saved in the settings for this theme, so the choice travels with the theme's code. |

The file is validated strictly: invalid JSON, unknown keys (a typo such as `"path"`), unknown rules or levels stop the command with exit code `2` instead of being ignored. The file is read only from the linted theme, never from its parent.

---

## Writing a module

A module is a class that extends `Morbeus_DevTools\Module` and describes itself. The registry knows only this contract, so it can manage any module without knowing what it does.

| Method | Required | Returns |
| --- | --- | --- |
| `get_id()` | Yes | Unique id: lowercase letters, digits and single hyphens (`alt-text`). Invalid or duplicate ids are rejected with `_doing_it_wrong()`. |
| `get_name()` | Yes | Translated name shown in the admin and the CLI. |
| `get_description()` | Yes | Short translated description. |
| `get_contexts()` | Yes | One or more of `CONTEXT_ADMIN`, `CONTEXT_CLI`, `CONTEXT_REST`, `CONTEXT_FRONTEND`. |
| `boot()` | Yes | Nothing. Registers the module's hooks. |
| `is_enabled_by_default()` | No | `false` unless overridden. |
| `has_dashboard_summary()` | No | `false` unless overridden. `true` adds a row to the [dashboard widget](#the-dashboard-widget). |
| `get_dashboard_summary()` | No | The summary for that row, from cached results only. |

Keep `boot()` to hook registration (`add_action`, `add_filter`, `WP_CLI::add_command`). The real work belongs in the callbacks, which run only when needed; a `boot()` that reads files or queries the database slows down every request of its context.

```php
<?php
namespace My_Plugin;

use Morbeus_DevTools\Module;

defined( 'ABSPATH' ) || exit;

class Hello_Module extends Module {

	public function get_id() {
		return 'hello';
	}

	public function get_name() {
		return __( 'Hello', 'my-plugin' );
	}

	public function get_description() {
		return __( 'Adds an admin notice.', 'my-plugin' );
	}

	public function get_contexts() {
		return array( self::CONTEXT_ADMIN );
	}

	public function boot() {
		// Only hooks here: the callback runs later, on admin_notices.
		add_action( 'admin_notices', array( $this, 'render_notice' ) );
	}

	public function render_notice() {
		printf(
			'<div class="notice notice-info"><p>%s</p></div>',
			esc_html__( 'Hello from a module.', 'my-plugin' )
		);
	}
}
```

Register it from another plugin's main file or from the theme's `functions.php`, not from a hook that fires after `plugins_loaded`:

```php
add_filter( 'morbeus_devtools_modules', function ( $modules ) {
	$modules[] = new \My_Plugin\Hello_Module();
	return $modules;
} );
```

The module then appears in **Tools → Morbeus DevTools** and in `wp devtools module list`. Values that are not a `Module` are skipped silently.

### Security rules for modules

Booting a module is not authorisation. Every callback that reads private data or changes anything (AJAX action, `admin-post` handler, form, REST route) must:

1. **Check a capability** with `current_user_can()`, using the narrowest one that fits (`edit_posts` for an editor feature, `manage_options` for site settings).
2. **Verify a nonce**: `check_ajax_referer()` for AJAX, `check_admin_referer()` for forms and `admin-post`, and a `permission_callback` (never `__return_true` for private data) for REST routes.
3. **Sanitise input and escape output**: `sanitize_*()` / `absint()` on the way in, `esc_html()` / `esc_attr()` / `esc_url()` on the way out.
4. **Stay read-only by default**: anything that writes files or the database shows a dry run first and asks for confirmation, like `wp devtools module`.

Do not register `wp_ajax_nopriv_*` or `admin_post_nopriv_*` handlers unless the feature is meant for logged-out visitors.

### Hooks

| Hook | Type | When |
| --- | --- | --- |
| `morbeus_devtools_modules` | Filter | While modules are registered, on `plugins_loaded`. Receives and returns an array of `Module` instances. |
| `morbeus_devtools_module_booted` | Action | Right after a module's `boot()`. Receives the module. |
| `morbeus_devtools_admin_tabs` | Filter | When the DevTools page builds its tabs. Receives and returns tabs keyed by id (`label`, `render` callable, `capability` name or callable, `priority`). |
| `morbeus_devtools_admin_enqueue_{tab}` | Action | On the DevTools page, for the tab being shown: load its scripts and styles here. |
| `morbeus_devtools_pre_launch_checks` | Filter | When the Pre-launch check runs. Receives the groups (each with `label` and `checks`) and whether the site is in production. |
| `morbeus_devtools_pre_launch_thresholds` | Filter | Thresholds of the PHP checks: `memory_limit` (from the settings, `256M` by default), `max_execution_time` (`30`), `upload_max_size` (`16M`). |
| `morbeus_devtools_saved_results` | Filter | When the Settings view lists saved results. Receives and returns results keyed by id (`label`, `time` or null, `detail`, `clear` callable). |

---

## Project structure

```
morbeus-devtools/
├── morbeus-devtools.php              # Plugin header and bootstrap
├── uninstall.php                     # Removes saved results and, unless kept, the settings on delete
├── includes/
│   ├── class-plugin.php              # Wires translations, modules, settings, CLI
│   ├── class-module.php              # Abstract base class for modules
│   ├── class-module-registry.php     # Module registry and context-aware loader
│   ├── class-admin-page.php          # Tools > Morbeus DevTools: header, tabs with badges
│   ├── class-dashboard-widget.php    # Dashboard widget: one score, one row per module, cached results only
│   ├── class-ui.php                  # Ratings and the score gauge, shared by widget and page
│   ├── class-settings.php            # Settings view: modules, settings, saved results (Settings API)
│   ├── class-options.php             # Plugin settings: defaults, validation, reading
│   ├── admin/                        # common.css (tokens, gauge, status labels), admin.css (page), dashboard.css (widget)
│   ├── class-cli-module-command.php  # wp devtools module list|enable|disable
│   ├── lint/                         # wp devtools lint, Lint tab (runner, REST, admin.js) and Site Health test
│   ├── alt-text/                     # Editor guard (editor.js) and wp devtools alt-text report
│   ├── site-status/                  # Site status tab and dashboard summary (report, view and site-status.css)
│   └── pre-launch/                   # Pre-launch check tab (checks, REST, admin.js) and Site Health tests
├── languages/                        # .pot template; .po, .mo, .l10n.php and .json for de_DE and it_IT
├── tests/
│   ├── lint/test-lint.php            # Lint tests, run with wp eval-file
│   ├── alt-text/test-alt-text.php    # Alt-text scanner tests, run with wp eval-file
│   ├── site-status/test-site-status.php # Site status report tests, run with wp eval-file
│   ├── pre-launch/test-pre-launch.php # Pre-launch check tests, run with wp eval-file
│   ├── admin/test-admin-page.php     # DevTools page, dashboard widget, REST permissions and Site Health tests
│   ├── settings/test-settings.php    # Settings validation, their effect, saved results, Settings view, uninstall
│   └── fixtures/
│       ├── lint-fixture/             # Small theme with deliberate mistakes
│       ├── lint-dynamic/             # Preset names built with PHP, CSS comments, shared slugs
│       └── alt-text/content.html     # Post content with every alt-text case
├── .github/workflows/checks.yml      # Coding standards and tests on every pull request
├── docs/                             # Project and design notes
│   └── images/                       # Diagrams and screenshots used in this README
├── phpcs.xml.dist                    # WordPress Coding Standards ruleset
├── LICENSE                           # GNU General Public License, version 2
├── readme.txt                        # WordPress.org format
└── README.md                         # This file
```

See [How it works](#how-it-works) for how these classes fit together.

---

## Translations

The plugin is written in English and ships with **German (`de_DE`)** and **Italian (`it_IT`)** translations. WordPress picks them automatically from the site language (Settings > General) or from the user's own language in their profile; WP-CLI output follows the site language. Every string uses the text domain `morbeus-devtools`.

| File in `languages/` | Used by |
| --- | --- |
| `morbeus-devtools.pot` | Template for new translations. |
| `morbeus-devtools-{locale}.po` | Source of each translation, edited by hand or with Poedit. |
| `morbeus-devtools-{locale}.mo` and `.l10n.php` | PHP strings: admin screens and WP-CLI. WordPress 6.5+ reads the faster `.l10n.php` first. |
| `morbeus-devtools-{locale}-{md5}.json` | Strings of the scripts `includes/alt-text/editor.js`, `includes/lint/admin.js` and `includes/pre-launch/admin.js`, one file each, loaded with `wp_set_script_translations()`. The hash is the MD5 of the script path relative to the plugin folder. |

Translations from translate.wordpress.org or from `wp-content/languages/plugins/` take precedence over the bundled files. The WP-CLI confirmation keys stay `[y/n]` in every language, as in WP-CLI itself, and machine-readable output (`--format=json|csv`, rule ids, the `enabled`/`disabled` status) is never translated, so scripts behave the same in any locale.

After changing strings, regenerate everything from the plugin folder with WP-CLI (no build step):

```bash
wp i18n make-pot . languages/morbeus-devtools.pot --exclude=tests,docs,.github --headers='{"Report-Msgid-Bugs-To":"https://github.com/MorbeusDesign/morbeus-devtools/issues"}'
wp i18n update-po languages/morbeus-devtools.pot languages
# translate the new or changed strings in each .po, then:
wp i18n make-mo languages
wp i18n make-php languages
wp i18n make-json languages
```

To add a language, copy the `.pot` to `languages/morbeus-devtools-{locale}.po`, translate it and run the last three commands.

---

## Development

On every pull request, and on `main` after a merge, GitHub Actions (`.github/workflows/checks.yml`) checks the coding standards and PHP 7.4 compatibility, and runs all the tests below in a fresh WordPress, once with PHP 7.4 and WordPress 6.5 and once with PHP 8.3 and the latest WordPress. The workflow has read-only access and uses no secrets; the actions it uses are pinned to a commit.

The plugin has no runtime dependencies. To check the code against the WordPress Coding Standards, install WPCS as a development tool outside the plugin and run `phpcs` from the plugin folder; it reads `phpcs.xml.dist`:

```bash
composer global require --dev wp-coding-standards/wpcs:^3 dealerdirect/phpcodesniffer-composer-installer
phpcs
```

The Lint tests run inside WordPress with WP-CLI, on a development site where the plugin is active. They lint the fixture themes in `tests/fixtures` in place; one test, skipped for root, makes a small folder in the temporary directory and removes it:

```bash
wp eval-file wp-content/plugins/morbeus-devtools/tests/lint/test-lint.php
# Success: All 57 assertions passed.
```

The Alt-text guard tests scan `tests/fixtures/alt-text/content.html`, post content written by the block editor itself, and are read-only too:

```bash
wp eval-file wp-content/plugins/morbeus-devtools/tests/alt-text/test-alt-text.php
# Success: All 41 assertions passed.
```

To see the editor side, create a post from the fixture (`wp post create wp-content/plugins/morbeus-devtools/tests/fixtures/alt-text/content.html --post_title="Alt-text fixture"`) and open it in the editor: the notice reports 7 images, the same 7 that `wp devtools alt-text report` lists. The fixture was written by the WordPress 7.2 editor; on much older versions some of its blocks may show as needing recovery. The editor script follows the WordPress JavaScript coding standards (`@wordpress/eslint-plugin`); linting it is optional and needs no build.

The Site status tests check every hint on hand-made facts, read the real facts of the site, render the tab into a buffer, check the dashboard summary and who may see it. They switch the current user in memory only and change nothing:

```bash
wp eval-file wp-content/plugins/morbeus-devtools/tests/site-status/test-site-status.php
# Success: All 98 assertions passed.
```

The Pre-launch check tests try every check on hand-made input (robots.txt parsing, keys and salts, permissions, PHP end of life, thresholds), then run the real checks once and verify that no absolute path or key value reaches the output. They make two loopback requests and change nothing:

```bash
wp eval-file wp-content/plugins/morbeus-devtools/tests/pre-launch/test-pre-launch.php
# Success: All 125 assertions passed.
```

The DevTools page tests need the Lint, Site status and Pre-launch check modules enabled. They check the tabs each role sees, that anonymous users get 401 and editors 403 on every REST route, the lint cache (theme switch, age, truncation, order), the Site Health tests and the dashboard widget (weakest-area score, rows, links, disabled modules, nothing runs on render). They run the linter, which writes the `morbeus_devtools_lint` transient like the Lint tab does, and put back the lint and pre-launch transients found before:

```bash
wp eval-file wp-content/plugins/morbeus-devtools/tests/admin/test-admin-page.php
# Success: All 87 assertions passed.
```

The settings tests check validation (presets, memory sizes, points), the effect of each setting on the linter, the pre-launch threshold and both scores, the saved results and their Clear action, the presets offered from the last analysis, Start over with its confirmation step, the Settings view and `uninstall.php` with both choices. They need the Lint and Pre-launch check modules enabled, change the settings while they run and put back the values found before:

```bash
wp eval-file wp-content/plugins/morbeus-devtools/tests/settings/test-settings.php
# Success: All 113 assertions passed.
```

The two tab scripts follow the WordPress JavaScript coding standards (`@wordpress/eslint-plugin`), like the editor script.

To try the lint command itself on the fixture, copy `tests/fixtures/lint-fixture` into `wp-content/themes/` of a development site and run `wp devtools lint --theme=lint-fixture`: it reports 5 errors and 9 warnings and exits with code `1`. The `tests/` folder is left out of release archives (`.gitattributes`).

### Building the release ZIP

The version number is in three places that must match: the plugin header and `MORBEUS_DEVTOOLS_VERSION` in `morbeus-devtools.php`, and `Stable tag` in `readme.txt`. The `.pot` and `.po` headers follow when the [translations](#translations) are regenerated. The ZIP is built from the tag, so it holds only committed files, without the paths marked `export-ignore` in `.gitattributes`:

```bash
git archive --format=zip --prefix=morbeus-devtools/ --output=../morbeus-devtools-1.0.0.zip v1.0.0
```

Deactivating the plugin keeps its data. Deleting it from the Plugins screen runs `uninstall.php`, which always removes the saved results (the `morbeus_devtools_lint` and `morbeus_devtools_pre_launch` transients) and, unless **Keep the settings** was chosen in the Settings view, the `morbeus_devtools_modules` and `morbeus_devtools_settings` options; on a multisite network it does this on every site, following each site's choice. The plugin stores nothing else.

---

## Roadmap

<p align="center"><img src="docs/images/roadmap.svg" alt="Roadmap: 0.1 scaffold, 0.2 lint, 0.3 alt-text guard, 0.4 site status and 0.5 DevTools page and 1.0, the first public release, are done." width="760"></p>

| Milestone | Scope |
| --- | --- |
| **0.1** (done) | Plugin scaffold, module loader, base module class, settings to enable/disable modules, `wp devtools module`. |
| **0.2** (done) | Lint module: schema, unknown presets, hard-coded values, unused presets, style variations; table, JSON, CSV and summary output; exit codes; `morbeus-devtools.json`. |
| **0.3** (done) | Alt-text guard: editor notice, pre-publish check, sidebar panel, decorative flag (core's `isDecorative` on WordPress 7.1+), `wp devtools alt-text report`. |
| **0.4** (done) | Site status dashboard widget: theme, versions, debug flags, environment and development mode, permalinks and caching hints. |
| **0.5** (done) | DevTools page with a Settings view and tabs: Site status, Lint with an *Analyse theme* button over REST, Pre-launch check (search engines, keys and salts, permissions, PHP limits, templates changed in the Site Editor); Site Health tests for lint errors, file editors and template overrides. Dashboard widget as a traffic light (one score, one row per area, cached results only); the details live on the page. |
| **1.0** (done) | First public release: version number, changelog and release ZIP on GitHub, with the German and Italian translations. |

See [`docs/project-setup.md`](docs/project-setup.md) for the ground rules and the workflow.

---

## Contributing

Contributions, bug reports and ideas are welcome.

1. Open an issue describing the problem or proposal before starting larger changes.
2. Create a branch from `main` (`feature/…` or `fix/…`).
3. Follow the [design principles](#design-principles) and WordPress Coding Standards.
4. Open a pull request into `main`. Direct pushes to `main` are not accepted.

Please do not commit local paths, credentials, `.env` files or any other secrets.

---

## Security

If you find a security issue, please **do not** open a public issue. Report it privately through GitHub's [private vulnerability reporting](../../security/advisories/new) for this repository.

---

## Author

Morbeus DevTools is designed and developed by **MorbeusDesign** ([morbeusdevelopment.com](https://www.morbeusdevelopment.com) · [GitHub](https://github.com/MorbeusDesign)).

---

## License

Morbeus DevTools is free software, released under the **GNU General Public License v2.0 or later** ([GPL-2.0-or-later](https://www.gnu.org/licenses/gpl-2.0.html)), the same license as WordPress.
