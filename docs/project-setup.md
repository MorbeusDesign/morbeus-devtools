# Project setup and roadmap

This document records how Morbeus DevTools is organised and the order in which its modules are built.

## Goal

A single, generic WordPress plugin with activatable modules that help developers build and maintain block themes (FSE). The plugin must work with any block theme: no theme-specific paths, slugs or tokens are hard-coded.

## Ground rules

- One plugin, many modules. Each module can be enabled or disabled independently.
- No runtime dependencies (no Composer runtime packages) and no build step unless truly unavoidable.
- WordPress Coding Standards (WPCS); late escaping, early sanitisation, nonces and capability checks; an `ABSPATH` guard in every PHP file.
- Code comments in English; user-facing strings translatable with the `morbeus-devtools` text domain.
- Read-only by default: anything that changes files or the database shows a dry run or diff first and asks for confirmation.
- Configuration is read from the active theme's `theme.json` or from an optional configuration file.
- Never commit local paths, credentials or secrets.

## Workflow

- `main` is the default and protected branch.
- All work happens on feature branches and lands in `main` through pull requests.
- Commits are authored by the repository owner only; no co-author or tool attribution trailers.

## Test environment

Development is tested against a local WordPress installation running a block theme. The test site and its location are specific to each developer's machine and are intentionally not recorded in this repository.

## Roadmap

Steps 1 to 5 are done; the 1.0 release is next.

1. **Scaffold** — plugin header, bootstrap, module loader, base module class, settings to enable/disable modules.
2. **Lint module (first)** — WP-CLI command `wp devtools lint`: unknown presets, hard-coded values that match a preset, unused presets, `theme.json` schema/version checks; table and JSON output; CI-friendly exit codes.
3. **Alt-text guard** — block editor notice and pre-publish check for images without alt text, explicit "decorative" option, read-only CLI report.
4. **Site status** — report on theme, versions, debug flags, environment type and caching hints, summarised in the dashboard widget.
5. **DevTools page and Pre-launch check** — one admin page with a tab per module and a Settings view; go-live checks for search engines, keys and salts, permissions and PHP limits.
6. **1.0 release** — version number, changelog and release ZIP on GitHub. The configuration file, the translations and `readme.txt` are already in place.
