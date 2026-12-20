# Morbeus DevTools

> A modular, dependency-free toolkit for developers building WordPress **block themes** with Full Site Editing (FSE).

Morbeus DevTools is a single WordPress plugin made of small, independently activatable **modules**. Each module solves one recurring problem in block theme development: checking that `theme.json` design tokens are actually used, keeping image `alt` text from being forgotten, and giving a quick overview of the site's technical health.

The plugin is **generic**: it is not tied to any specific theme. Every check reads its configuration from the active theme's `theme.json` or from an optional configuration file, never from hard-coded paths, slugs or tokens.

> **Status:** early development. No module has been released yet. This README describes the planned scope and behaviour; details may change before the first release. See the [roadmap](#roadmap).

---

## Table of contents

- [Why](#why)
- [Modules](#modules)
  - [Lint (WP-CLI)](#1-lint-wp-cli)
  - [Alt-text guard](#2-alt-text-guard)
  - [Site status widget](#3-site-status-widget)
- [Design principles](#design-principles)
- [Requirements](#requirements)
- [Installation](#installation)
- [Configuration](#configuration)
- [Planned WP-CLI usage](#planned-wp-cli-usage)
- [Project structure](#project-structure)
- [Roadmap](#roadmap)
- [Contributing](#contributing)
- [Security](#security)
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

Each module can be enabled or disabled independently. A disabled module loads no code beyond its registration.

### 1. Lint (WP-CLI)

**Status:** planned, first module to be built.

A read-only design system linter for the active block theme, exposed as a WP-CLI command (`wp devtools lint`).

Planned checks:

| Check | What it finds |
| --- | --- |
| Hard-coded values | Colours, font sizes and spacing values in templates, template parts and patterns that match an existing preset but do not reference it. |
| Unknown presets | References such as `var:preset\|color\|brand` or `var(--wp--preset--color--brand)` whose slug is not defined in `theme.json`. |
| Unused presets | Presets defined in `theme.json` that are never referenced in templates, parts, patterns or theme CSS. |
| Schema and version | Missing `$schema`, outdated `version`, or keys that are not valid for the declared version. |
| Style variations | Variation files in `styles/` that redefine slugs not present in the base `theme.json`. |

Output formats: human-readable table (default), JSON and a summary line suitable for CI. The command exits with a non-zero status when errors are found, so it can be used in automated checks.

### 2. Alt-text guard

**Status:** planned.

An editor-side guard that helps authors avoid publishing images without alternative text.

Planned behaviour:

- flags Image, Cover and Media & Text blocks that have no `alt` attribute and are not marked as decorative;
- shows a non-blocking notice in the block editor and a pre-publish checklist item;
- lets authors explicitly mark an image as decorative (empty `alt`), which is a valid choice under WCAG;
- optional WP-CLI report listing posts that contain images without alt text.

The guard **warns, it does not block**: the final decision always stays with the author.

### 3. Site status widget

**Status:** planned.

A dashboard widget, visible only to users with the `manage_options` capability, that summarises the technical state of the site at a glance:

- active theme, version, and whether it is a block theme;
- WordPress, PHP and database versions;
- `WP_DEBUG`, `WP_DEBUG_LOG`, `SCRIPT_DEBUG` and environment type (`wp_get_environment_type()`);
- permalink structure, object cache and page cache hints;
- a link to the full Site Health screen.

The widget only reads data; it never changes settings.

---

## Design principles

These rules apply to every module and every contribution.

1. **Read-only by default.** No command or screen changes files or the database unless explicitly asked to. Any operation that writes first shows a **dry run or diff** and asks for confirmation (in WP-CLI: an explicit `--apply` flag plus a confirmation prompt, skippable with `--yes`).
2. **Generic and configurable.** No theme-specific paths, slugs or tokens in the code. Everything is read from `theme.json` or from the configuration file.
3. **No external dependencies.** No runtime Composer packages, no build step unless it becomes truly unavoidable. Plain PHP and, where needed, plain JavaScript that runs directly in the editor.
4. **WordPress Coding Standards.** Code follows [WPCS](https://developer.wordpress.org/coding-standards/wordpress-coding-standards/). Output is escaped late, input is sanitised early, every form and AJAX/REST action is protected by a nonce and a capability check, and every PHP file starts with an `ABSPATH` guard.
5. **Translatable.** All user-facing strings use the `morbeus-devtools` text domain. Code comments are in English.
6. **Lightweight.** Modules load only where they are needed (admin, editor or WP-CLI) and add nothing to the public front end.

---

## Requirements

Planned minimum versions (to be confirmed before the first release):

| Component | Version |
| --- | --- |
| WordPress | 6.5 or later |
| PHP | 7.4 or later |
| WP-CLI | 2.x (only for the Lint module and CLI reports) |
| Theme | Any block theme with a `theme.json` (version 2 or 3) |

---

## Installation

The plugin is not yet released. Once a first version is available:

**From a release ZIP**

1. Download the latest release ZIP from the [Releases](../../releases) page.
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

## Configuration

Modules are enabled from **Tools → Morbeus DevTools** (planned) or via WP-CLI:

```bash
wp devtools module list
wp devtools module enable lint
wp devtools module disable alt-text
```

Checks can be tuned per theme with an optional configuration file placed in the theme root, for example `morbeus-devtools.json`:

```json
{
  "lint": {
    "paths": ["templates", "parts", "patterns"],
    "ignore": ["patterns/legacy-*.php"],
    "rules": {
      "hardcoded-values": "error",
      "unknown-presets": "error",
      "unused-presets": "warning"
    }
  }
}
```

The file name, location and keys are a draft and may change. When the file is missing, sensible defaults are used.

---

## Planned WP-CLI usage

```bash
# Lint the active theme with default rules
wp devtools lint

# Lint a specific theme
wp devtools lint --theme=my-block-theme

# Only run some checks
wp devtools lint --only=unknown-presets,unused-presets

# Machine-readable output for CI
wp devtools lint --format=json

# Report images without alt text (read-only)
wp devtools alt-text report --post_type=post,page
```

Exit codes (planned): `0` no errors, `1` errors found, `2` invalid usage or configuration.

---

## Project structure

```
morbeus-devtools/
├── morbeus-devtools.php              # Plugin header and bootstrap
├── uninstall.php                     # Removes the plugin's option on delete
├── includes/
│   ├── class-plugin.php              # Wires translations, modules, settings, CLI
│   ├── class-module.php              # Abstract base class for modules
│   ├── class-module-registry.php     # Module registry and context-aware loader
│   ├── class-settings.php            # Tools > Morbeus DevTools screen
│   ├── class-cli-module-command.php  # wp devtools module list|enable|disable
│   ├── lint/                         # WP-CLI: wp devtools lint
│   ├── alt-text/                     # Editor guard
│   └── site-status/                  # Dashboard widget
├── languages/                        # Translation files (.pot)
├── docs/                             # Project and design notes
├── phpcs.xml.dist                    # WordPress Coding Standards ruleset
├── readme.txt                        # WordPress.org format
└── README.md                         # This file
```

Each module lives in its own folder, extends `Morbeus_DevTools\Module` and declares the contexts it runs in (`admin`, `cli`, `rest`, `frontend`), so the loader can skip it entirely elsewhere. Modules are disabled by default. Other plugins or themes can register their own modules through the `morbeus_devtools_modules` filter:

```php
add_filter( 'morbeus_devtools_modules', function ( $modules ) {
	$modules[] = new My_Module(); // Extends \Morbeus_DevTools\Module.
	return $modules;
} );
```

---

## Roadmap

| Milestone | Scope |
| --- | --- |
| **0.1** | Plugin scaffold, module loader, base module class, settings to enable/disable modules. |
| **0.2** | Lint module: unknown presets, hard-coded values, unused presets, JSON output, exit codes. |
| **0.3** | Alt-text guard: editor notice, pre-publish check, decorative flag, CLI report. |
| **0.4** | Site status dashboard widget. |
| **1.0** | Stabilised configuration format, translations, `readme.txt`, first public release. |

See [`docs/project-setup.md`](docs/project-setup.md) for the detailed plan.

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

## License

Morbeus DevTools is free software, released under the **GNU General Public License v2.0 or later** ([GPL-2.0-or-later](https://www.gnu.org/licenses/gpl-2.0.html)), the same license as WordPress.
