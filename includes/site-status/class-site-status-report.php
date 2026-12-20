<?php
/**
 * Site status report: collects facts and turns them into hints.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Site_Status;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the technical state of the site and derives hints from it.
 *
 * The work is split in two steps so that it can be tested:
 * collect_facts() only reads constants, options and the active theme, and
 * build_hints() is a pure function of those facts.
 *
 * Read-only: nothing here writes options, transients or files, and nothing
 * makes an HTTP request. Facts never contain absolute paths, database
 * credentials or host names: a custom debug log path is reported as
 * "custom", drop-ins only by their file name.
 */
class Site_Status_Report {

	/**
	 * Hint levels, most important first.
	 */
	const LEVEL_WARNING = 'warning';
	const LEVEL_INFO    = 'info';

	/**
	 * Default points a hint takes off the score of 100, by level. The
	 * DevTools settings can change them: see score().
	 */
	const PENALTY = array(
		self::LEVEL_WARNING => 25,
		self::LEVEL_INFO    => 5,
	);

	/**
	 * Ratings returned by rate().
	 */
	const RATING_GOOD = 'good';
	const RATING_FAIR = 'fair';
	const RATING_POOR = 'poor';

	/**
	 * Collects the facts shown in the report.
	 *
	 * @return array<string, array<string, mixed>> Facts grouped by section.
	 */
	public function collect_facts() {
		return array(
			'theme'    => $this->collect_theme(),
			'versions' => $this->collect_versions(),
			'debug'    => $this->collect_debug(),
			'caching'  => $this->collect_caching(),
		);
	}

	/**
	 * Active theme: name, version, kind and theme.json version.
	 *
	 * @return array<string, mixed>
	 */
	private function collect_theme() {
		$theme  = wp_get_theme();
		$parent = $theme->parent();

		$facts = array(
			'name'               => (string) $theme->get( 'Name' ),
			'version'            => (string) $theme->get( 'Version' ),
			'is_block_theme'     => (bool) $theme->is_block_theme(),
			'parent_name'        => $parent ? (string) $parent->get( 'Name' ) : '',
			'parent_version'     => $parent ? (string) $parent->get( 'Version' ) : '',
			'theme_json_version' => null,
		);

		// The child's theme.json wins, as in WP_Theme_JSON_Resolver. The file
		// is decoded as data, never executed; json_decode() is used instead
		// of wp_json_file_decode(), whose notice on invalid JSON would print
		// the absolute path of the file.
		foreach ( array_filter( array( $theme, $parent ) ) as $candidate ) {
			$file = $candidate->get_stylesheet_directory() . '/theme.json';
			if ( ! is_file( $file ) || ! is_readable( $file ) ) {
				continue;
			}
			$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local theme file.
			if ( is_array( $data ) && isset( $data['version'] ) && is_scalar( $data['version'] ) ) {
				$facts['theme_json_version'] = (string) $data['version'];
			}
			break;
		}

		return $facts;
	}

	/**
	 * WordPress, PHP and database versions.
	 *
	 * @return array<string, mixed>
	 */
	private function collect_versions() {
		return array(
			'wordpress' => (string) get_bloginfo( 'version' ),
			'php'       => PHP_VERSION,
			'database'  => $this->describe_database(),
		);
	}

	/**
	 * Database product and version, without host, name or user.
	 *
	 * @return array{type: string, version: string}
	 */
	private function describe_database() {
		global $wpdb;

		// The SQLite Database Integration plugin defines DB_ENGINE and
		// emulates a MySQL server version: report SQLite itself.
		if ( defined( 'DB_ENGINE' ) && 'sqlite' === DB_ENGINE ) {
			$version = class_exists( 'SQLite3' ) ? \SQLite3::version() : array();
			return array(
				'type'    => 'SQLite',
				'version' => isset( $version['versionString'] ) ? (string) $version['versionString'] : '',
			);
		}

		$info = ( $wpdb && method_exists( $wpdb, 'db_server_info' ) ) ? (string) $wpdb->db_server_info() : '';

		// MariaDB reports for example "5.5.5-10.6.12-MariaDB-log".
		if ( preg_match( '/(\d+\.\d+(?:\.\d+)?)-MariaDB/i', $info, $match ) ) {
			return array(
				'type'    => 'MariaDB',
				'version' => $match[1],
			);
		}

		return array(
			'type'    => 'MySQL',
			'version' => preg_match( '/^\d+(?:\.\d+)*/', $info, $match ) ? $match[0] : '',
		);
	}

	/**
	 * Debug constants, environment type and development mode.
	 *
	 * @return array<string, mixed>
	 */
	private function collect_debug() {
		$debug = defined( 'WP_DEBUG' ) && WP_DEBUG;

		$log = defined( 'WP_DEBUG_LOG' ) ? self::classify_debug_log( WP_DEBUG_LOG ) : 'off';

		return array(
			'wp_debug'         => $debug,
			'wp_debug_log'     => $log,
			'wp_debug_display' => ! defined( 'WP_DEBUG_DISPLAY' ) || false !== WP_DEBUG_DISPLAY,
			'script_debug'     => defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG,
			'environment'      => wp_get_environment_type(),
			'development_mode' => wp_get_development_mode(),
		);
	}

	/**
	 * Tells how WP_DEBUG_LOG is set, without revealing a custom path.
	 *
	 * Same reading as wp_debug_mode(): true, "true" or "1" means the default
	 * file in wp-content; any other string that is not empty or "0" is a
	 * custom path; everything else turns logging off.
	 *
	 * @param mixed $value Value of WP_DEBUG_LOG.
	 * @return string "off", "default" or "custom".
	 */
	public static function classify_debug_log( $value ) {
		if ( is_scalar( $value ) && in_array( strtolower( (string) $value ), array( 'true', '1' ), true ) ) {
			return 'default';
		}
		return ( is_string( $value ) && '' !== $value && '0' !== $value ) ? 'custom' : 'off';
	}

	/**
	 * Permalinks, object cache, page cache drop-in and OPcache.
	 *
	 * @return array<string, mixed>
	 */
	private function collect_caching() {
		return array(
			'permalink_structure' => (string) get_option( 'permalink_structure' ),
			'object_cache'        => (bool) wp_using_ext_object_cache(),
			'wp_cache'            => defined( 'WP_CACHE' ) && WP_CACHE,
			'advanced_cache'      => file_exists( WP_CONTENT_DIR . '/advanced-cache.php' ),
			'opcache'             => extension_loaded( 'Zend OPcache' ) && filter_var( ini_get( 'opcache.enable' ), FILTER_VALIDATE_BOOLEAN ),
		);
	}

	/**
	 * Derives hints from the facts.
	 *
	 * Each hint has a level, a message and optionally a link to the admin
	 * screen that fixes it. Warnings come first.
	 *
	 * @param array<string, array<string, mixed>> $facts Facts from collect_facts().
	 * @return array<int, array{id: string, level: string, message: string, link: string}>
	 */
	public function build_hints( array $facts ) {
		$theme      = $facts['theme'];
		$debug      = $facts['debug'];
		$caching    = $facts['caching'];
		$production = 'production' === $debug['environment'];
		$hints      = array();

		if ( $production && $debug['wp_debug'] ) {
			$hints[] = $this->hint( 'debug-in-production', self::LEVEL_WARNING, __( 'WP_DEBUG is on in a production environment.', 'morbeus-devtools' ) );
		}

		if ( $production && $debug['wp_debug'] && $debug['wp_debug_display'] ) {
			$hints[] = $this->hint( 'debug-display', self::LEVEL_WARNING, __( 'PHP errors and notices are shown to visitors: set WP_DEBUG_DISPLAY to false.', 'morbeus-devtools' ) );
		}

		if ( $debug['wp_debug'] && 'default' === $debug['wp_debug_log'] ) {
			$hints[] = $this->hint(
				'debug-log-public',
				$production ? self::LEVEL_WARNING : self::LEVEL_INFO,
				__( 'The debug log is written to wp-content/debug.log, which visitors may be able to open. Set WP_DEBUG_LOG to a path outside the web root.', 'morbeus-devtools' )
			);
		}

		if ( $production && '' !== $debug['development_mode'] ) {
			$hints[] = $this->hint( 'development-mode', self::LEVEL_WARNING, __( 'WP_DEVELOPMENT_MODE is set in a production environment, which turns off some caches.', 'morbeus-devtools' ) );
		}

		if ( $production && $debug['script_debug'] ) {
			$hints[] = $this->hint( 'script-debug', self::LEVEL_WARNING, __( 'SCRIPT_DEBUG is on in a production environment: unminified scripts and styles are loaded.', 'morbeus-devtools' ) );
		}

		if ( '' === $caching['permalink_structure'] ) {
			$hints[] = $this->hint(
				'plain-permalinks',
				self::LEVEL_WARNING,
				__( 'Plain permalinks are in use. Choose a structure for readable URLs.', 'morbeus-devtools' ),
				admin_url( 'options-permalink.php' )
			);
		}

		if ( $caching['wp_cache'] && ! $caching['advanced_cache'] ) {
			$hints[] = $this->hint( 'page-cache-dropin-missing', self::LEVEL_WARNING, __( 'WP_CACHE is on, but the advanced-cache.php drop-in is missing.', 'morbeus-devtools' ) );
		} elseif ( ! $caching['wp_cache'] && $caching['advanced_cache'] ) {
			$hints[] = $this->hint( 'page-cache-off', self::LEVEL_WARNING, __( 'The advanced-cache.php drop-in is present, but WP_CACHE is off, so WordPress does not load it.', 'morbeus-devtools' ) );
		} elseif ( $caching['wp_cache'] && ! $production ) {
			$hints[] = $this->hint( 'page-cache-development', self::LEVEL_INFO, __( 'A page cache is active outside production: clear it after changing templates or styles.', 'morbeus-devtools' ) );
		}

		if ( $production && ! $caching['object_cache'] ) {
			$hints[] = $this->hint( 'object-cache', self::LEVEL_INFO, __( 'No persistent object cache. Small sites do fine without one; busy sites benefit from Redis or Memcached.', 'morbeus-devtools' ) );
		}

		if ( $production && ! $caching['opcache'] ) {
			$hints[] = $this->hint( 'opcache', self::LEVEL_INFO, __( 'PHP OPcache is off: PHP files are compiled on every request.', 'morbeus-devtools' ) );
		}

		if ( ! $theme['is_block_theme'] ) {
			$hints[] = $this->hint( 'classic-theme', self::LEVEL_INFO, __( 'The active theme is a classic theme: the Lint module needs a block theme.', 'morbeus-devtools' ) );
		}

		// Stable sort: warnings first, the order above within each level.
		$order = array(
			self::LEVEL_WARNING => 0,
			self::LEVEL_INFO    => 1,
		);
		$keys  = array_keys( $hints );
		array_multisort( array_map( fn( $h ) => $order[ $h['level'] ], $hints ), SORT_ASC, $keys, SORT_ASC, $hints );

		return $hints;
	}

	/**
	 * Builds one hint.
	 *
	 * @param string $id      Stable id, for tests and styling.
	 * @param string $level   One of the LEVEL_* constants.
	 * @param string $message Translated message.
	 * @param string $link    Optional admin URL that fixes the problem.
	 * @return array{id: string, level: string, message: string, link: string}
	 */
	private function hint( $id, $level, $message, $link = '' ) {
		return array(
			'id'      => $id,
			'level'   => $level,
			'message' => $message,
			'link'    => $link,
		);
	}

	/**
	 * Turns hints into a score from 0 to 100.
	 *
	 * By default each warning takes 25 points and each note 5, so one
	 * warning is enough to leave the "good" range while a few notes are not.
	 * Both numbers can be changed in the DevTools settings. The score is a
	 * reading aid, not a measurement: the hints stay the source of truth.
	 *
	 * @param array<int, array{level: string}> $hints Hints from build_hints().
	 * @return int
	 */
	public static function score( array $hints ) {
		$penalty = array(
			self::LEVEL_WARNING => (int) \Morbeus_DevTools\Options::get( 'weight_major' ),
			self::LEVEL_INFO    => (int) \Morbeus_DevTools\Options::get( 'weight_minor' ),
		);
		$score   = 100;
		foreach ( $hints as $hint ) {
			$score -= isset( $penalty[ $hint['level'] ] ) ? $penalty[ $hint['level'] ] : 0;
		}
		return max( 0, $score );
	}

	/**
	 * Rating of a score: good from 80, fair from 50, poor below.
	 *
	 * @param int $score Score from score().
	 * @return string One of the RATING_* constants.
	 */
	public static function rate( $score ) {
		if ( $score >= 80 ) {
			return self::RATING_GOOD;
		}
		return $score >= 50 ? self::RATING_FAIR : self::RATING_POOR;
	}

	/**
	 * Number of hints of each level.
	 *
	 * @param array<int, array{level: string}> $hints Hints.
	 * @return array<string, int> Level => count, every level present.
	 */
	public static function count_levels( array $hints ) {
		$counts = array_fill_keys( array_keys( self::PENALTY ), 0 );
		foreach ( $hints as $hint ) {
			if ( isset( $counts[ $hint['level'] ] ) ) {
				++$counts[ $hint['level'] ];
			}
		}
		return $counts;
	}

	/**
	 * "1 warning, 2 notes", only the levels that occur, or "No problems found".
	 *
	 * @param array<int, array{level: string}> $hints Hints.
	 * @return string
	 */
	public static function counts_text( array $hints ) {
		$counts = self::count_levels( $hints );
		$parts  = array();
		if ( $counts[ self::LEVEL_WARNING ] ) {
			/* translators: %d: number of warnings. */
			$parts[] = sprintf( _n( '%d warning', '%d warnings', $counts[ self::LEVEL_WARNING ], 'morbeus-devtools' ), $counts[ self::LEVEL_WARNING ] );
		}
		if ( $counts[ self::LEVEL_INFO ] ) {
			/* translators: %d: number of notes. */
			$parts[] = sprintf( _n( '%d note', '%d notes', $counts[ self::LEVEL_INFO ], 'morbeus-devtools' ), $counts[ self::LEVEL_INFO ] );
		}
		return $parts ? implode( ', ', $parts ) : __( 'No problems found', 'morbeus-devtools' );
	}
}
