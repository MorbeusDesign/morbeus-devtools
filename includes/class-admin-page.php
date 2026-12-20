<?php
/**
 * DevTools admin page: Tools > Morbeus DevTools, organised in tabs.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools;

defined( 'ABSPATH' ) || exit;

/**
 * The plugin's admin page.
 *
 * The page itself only draws the tab bar. Every tab is contributed through
 * the morbeus_devtools_admin_tabs filter, so a module adds its tab in boot()
 * and a disabled module shows no tab. Configuration is not a tab: the
 * Settings view (modules on or off, lint, pre-launch and score settings,
 * saved results, uninstall) opens from a link at the right end of the tab
 * bar, because it is set once while the tabs are used every day.
 *
 * Tabs are plain links (?tab=…): switching tab is a normal page load, works
 * without JavaScript and changes nothing.
 */
class Admin_Page {

	/**
	 * Admin page slug, also used by the Settings API redirect.
	 */
	const PAGE = 'morbeus-devtools';

	/**
	 * Hook suffix that WordPress gives a page under the Tools menu.
	 */
	const HOOK_SUFFIX = 'tools_page_morbeus-devtools';

	/**
	 * Id of the Settings view, opened with ?tab=settings.
	 */
	const VIEW_SETTINGS = 'settings';

	/**
	 * Former id of the settings tab: old links open the Settings view.
	 */
	const TAB_MODULES = 'modules';

	/**
	 * Settings screen, rendered as the Settings view.
	 *
	 * @var Settings
	 */
	private $settings;

	/**
	 * Tabs the current user may open, built once per request.
	 *
	 * @var array<string, array>|null
	 */
	private $tabs = null;

	/**
	 * Constructor.
	 *
	 * @param Settings $settings Settings screen.
	 */
	public function __construct( Settings $settings ) {
		$this->settings = $settings;
	}

	/**
	 * Registers admin hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Whether the current user may see diagnostics: server details, file
	 * permissions and the results of theme checks.
	 *
	 * Administrators of a single site; on multisite only super admins, since
	 * the server, wp-config.php and themes are shared by the whole network.
	 * This matches who may see Site Health.
	 *
	 * @return bool
	 */
	public static function can_view_diagnostics() {
		return is_multisite() ? is_super_admin() : current_user_can( 'manage_options' );
	}

	/**
	 * URL of the page, optionally of one tab.
	 *
	 * @param string $tab Tab id, or an empty string for the default tab.
	 * @return string
	 */
	public static function url( $tab = '' ) {
		$args = array( 'page' => self::PAGE );
		if ( '' !== $tab ) {
			$args['tab'] = $tab;
		}
		return add_query_arg( $args, admin_url( 'tools.php' ) );
	}

	/**
	 * Adds the page under the Tools menu.
	 *
	 * @return void
	 */
	public function add_page() {
		add_management_page(
			__( 'Morbeus DevTools', 'morbeus-devtools' ),
			__( 'Morbeus DevTools', 'morbeus-devtools' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	/**
	 * Tabs the current user may open, sorted by priority.
	 *
	 * Each tab is an array with:
	 * - label:      translated tab label;
	 * - render:     callable that prints the tab content;
	 * - capability: capability name, or a callable that returns whether the
	 *               current user may open the tab (default manage_options);
	 * - priority:   sort order, lower first (default 50);
	 * - badge:      optional array{count: int, rating: string}: a number of
	 *               findings shown next to the label, coloured by UI rating.
	 *
	 * @return array<string, array{label: string, render: callable, capability: string|callable, priority: int, badge?: array}>
	 */
	public function get_tabs() {
		if ( null !== $this->tabs ) {
			return $this->tabs;
		}

		$tabs = array();

		/**
		 * Filters the tabs of the DevTools admin page.
		 *
		 * Modules add their tab here from boot(). Keys are tab ids: lowercase
		 * letters, digits and hyphens.
		 *
		 * @param array $tabs Tabs keyed by id. See Admin_Page::get_tabs().
		 */
		$tabs = apply_filters( 'morbeus_devtools_admin_tabs', $tabs );

		$valid = array();
		foreach ( (array) $tabs as $id => $tab ) {
			if ( ! is_string( $id ) || sanitize_key( $id ) !== $id || in_array( $id, array( self::VIEW_SETTINGS, self::TAB_MODULES ), true ) || ! is_array( $tab ) ) {
				continue;
			}
			if ( empty( $tab['label'] ) || ! isset( $tab['render'] ) || ! is_callable( $tab['render'] ) ) {
				continue;
			}

			$tab = wp_parse_args(
				$tab,
				array(
					'capability' => 'manage_options',
					'priority'   => 50,
				)
			);

			if ( $this->user_may_open( $tab['capability'] ) ) {
				$valid[ $id ] = $tab;
			}
		}

		uasort(
			$valid,
			function ( $a, $b ) {
				return (int) $a['priority'] <=> (int) $b['priority'];
			}
		);

		$this->tabs = $valid;
		return $this->tabs;
	}

	/**
	 * Id of the tab to show: the requested one if the user may open it,
	 * otherwise the first one. The Settings view counts as a tab here: it is
	 * also shown when no module adds a tab.
	 *
	 * @return string Tab id, VIEW_SETTINGS, or an empty string when there is
	 *                nothing the user may open.
	 */
	public function current_tab() {
		$tabs     = $this->get_tabs();
		$settings = current_user_can( 'manage_options' );

		// Read-only navigation between tabs: no nonce needed.
		$requested = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' !== $requested && isset( $tabs[ $requested ] ) ) {
			return $requested;
		}
		if ( $settings && in_array( $requested, array( self::VIEW_SETTINGS, self::TAB_MODULES ), true ) ) {
			return self::VIEW_SETTINGS;
		}

		$ids = array_keys( $tabs );
		if ( $ids ) {
			return (string) $ids[0];
		}
		return $settings ? self::VIEW_SETTINGS : '';
	}

	/**
	 * Loads the page styles, then lets the current tab load its own assets.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ) {
		if ( self::HOOK_SUFFIX !== $hook_suffix || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_enqueue_style(
			'morbeus-devtools-admin',
			plugins_url( 'admin/admin.css', __FILE__ ),
			array( UI::enqueue_common_style() ),
			MORBEUS_DEVTOOLS_VERSION . '-' . (string) filemtime( __DIR__ . '/admin/admin.css' )
		);

		$tab = $this->current_tab();
		if ( '' !== $tab ) {
			/**
			 * Fires on the DevTools page so that the tab being shown can load
			 * its scripts and styles. The dynamic part is the tab id.
			 */
			do_action( 'morbeus_devtools_admin_enqueue_' . $tab );
		}
	}

	/**
	 * Prints the page.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$tabs    = $this->get_tabs();
		$current = $this->current_tab();
		?>
		<div class="wrap morbeus-devtools-admin">
			<div class="morbeus-devtools-header">
				<div>
					<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>
					<p class="morbeus-devtools-header__lead"><?php esc_html_e( 'Checks and diagnostics for block theme development. The checks only read your site and theme files.', 'morbeus-devtools' ); ?></p>
				</div>
				<p class="morbeus-devtools-header__env">
					<?php esc_html_e( 'Environment', 'morbeus-devtools' ); ?>
					<span class="morbeus-devtools-chip is-<?php echo esc_attr( 'production' === wp_get_environment_type() ? 'production' : 'other' ); ?>"><?php echo esc_html( wp_get_environment_type() ); ?></span>
				</p>
			</div>
			<hr class="wp-header-end">

			<nav class="nav-tab-wrapper morbeus-devtools-tabs" aria-label="<?php esc_attr_e( 'DevTools sections', 'morbeus-devtools' ); ?>">
				<?php foreach ( $tabs as $id => $tab ) : ?>
					<a
						href="<?php echo esc_url( self::url( $id ) ); ?>"
						class="nav-tab<?php echo $id === $current ? ' nav-tab-active' : ''; ?>"
						<?php echo $id === $current ? 'aria-current="page"' : ''; ?>
					><?php echo esc_html( $tab['label'] ); ?><?php $this->render_badge( $tab ); ?></a>
				<?php endforeach; ?>
				<a
					href="<?php echo esc_url( self::url( self::VIEW_SETTINGS ) ); ?>"
					class="nav-tab morbeus-devtools-tabs__settings<?php echo self::VIEW_SETTINGS === $current ? ' nav-tab-active' : ''; ?>"
					<?php echo self::VIEW_SETTINGS === $current ? 'aria-current="page"' : ''; ?>
				><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><?php esc_html_e( 'Settings', 'morbeus-devtools' ); ?></a>
			</nav>

			<div class="morbeus-devtools-admin__tab">
				<?php
				if ( self::VIEW_SETTINGS === $current ) {
					$this->settings->render_tab();
				} elseif ( '' !== $current ) {
					call_user_func( $tabs[ $current ]['render'] );
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Prints the badge of a tab: the number of findings, with a text for
	 * screen readers so that the colour is never the only signal.
	 *
	 * @param array $tab Tab.
	 * @return void
	 */
	private function render_badge( array $tab ) {
		if ( empty( $tab['badge'] ) || ! is_array( $tab['badge'] ) || empty( $tab['badge']['count'] ) ) {
			return;
		}
		$count  = (int) $tab['badge']['count'];
		$rating = isset( $tab['badge']['rating'] ) && in_array( $tab['badge']['rating'], array( UI::GOOD, UI::FAIR, UI::POOR ), true ) ? $tab['badge']['rating'] : UI::FAIR;

		printf(
			' <span class="morbeus-devtools-badge is-%1$s" aria-hidden="true">%2$s</span><span class="screen-reader-text"> (%3$s)</span>',
			esc_attr( $rating ),
			esc_html( number_format_i18n( $count ) ),
			/* translators: %s: number of findings. */
			esc_html( sprintf( _n( '%s finding', '%s findings', $count, 'morbeus-devtools' ), number_format_i18n( $count ) ) )
		);
	}

	/**
	 * Badge of a tab from a dashboard summary, or null when there is
	 * nothing to look at.
	 *
	 * The colour follows the most serious finding, the same way on every
	 * tab: red when any finding is an error or critical, amber otherwise.
	 * The score is left out on purpose: two warnings can still score
	 * "good", but they are findings to look at.
	 *
	 * @param array|null $summary Summary from Module::get_dashboard_summary().
	 * @return array{count: int, rating: string}|null
	 */
	public static function badge_from_summary( $summary ) {
		$summary = Dashboard_Widget::normalize( $summary );
		if ( null === $summary || $summary['count'] < 1 ) {
			return null;
		}
		return array(
			'count'  => $summary['count'],
			'rating' => $summary['critical'] > 0 ? UI::POOR : UI::FAIR,
		);
	}

	/**
	 * Whether the current user may open a tab.
	 *
	 * A string is always a capability name, never a function name, so that
	 * a capability cannot be mistaken for a callable.
	 *
	 * @param string|callable $capability Capability name, closure or array callable.
	 * @return bool
	 */
	private function user_may_open( $capability ) {
		if ( is_string( $capability ) ) {
			return '' !== $capability && current_user_can( $capability );
		}
		return is_callable( $capability ) ? (bool) call_user_func( $capability ) : false;
	}
}
