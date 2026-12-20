<?php
/**
 * Lint tab of the DevTools page, its REST routes and its Site Health test.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Lint;

use Morbeus_DevTools\Admin_Page;

defined( 'ABSPATH' ) || exit;

/**
 * Exposes the linter in wp-admin.
 *
 * - The "Lint" tab has an "Analyse theme" button that calls the REST route
 *   below and shows the result; the last result is cached for a day.
 * - POST morbeus-devtools/v1/lint runs the linter, GET returns the cached
 *   result. Both need manage_options (super admin on multisite) and the
 *   REST cookie nonce, which wp.apiFetch sends.
 * - Site Health gets an asynchronous test that reports lint errors; its
 *   route needs view_site_health_checks, like core's own tests.
 */
class Lint_Admin {

	/**
	 * REST namespace.
	 */
	const REST_NAMESPACE = 'morbeus-devtools/v1';

	/**
	 * Id of the tab on the DevTools page.
	 */
	const TAB = 'lint';

	/**
	 * Script handle.
	 */
	const HANDLE = 'morbeus-devtools-lint';

	/**
	 * Site Health test id.
	 */
	const HEALTH_TEST = 'morbeus_devtools_theme_lint';

	/**
	 * Registers the admin hooks (tab, assets, Site Health test).
	 *
	 * @return void
	 */
	public function register_admin() {
		add_filter( 'morbeus_devtools_admin_tabs', array( $this, 'add_tab' ) );
		add_action( 'morbeus_devtools_admin_enqueue_' . self::TAB, array( $this, 'enqueue' ) );
		add_filter( 'site_status_tests', array( $this, 'add_health_test' ) );
	}

	/**
	 * Whether the current user may run the linter and see its result.
	 *
	 * @return bool
	 */
	public static function can_use() {
		return Admin_Page::can_view_diagnostics();
	}

	/**
	 * Registers the REST routes. Hooked to rest_api_init.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/lint',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'rest_get' ),
					'permission_callback' => array( __CLASS__, 'can_use' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'rest_run' ),
					'permission_callback' => array( __CLASS__, 'can_use' ),
				),
			)
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/lint/site-health',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_health' ),
				'permission_callback' => function () {
					return current_user_can( 'view_site_health_checks' );
				},
			)
		);
	}

	/**
	 * GET /lint: the cached result of the active theme, or null.
	 *
	 * @return \WP_REST_Response
	 */
	public function rest_get() {
		Lint_Module::load_engine();
		$cached = Lint_Runner::get_cached();
		return rest_ensure_response( $cached ? Lint_Runner::present( $cached ) : null );
	}

	/**
	 * POST /lint: lints the active theme now.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_run() {
		Lint_Module::load_engine();
		$result = ( new Lint_Runner() )->run_active_theme();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return rest_ensure_response( Lint_Runner::present( $result ) );
	}

	/**
	 * GET /lint/site-health: the Site Health test result.
	 *
	 * @return \WP_REST_Response
	 */
	public function rest_health() {
		return rest_ensure_response( $this->health_result() );
	}

	/**
	 * Adds the "Lint" tab to the DevTools page.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function add_tab( $tabs ) {
		$tabs[ self::TAB ] = array(
			'label'      => __( 'Lint', 'morbeus-devtools' ),
			'render'     => array( $this, 'render_tab' ),
			'capability' => array( __CLASS__, 'can_use' ),
			'priority'   => 20,
			'badge'      => Admin_Page::badge_from_summary( ( new Lint_Module() )->get_dashboard_summary() ),
		);
		return $tabs;
	}

	/**
	 * Loads the tab script with the cached result.
	 *
	 * @return void
	 */
	public function enqueue() {
		if ( ! self::can_use() ) {
			return;
		}

		Lint_Module::load_engine();

		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'admin.js', __FILE__ ),
			array( 'wp-api-fetch', 'wp-i18n' ),
			MORBEUS_DEVTOOLS_VERSION . '-' . (string) filemtime( __DIR__ . '/admin.js' ),
			true
		);
		wp_set_script_translations( self::HANDLE, 'morbeus-devtools', MORBEUS_DEVTOOLS_DIR . 'languages' );

		$cached = Lint_Runner::get_cached();
		$data   = array(
			'cached' => $cached ? Lint_Runner::present( $cached ) : null,
		);

		// JSON_HEX_TAG keeps "</script>" in theme text from closing the tag.
		wp_add_inline_script( self::HANDLE, 'window.morbeusDevtoolsLint = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/**
	 * Prints the "Lint" tab. The result is drawn by admin.js.
	 *
	 * @return void
	 */
	public function render_tab() {
		if ( ! self::can_use() ) {
			return;
		}

		$theme = wp_get_theme();
		?>
		<div id="morbeus-devtools-lint" class="morbeus-devtools-panel">
			<div class="morbeus-devtools-toolbar">
				<div class="morbeus-devtools-toolbar__text">
					<h2><?php esc_html_e( 'Design system lint', 'morbeus-devtools' ); ?></h2>
					<p>
						<?php
						printf(
							/* translators: %s: theme name. */
							esc_html__( 'Checks the theme.json presets of %s against its templates, template parts, patterns and CSS, with the same rules and morbeus-devtools.json settings as wp devtools lint. Theme files are only read.', 'morbeus-devtools' ),
							'<strong>' . esc_html( $theme->get( 'Name' ) ) . '</strong>'
						);
						?>
					</p>
				</div>
				<div class="morbeus-devtools-toolbar__actions">
					<button type="button" class="button button-primary button-large morbeus-devtools-lint__run"><?php esc_html_e( 'Analyse theme', 'morbeus-devtools' ); ?></button>
					<p class="morbeus-devtools-panel__status" role="status" aria-live="polite"></p>
				</div>
			</div>
			<div class="morbeus-devtools-lint__results"></div>
			<noscript><p><?php esc_html_e( 'This tab needs JavaScript. You can run the same analysis with wp devtools lint.', 'morbeus-devtools' ); ?></p></noscript>
		</div>
		<?php
	}

	/**
	 * Adds the last lint result to the "Theme" group of the Pre-launch
	 * check. It never lints on its own: the analysis stays a separate click.
	 *
	 * @param array $groups Pre-launch check groups.
	 * @return array
	 */
	public function add_pre_launch_check( $groups ) {
		if ( ! is_array( $groups ) ) {
			return $groups;
		}

		Lint_Module::load_engine();

		$label = __( 'Theme lint', 'morbeus-devtools' );
		$link  = Admin_Page::url( self::TAB );
		$lint  = Lint_Runner::get_cached();

		if ( null === $lint ) {
			$check = array(
				'id'         => 'theme-lint',
				'status'     => 'info',
				'label'      => $label,
				'message'    => __( 'The theme has not been analysed yet.', 'morbeus-devtools' ),
				'link'       => $link,
				'link_label' => __( 'Open the Lint tab', 'morbeus-devtools' ),
			);
		} else {
			$lint    = Lint_Runner::present( $lint );
			$message = sprintf(
				/* translators: 1: number of errors, 2: number of warnings, 3: time since the analysis, for example "5 mins ago". */
				__( '%1$d error(s) and %2$d warning(s) in the last analysis, %3$s.', 'morbeus-devtools' ),
				$lint['errors'],
				$lint['warnings'],
				$lint['age']
			);
			$check = array(
				'id'         => 'theme-lint',
				'status'     => $lint['errors'] > 0 ? 'warning' : 'good',
				'label'      => $label,
				'message'    => $message,
				'link'       => $link,
				'link_label' => __( 'Open the Lint tab', 'morbeus-devtools' ),
			);
		}

		if ( ! isset( $groups['theme'] ) || ! is_array( $groups['theme'] ) ) {
			$groups['theme'] = array(
				'label'  => __( 'Theme', 'morbeus-devtools' ),
				'checks' => array(),
			);
		}
		$groups['theme']['checks'][] = $check;

		return $groups;
	}

	/**
	 * Registers the asynchronous Site Health test.
	 *
	 * @param array $tests Site Health tests.
	 * @return array
	 */
	public function add_health_test( $tests ) {
		if ( ! is_array( $tests ) || ! isset( $tests['async'] ) || ! is_array( $tests['async'] ) ) {
			return $tests;
		}

		$tests['async'][ self::HEALTH_TEST ] = array(
			'label'             => __( 'Theme design system', 'morbeus-devtools' ),
			'test'              => rest_url( self::REST_NAMESPACE . '/lint/site-health' ),
			'has_rest'          => true,
			'async_direct_test' => array( $this, 'health_result' ),
		);

		return $tests;
	}

	/**
	 * Site Health result: lint errors in the active theme.
	 *
	 * A cached result less than a day old is reused; otherwise the theme is
	 * linted now, which refreshes the cache of the Lint tab too.
	 *
	 * @return array Site Health test result.
	 */
	public function health_result() {
		$result = array(
			'label'       => __( 'The active theme has no lint errors', 'morbeus-devtools' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Design system', 'morbeus-devtools' ),
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html__( 'Morbeus DevTools checks that templates, template parts and patterns use the presets defined in theme.json.', 'morbeus-devtools' ) . '</p>',
			'actions'     => sprintf( '<p><a href="%1$s">%2$s</a></p>', esc_url( Admin_Page::url( self::TAB ) ), esc_html__( 'Open the Lint tab', 'morbeus-devtools' ) ),
			'test'        => self::HEALTH_TEST,
		);

		Lint_Module::load_engine();

		$lint = Lint_Runner::get_cached( Lint_Runner::MAX_AGE );
		if ( null === $lint ) {
			$lint = ( new Lint_Runner() )->run_active_theme();
		}

		if ( is_wp_error( $lint ) ) {
			$result['label']        = __( 'The active theme could not be linted', 'morbeus-devtools' );
			$result['description'] .= '<p>' . esc_html( $lint->get_error_message() ) . '</p>';
			return $result;
		}

		$summary = sprintf(
			/* translators: 1: number of errors, 2: number of warnings, 3: number of files. */
			__( '%1$d error(s), %2$d warning(s), %3$d file(s) checked.', 'morbeus-devtools' ),
			$lint['errors'],
			$lint['warnings'],
			$lint['files_checked']
		);
		$result['description'] .= '<p>' . esc_html( $summary ) . '</p>';

		if ( $lint['errors'] > 0 ) {
			$result['status'] = 'recommended';
			$result['label']  = sprintf(
				/* translators: %d: number of lint errors. */
				_n( 'The active theme has %d lint error', 'The active theme has %d lint errors', $lint['errors'], 'morbeus-devtools' ),
				$lint['errors']
			);
		}

		return $result;
	}
}
