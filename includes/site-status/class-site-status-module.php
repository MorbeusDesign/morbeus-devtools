<?php
/**
 * Site status module.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Site_Status;

use Morbeus_DevTools\Admin_Page;
use Morbeus_DevTools\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only report on the technical state of the site: theme, versions,
 * debug flags and caching hints. The full report is the "Site status" tab
 * of the DevTools page; the DevTools dashboard widget shows its score.
 *
 * The module registers no AJAX, REST or form handler and stores nothing.
 * The report is shown only to users who may see server details (see
 * can_view()).
 */
class Site_Status_Module extends Module {

	/**
	 * Id of the tab on the DevTools page.
	 */
	const TAB = 'site-status';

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
		return __( 'Site status', 'morbeus-devtools' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Theme, versions, debug flags and caching hints, with a score in the dashboard widget.', 'morbeus-devtools' );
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
		add_filter( 'morbeus_devtools_admin_tabs', array( $this, 'add_tab' ) );
		add_action( 'morbeus_devtools_admin_enqueue_' . self::TAB, array( $this, 'enqueue_style' ) );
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
	 * The report only reads constants, options and the active theme, so it
	 * is cheap enough to build on every dashboard load.
	 */
	public function get_dashboard_summary() {
		if ( ! self::can_view() ) {
			return null;
		}

		self::load();
		$report = new Site_Status_Report();
		$hints  = $report->build_hints( $report->collect_facts() );
		$score  = Site_Status_Report::score( $hints );
		$counts = Site_Status_Report::count_levels( $hints );

		return array(
			'score'  => $score,
			'count'  => $counts[ Site_Status_Report::LEVEL_WARNING ],
			/* translators: %d: score from 0 to 100. */
			'value'  => sprintf( __( 'Score %d/100', 'morbeus-devtools' ), $score ),
			'detail' => Site_Status_Report::counts_text( $hints ),
			'url'    => Admin_Page::url( self::TAB ),
		);
	}

	/**
	 * Adds the "Site status" tab to the DevTools page.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function add_tab( $tabs ) {
		$tabs[ self::TAB ] = array(
			'label'      => __( 'Site status', 'morbeus-devtools' ),
			'render'     => array( $this, 'render_tab' ),
			'capability' => array( __CLASS__, 'can_view' ),
			'priority'   => 10,
			'badge'      => Admin_Page::badge_from_summary( $this->get_dashboard_summary() ),
		);
		return $tabs;
	}

	/**
	 * Prints the "Site status" tab.
	 *
	 * @return void
	 */
	public function render_tab() {
		if ( ! self::can_view() ) {
			return;
		}

		self::load();
		( new Site_Status_View( new Site_Status_Report() ) )->render();
	}

	/**
	 * Whether the current user may see the report.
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
	 * Loads the report classes, only where they are used.
	 *
	 * @return void
	 */
	private static function load() {
		require_once __DIR__ . '/class-site-status-report.php';
		require_once __DIR__ . '/class-site-status-view.php';
	}

	/**
	 * Loads the stylesheet on the "Site status" tab.
	 *
	 * @return void
	 */
	public function enqueue_style() {
		wp_enqueue_style(
			'morbeus-devtools-site-status',
			plugins_url( 'site-status.css', __FILE__ ),
			array( 'morbeus-devtools-admin' ),
			MORBEUS_DEVTOOLS_VERSION . '-' . (string) filemtime( __DIR__ . '/site-status.css' )
		);
	}
}
