<?php
/**
 * Site status widget module.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Site_Status;

use Morbeus_DevTools\Admin_Page;
use Morbeus_DevTools\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only dashboard widget that summarises the technical state of the
 * site: theme, versions, debug flags and caching hints. The same report is
 * the "Overview" tab of the DevTools page.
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
	 * Id of the tab on the DevTools page.
	 */
	const TAB = 'overview';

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
		add_filter( 'morbeus_devtools_admin_tabs', array( $this, 'add_tab' ) );
		add_action( 'morbeus_devtools_admin_enqueue_' . self::TAB, array( $this, 'register_style' ) );
	}

	/**
	 * Adds the "Overview" tab to the DevTools page.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function add_tab( $tabs ) {
		$tabs[ self::TAB ] = array(
			'label'      => __( 'Overview', 'morbeus-devtools' ),
			'render'     => array( $this, 'render_tab' ),
			'capability' => array( __CLASS__, 'can_view' ),
			'priority'   => 10,
		);
		return $tabs;
	}

	/**
	 * Prints the "Overview" tab: the widget report at page width.
	 *
	 * @return void
	 */
	public function render_tab() {
		if ( ! self::can_view() ) {
			return;
		}

		echo '<div class="morbeus-devtools-card morbeus-devtools-card--overview">';
		$this->render_report( false );
		echo '</div>';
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
		return Admin_Page::can_view_diagnostics();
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

		$this->render_report( true );
	}

	/**
	 * Prints the report.
	 *
	 * @param bool $in_dashboard Whether it is printed in the dashboard widget,
	 *                           which links to the DevTools page.
	 * @return void
	 */
	private function render_report( $in_dashboard ) {
		// Loaded only here, so other admin screens never load them.
		require_once __DIR__ . '/class-site-status-report.php';
		require_once __DIR__ . '/class-site-status-widget.php';

		$page_url = ( $in_dashboard && current_user_can( 'manage_options' ) ) ? Admin_Page::url( self::TAB ) : '';

		( new Site_Status_Widget( new Site_Status_Report(), $page_url ) )->render();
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

		$this->enqueue_stylesheet( array( 'dashboard' ) );
	}

	/**
	 * Loads the stylesheet on the "Overview" tab of the DevTools page.
	 *
	 * @return void
	 */
	public function register_style() {
		$this->enqueue_stylesheet( array() );
	}

	/**
	 * Enqueues the report stylesheet.
	 *
	 * @param string[] $deps Style dependencies.
	 * @return void
	 */
	private function enqueue_stylesheet( array $deps ) {
		wp_enqueue_style(
			'morbeus-devtools-site-status',
			plugins_url( 'widget.css', __FILE__ ),
			$deps,
			MORBEUS_DEVTOOLS_VERSION . '-' . (string) filemtime( __DIR__ . '/widget.css' )
		);
	}
}
