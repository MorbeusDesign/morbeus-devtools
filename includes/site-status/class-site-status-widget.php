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
 * Every value is escaped where it is printed. The widget has no form, no
 * configuration panel and no AJAX action: it only prints what it reads.
 */
class Site_Status_Widget {

	/**
	 * Report that provides facts and hints.
	 *
	 * @var Site_Status_Report
	 */
	private $report;

	/**
	 * Constructor.
	 *
	 * @param Site_Status_Report $report Report to render.
	 */
	public function __construct( Site_Status_Report $report ) {
		$this->report = $report;
	}

	/**
	 * Prints the widget body.
	 *
	 * @return void
	 */
	public function render() {
		$facts = $this->report->collect_facts();
		$hints = $this->report->build_hints( $facts );

		echo '<div class="morbeus-devtools-site-status">';
		$this->render_hints( $hints );
		$this->render_section( __( 'Theme', 'morbeus-devtools' ), $this->theme_rows( $facts['theme'] ) );
		$this->render_section( __( 'Versions', 'morbeus-devtools' ), $this->version_rows( $facts['versions'] ) );
		$this->render_section( __( 'Debugging', 'morbeus-devtools' ), $this->debug_rows( $facts['debug'] ) );
		$this->render_section( __( 'Permalinks and caching', 'morbeus-devtools' ), $this->caching_rows( $facts['caching'] ) );

		echo '<p class="morbeus-devtools-site-status__note">' . esc_html__( 'Caches outside WordPress, such as a server cache or a CDN, cannot be detected here.', 'morbeus-devtools' ) . '</p>';

		if ( current_user_can( 'view_site_health_checks' ) ) {
			printf(
				'<p class="morbeus-devtools-site-status__footer"><a href="%1$s">%2$s</a></p>',
				esc_url( admin_url( 'site-health.php' ) ),
				esc_html__( 'Open Site Health', 'morbeus-devtools' )
			);
		}
		echo '</div>';
	}

	/**
	 * Prints the list of hints, or a short "all good" line.
	 *
	 * @param array<int, array{id: string, level: string, message: string, link: string}> $hints Hints.
	 * @return void
	 */
	private function render_hints( array $hints ) {
		if ( ! $hints ) {
			printf(
				'<p class="morbeus-devtools-site-status__ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> %s</p>',
				esc_html__( 'No problems found.', 'morbeus-devtools' )
			);
			return;
		}

		$labels = array(
			Site_Status_Report::LEVEL_WARNING => array( 'dashicons-warning', __( 'Warning:', 'morbeus-devtools' ) ),
			Site_Status_Report::LEVEL_INFO    => array( 'dashicons-info-outline', __( 'Note:', 'morbeus-devtools' ) ),
		);

		echo '<ul class="morbeus-devtools-site-status__hints">';
		foreach ( $hints as $hint ) {
			list( $icon, $label ) = $labels[ $hint['level'] ];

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
	 * Prints one section as a two-column table.
	 *
	 * Labels and values are plain text; a value wrapped in a one-item array
	 * is printed as code.
	 *
	 * @param string                                           $title Section title.
	 * @param array<int, array{0: string, 1: string|string[]}> $rows Label and value pairs.
	 * @return void
	 */
	private function render_section( $title, array $rows ) {
		printf( '<h3>%s</h3>', esc_html( $title ) );
		echo '<table class="morbeus-devtools-site-status__table"><tbody>';
		foreach ( $rows as $row ) {
			list( $label, $value ) = $row;
			$value                 = is_array( $value ) ? '<code>' . esc_html( (string) reset( $value ) ) . '</code>' : esc_html( $value );
			printf( '<tr><th scope="row">%1$s</th><td>%2$s</td></tr>', esc_html( $label ), $value ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped just above.
		}
		echo '</tbody></table>';
	}

	/**
	 * Rows of the theme section.
	 *
	 * @param array<string, mixed> $theme Theme facts.
	 * @return array<int, array{0: string, 1: string|string[]}>
	 */
	private function theme_rows( array $theme ) {
		$rows = array(
			array( __( 'Active theme', 'morbeus-devtools' ), $this->name_and_version( $theme['name'], $theme['version'] ) ),
		);
		if ( '' !== $theme['parent_name'] ) {
			$rows[] = array( __( 'Parent theme', 'morbeus-devtools' ), $this->name_and_version( $theme['parent_name'], $theme['parent_version'] ) );
		}
		$rows[] = array( __( 'Type', 'morbeus-devtools' ), $theme['is_block_theme'] ? __( 'Block theme', 'morbeus-devtools' ) : __( 'Classic theme', 'morbeus-devtools' ) );

		if ( null === $theme['theme_json_version'] ) {
			$theme_json = _x( 'None', 'no theme.json file', 'morbeus-devtools' );
		} else {
			/* translators: %s: version number of the theme.json schema, for example 3. */
			$theme_json = sprintf( __( 'Version %s', 'morbeus-devtools' ), $theme['theme_json_version'] );
		}
		$rows[] = array( 'theme.json', $theme_json );

		return $rows;
	}

	/**
	 * Rows of the versions section.
	 *
	 * @param array<string, mixed> $versions Version facts.
	 * @return array<int, array{0: string, 1: string|string[]}>
	 */
	private function version_rows( array $versions ) {
		$database = trim( $versions['database']['type'] . ' ' . $versions['database']['version'] );

		return array(
			array( 'WordPress', $versions['wordpress'] ),
			array( 'PHP', $versions['php'] ),
			array( __( 'Database', 'morbeus-devtools' ), $database ),
		);
	}

	/**
	 * Rows of the debugging section.
	 *
	 * @param array<string, mixed> $debug Debug facts.
	 * @return array<int, array{0: string, 1: string|string[]}>
	 */
	private function debug_rows( array $debug ) {
		if ( 'default' === $debug['wp_debug_log'] ) {
			/* translators: %s: file name relative to the WordPress folder, wp-content/debug.log. */
			$log = sprintf( __( 'On, %s', 'morbeus-devtools' ), 'wp-content/debug.log' );
		} elseif ( 'custom' === $debug['wp_debug_log'] ) {
			$log = __( 'On, custom file', 'morbeus-devtools' );
		} else {
			$log = _x( 'Off', 'setting state', 'morbeus-devtools' );
		}

		return array(
			array( 'WP_DEBUG', $this->on_off( $debug['wp_debug'] ) ),
			array( 'WP_DEBUG_LOG', $log ),
			array( 'WP_DEBUG_DISPLAY', $this->on_off( $debug['wp_debug_display'] ) ),
			array( 'SCRIPT_DEBUG', $this->on_off( $debug['script_debug'] ) ),
			array( __( 'Environment type', 'morbeus-devtools' ), array( $debug['environment'] ) ),
			array( __( 'Development mode', 'morbeus-devtools' ), '' === $debug['development_mode'] ? __( 'Not set', 'morbeus-devtools' ) : array( $debug['development_mode'] ) ),
		);
	}

	/**
	 * Rows of the permalinks and caching section.
	 *
	 * @param array<string, mixed> $caching Caching facts.
	 * @return array<int, array{0: string, 1: string|string[]}>
	 */
	private function caching_rows( array $caching ) {
		if ( $caching['wp_cache'] && $caching['advanced_cache'] ) {
			$page_cache = __( 'Drop-in active (advanced-cache.php)', 'morbeus-devtools' );
		} elseif ( $caching['wp_cache'] || $caching['advanced_cache'] ) {
			$page_cache = __( 'Not loaded, see the warning above', 'morbeus-devtools' );
		} else {
			$page_cache = __( 'No drop-in', 'morbeus-devtools' );
		}

		return array(
			array( __( 'Permalinks', 'morbeus-devtools' ), '' === $caching['permalink_structure'] ? _x( 'Plain', 'permalink structure', 'morbeus-devtools' ) : array( $caching['permalink_structure'] ) ),
			array( __( 'Persistent object cache', 'morbeus-devtools' ), $caching['object_cache'] ? __( 'Yes', 'morbeus-devtools' ) : __( 'No', 'morbeus-devtools' ) ),
			array( __( 'Page cache', 'morbeus-devtools' ), $page_cache ),
			array( 'OPcache', $this->on_off( $caching['opcache'] ) ),
		);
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

	/**
	 * Translated On/Off.
	 *
	 * @param bool $value Value.
	 * @return string
	 */
	private function on_off( $value ) {
		return $value ? _x( 'On', 'setting state', 'morbeus-devtools' ) : _x( 'Off', 'setting state', 'morbeus-devtools' );
	}
}
