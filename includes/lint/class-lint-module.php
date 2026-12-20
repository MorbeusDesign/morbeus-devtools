<?php
/**
 * Lint module.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Lint;

use Morbeus_DevTools\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only design system linter for block themes, exposed as
 * `wp devtools lint`.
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
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
			return;
		}

		// Loaded only here, so the linter never ships with a web request.
		require_once __DIR__ . '/class-lint-config.php';
		require_once __DIR__ . '/class-preset-catalog.php';
		require_once __DIR__ . '/class-markup-scanner.php';
		require_once __DIR__ . '/class-linter.php';
		require_once __DIR__ . '/class-lint-command.php';

		\WP_CLI::add_command( 'devtools lint', new Lint_Command() );
	}
}
