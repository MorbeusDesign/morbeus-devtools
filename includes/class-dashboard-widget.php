<?php
/**
 * DevTools dashboard widget: one line per area, worst first in the verdict.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools;

defined( 'ABSPATH' ) || exit;

/**
 * A "traffic light" on the dashboard.
 *
 * It shows one overall score and one row per module that has a summary
 * (site status, lint, pre-launch check). Each row links to the module's tab
 * on the DevTools page, where the details and the actions are. The widget
 * only reads what the modules have cached: it never runs a scan and never
 * makes an HTTP request, because the dashboard loads at every login.
 *
 * The overall score is the score of the weakest area, so a single critical
 * area cannot be hidden by two good ones.
 */
class Dashboard_Widget {

	/**
	 * Dashboard widget id.
	 */
	const ID = 'morbeus_devtools_overview';

	/**
	 * Module registry.
	 *
	 * @var Module_Registry
	 */
	private $modules;

	/**
	 * Constructor.
	 *
	 * @param Module_Registry $modules Module registry.
	 */
	public function __construct( Module_Registry $modules ) {
		$this->modules = $modules;
	}

	/**
	 * Registers the hooks.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_dashboard_setup', array( $this, 'add' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Whether the widget is shown to the current user: someone who may see
	 * diagnostics, with at least one module that feeds the widget enabled.
	 * With every such module disabled the plugin adds nothing to the
	 * dashboard.
	 *
	 * @return bool
	 */
	public function should_show() {
		if ( ! Admin_Page::can_view_diagnostics() ) {
			return false;
		}
		foreach ( $this->sources() as $id => $module ) {
			if ( $this->modules->is_enabled( $id ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Adds the widget. Hooked to wp_dashboard_setup.
	 *
	 * @return void
	 */
	public function add() {
		if ( ! $this->should_show() ) {
			return;
		}
		wp_add_dashboard_widget( self::ID, __( 'Morbeus DevTools', 'morbeus-devtools' ), array( $this, 'render' ) );
	}

	/**
	 * Loads the widget styles on the dashboard only.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return void
	 */
	public function enqueue( $hook_suffix ) {
		if ( 'index.php' !== $hook_suffix || ! $this->should_show() ) {
			return;
		}
		$common = UI::enqueue_common_style( array( 'dashboard' ) );
		wp_enqueue_style(
			'morbeus-devtools-dashboard',
			plugins_url( 'admin/dashboard.css', __FILE__ ),
			array( $common ),
			MORBEUS_DEVTOOLS_VERSION . '-' . (string) filemtime( __DIR__ . '/admin/dashboard.css' )
		);
	}

	/**
	 * Modules that have a row in the widget, keyed by id.
	 *
	 * @return array<string, Module>
	 */
	private function sources() {
		$sources = array();
		foreach ( $this->modules->all() as $id => $module ) {
			if ( $module->has_dashboard_summary() ) {
				$sources[ $id ] = $module;
			}
		}
		return $sources;
	}

	/**
	 * Rows of the widget, in the order of the registry.
	 *
	 * @return array<int, array{name: string, enabled: bool, score: int|null, value: string, detail: string, url: string}>
	 */
	public function rows() {
		$rows = array();
		foreach ( $this->sources() as $id => $module ) {
			if ( ! $this->modules->is_enabled( $id ) ) {
				$rows[] = array(
					'name'    => $module->get_name(),
					'enabled' => false,
					'score'   => null,
					'value'   => '',
					'detail'  => '',
					'url'     => current_user_can( 'manage_options' ) ? Admin_Page::url( Admin_Page::VIEW_SETTINGS ) : '',
				);
				continue;
			}

			$summary = self::normalize( $module->get_dashboard_summary() );
			if ( null === $summary ) {
				continue;
			}
			$rows[] = array_merge(
				array(
					'name'    => $module->get_name(),
					'enabled' => true,
				),
				$summary
			);
		}
		return $rows;
	}

	/**
	 * Checks and cleans a summary returned by a module.
	 *
	 * @param mixed $summary Summary.
	 * @return array{score: int|null, count: int, critical: int, value: string, detail: string, url: string}|null
	 */
	public static function normalize( $summary ) {
		if ( ! is_array( $summary ) ) {
			return null;
		}

		$score = isset( $summary['score'] ) && is_numeric( $summary['score'] ) ? max( 0, min( 100, (int) $summary['score'] ) ) : null;
		$text  = function ( $key ) use ( $summary ) {
			return isset( $summary[ $key ] ) && is_scalar( $summary[ $key ] ) ? (string) $summary[ $key ] : '';
		};

		$count = isset( $summary['count'] ) && is_numeric( $summary['count'] ) ? max( 0, (int) $summary['count'] ) : 0;

		return array(
			'score'    => $score,
			'count'    => $count,
			'critical' => isset( $summary['critical'] ) && is_numeric( $summary['critical'] ) ? max( 0, min( $count, (int) $summary['critical'] ) ) : 0,
			'value'    => $text( 'value' ),
			'detail'   => $text( 'detail' ),
			'url'      => $text( 'url' ),
		);
	}

	/**
	 * Overall score: the lowest score among the rows that have one.
	 *
	 * @param array[] $rows Rows.
	 * @return int|null Null when no row has a result yet.
	 */
	public static function overall_score( array $rows ) {
		$scores = array();
		foreach ( $rows as $row ) {
			if ( ! empty( $row['enabled'] ) && null !== $row['score'] ) {
				$scores[] = (int) $row['score'];
			}
		}
		return $scores ? min( $scores ) : null;
	}

	/**
	 * Row to look at first: the lowest score below "good", or null.
	 *
	 * @param array[] $rows Rows.
	 * @return array|null
	 */
	public static function top_priority( array $rows ) {
		$top = null;
		foreach ( $rows as $row ) {
			if ( empty( $row['enabled'] ) || null === $row['score'] || UI::GOOD === UI::rate( $row['score'] ) ) {
				continue;
			}
			if ( null === $top || $row['score'] < $top['score'] ) {
				$top = $row;
			}
		}
		return $top;
	}

	/**
	 * Prints the widget. Callback of wp_add_dashboard_widget().
	 *
	 * @return void
	 */
	public function render() {
		if ( ! Admin_Page::can_view_diagnostics() ) {
			return;
		}

		$rows   = $this->rows();
		$score  = self::overall_score( $rows );
		$rating = UI::rate( $score );

		echo '<div class="morbeus-devtools-dash">';

		printf( '<div class="morbeus-devtools-dash__head is-%s">', esc_attr( $rating ) );
		echo UI::gauge( $score ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in UI::gauge().
		echo '<div class="morbeus-devtools-dash__verdict">';
		printf( '<p class="morbeus-devtools-dash__rating">%s</p>', esc_html( UI::rating_label( $rating ) ) );
		echo '<p class="morbeus-devtools-dash__focus">' . $this->focus_text( $rows, $rating ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in focus_text().
		echo '</div></div>';

		printf( '<h3 class="screen-reader-text">%s</h3>', esc_html__( 'Areas', 'morbeus-devtools' ) );
		echo '<ul class="morbeus-devtools-dash__rows">';
		foreach ( $rows as $row ) {
			$this->render_row( $row );
		}
		echo '</ul>';

		echo '<div class="morbeus-devtools-dash__foot">';
		printf(
			'<p class="morbeus-devtools-dash__env"><span class="morbeus-devtools-chip">%1$s</span> WordPress %2$s &middot; PHP %3$s</p>',
			esc_html( wp_get_environment_type() ),
			esc_html( (string) get_bloginfo( 'version' ) ),
			esc_html( PHP_VERSION )
		);
		if ( current_user_can( 'manage_options' ) ) {
			printf(
				'<a class="morbeus-devtools-dash__open" href="%1$s">%2$s<span class="dashicons dashicons-arrow-right-alt" aria-hidden="true"></span></a>',
				esc_url( Admin_Page::url() ),
				esc_html__( 'Open DevTools', 'morbeus-devtools' )
			);
		}
		echo '</div></div>';
	}

	/**
	 * Sentence under the verdict: what to look at first.
	 *
	 * @param array[] $rows   Rows.
	 * @param string  $rating Overall rating.
	 * @return string Escaped HTML.
	 */
	private function focus_text( array $rows, $rating ) {
		if ( UI::NONE === $rating ) {
			return esc_html__( 'Run the checks on the DevTools page to see the state of the site here.', 'morbeus-devtools' );
		}

		$top = self::top_priority( $rows );
		if ( null !== $top ) {
			return sprintf(
				/* translators: %s: name of an area, for example "Pre-launch check". */
				esc_html__( 'Start with %s.', 'morbeus-devtools' ),
				'<strong>' . esc_html( $top['name'] ) . '</strong>'
			);
		}

		$not_run = array();
		foreach ( $rows as $row ) {
			if ( $row['enabled'] && null === $row['score'] ) {
				$not_run[] = $row['name'];
			}
		}
		if ( $not_run ) {
			return sprintf(
				/* translators: %s: comma-separated names of areas, for example "Lint". */
				esc_html__( 'Nothing urgent. Not run yet: %s.', 'morbeus-devtools' ),
				esc_html( implode( wp_get_list_item_separator(), $not_run ) )
			);
		}
		return esc_html__( 'Nothing urgent.', 'morbeus-devtools' );
	}

	/**
	 * Prints one row: name and status on the first line, details below.
	 *
	 * @param array $row Row.
	 * @return void
	 */
	private function render_row( array $row ) {
		if ( ! $row['enabled'] ) {
			$state  = 'off';
			$status = _x( 'Off', 'module state', 'morbeus-devtools' );
			$detail = '' !== $row['url'] ? __( 'Enable it in the DevTools settings', 'morbeus-devtools' ) : __( 'Module disabled', 'morbeus-devtools' );
		} else {
			$state  = UI::rate( $row['score'] );
			$status = $this->status_label( $state );
			$detail = implode( ' · ', array_filter( array( $row['value'], $row['detail'] ), 'strlen' ) );
		}

		$inner = sprintf(
			'<span class="morbeus-devtools-dash__name">%1$s</span><span class="morbeus-devtools-status is-%2$s">%3$s</span><span class="morbeus-devtools-dash__detail">%4$s</span>',
			esc_html( $row['name'] ),
			esc_attr( $state ),
			esc_html( $status ),
			esc_html( $detail )
		);

		printf( '<li class="is-%s">', esc_attr( $state ) );
		if ( '' !== $row['url'] ) {
			printf(
				'<a class="morbeus-devtools-dash__row" href="%1$s">%2$s<span class="dashicons dashicons-arrow-right-alt2" aria-hidden="true"></span></a>',
				esc_url( $row['url'] ),
				$inner // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped just above.
			);
		} else {
			echo '<div class="morbeus-devtools-dash__row">' . $inner . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped just above.
		}
		echo '</li>';
	}

	/**
	 * Short status label of a row.
	 *
	 * @param string $rating Rating.
	 * @return string
	 */
	private function status_label( $rating ) {
		switch ( $rating ) {
			case UI::GOOD:
				return _x( 'OK', 'dashboard status', 'morbeus-devtools' );
			case UI::FAIR:
				return _x( 'Check', 'dashboard status', 'morbeus-devtools' );
			case UI::POOR:
				return _x( 'Critical', 'dashboard status', 'morbeus-devtools' );
			default:
				return _x( 'Not run', 'dashboard status', 'morbeus-devtools' );
		}
	}
}
