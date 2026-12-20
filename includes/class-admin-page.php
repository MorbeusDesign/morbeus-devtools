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
 * and a disabled module shows no tab. The "Modules" tab, with the settings
 * that enable or disable modules, is always there.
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
	 * Id of the settings tab.
	 */
	const TAB_MODULES = 'modules';

	/**
	 * Settings screen, rendered as the "Modules" tab.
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
	 * - priority:   sort order, lower first (default 50).
	 *
	 * @return array<string, array{label: string, render: callable, capability: string|callable, priority: int}>
	 */
	public function get_tabs() {
		if ( null !== $this->tabs ) {
			return $this->tabs;
		}

		$tabs = array(
			self::TAB_MODULES => array(
				'label'      => __( 'Modules', 'morbeus-devtools' ),
				'render'     => array( $this->settings, 'render_tab' ),
				'capability' => 'manage_options',
				'priority'   => 100,
			),
		);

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
			if ( ! is_string( $id ) || sanitize_key( $id ) !== $id || ! is_array( $tab ) ) {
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
	 * otherwise the first one.
	 *
	 * @return string Tab id, or an empty string when there is no tab.
	 */
	public function current_tab() {
		$tabs = $this->get_tabs();

		// Read-only navigation between tabs: no nonce needed.
		$requested = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( '' !== $requested && isset( $tabs[ $requested ] ) ) {
			return $requested;
		}

		$ids = array_keys( $tabs );
		return $ids ? (string) $ids[0] : '';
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
			array(),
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
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'DevTools sections', 'morbeus-devtools' ); ?>">
				<?php foreach ( $tabs as $id => $tab ) : ?>
					<a
						href="<?php echo esc_url( self::url( $id ) ); ?>"
						class="nav-tab<?php echo $id === $current ? ' nav-tab-active' : ''; ?>"
						<?php echo $id === $current ? 'aria-current="page"' : ''; ?>
					><?php echo esc_html( $tab['label'] ); ?></a>
				<?php endforeach; ?>
			</nav>

			<div class="morbeus-devtools-admin__tab">
				<?php
				if ( '' !== $current ) {
					call_user_func( $tabs[ $current ]['render'] );
				}
				?>
			</div>
		</div>
		<?php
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
