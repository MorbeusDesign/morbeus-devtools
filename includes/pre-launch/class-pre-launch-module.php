<?php
/**
 * Pre-launch check module.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Pre_Launch;

use Morbeus_DevTools\Admin_Page;
use Morbeus_DevTools\Module;

defined( 'ABSPATH' ) || exit;

/**
 * One-click check before going live or after a migration: search engine
 * visibility, robots.txt and sitemap, keys and salts, file permissions and
 * PHP limits, each with a green, yellow or red light.
 *
 * - The "Pre-launch check" tab of the DevTools page calls
 *   POST morbeus-devtools/v1/pre-launch, which needs manage_options (super
 *   admin on multisite) and the REST cookie nonce. The last result is kept
 *   in a transient for a week, so that the tab and the dashboard widget can
 *   show it without running the checks again. It holds the same labels and
 *   messages the tab shows, never a path or a key value.
 * - Two checks that core lacks are also added to Site Health: theme and
 *   plugin file editors left on in production, and templates changed in
 *   the Site Editor.
 */
class Pre_Launch_Module extends Module {

	/**
	 * Id of the tab on the DevTools page.
	 */
	const TAB = 'pre-launch';

	/**
	 * Script handle.
	 */
	const HANDLE = 'morbeus-devtools-pre-launch';

	/**
	 * REST namespace.
	 */
	const REST_NAMESPACE = 'morbeus-devtools/v1';

	/**
	 * Transient that holds the last result, for the tab and the widget.
	 */
	const TRANSIENT = 'morbeus_devtools_pre_launch';

	/**
	 * How long the last result is kept. Its age is always shown.
	 */
	const MAX_AGE = WEEK_IN_SECONDS;

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'pre-launch';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name() {
		return __( 'Pre-launch check', 'morbeus-devtools' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'One-click check before going live or after a migration: search engines, keys and salts, permissions, PHP limits. Adds two Site Health tests.', 'morbeus-devtools' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_contexts() {
		return array( self::CONTEXT_ADMIN, self::CONTEXT_REST );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot() {
		if ( is_admin() ) {
			add_filter( 'morbeus_devtools_admin_tabs', array( $this, 'add_tab' ) );
			add_action( 'morbeus_devtools_admin_enqueue_' . self::TAB, array( $this, 'enqueue' ) );
			add_filter( 'site_status_tests', array( $this, 'add_health_tests' ) );
		}

		if ( did_action( 'rest_api_init' ) ) {
			$this->register_routes();
		} else {
			add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		}
	}

	/**
	 * Loads the checks class.
	 *
	 * @return void
	 */
	private static function load() {
		require_once __DIR__ . '/class-pre-launch-checks.php';
	}

	/**
	 * Registers the REST route. Hooked to rest_api_init.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/pre-launch',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'rest_run' ),
				'permission_callback' => array( Admin_Page::class, 'can_view_diagnostics' ),
			)
		);
	}

	/**
	 * POST /pre-launch: runs every check.
	 *
	 * @return \WP_REST_Response
	 */
	public function rest_run() {
		self::load();

		$groups = ( new Pre_Launch_Checks() )->run();

		$out = array();
		foreach ( (array) $groups as $id => $group ) {
			if ( ! is_array( $group ) || empty( $group['checks'] ) ) {
				continue;
			}
			$out[] = array(
				'id'     => (string) $id,
				'label'  => isset( $group['label'] ) ? (string) $group['label'] : (string) $id,
				'checks' => array_values( array_map( array( __CLASS__, 'normalize_check' ), array_filter( (array) $group['checks'], 'is_array' ) ) ),
			);
		}

		$result = array(
			'home'        => (string) get_option( 'home' ),
			'environment' => wp_get_environment_type(),
			// The messages are text in this language.
			'locale'      => determine_locale(),
			'timestamp'   => time(),
			'counts'      => Pre_Launch_Checks::count( $out ),
			'groups'      => $out,
		);
		set_transient( self::TRANSIENT, $result, self::MAX_AGE );

		return rest_ensure_response( self::present( $result ) );
	}

	/**
	 * Lists the cached result in the DevTools settings, so it can be cleared.
	 *
	 * @param array $results Saved results.
	 * @return array
	 */
	public static function add_saved_result( $results ) {
		// A result of another address is listed too, so that it can be cleared.
		$cached = self::get_stored();

		$results['pre-launch'] = array(
			'label'  => __( 'Pre-launch check', 'morbeus-devtools' ),
			'time'   => null === $cached ? null : (int) $cached['timestamp'],
			'detail' => '',
			'clear'  => function () {
				delete_transient( self::TRANSIENT );
			},
		);
		return $results;
	}

	/**
	 * Last result of this site, or null.
	 *
	 * After a migration the database brings along the result of the old
	 * address or environment, which says nothing about this one: ignore it.
	 * The same goes for a result in another language than the current one.
	 *
	 * @return array|null
	 */
	public static function get_cached() {
		$cached = self::get_stored();
		if ( null === $cached || ! isset( $cached['home'], $cached['environment'] ) ) {
			return null;
		}
		// The option, not home_url(), whose scheme follows the current request.
		if ( get_option( 'home' ) !== $cached['home'] || wp_get_environment_type() !== $cached['environment'] ) {
			return null;
		}
		if ( isset( $cached['locale'] ) && determine_locale() !== $cached['locale'] ) {
			return null;
		}
		return $cached;
	}

	/**
	 * Stored result, whichever address it belongs to, or null.
	 *
	 * @return array|null
	 */
	private static function get_stored() {
		$cached = get_transient( self::TRANSIENT );
		if ( ! is_array( $cached ) || ! isset( $cached['timestamp'], $cached['counts'], $cached['groups'] ) || ! is_array( $cached['counts'] ) || ! is_array( $cached['groups'] ) ) {
			return null;
		}
		return $cached;
	}

	/**
	 * Adds the time and age of a result, for the page.
	 *
	 * @param array $result Result.
	 * @return array
	 */
	public static function present( array $result ) {
		$result['time'] = wp_date( get_option( 'time_format' ), (int) $result['timestamp'] );
		/* translators: %s: time span, for example "5 mins". */
		$result['age'] = sprintf( __( '%s ago', 'morbeus-devtools' ), human_time_diff( (int) $result['timestamp'], time() ) );
		return $result;
	}

	/**
	 * Score from 0 to 100: the share of passed checks, notes left out.
	 * Anything to check keeps it below "good", anything critical below
	 * "needs attention".
	 *
	 * @param array<string, int> $counts Counts by status.
	 * @return int
	 */
	public static function score( array $counts ) {
		$good     = isset( $counts['good'] ) ? (int) $counts['good'] : 0;
		$warning  = isset( $counts['warning'] ) ? (int) $counts['warning'] : 0;
		$critical = isset( $counts['critical'] ) ? (int) $counts['critical'] : 0;
		$total    = $good + $warning + $critical;

		$score = $total ? (int) round( 100 * $good / $total ) : 100;
		if ( $critical ) {
			return min( $score, 49 );
		}
		return $warning ? min( $score, 79 ) : $score;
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
	 * Reads the last cached result; it never runs the checks.
	 */
	public function get_dashboard_summary() {
		if ( ! Admin_Page::can_view_diagnostics() ) {
			return null;
		}

		$url    = Admin_Page::url( self::TAB );
		$cached = self::get_cached();
		if ( null === $cached ) {
			return array(
				'score'  => null,
				'count'  => 0,
				'value'  => __( 'Not run yet', 'morbeus-devtools' ),
				'detail' => '',
				'url'    => $url,
			);
		}

		$cached   = self::present( $cached );
		$counts   = array_map( 'intval', $cached['counts'] ) + array(
			'good'     => 0,
			'warning'  => 0,
			'critical' => 0,
		);
		$total    = $counts['good'] + $counts['warning'] + $counts['critical'];
		$problems = array();
		if ( $counts['critical'] ) {
			/* translators: %d: number of critical checks. */
			$problems[] = sprintf( _n( '%d critical', '%d critical', $counts['critical'], 'morbeus-devtools' ), $counts['critical'] );
		}
		if ( $counts['warning'] ) {
			/* translators: %d: number of checks to look at. */
			$problems[] = sprintf( _n( '%d to check', '%d to check', $counts['warning'], 'morbeus-devtools' ), $counts['warning'] );
		}
		/* translators: 1: number of passed checks, 2: number of checks. */
		$value = sprintf( __( '%1$d/%2$d OK', 'morbeus-devtools' ), $counts['good'], $total );
		if ( $problems ) {
			$value .= ' · ' . implode( ', ', $problems );
		}

		return array(
			'score'    => self::score( $counts ),
			'count'    => $counts['warning'] + $counts['critical'],
			'critical' => $counts['critical'],
			'value'    => $value,
			'detail'   => $cached['age'],
			'url'      => $url,
		);
	}

	/**
	 * Keeps the known keys of a check, as strings, with a valid status.
	 *
	 * @param array $check Check from a group.
	 * @return array
	 */
	public static function normalize_check( array $check ) {
		$status = isset( $check['status'] ) ? (string) $check['status'] : '';
		if ( ! in_array( $status, array( Pre_Launch_Checks::GOOD, Pre_Launch_Checks::WARNING, Pre_Launch_Checks::CRITICAL, Pre_Launch_Checks::INFO ), true ) ) {
			$status = Pre_Launch_Checks::INFO;
		}

		$out = array( 'status' => $status );
		foreach ( array( 'id', 'label', 'message', 'link', 'link_label' ) as $key ) {
			$out[ $key ] = isset( $check[ $key ] ) && is_scalar( $check[ $key ] ) ? (string) $check[ $key ] : '';
		}
		// Only http(s) links reach the page.
		$out['link'] = '' === $out['link'] ? '' : esc_url_raw( $out['link'], array( 'http', 'https' ) );

		return $out;
	}

	/**
	 * Adds the "Pre-launch check" tab to the DevTools page.
	 *
	 * @param array $tabs Tabs.
	 * @return array
	 */
	public function add_tab( $tabs ) {
		$tabs[ self::TAB ] = array(
			'label'      => __( 'Pre-launch check', 'morbeus-devtools' ),
			'render'     => array( $this, 'render_tab' ),
			'capability' => array( Admin_Page::class, 'can_view_diagnostics' ),
			'priority'   => 30,
			'badge'      => Admin_Page::badge_from_summary( $this->get_dashboard_summary() ),
		);
		return $tabs;
	}

	/**
	 * Loads the tab script.
	 *
	 * @return void
	 */
	public function enqueue() {
		if ( ! Admin_Page::can_view_diagnostics() ) {
			return;
		}

		wp_enqueue_script(
			self::HANDLE,
			plugins_url( 'admin.js', __FILE__ ),
			array( 'wp-api-fetch', 'wp-i18n' ),
			MORBEUS_DEVTOOLS_VERSION . '-' . (string) filemtime( __DIR__ . '/admin.js' ),
			true
		);
		wp_set_script_translations( self::HANDLE, 'morbeus-devtools', MORBEUS_DEVTOOLS_DIR . 'languages' );

		$cached = self::get_cached();
		$data   = array(
			'cached' => $cached ? self::present( $cached ) : null,
		);
		// JSON_HEX_TAG keeps "</script>" in a message from closing the tag.
		wp_add_inline_script( self::HANDLE, 'window.morbeusDevtoolsPreLaunch = ' . wp_json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );
	}

	/**
	 * Prints the "Pre-launch check" tab. The result is drawn by admin.js.
	 *
	 * @return void
	 */
	public function render_tab() {
		if ( ! Admin_Page::can_view_diagnostics() ) {
			return;
		}
		?>
		<div id="morbeus-devtools-pre-launch" class="morbeus-devtools-panel">
			<div class="morbeus-devtools-toolbar">
				<div class="morbeus-devtools-toolbar__text">
					<h2><?php esc_html_e( 'Pre-launch check', 'morbeus-devtools' ); ?></h2>
					<p><?php esc_html_e( 'Run it before going live and after every migration. It only reads settings and files, and requests robots.txt and the sitemap from the site itself, as a search engine would.', 'morbeus-devtools' ); ?></p>
					<p>
						<?php
						printf(
							/* translators: %s: environment type, for example "production". */
							esc_html__( 'Environment type: %s. Some checks are stricter in production.', 'morbeus-devtools' ),
							'<code>' . esc_html( wp_get_environment_type() ) . '</code>'
						);
						?>
					</p>
				</div>
				<div class="morbeus-devtools-toolbar__actions">
					<button type="button" class="button button-primary button-large morbeus-devtools-pre-launch__run"><?php esc_html_e( 'Run checks', 'morbeus-devtools' ); ?></button>
					<p class="morbeus-devtools-panel__status" role="status" aria-live="polite"></p>
				</div>
			</div>
			<div class="morbeus-devtools-pre-launch__results"></div>
			<p class="morbeus-devtools-meta">
				<?php esc_html_e( 'HTTPS, available updates, WP_DEBUG and cron are already tested by Site Health, so they are not repeated here.', 'morbeus-devtools' ); ?>
				<?php if ( current_user_can( 'view_site_health_checks' ) ) : ?>
					<a href="<?php echo esc_url( admin_url( 'site-health.php' ) ); ?>"><?php esc_html_e( 'Open Site Health', 'morbeus-devtools' ); ?></a>
				<?php endif; ?>
			</p>
			<noscript><p><?php esc_html_e( 'This tab needs JavaScript.', 'morbeus-devtools' ); ?></p></noscript>
		</div>
		<?php
	}

	/**
	 * Registers the Site Health tests.
	 *
	 * @param array $tests Site Health tests.
	 * @return array
	 */
	public function add_health_tests( $tests ) {
		if ( ! is_array( $tests ) || ! isset( $tests['direct'] ) || ! is_array( $tests['direct'] ) ) {
			return $tests;
		}

		$tests['direct']['morbeus_devtools_file_edit']          = array(
			'label' => __( 'Theme and plugin file editors', 'morbeus-devtools' ),
			'test'  => array( $this, 'health_file_edit' ),
		);
		$tests['direct']['morbeus_devtools_template_overrides'] = array(
			'label' => __( 'Templates changed in the Site Editor', 'morbeus-devtools' ),
			'test'  => array( $this, 'health_template_overrides' ),
		);

		return $tests;
	}

	/**
	 * Site Health: file editors in production.
	 *
	 * @return array Site Health result.
	 */
	public function health_file_edit() {
		self::load();
		$production = 'production' === wp_get_environment_type();
		$check      = Pre_Launch_Checks::evaluate_file_edit( Pre_Launch_Checks::file_edit_disabled(), $production );

		$label = Pre_Launch_Checks::GOOD === $check['status']
			? __( 'The theme and plugin file editors are off', 'morbeus-devtools' )
			: __( 'The theme and plugin file editors are on', 'morbeus-devtools' );

		return self::health_result( 'morbeus_devtools_file_edit', $check, $label, __( 'Security', 'morbeus-devtools' ), $production );
	}

	/**
	 * Site Health: templates that override the theme files.
	 *
	 * @return array Site Health result.
	 */
	public function health_template_overrides() {
		self::load();
		$check = Pre_Launch_Checks::evaluate_template_overrides( Pre_Launch_Checks::modified_templates( 'wp_template' ), Pre_Launch_Checks::modified_templates( 'wp_template_part' ) );

		$label = Pre_Launch_Checks::GOOD === $check['status']
			? __( 'Templates come from the theme files', 'morbeus-devtools' )
			: __( 'Some templates were changed in the Site Editor', 'morbeus-devtools' );

		return self::health_result( 'morbeus_devtools_template_overrides', $check, $label, __( 'Design system', 'morbeus-devtools' ), true );
	}

	/**
	 * Turns a check into a Site Health result.
	 *
	 * Only a warning in the environment where it matters becomes
	 * "recommended"; good and informational checks pass.
	 *
	 * @param string $test     Test id.
	 * @param array  $check    Check.
	 * @param string $label    Result label.
	 * @param string $badge    Badge label.
	 * @param bool   $relevant Whether a warning should be reported.
	 * @return array
	 */
	private static function health_result( $test, array $check, $label, $badge, $relevant ) {
		$status = 'good';
		if ( Pre_Launch_Checks::CRITICAL === $check['status'] ) {
			$status = 'critical';
		} elseif ( Pre_Launch_Checks::WARNING === $check['status'] && $relevant ) {
			$status = 'recommended';
		}

		$actions = '';
		if ( '' !== $check['link'] ) {
			$actions = sprintf( '<p><a href="%1$s">%2$s</a></p>', esc_url( $check['link'] ), esc_html( $check['link_label'] ) );
		}
		$actions .= sprintf( '<p><a href="%1$s">%2$s</a></p>', esc_url( Admin_Page::url( self::TAB ) ), esc_html__( 'Open the Pre-launch check', 'morbeus-devtools' ) );

		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => $badge,
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html( $check['message'] ) . '</p>',
			'actions'     => $actions,
			'test'        => $test,
		);
	}
}
