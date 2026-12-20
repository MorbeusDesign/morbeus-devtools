<?php
/**
 * Site status dashboard widget markup.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Site_Status;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the facts and hints of a Site_Status_Report.
 *
 * Layout, top to bottom: a gauge with the score and a one-line verdict,
 * three version tiles, the active theme, a two-column grid with the
 * debugging and caching flags, the hints and the Site Health link. The
 * gauge is decorative: the score and the verdict are printed as text.
 *
 * Every value is escaped where it is printed. The widget has no form, no
 * configuration panel and no AJAX action: it only prints what it reads.
 */
class Site_Status_Widget {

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
	 * URL of the DevTools page, linked from the footer; empty for no link.
	 *
	 * @var string
	 */
	private $page_url;

	/**
	 * Constructor.
	 *
	 * @param Site_Status_Report $report   Report to render.
	 * @param string             $page_url URL of the DevTools page, or an empty string.
	 */
	public function __construct( Site_Status_Report $report, $page_url = '' ) {
		$this->report   = $report;
		$this->page_url = (string) $page_url;
	}

	/**
	 * Prints the widget body.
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
		$this->render_summary( $hints, $facts['debug'] );
		$this->render_versions( $facts['versions'] );
		$this->render_theme( $facts['theme'] );

		echo '<div class="morbeus-devtools-site-status__groups">';
		$this->render_group( __( 'Debugging', 'morbeus-devtools' ), $this->debug_rows( $facts['debug'] ) );
		$this->render_group( __( 'Permalinks and caching', 'morbeus-devtools' ), $this->caching_rows( $facts['caching'] ) );
		echo '</div>';

		$this->render_hints( $hints );

		echo '<div class="morbeus-devtools-site-status__footer">';
		echo '<p class="morbeus-devtools-site-status__note">' . esc_html__( 'Caches outside WordPress, such as a server cache or a CDN, cannot be detected here.', 'morbeus-devtools' ) . '</p>';
		$links = array();
		if ( '' !== $this->page_url ) {
			$links[] = sprintf( '<a href="%1$s">%2$s</a>', esc_url( $this->page_url ), esc_html__( 'Open DevTools', 'morbeus-devtools' ) );
		}
		if ( current_user_can( 'view_site_health_checks' ) ) {
			$links[] = sprintf( '<a href="%1$s">%2$s</a>', esc_url( admin_url( 'site-health.php' ) ), esc_html__( 'Open Site Health', 'morbeus-devtools' ) );
		}
		if ( $links ) {
			echo '<p class="morbeus-devtools-site-status__links">' . implode( ' <span aria-hidden="true">&middot;</span> ', $links ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped when built.
		}
		echo '</div></div>';
	}

	/**
	 * Prints the gauge, the verdict and the environment.
	 *
	 * @param array<int, array{level: string}> $hints Hints.
	 * @param array<string, mixed>             $debug Debug facts.
	 * @return void
	 */
	private function render_summary( array $hints, array $debug ) {
		$score  = Site_Status_Report::score( $hints );
		$rating = Site_Status_Report::rate( $score );

		$ratings = array(
			Site_Status_Report::RATING_GOOD => _x( 'Good', 'site status rating', 'morbeus-devtools' ),
			Site_Status_Report::RATING_FAIR => _x( 'Needs attention', 'site status rating', 'morbeus-devtools' ),
			Site_Status_Report::RATING_POOR => _x( 'Critical', 'site status rating', 'morbeus-devtools' ),
		);

		$levels   = array_count_values( wp_list_pluck( $hints, 'level' ) );
		$warnings = isset( $levels[ Site_Status_Report::LEVEL_WARNING ] ) ? $levels[ Site_Status_Report::LEVEL_WARNING ] : 0;
		$notes    = isset( $levels[ Site_Status_Report::LEVEL_INFO ] ) ? $levels[ Site_Status_Report::LEVEL_INFO ] : 0;

		// Only the levels that occur: "1 note", not "0 warnings, 1 note".
		$parts = array();
		if ( $warnings ) {
			/* translators: %d: number of warnings. */
			$parts[] = sprintf( _n( '%d warning', '%d warnings', $warnings, 'morbeus-devtools' ), $warnings );
		}
		if ( $notes ) {
			/* translators: %d: number of notes. */
			$parts[] = sprintf( _n( '%d note', '%d notes', $notes, 'morbeus-devtools' ), $notes );
		}
		$counts = $parts ? implode( ', ', $parts ) : __( 'No problems found.', 'morbeus-devtools' );

		printf( '<div class="morbeus-devtools-site-status__summary is-%s">', esc_attr( $rating ) );

		// Half circle of length 100, so the dash length is the score itself.
		echo '<div class="morbeus-devtools-site-status__gauge">';
		echo '<svg viewBox="0 0 120 66" aria-hidden="true" focusable="false">';
		echo '<path class="morbeus-devtools-site-status__track" d="M10 60a50 50 0 0 1 100 0" pathLength="100"/>';
		if ( $score > 0 ) {
			printf( '<path class="morbeus-devtools-site-status__value" d="M10 60a50 50 0 0 1 100 0" pathLength="100" stroke-dasharray="%d 100"/>', (int) $score );
		}
		echo '</svg>';
		printf(
			'<p class="morbeus-devtools-site-status__score"><span class="screen-reader-text">%1$s </span>%2$s<span class="morbeus-devtools-site-status__max">/100</span></p>',
			esc_html__( 'Score:', 'morbeus-devtools' ),
			esc_html( number_format_i18n( $score ) )
		);
		echo '</div>';

		echo '<div class="morbeus-devtools-site-status__verdict">';
		printf( '<p class="morbeus-devtools-site-status__rating">%s</p>', esc_html( $ratings[ $rating ] ) );
		printf( '<p>%s</p>', esc_html( $counts ) );

		$mode = '' === $debug['development_mode'] ? __( 'Not set', 'morbeus-devtools' ) : $debug['development_mode'];
		printf(
			'<p class="morbeus-devtools-site-status__env">%1$s <code>%2$s</code> &middot; %3$s <span class="%4$s">%5$s</span>%6$s</p>',
			esc_html__( 'Environment type', 'morbeus-devtools' ),
			esc_html( $debug['environment'] ),
			esc_html__( 'Development mode', 'morbeus-devtools' ),
			esc_attr( $this->mark_class( 'development_mode' ) ),
			esc_html( $mode ),
			$this->mark_text( 'development_mode' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in mark_text().
		);
		echo '</div></div>';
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

		printf( '<h3 class="screen-reader-text">%s</h3>', esc_html__( 'Versions', 'morbeus-devtools' ) );
		echo '<dl class="morbeus-devtools-site-status__tiles">';
		foreach ( $tiles as $tile ) {
			printf( '<div><dt>%1$s</dt><dd>%2$s</dd></div>', esc_html( $tile[0] ), esc_html( '' === $tile[1] ? '?' : $tile[1] ) );
		}
		echo '</dl>';
	}

	/**
	 * Prints the active theme on one line.
	 *
	 * @param array<string, mixed> $theme Theme facts.
	 * @return void
	 */
	private function render_theme( array $theme ) {
		$parts = array(
			$theme['is_block_theme'] ? __( 'Block theme', 'morbeus-devtools' ) : __( 'Classic theme', 'morbeus-devtools' ),
		);
		if ( '' !== $theme['parent_name'] ) {
			/* translators: %s: name and version of the parent theme. */
			$parts[] = sprintf( __( 'child of %s', 'morbeus-devtools' ), $this->name_and_version( $theme['parent_name'], $theme['parent_version'] ) );
		}
		if ( null === $theme['theme_json_version'] ) {
			$parts[] = __( 'no theme.json', 'morbeus-devtools' );
		} else {
			/* translators: %s: version number of the theme.json schema, for example 3. */
			$parts[] = sprintf( __( 'theme.json version %s', 'morbeus-devtools' ), $theme['theme_json_version'] );
		}

		printf(
			'<p class="morbeus-devtools-site-status__theme"><span class="morbeus-devtools-site-status__label">%1$s</span> <strong>%2$s</strong> <span class="morbeus-devtools-site-status__meta %3$s">%4$s%5$s</span></p>',
			esc_html__( 'Theme', 'morbeus-devtools' ),
			esc_html( $this->name_and_version( $theme['name'], $theme['version'] ) ),
			esc_attr( $this->mark_class( 'theme' ) ),
			esc_html( implode( ' · ', $parts ) ),
			$this->mark_text( 'theme' ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in mark_text().
		);
	}

	/**
	 * Prints one group of flags as a list of label and value pairs.
	 *
	 * @param string                                                        $title Group title.
	 * @param array<int, array{0: string, 1: string, 2: string, 3: string}> $rows Fact key, label, value and kind
	 *                                                                         ("on", "off", "code" or "text").
	 * @return void
	 */
	private function render_group( $title, array $rows ) {
		echo '<section class="morbeus-devtools-site-status__group">';
		printf( '<h3>%s</h3>', esc_html( $title ) );
		echo '<dl>';
		foreach ( $rows as $row ) {
			list( $key, $label, $value, $kind ) = $row;

			if ( 'code' === $kind ) {
				$value = '<code>' . esc_html( $value ) . '</code>';
			} elseif ( 'on' === $kind || 'off' === $kind ) {
				$value = '<span class="morbeus-devtools-site-status__pill is-' . $kind . '">' . esc_html( $value ) . '</span>';
			} else {
				$value = esc_html( $value );
			}

			printf(
				'<div class="%1$s"><dt>%2$s</dt><dd>%3$s%4$s</dd></div>',
				esc_attr( $this->mark_class( $key ) ),
				esc_html( $label ),
				$value, // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped just above.
				$this->mark_text( $key ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in mark_text().
			);
		}
		echo '</dl></section>';
	}

	/**
	 * Prints the list of hints. Nothing when there is none: the summary
	 * already says so.
	 *
	 * @param array<int, array{id: string, level: string, message: string, link: string}> $hints Hints.
	 * @return void
	 */
	private function render_hints( array $hints ) {
		if ( ! $hints ) {
			return;
		}

		$labels = array(
			Site_Status_Report::LEVEL_WARNING => array( 'dashicons-warning', __( 'Warning:', 'morbeus-devtools' ) ),
			Site_Status_Report::LEVEL_INFO    => array( 'dashicons-info-outline', __( 'Note:', 'morbeus-devtools' ) ),
		);

		printf( '<h3 class="screen-reader-text">%s</h3>', esc_html__( 'Hints', 'morbeus-devtools' ) );
		echo '<ul class="morbeus-devtools-site-status__hints">';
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
		echo '</ul>';
	}

	/**
	 * Rows of the debugging group.
	 *
	 * @param array<string, mixed> $debug Debug facts.
	 * @return array<int, array{0: string, 1: string, 2: string, 3: string}>
	 */
	private function debug_rows( array $debug ) {
		if ( 'default' === $debug['wp_debug_log'] ) {
			$log = $this->flag( 'wp_debug_log', 'WP_DEBUG_LOG', true );
		} elseif ( 'custom' === $debug['wp_debug_log'] ) {
			$log = array( 'wp_debug_log', 'WP_DEBUG_LOG', __( 'Custom file', 'morbeus-devtools' ), 'on' );
		} else {
			$log = $this->flag( 'wp_debug_log', 'WP_DEBUG_LOG', false );
		}

		return array(
			$this->flag( 'wp_debug', 'WP_DEBUG', $debug['wp_debug'] ),
			$log,
			$this->flag( 'wp_debug_display', 'WP_DEBUG_DISPLAY', $debug['wp_debug_display'] ),
			$this->flag( 'script_debug', 'SCRIPT_DEBUG', $debug['script_debug'] ),
		);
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
			? __( '(see the warning below)', 'morbeus-devtools' )
			: __( '(see the note below)', 'morbeus-devtools' );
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
