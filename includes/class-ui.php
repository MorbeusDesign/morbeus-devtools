<?php
/**
 * Small shared pieces of the admin interface.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools;

defined( 'ABSPATH' ) || exit;

/**
 * Ratings and the score gauge, shared by the dashboard widget and the
 * DevTools page so that both read the same way.
 */
final class UI {

	/**
	 * Ratings of a score, best first. NONE means there is no result yet.
	 */
	const GOOD = 'good';
	const FAIR = 'fair';
	const POOR = 'poor';
	const NONE = 'none';

	/**
	 * Rating of a score: good from 80, fair from 50, poor below.
	 *
	 * @param int|null $score Score from 0 to 100, or null when there is no result.
	 * @return string One of the rating constants.
	 */
	public static function rate( $score ) {
		if ( null === $score ) {
			return self::NONE;
		}
		if ( $score >= 80 ) {
			return self::GOOD;
		}
		return $score >= 50 ? self::FAIR : self::POOR;
	}

	/**
	 * Translated label of a rating, for a verdict.
	 *
	 * @param string $rating Rating.
	 * @return string
	 */
	public static function rating_label( $rating ) {
		switch ( $rating ) {
			case self::GOOD:
				return _x( 'Good', 'site status rating', 'morbeus-devtools' );
			case self::FAIR:
				return _x( 'Needs attention', 'site status rating', 'morbeus-devtools' );
			case self::POOR:
				return _x( 'Critical', 'site status rating', 'morbeus-devtools' );
			default:
				return __( 'No results yet', 'morbeus-devtools' );
		}
	}

	/**
	 * Half-circle gauge with the score written under it.
	 *
	 * The arc is decorative; the score is printed as text, with a label for
	 * screen readers. A null score draws the empty track and a dash.
	 *
	 * @param int|null $score Score from 0 to 100, or null.
	 * @return string HTML, escaped.
	 */
	public static function gauge( $score ) {
		$html  = '<div class="morbeus-devtools-gauge">';
		$html .= '<svg viewBox="0 0 120 66" aria-hidden="true" focusable="false">';
		// Half circle of length 100, so the dash length is the score itself.
		$html .= '<path class="morbeus-devtools-gauge__track" d="M10 60a50 50 0 0 1 100 0" pathLength="100"/>';
		if ( null !== $score && $score > 0 ) {
			$html .= sprintf( '<path class="morbeus-devtools-gauge__value" d="M10 60a50 50 0 0 1 100 0" pathLength="100" stroke-dasharray="%d 100"/>', (int) $score );
		}
		$html .= '</svg>';

		if ( null === $score ) {
			$html .= sprintf(
				'<p class="morbeus-devtools-gauge__score"><span aria-hidden="true">&ndash;</span><span class="screen-reader-text">%s</span></p>',
				esc_html__( 'No score yet', 'morbeus-devtools' )
			);
		} else {
			$html .= sprintf(
				'<p class="morbeus-devtools-gauge__score"><span class="screen-reader-text">%1$s </span>%2$s<span class="morbeus-devtools-gauge__max">/100</span></p>',
				esc_html__( 'Score:', 'morbeus-devtools' ),
				esc_html( number_format_i18n( (int) $score ) )
			);
		}

		return $html . '</div>';
	}

	/**
	 * Enqueues the styles shared by the widget and the page.
	 *
	 * @param string[] $deps Style dependencies.
	 * @return string Handle.
	 */
	public static function enqueue_common_style( array $deps = array() ) {
		$handle = 'morbeus-devtools-common';
		wp_enqueue_style(
			$handle,
			plugins_url( 'admin/common.css', __FILE__ ),
			$deps,
			MORBEUS_DEVTOOLS_VERSION . '-' . (string) filemtime( __DIR__ . '/admin/common.css' )
		);
		return $handle;
	}
}
