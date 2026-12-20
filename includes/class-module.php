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
 */
abstract class Module {

	/**
	 * Runs in wp-admin requests (this includes the block editor screens).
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
}
