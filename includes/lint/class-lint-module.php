<?php
/**
 * Lint module.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Lint;

use Morbeus_DevTools\Admin_Page;
use Morbeus_DevTools\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only design system linter for block themes, exposed as
 * `wp devtools lint`, as the "Lint" tab of the DevTools page and as a Site
 * Health test.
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
		return __( 'Checks theme.json presets against templates, parts and patterns: WP-CLI command, DevTools tab and Site Health test.', 'morbeus-devtools' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_contexts() {
		return array( self::CONTEXT_CLI, self::CONTEXT_ADMIN, self::CONTEXT_REST );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			self::load_engine();
			require_once __DIR__ . '/class-lint-command.php';
			\WP_CLI::add_command( 'devtools lint', new Lint_Command() );
		}

		// The admin side only registers hooks here; the engine is loaded
		// when an analysis actually runs (see load_engine()).
		require_once __DIR__ . '/class-lint-admin.php';
		$admin = new Lint_Admin();

		if ( is_admin() ) {
			$admin->register_admin();
		}
		add_filter( 'morbeus_devtools_pre_launch_checks', array( $admin, 'add_pre_launch_check' ) );

		if ( did_action( 'rest_api_init' ) ) {
			$admin->register_routes();
		} else {
			add_action( 'rest_api_init', array( $admin, 'register_routes' ) );
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function has_dashboard_summary() {
		return true;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Reads the last cached analysis; it never lints.
	 */
	public function get_dashboard_summary() {
		if ( ! Admin_Page::can_view_diagnostics() ) {
			return null;
		}

		require_once __DIR__ . '/class-lint-runner.php';
		require_once __DIR__ . '/class-lint-admin.php';
		$url    = Admin_Page::url( Lint_Admin::TAB );
		$cached = Lint_Runner::get_cached();

		if ( null === $cached ) {
			return array(
				'score'  => null,
				'count'  => 0,
				'value'  => __( 'Not analysed yet', 'morbeus-devtools' ),
				'detail' => '',
				'url'    => $url,
			);
		}

		$cached = Lint_Runner::present( $cached );
		return array(
			'score'  => Lint_Runner::score( $cached['errors'], $cached['warnings'] ),
			'count'  => $cached['errors'] + $cached['warnings'],
			'value'  => Lint_Runner::counts_text( $cached['errors'], $cached['warnings'] ),
			'detail' => $cached['age'],
			'url'    => $url,
		);
	}

	/**
	 * Loads the linter classes.
	 *
	 * @return void
	 */
	public static function load_engine() {
		require_once __DIR__ . '/class-lint-config.php';
		require_once __DIR__ . '/class-preset-catalog.php';
		require_once __DIR__ . '/class-markup-scanner.php';
		require_once __DIR__ . '/class-linter.php';
		require_once __DIR__ . '/class-lint-runner.php';
	}
}
