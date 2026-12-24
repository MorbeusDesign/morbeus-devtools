<?php
/**
 * Site status report markup.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Site_Status;

use Morbeus_DevTools\UI;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the facts and hints of a Site_Status_Report as the "Site status"
 * tab of the DevTools page.
 *
 * Layout: a grid of cards. First row: the score with the verdict, then the
 * hints ("what to look at"). Second row: versions and theme, debugging,
 * permalinks and caching. A row that a hint is about is marked with colour
 * and with text for screen readers.
 *
 * Every value is escaped where it is printed. There is no form and no AJAX
 * action: the view only prints what the report reads.
 */
class Site_Status_View {

	/**
	 * Fact each hint is about, so that its row can be marked.
	 */
	const HINT_FACTS = array(
		'debug-in-production'       => 'wp_debug',
		'debug-display'             => 'wp_debug_display',
		'debug-log-public'          => 'wp_debug_log',
		'development-mode'          => 'development_mode',
		'script-debug'              => 'script_debug',
		'plain-permalinks'          => 'permalinks',
		'page-cache-dropin-missing' => 'page_cache',
		'page-cache-off'            => 'page_cache',
		'page-cache-development'    => 'page_cache',
		'object-cache'              => 'object_cache',
		'opcache'                   => 'opcache',
		'classic-theme'             => 'theme',
	);

	/**
	 * Report that provides facts and hints.
	 *
	 * @var Site_Status_Report
	 */
	private $report;

	/**
	 * Most important hint level per fact, filled by render().
	 *
	 * @var array<string, string>
	 */
	private $marks = array();

	/**
	 * Constructor.
	 *
	 * @param Site_Status_Report $report Report to render.
	 */
	public function __construct( Site_Status_Report $report ) {
		$this->report = $report;
	}

	/**
	 * Prints the report.
	 *
	 * @return void
	 */
	public function render() {
		$facts = $this->report->collect_facts();
		$hints = $this->report->build_hints( $facts );

		// Hints come sorted, warnings first: the first mark of a fact wins.
		$this->marks = array();
		foreach ( $hints as $hint ) {
			$fact = isset( self::HINT_FACTS[ $hint['id'] ] ) ? self::HINT_FACTS[ $hint['id'] ] : '';
			if ( '' !== $fact && ! isset( $this->marks[ $fact ] ) ) {
				$this->marks[ $fact ] = $hint['level'];
			}
		}

		echo '<div class="morbeus-devtools-site-status">';
		echo '<div class="morbeus-devtools-status-grid">';
		$this->render_summary( $hints, $facts['debug'] );
		$this->render_hints( $hints );

		echo '<section class="morbeus-devtools-card">';
		printf( '<h2 class="morbeus-devtools-card__title">%s</h2>', esc_html__( 'Versions and theme', 'morbeus-devtools' ) );
		$this->render_versions( $facts['versions'] );
		$this->render_theme( $facts['theme'] );
		echo '</section>';

		$this->render_group( __( 'Debugging', 'morbeus-devtools' ), $this->debug_rows( $facts['debug'] ) );
		$this->render_group( __( 'Permalinks and caching', 'morbeus-devtools' ), $this->caching_rows( $facts['caching'] ) );
		echo '</div>';

		echo '<p class="morbeus-devtools-meta">' . esc_html__( 'Caches outside WordPress, such as a server cache or a CDN, cannot be detected here.', 'morbeus-devtools' );
		if ( current_user_can( 'view_site_health_checks' ) ) {
			printf( ' <a href="%1$s">%2$s</a>', esc_url( admin_url( 'site-health.php' ) ), esc_html__( 'Open Site Health', 'morbeus-devtools' ) );
		}
		echo '</p></div>';
	}

	/**
	 * Prints the card with the gauge, the verdict and the environment.
	 *
	 * @param array<int, array{level: string}> $hints Hints.
	 * @param array<string, mixed>             $debug Debug facts.
	 * @return void
	 */
	private function render_summary( array $hints, array $debug ) {
		$score  = Site_Status_Report::score( $hints );
		$rating = UI::rate( $score );

		printf( '<section class="morbeus-devtools-card morbeus-devtools-score is-%s">', esc_attr( $rating ) );
		echo UI::gauge( $score ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in UI::gauge().
		echo '<div class="morbeus-devtools-score__text">';
		printf( '<h2 class="morbeus-devtools-score__rating">%s</h2>', esc_html( UI::rating_label( $rating ) ) );
		printf( '<p>%s</p>', esc_html( Site_Status_Report::counts_text( $hints ) ) );

		$mode = '' === $debug['development_mode'] ? __( 'Not set', 'morbeus-devtools' ) : $debug['development_mode'];
		echo '<dl class="morbeus-devtools-score__facts">';
		printf(
			'<div><dt>%1$s</dt><dd><code>%2$s</code></dd></div>',
			esc_html__( 'Environment type', 'morbeus-devtools' ),
			esc_html( $debug['environment'] )
		);
		printf(
			'<div class="%1$s"><dt>%2$s</dt><dd>%3$s%4$s</dd></div>',
			esc_attr( $this->mark_class( 'development_mode' ) ),
			esc_html__( 'Development mode', 'morbeus-devtools' ),
			esc_html( $mode ),
			$this->mark_text( 'development_mode' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in mark_text().
		);
		echo '</dl></div></section>';
	}

	/**
	 * Prints WordPress, PHP and database versions as three tiles.
	 *
	 * @param array<string, mixed> $versions Version facts.
	 * @return void
	 */
	private function render_versions( array $versions ) {
		$database = $versions['database'];
		$tiles    = array(
			array( 'WordPress', $versions['wordpress'] ),
			array( 'PHP', $versions['php'] ),
			array( '' === $database['type'] ? __( 'Database', 'morbeus-devtools' ) : $database['type'], $database['version'] ),
		);

		echo '<dl class="morbeus-devtools-version-tiles">';
		foreach ( $tiles as $tile ) {
			printf( '<div><dt>%1$s</dt><dd>%2$s</dd></div>', esc_html( $tile[0] ), esc_html( '' === $tile[1] ? '?' : $tile[1] ) );
		}
		echo '</dl>';
	}

	/**
	 * Prints the active theme as rows: name, kind, theme.json.
	 *
	 * @param array<string, mixed> $theme Theme facts.
	 * @return void
	 */
	private function render_theme( array $theme ) {
		$kind = $theme['is_block_theme'] ? __( 'Block theme', 'morbeus-devtools' ) : __( 'Classic theme', 'morbeus-devtools' );
		if ( '' !== $theme['parent_name'] ) {
			/* translators: %s: name and version of the parent theme. */
			$kind .= ', ' . sprintf( __( 'child of %s', 'morbeus-devtools' ), $this->name_and_version( $theme['parent_name'], $theme['parent_version'] ) );
		}
		if ( null === $theme['theme_json_version'] ) {
			$json = __( 'no theme.json', 'morbeus-devtools' );
		} else {
			/* translators: %s: version number of the theme.json schema, for example 3. */
			$json = sprintf( __( 'Version %s', 'morbeus-devtools' ), $theme['theme_json_version'] );
		}

		$this->render_rows(
			array(
				array( '', __( 'Theme', 'morbeus-devtools' ), $this->name_and_version( $theme['name'], $theme['version'] ), 'strong' ),
				array( 'theme', __( 'Type', 'morbeus-devtools' ), $kind, 'text' ),
				array( '', 'theme.json', $json, 'text' ),
			)
		);
	}

	/**
	 * Prints one group of flags as a card.
	 *
	 * @param string $title Group title.
	 * @param array  $rows  Rows, see render_rows().
	 * @return void
	 */
	private function render_group( $title, array $rows ) {
		echo '<section class="morbeus-devtools-card">';
		printf( '<h2 class="morbeus-devtools-card__title">%s</h2>', esc_html( $title ) );
		$this->render_rows( $rows );
		echo '</section>';
	}

	/**
	 * Prints label and value pairs, labels left and values right.
	 *
	 * @param array<int, array{0: string, 1: string, 2: string, 3: string}> $rows Fact key ("" for none), label, value
	 *                                                                         and kind ("on", "off", "code", "strong" or "text").
	 * @return void
	 */
	private function render_rows( array $rows ) {
		echo '<dl class="morbeus-devtools-rows">';
		foreach ( $rows as $row ) {
			list( $key, $label, $value, $kind ) = $row;

			if ( 'code' === $kind ) {
				$value = '<code>' . esc_html( $value ) . '</code>';
			} elseif ( 'on' === $kind || 'off' === $kind ) {
				$value = '<span class="morbeus-devtools-pill is-' . $kind . '">' . esc_html( $value ) . '</span>';
			} elseif ( 'strong' === $kind ) {
				$value = '<strong>' . esc_html( $value ) . '</strong>';
			} else {
				$value = esc_html( $value );
			}

			printf(
				'<div class="%1$s"><dt>%2$s</dt><dd>%3$s%4$s</dd></div>',
				esc_attr( '' === $key ? '' : $this->mark_class( $key ) ),
				esc_html( $label ),
				$value, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped just above.
				'' === $key ? '' : $this->mark_text( $key ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in mark_text().
			);
		}
		echo '</dl>';
	}

	/**
	 * Prints the card with the hints, or an empty state when there is none.
	 *
	 * @param array<int, array{id: string, level: string, message: string, link: string}> $hints Hints.
	 * @return void
	 */
	private function render_hints( array $hints ) {
		echo '<section class="morbeus-devtools-card morbeus-devtools-todo">';
		printf( '<h2 class="morbeus-devtools-card__title">%s</h2>', esc_html__( 'What to look at', 'morbeus-devtools' ) );

		if ( ! $hints ) {
			printf(
				'<p class="morbeus-devtools-empty-state is-good"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>%s</p>',
				esc_html__( 'Nothing to change: no risky or forgotten setting was found.', 'morbeus-devtools' )
			);
			echo '</section>';
			return;
		}

		$labels = array(
			Site_Status_Report::LEVEL_WARNING => array( 'dashicons-warning', __( 'Warning:', 'morbeus-devtools' ) ),
			Site_Status_Report::LEVEL_INFO    => array( 'dashicons-info-outline', __( 'Note:', 'morbeus-devtools' ) ),
		);

		echo '<ul class="morbeus-devtools-hints">';
		foreach ( $hints as $hint ) {
			list( $icon, $label ) = isset( $labels[ $hint['level'] ] ) ? $labels[ $hint['level'] ] : $labels[ Site_Status_Report::LEVEL_INFO ];

			printf(
				'<li class="is-%1$s"><span class="dashicons %2$s" aria-hidden="true"></span><span><span class="screen-reader-text">%3$s</span> %4$s',
				esc_attr( $hint['level'] ),
				esc_attr( $icon ),
				esc_html( $label ),
				esc_html( $hint['message'] )
			);
			if ( '' !== $hint['link'] ) {
				printf( ' <a href="%1$s">%2$s</a>', esc_url( $hint['link'] ), esc_html__( 'Change it', 'morbeus-devtools' ) );
			}
			echo '</span></li>';
		}
		echo '</ul></section>';
	}

	/**
	 * Rows of the debugging group.
	 *
	 * WP_DEBUG_LOG and WP_DEBUG_DISPLAY depend on WP_DEBUG, SCRIPT_DEBUG does not.
	 *
	 * @param array<string, mixed> $debug Debug facts.
	 * @return array<int, array{0: string, 1: string, 2: string, 3: string}>
	 */
	private function debug_rows( array $debug ) {
		$log = $this->flag( 'wp_debug_log', 'WP_DEBUG_LOG', 'off' !== $debug['wp_debug_log'] );
		if ( 'custom' === $debug['wp_debug_log'] ) {
			$log[2] = __( 'Custom file', 'morbeus-devtools' );
		}
		$display = $this->flag( 'wp_debug_display', 'WP_DEBUG_DISPLAY', $debug['wp_debug_display'] );

		return array(
			$this->flag( 'wp_debug', 'WP_DEBUG', $debug['wp_debug'] ),
			$debug['wp_debug'] ? $log : $this->without_debug( $log ),
			$debug['wp_debug'] ? $display : $this->without_debug( $display ),
			$this->flag( 'script_debug', 'SCRIPT_DEBUG', $debug['script_debug'] ),
		);
	}

	/**
	 * Row of a flag that depends on WP_DEBUG, while WP_DEBUG is off.
	 *
	 * The value is kept, because it applies as soon as WP_DEBUG is turned on,
	 * but the pill is light and gives the reason. The text does not claim "no
	 * effect": wp_die() reads WP_DEBUG_DISPLAY alone when it answers a JSON
	 * request after a fatal error.
	 *
	 * @param array{0: string, 1: string, 2: string, 3: string} $row Row, see render_rows().
	 * @return array{0: string, 1: string, 2: string, 3: string}
	 */
	private function without_debug( array $row ) {
		if ( 'on' === $row[3] ) {
			/* translators: %s: value of a debug constant, for example "On" or "Custom file". WP_DEBUG is a constant name: do not translate it. */
			$row[2] = sprintf( __( '%s (WP_DEBUG is off)', 'morbeus-devtools' ), $row[2] );
			$row[3] = 'off';
		}
		return $row;
	}

	/**
	 * Rows of the permalinks and caching group.
	 *
	 * @param array<string, mixed> $caching Caching facts.
	 * @return array<int, array{0: string, 1: string, 2: string, 3: string}>
	 */
	private function caching_rows( array $caching ) {
		if ( $caching['wp_cache'] && $caching['advanced_cache'] ) {
			$page_cache = array( __( 'Drop-in active', 'morbeus-devtools' ), 'on' );
		} elseif ( $caching['wp_cache'] || $caching['advanced_cache'] ) {
			$page_cache = array( __( 'Not loaded', 'morbeus-devtools' ), 'text' );
		} else {
			$page_cache = array( __( 'No drop-in', 'morbeus-devtools' ), 'off' );
		}

		if ( '' === $caching['permalink_structure'] ) {
			$permalinks = array( 'permalinks', __( 'Permalinks', 'morbeus-devtools' ), _x( 'Plain', 'permalink structure', 'morbeus-devtools' ), 'text' );
		} else {
			$permalinks = array( 'permalinks', __( 'Permalinks', 'morbeus-devtools' ), $caching['permalink_structure'], 'code' );
		}

		return array(
			$permalinks,
			array( 'object_cache', __( 'Persistent object cache', 'morbeus-devtools' ), $caching['object_cache'] ? __( 'Yes', 'morbeus-devtools' ) : __( 'No', 'morbeus-devtools' ), $caching['object_cache'] ? 'on' : 'off' ),
			array( 'page_cache', __( 'Page cache', 'morbeus-devtools' ), $page_cache[0], $page_cache[1] ),
			$this->flag( 'opcache', 'OPcache', $caching['opcache'] ),
		);
	}

	/**
	 * Row of an on/off flag.
	 *
	 * @param string $key   Fact key.
	 * @param string $label Label.
	 * @param bool   $value Value.
	 * @return array{0: string, 1: string, 2: string, 3: string}
	 */
	private function flag( $key, $label, $value ) {
		return $value
			? array( $key, $label, _x( 'On', 'setting state', 'morbeus-devtools' ), 'on' )
			: array( $key, $label, _x( 'Off', 'setting state', 'morbeus-devtools' ), 'off' );
	}

	/**
	 * CSS class that marks a fact named by a hint, or an empty string.
	 *
	 * @param string $key Fact key.
	 * @return string
	 */
	private function mark_class( $key ) {
		return isset( $this->marks[ $key ] ) ? 'is-' . $this->marks[ $key ] : '';
	}

	/**
	 * Text for screen readers that repeats the colour mark of a fact.
	 *
	 * @param string $key Fact key.
	 * @return string Escaped HTML, or an empty string.
	 */
	private function mark_text( $key ) {
		if ( ! isset( $this->marks[ $key ] ) ) {
			return '';
		}
		$text = Site_Status_Report::LEVEL_WARNING === $this->marks[ $key ]
			? __( '(see the warning in "What to look at")', 'morbeus-devtools' )
			: __( '(see the note in "What to look at")', 'morbeus-devtools' );
		return ' <span class="screen-reader-text">' . esc_html( $text ) . '</span>';
	}

	/**
	 * "Name 1.2", or the name alone when the version is empty.
	 *
	 * @param string $name    Name.
	 * @param string $version Version.
	 * @return string
	 */
	private function name_and_version( $name, $version ) {
		return trim( $name . ' ' . $version );
	}
}
