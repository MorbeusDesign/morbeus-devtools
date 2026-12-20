<p align="center">
  <img src=".github/assets/banner.jpg" alt="Morbeus DevTools: dependency-free developer tools for WordPress block themes. Modules: Lint, Alt-text guard, Site status." width="100%">
</p>

# Morbeus DevTools

> A modular, dependency-free toolkit for developers building WordPress **block themes** with Full Site Editing (FSE).

Morbeus DevTools is a single WordPress plugin made of small, independently activatable **modules**. Each module solves one recurring problem in block theme development: checking that `theme.json` design tokens are actually used, keeping image `alt` text from being forgotten, and giving a quick overview of the site's technical health.

The plugin is **generic**: it is not tied to any specific theme. Every check reads its configuration from the active theme's `theme.json` or from an optional configuration file, never from hard-coded paths, slugs or tokens.

> **Status:** early development. The module framework, the settings screen, the `wp devtools module` commands and the **Lint** module (`wp devtools lint`) work. Alt-text guard and Site status are registered but still **stubs**: their features arrive in 0.3 and 0.4. Sections marked *planned* describe behaviour that is not implemented yet. See the [roadmap](#roadmap).

---

## Table of contents

- [Why](#why)
- [Modules](#modules)
  - [Lint (WP-CLI)](#1-lint-wp-cli)
  - [Alt-text guard](#2-alt-text-guard)
  - [Site status widget](#3-site-status-widget)
- [How it works](#how-it-works)
- [Design principles](#design-principles)
- [Requirements](#requirements)
- [Installation](#installation)
- [Enabling modules](#enabling-modules)
- [WP-CLI usage](#wp-cli-usage)
- [Configuration](#configuration)
- [Writing a module](#writing-a-module)
- [Project structure](#project-structure)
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

<p align="center"><img src="docs/images/modules-overview.svg" alt="Overview of the three modules: Lint runs in WP-CLI and ships in 0.2; Alt-text guard runs in the admin and WP-CLI and ships in 0.3; Site status widget runs in the admin and ships in 0.4." width="760"></p>

| Module | Id | Runs in | Milestone | State |
| --- | --- | --- | --- | --- |
| Lint | `lint` | `cli` | 0.2 | Implemented |
| Alt-text guard | `alt-text` | `admin`, `cli` | 0.3 | Registered stub |
| Site status widget | `site-status` | `admin` | 0.4 | Registered stub |

"Registered stub" means the module appears in the settings screen and in `wp devtools module list`, can be enabled and disabled, and its `boot()` method does nothing yet.

### 1. Lint (WP-CLI)

**Status:** implemented (0.2).

A read-only design system linter for block themes, exposed as a WP-CLI command (`wp devtools lint`). It reads the theme's files as text (pattern files are never executed), compares them with the presets defined in `theme.json`, and never changes files or the database. It runs only in the `cli` context: web requests never load it.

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
- Block attributes that are not plain JSON are skipped; PHP tags inside attributes are removed before decoding, without running them.
- Folders whose name starts with a dot, `node_modules`, `vendor`, symbolic links and files larger than 1 MB are not read.
- Hard-coded values are compared exactly (after lowercasing, removing spaces and expanding `#abc` to `#aabbcc`): `#fff` matches `#FFFFFF`, but `rgb(255,255,255)` or `16px` against `1rem` do not.

### 2. Alt-text guard

**Status:** stub in 0.1, implemented in 0.3.

An editor-side guard that helps authors avoid publishing images without alternative text.

Planned behaviour:

- flags Image, Cover and Media & Text blocks that have no `alt` attribute and are not marked as decorative;
- shows a non-blocking notice in the block editor and a pre-publish checklist item;
- lets authors explicitly mark an image as decorative (empty `alt`), which is a valid choice under WCAG;
- optional WP-CLI report listing posts that contain images without alt text.

The guard **warns, it does not block**: the final decision always stays with the author.

### 3. Site status widget

**Status:** stub in 0.1, implemented in 0.4.

A dashboard widget, visible only to users with the `manage_options` capability, that summarises the technical state of the site at a glance:

- active theme, version, and whether it is a block theme;
- WordPress, PHP and database versions;
- `WP_DEBUG`, `WP_DEBUG_LOG`, `SCRIPT_DEBUG` and environment type (`wp_get_environment_type()`);
- permalink structure, object cache and page cache hints;
- a link to the full Site Health screen.

The widget only reads data; it never changes settings.

---

## How it works

The plugin is a **container**: it finds modules, remembers which ones are enabled and boots each enabled module only in the kind of request it declares. Features live inside modules, so adding one never touches the core, and a disabled module costs nothing at runtime.

### Request lifecycle

<p align="center"><img src="docs/images/request-lifecycle.svg" alt="Request lifecycle: the main plugin file hooks Plugin::boot() to plugins_loaded; boot registers the modules, the settings screen in the admin and the CLI command under WP-CLI; boot_enabled() reads the enabled modules and boots each one now for cli, admin or frontend, or on rest_api_init for REST." width="760"></p>

1. **`morbeus-devtools.php`** defines the constants (`MORBEUS_DEVTOOLS_VERSION`, `_FILE`, `_DIR`, `_URL`), loads the classes (the CLI command class only under WP-CLI) and hooks `Plugin::instance()->boot()` to `plugins_loaded`.
2. **Why `plugins_loaded`?** By then every plugin has been loaded, so any `add_filter( 'morbeus_devtools_modules', … )` from another plugin is already in place.
3. **`Plugin::boot()`** runs once. It hooks translations to `init`, registers the core modules plus any added through the filter, calls `Module_Registry::boot_enabled()`, then registers the settings screen (admin only) and the `wp devtools module` command (WP-CLI only).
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
    Module_Registry o-- Module : registers and boots
```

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

Minimum versions declared in the plugin header (to be confirmed before the first release):

| Component | Version |
| --- | --- |
| WordPress | 6.5 or later |
| PHP | 7.4 or later |
| WP-CLI | 2.x (only for the Lint module and CLI reports) |
| Theme | Any block theme with a `theme.json` (version 2 or 3) |

Tested up to WordPress 7.2.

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

## Enabling modules

Every module is disabled after activation, so installing the plugin changes nothing until you opt in. Only users with the `manage_options` capability can change the list.

### From the admin

Go to **Tools → Morbeus DevTools** (or click **Settings** under the plugin on the Plugins screen), tick the modules you need and click **Save Changes**.

<p align="center"><img src="docs/images/settings-screen.png" alt="The Tools > Morbeus DevTools screen: a table with a checkbox, name and description for Lint, Alt-text guard and Site status widget, and a Save Changes button." width="760"></p>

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
+-------------+--------------------+----------+-----------+--------------------------------------------------+
| id          | name               | status   | contexts  | description                                      |
+-------------+--------------------+----------+-----------+--------------------------------------------------+
| lint        | Lint               | disabled | cli       | WP-CLI command that checks theme.json presets... |
| alt-text    | Alt-text guard     | disabled | admin,cli | Non-blocking editor notice and pre-publish ch... |
| site-status | Site status widget | disabled | admin     | Dashboard widget with theme, versions, debug ... |
+-------------+--------------------+----------+-----------+--------------------------------------------------+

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
    "findings": [
        { "level": "error", "rule": "unknown-presets", "file": "my-theme/templates/index.html", "line": 3, "message": "Unknown color preset \"brand\": no theme.json defines it." }
    ]
}
```

Exit codes: `0` no errors (warnings are allowed), `1` errors found, `2` invalid usage or configuration (unknown option value, unknown rule, missing theme, theme without `theme.json`, invalid `morbeus-devtools.json`). In CI, `wp devtools lint --format=summary` fails the job only on errors; set a rule to `"error"` in the configuration file to make its findings blocking.

### Planned: module commands

These commands will be registered by their modules and will exist only when the module is enabled.

```bash
# Report images without alt text, read-only (0.3)
wp devtools alt-text report --post_type=post,page
```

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
    }
  }
}
```

| Key | Default | Meaning |
| --- | --- | --- |
| `lint.paths` | `["templates", "parts", "patterns"]` | Folders, relative to the theme root, whose `.html` and `.php` files hold block markup. Absolute paths and `..` are refused. |
| `lint.ignore` | `[]` | Files to skip, relative to the theme root. Shell wildcards (`*` also crosses folders); a folder name skips everything inside it. |
| `lint.rules` | every rule at its default level | `"error"`, `"warning"` or `"off"` for each rule id. A level set here applies to all the findings of that rule. |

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
│   ├── lint/                         # WP-CLI: wp devtools lint (config, catalog, scanner, linter, command)
│   ├── alt-text/                     # Editor guard
│   └── site-status/                  # Dashboard widget
├── languages/                        # Translation files (.pot)
├── tests/
│   ├── lint/test-lint.php            # Lint tests, run with wp eval-file
│   └── fixtures/lint-fixture/        # Small theme with deliberate mistakes
├── docs/                             # Project and design notes
│   └── images/                       # Diagrams and screenshots used in this README
├── phpcs.xml.dist                    # WordPress Coding Standards ruleset
├── readme.txt                        # WordPress.org format
└── README.md                         # This file
```

See [How it works](#how-it-works) for how these classes fit together.

---

## Development

The plugin has no runtime dependencies. To check the code against the WordPress Coding Standards, install WPCS as a development tool outside the plugin and run `phpcs` from the plugin folder; it reads `phpcs.xml.dist`:

```bash
composer global require --dev wp-coding-standards/wpcs:^3 dealerdirect/phpcodesniffer-composer-installer
phpcs
```

The Lint tests run inside WordPress with WP-CLI, on a development site where the plugin is active. They lint the fixture theme in `tests/fixtures/lint-fixture` in place and change nothing:

```bash
wp eval-file wp-content/plugins/morbeus-devtools/tests/lint/test-lint.php
# Success: All 37 assertions passed.
```

To try the command itself on the fixture, copy `tests/fixtures/lint-fixture` into `wp-content/themes/` of a development site and run `wp devtools lint --theme=lint-fixture`: it reports 5 errors and 9 warnings and exits with code `1`. The `tests/` folder is left out of release archives (`.gitattributes`).

Deactivating the plugin keeps its data. Deleting it from the Plugins screen runs `uninstall.php`, which removes the `morbeus_devtools_modules` option (on a multisite network, from every site); the plugin stores nothing else.

---

## Roadmap

<p align="center"><img src="docs/images/roadmap.svg" alt="Roadmap: 0.1 scaffold done; 0.2 lint; 0.3 alt-text guard; 0.4 site status; 1.0 release." width="760"></p>

| Milestone | Scope |
| --- | --- |
| **0.1** (done) | Plugin scaffold, module loader, base module class, settings to enable/disable modules, `wp devtools module`. |
| **0.2** (done) | Lint module: schema, unknown presets, hard-coded values, unused presets, style variations; table, JSON, CSV and summary output; exit codes; `morbeus-devtools.json`. |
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

## Author

Morbeus DevTools is designed and developed by **MorbeusDesign** ([morbeusdevelopment.com](https://www.morbeusdevelopment.com) · [GitHub](https://github.com/MorbeusDesign)).

---

## License

Morbeus DevTools is free software, released under the **GNU General Public License v2.0 or later** ([GPL-2.0-or-later](https://www.gnu.org/licenses/gpl-2.0.html)), the same license as WordPress.
