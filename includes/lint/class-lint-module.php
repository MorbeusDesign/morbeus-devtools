<?php
/**
 * Lint module.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Lint;

use Morbeus_DevTools\Admin_Page;
use Morbeus_DevTools\Module;
use Morbeus_DevTools\Options;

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

		// The presets you keep change the result: update the saved analysis.
		add_action( 'add_option_' . Options::OPTION, array( __CLASS__, 'refresh_saved_result' ), 10, 0 );
		add_action( 'update_option_' . Options::OPTION, array( __CLASS__, 'settings_updated' ), 10, 2 );
		add_action( 'delete_option_' . Options::OPTION, array( __CLASS__, 'refresh_saved_result' ), 10, 0 );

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
			'score'    => Lint_Runner::score( $cached['errors'], $cached['warnings'] ),
			'count'    => $cached['errors'] + $cached['warnings'],
			'critical' => $cached['errors'],
			'value'    => Lint_Runner::counts_text( $cached['errors'], $cached['warnings'] ),
			'detail'   => $cached['age'],
			'url'      => $url,
		);
	}

	/**
	 * Updates the saved analysis when the presets you keep change. Hooked to
	 * update_option_{settings}.
	 *
	 * @param mixed $old_value Settings before.
	 * @param mixed $value     Settings after.
	 * @return void
	 */
	public static function settings_updated( $old_value, $value ) {
		$before = is_array( $old_value ) && isset( $old_value['lint_allow_unused'] ) ? $old_value['lint_allow_unused'] : array();
		$after  = is_array( $value ) && isset( $value['lint_allow_unused'] ) ? $value['lint_allow_unused'] : array();
		if ( $before !== $after ) {
			self::refresh_saved_result();
		}
	}

	/**
	 * Runs the saved analysis again, if there is one.
	 *
	 * @return void
	 */
	public static function refresh_saved_result() {
		self::load_engine();
		Lint_Runner::refresh_cached();
	}

	/**
	 * Lists the cached analysis in the DevTools settings, so it can be cleared.
	 *
	 * @param array $results Saved results.
	 * @return array
	 */
	public static function add_saved_result( $results ) {
		require_once __DIR__ . '/class-lint-runner.php';
		$cached = get_transient( Lint_Runner::TRANSIENT );
		$valid  = is_array( $cached ) && isset( $cached['time'] );

		$results['lint'] = array(
			'label'  => __( 'Lint', 'morbeus-devtools' ),
			'time'   => $valid ? (int) $cached['time'] : null,
			'detail' => $valid && isset( $cached['theme_name'] ) && is_scalar( $cached['theme_name'] ) ? (string) $cached['theme_name'] : '',
			'clear'  => function () {
				delete_transient( Lint_Runner::TRANSIENT );
			},
		);
		return $results;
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
