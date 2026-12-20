<?php
/**
 * Base class for all Morbeus DevTools modules.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools;

defined( 'ABSPATH' ) || exit;

/**
 * A self-contained feature that can be enabled or disabled independently.
 *
 * Subclasses describe themselves (id, name, description), declare the
 * contexts they run in, and register their hooks in boot(). The registry
 * calls boot() only when the module is enabled and the current request
 * matches one of its contexts, so a module never loads where it is not used.
 *
 * Booting is not authorisation. Every callback that reads private data or
 * changes anything (AJAX, admin-post, form, REST route) must:
 * - check current_user_can() with the narrowest suitable capability;
 * - verify a nonce (check_ajax_referer(), check_admin_referer(), or the REST
 *   cookie nonce) or, for REST, use a permission_callback;
 * - sanitise input and escape output.
 */
abstract class Module {

	/**
	 * Runs in wp-admin requests (this includes the block editor screens).
	 *
	 * Security: is_admin() is also true for admin-ajax.php and admin-post.php,
	 * which anyone can call without logging in. "Admin context" does not mean
	 * "logged-in administrator": every handler must check a capability and a
	 * nonce itself.
	 */
	const CONTEXT_ADMIN = 'admin';

	/**
	 * Runs when WordPress is loaded by WP-CLI.
	 */
	const CONTEXT_CLI = 'cli';

	/**
	 * Runs on REST API requests (booted on rest_api_init).
	 */
	const CONTEXT_REST = 'rest';

	/**
	 * Runs on public front-end requests. Use sparingly: modules should not
	 * add weight to the front end.
	 */
	const CONTEXT_FRONTEND = 'frontend';

	/**
	 * Unique module id: lowercase letters, digits and hyphens (e.g. "alt-text").
	 *
	 * @return string
	 */
	abstract public function get_id();

	/**
	 * Human-readable, translated module name.
	 *
	 * @return string
	 */
	abstract public function get_name();

	/**
	 * Short, translated description shown in the settings screen and CLI.
	 *
	 * @return string
	 */
	abstract public function get_description();

	/**
	 * Contexts in which the module must be booted.
	 *
	 * @return string[] One or more of the CONTEXT_* constants.
	 */
	abstract public function get_contexts();

	/**
	 * Registers the module's hooks. Called at most once per request.
	 *
	 * @return void
	 */
	abstract public function boot();

	/**
	 * Whether the module is enabled when no setting has been saved yet.
	 *
	 * Modules are off by default so that activating the plugin changes nothing
	 * until a developer opts in.
	 *
	 * @return bool
	 */
	public function is_enabled_by_default() {
		return false;
	}

	/**
	 * Whether the module has a row in the DevTools dashboard widget.
	 *
	 * The widget asks every registered module, enabled or not, so that a
	 * disabled module can still show an "enable" hint. Return a constant:
	 * do no work here.
	 *
	 * @return bool
	 */
	public function has_dashboard_summary() {
		return false;
	}

	/**
	 * Short status for the DevTools dashboard widget and the tab badge.
	 *
	 * Called only on enabled modules, on every dashboard load, so it must be
	 * cheap: read cached results, never run a scan or an HTTP request.
	 *
	 * Return null for no row, or an array with:
	 * - score:    int from 0 to 100, or null when there is no result yet;
	 * - count:    number of findings to look at (shown as a tab badge);
	 * - critical: how many of them are errors or critical (optional, default
	 *             0): the badge is red when there is any, amber otherwise;
	 * - value:    short translated headline, such as "8/10 OK";
	 * - detail:   short translated detail, such as "2 hours ago", or "";
	 * - url:      admin URL of the module's tab.
	 *
	 * @return array{score: int|null, count: int, critical?: int, value: string, detail: string, url: string}|null
	 */
	public function get_dashboard_summary() {
		return null;
	}
}
