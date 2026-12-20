<?php
/**
 * Lint module (stub).
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Lint;

use Morbeus_DevTools\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only design system linter for the active block theme, exposed as
 * `wp devtools lint`. Checks are implemented in milestone 0.2.
 */
class Lint_Module extends Module {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'lint';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name() {
		return __( 'Lint', 'morbeus-devtools' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'WP-CLI command that checks theme.json presets against templates, parts and patterns.', 'morbeus-devtools' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_contexts() {
		return array( self::CONTEXT_CLI );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot() {
		// The `wp devtools lint` command is registered here in milestone 0.2.
	}
}
