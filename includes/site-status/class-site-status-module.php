<?php
/**
 * Site status widget module.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Site_Status;

use Morbeus_DevTools\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only dashboard widget that summarises the technical state of the
 * site: theme, versions, debug flags and caching hints.
 *
 * The widget registers no AJAX, REST or form handler and stores nothing.
 * It is added only for users who may see server details (see can_view()),
 * and the same check runs again when it is printed.
 */
class Site_Status_Module extends Module {

	/**
	 * Dashboard widget id.
	 */
	const WIDGET_ID = 'morbeus_devtools_site_status';

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'site-status';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name() {
		return __( 'Site status widget', 'morbeus-devtools' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Dashboard widget with theme, versions, debug flags and caching hints.', 'morbeus-devtools' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_contexts() {
		return array( self::CONTEXT_ADMIN );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot() {
		add_action( 'wp_dashboard_setup', array( $this, 'register_widget' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
	}

	/**
	 * Whether the current user may see the widget.
	 *
	 * Server details (PHP and database versions, debug flags) are shown only
	 * to administrators of a single site; on multisite they concern the
	 * whole network, so only super admins see them, as with Site Health.
	 *
	 * @return bool
	 */
	public static function can_view() {
		return is_multisite() ? is_super_admin() : current_user_can( 'manage_options' );
	}

	/**
	 * Adds the widget to the site dashboard. Hooked to wp_dashboard_setup.
	 *
	 * @return void
	 */
	public function register_widget() {
		if ( ! self::can_view() ) {
			return;
		}

		wp_add_dashboard_widget(
			self::WIDGET_ID,
			__( 'DevTools: site status', 'morbeus-devtools' ),
			array( $this, 'render_widget' )
		);
	}

	/**
	 * Prints the widget. Callback of wp_add_dashboard_widget().
	 *
	 * @return void
	 */
	public function render_widget() {
		if ( ! self::can_view() ) {
			return;
		}

		// Loaded only here, so other admin screens never load them.
		require_once __DIR__ . '/class-site-status-report.php';
		require_once __DIR__ . '/class-site-status-widget.php';

		( new Site_Status_Widget( new Site_Status_Report() ) )->render();
	}

	/**
	 * Loads the widget stylesheet on the dashboard only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue_styles( $hook_suffix ) {
		if ( 'index.php' !== $hook_suffix || ! self::can_view() ) {
			return;
		}

		wp_enqueue_style(
			'morbeus-devtools-site-status',
			plugins_url( 'widget.css', __FILE__ ),
			array( 'dashboard' ),
			MORBEUS_DEVTOOLS_VERSION . '-' . (string) filemtime( __DIR__ . '/widget.css' )
		);
	}
}
