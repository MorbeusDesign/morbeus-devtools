<?php
/**
 * Pre-launch / post-migration checks.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Pre_Launch;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the checks of the "Pre-launch check" tab.
 *
 * Each check returns a status (good, warning, critical or info: green,
 * yellow, red or grey), a label and a message. The work is split as in the
 * Site status report: run() reads the site, and the evaluate_* methods are
 * pure functions of what it read, so that every outcome can be tested.
 *
 * Read-only: nothing is written. Two loopback GET requests are made, to
 * robots.txt and to the sitemap index, without cookies, as a crawler sees
 * them. Messages never contain absolute paths, key or salt values, or the
 * error text of a failed request (which may name hosts or paths).
 */
class Pre_Launch_Checks {

	/**
	 * Check statuses.
	 */
	const GOOD     = 'good';
	const WARNING  = 'warning';
	const CRITICAL = 'critical';
	const INFO     = 'info';

	/**
	 * The eight authentication keys and salts of wp-config.php.
	 */
	const KEYS = array( 'AUTH_KEY', 'SECURE_AUTH_KEY', 'LOGGED_IN_KEY', 'NONCE_KEY', 'AUTH_SALT', 'SECURE_AUTH_SALT', 'LOGGED_IN_SALT', 'NONCE_SALT' );

	/**
	 * Shortest acceptable key or salt. The generator at
	 * api.wordpress.org/secret-key/ produces 64 characters.
	 */
	const KEY_MIN_LENGTH = 64;

	/**
	 * End of security support of each PHP branch, from php.net
	 * (supported-versions.php and eol.php, checked on 2026-12-20).
	 * Branches newer than the last one are treated as supported.
	 */
	const PHP_EOL = array(
		'7.4' => '2022-11-28',
		'8.0' => '2023-11-26',
		'8.1' => '2025-12-31',
		'8.2' => '2026-12-31',
		'8.3' => '2027-12-31',
		'8.4' => '2028-12-31',
		'8.5' => '2029-12-31',
		'8.6' => '2030-12-31',
	);

	/**
	 * Days before the end of PHP support from which a warning is shown.
	 */
	const PHP_EOL_NOTICE_DAYS = 90;

	/**
	 * Seconds a loopback request may take.
	 */
	const LOOPBACK_TIMEOUT = 5;

	/**
	 * Default thresholds; see the morbeus_devtools_pre_launch_thresholds filter.
	 */
	const THRESHOLDS = array(
		'memory_limit'       => '256M',
		'max_execution_time' => 30,
		'upload_max_size'    => '16M',
	);

	/**
	 * Runs every check.
	 *
	 * @return array<string, array{label: string, checks: array[]}> Groups keyed by id.
	 */
	public function run() {
		$production = 'production' === wp_get_environment_type();
		$thresholds = $this->thresholds();

		$groups = array(
			'search' => array(
				'label'  => __( 'Search engines', 'morbeus-devtools' ),
				'checks' => array(
					self::evaluate_search_visibility( (bool) get_option( 'blog_public' ), $production ),
					self::evaluate_robots( $this->fetch( $this->robots_url() ), $production ),
					$this->check_sitemap(),
				),
			),
			'keys'   => array(
				'label'  => __( 'Security keys and salts', 'morbeus-devtools' ),
				'checks' => array( self::evaluate_keys( $this->read_keys(), $this->placeholders() ) ),
			),
			'files'  => array(
				'label'  => __( 'Files and permissions', 'morbeus-devtools' ),
				'checks' => array(
					self::evaluate_wp_config( $this->wp_config_facts(), $production ),
					self::evaluate_folders( $this->folder_facts() ),
					self::evaluate_debug_log_file( file_exists( WP_CONTENT_DIR . '/debug.log' ), $production ),
					self::evaluate_content_location( untrailingslashit( ABSPATH ) . '/wp-content' === untrailingslashit( WP_CONTENT_DIR ) ),
					self::evaluate_file_edit( self::file_edit_disabled(), $production ),
				),
			),
			'server' => array(
				'label'  => __( 'PHP and server', 'morbeus-devtools' ),
				'checks' => array(
					self::evaluate_php_version( PHP_VERSION, gmdate( 'Y-m-d' ), $production ),
					self::evaluate_opcache( extension_loaded( 'Zend OPcache' ) && filter_var( ini_get( 'opcache.enable' ), FILTER_VALIDATE_BOOLEAN ), $production ),
					self::evaluate_memory_limit( (string) ini_get( 'memory_limit' ), $thresholds['memory_limit'] ),
					self::evaluate_max_execution_time( (int) ini_get( 'max_execution_time' ), (int) $thresholds['max_execution_time'] ),
					self::evaluate_upload_size( (int) wp_max_upload_size(), $thresholds['upload_max_size'] ),
				),
			),
			'theme'  => array(
				'label'  => __( 'Theme', 'morbeus-devtools' ),
				'checks' => array( self::evaluate_template_overrides( self::modified_templates( 'wp_template' ), self::modified_templates( 'wp_template_part' ) ) ),
			),
		);

		/**
		 * Filters the pre-launch check groups.
		 *
		 * Other modules add rows here: append to $groups[ $id ]['checks'] an
		 * array with id, status (good, warning, critical or info), label,
		 * message and optionally link and link_label.
		 *
		 * @param array $groups     Groups keyed by id, each with label and checks.
		 * @param bool  $production Whether the environment type is production.
		 */
		return apply_filters( 'morbeus_devtools_pre_launch_checks', $groups, $production );
	}

	/**
	 * Builds one check row.
	 *
	 * @param string $id         Stable id.
	 * @param string $status     One of the status constants.
	 * @param string $label      Short label.
	 * @param string $message    Explanation.
	 * @param string $link       Optional admin URL.
	 * @param string $link_label Text of the link.
	 * @return array{id: string, status: string, label: string, message: string, link: string, link_label: string}
	 */
	public static function check( $id, $status, $label, $message, $link = '', $link_label = '' ) {
		return array(
			'id'         => $id,
			'status'     => $status,
			'label'      => $label,
			'message'    => $message,
			'link'       => $link,
			'link_label' => $link_label,
		);
	}

	/**
	 * Counts the checks of each status.
	 *
	 * @param array $groups Groups from run().
	 * @return array<string, int>
	 */
	public static function count( array $groups ) {
		$counts = array_fill_keys( array( self::GOOD, self::WARNING, self::CRITICAL, self::INFO ), 0 );
		foreach ( $groups as $group ) {
			foreach ( (array) $group['checks'] as $check ) {
				if ( isset( $counts[ $check['status'] ] ) ) {
					++$counts[ $check['status'] ];
				}
			}
		}
		return $counts;
	}

	/*
	 * Search engines.
	 */

	/**
	 * Setting "Discourage search engines from indexing this site".
	 *
	 * @param bool $is_public  Value of blog_public.
	 * @param bool $production Whether the environment type is production.
	 * @return array Check.
	 */
	public static function evaluate_search_visibility( $is_public, $production ) {
		$label = __( 'Search engine visibility', 'morbeus-devtools' );
		$link  = admin_url( 'options-reading.php' );
		$text  = __( 'Change it', 'morbeus-devtools' );

		if ( $production && ! $is_public ) {
			return self::check( 'search-visibility', self::CRITICAL, $label, __( 'Search engines are discouraged from indexing this production site.', 'morbeus-devtools' ), $link, $text );
		}
		if ( ! $production && $is_public ) {
			return self::check( 'search-visibility', self::WARNING, $label, __( 'Search engines may index this site, but it is not a production environment.', 'morbeus-devtools' ), $link, $text );
		}
		if ( $production ) {
			return self::check( 'search-visibility', self::GOOD, $label, __( 'Search engines may index the site.', 'morbeus-devtools' ) );
		}
		return self::check( 'search-visibility', self::GOOD, $label, __( 'Search engines are discouraged, as expected outside production.', 'morbeus-devtools' ) );
	}

	/**
	 * Result of the robots.txt request.
	 *
	 * @param array|\WP_Error $response   Response from fetch().
	 * @param bool            $production Whether the environment type is production.
	 * @return array Check.
	 */
	public static function evaluate_robots( $response, $production ) {
		$label = 'robots.txt';

		if ( is_wp_error( $response ) ) {
			return self::check( 'robots-txt', self::loopback_status( $production ), $label, self::loopback_failure( '/robots.txt', $response ) );
		}
		if ( 200 !== $response['code'] ) {
			/* translators: 1: URL path, 2: HTTP status code. */
			return self::check( 'robots-txt', self::WARNING, $label, sprintf( __( '%1$s answers with HTTP status %2$d instead of 200.', 'morbeus-devtools' ), '/robots.txt', $response['code'] ) );
		}
		if ( self::robots_blocks_all( $response['body'] ) ) {
			if ( $production ) {
				return self::check( 'robots-txt', self::CRITICAL, $label, __( 'robots.txt blocks every crawler with "Disallow: /".', 'morbeus-devtools' ) );
			}
			return self::check( 'robots-txt', self::GOOD, $label, __( 'robots.txt blocks every crawler with "Disallow: /", which is fine outside production.', 'morbeus-devtools' ) );
		}
		return self::check( 'robots-txt', self::GOOD, $label, __( '/robots.txt answers 200 and does not block the whole site.', 'morbeus-devtools' ) );
	}

	/**
	 * Whether robots.txt disallows the whole site for every crawler.
	 *
	 * Only the groups that apply to "User-agent: *" count: "Disallow: /"
	 * for one named bot is a legitimate choice. An "Allow: /" in the same
	 * group lifts the block. "/*" and "*" match every path, like "/", and a
	 * byte order mark at the start is ignored, as crawlers do.
	 *
	 * @param string $body robots.txt content.
	 * @return bool
	 */
	public static function robots_blocks_all( $body ) {
		$agents      = array();
		$in_rules    = false;
		$blocked     = false;
		$allowed_all = false;

		$body = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $body );

		foreach ( preg_split( '/\r\n|\r|\n/', $body ) as $line ) {
			$line = trim( preg_replace( '/#.*$/', '', $line ) );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}

			list( $field, $value ) = array_map( 'trim', explode( ':', $line, 2 ) );
			$field                 = strtolower( $field );

			if ( 'user-agent' === $field ) {
				// A User-agent line after rules starts a new group.
				if ( $in_rules ) {
					$agents   = array();
					$in_rules = false;
				}
				$agents[] = $value;
				continue;
			}

			if ( 'allow' !== $field && 'disallow' !== $field ) {
				continue;
			}

			$in_rules = true;
			if ( ! in_array( '*', $agents, true ) ) {
				continue;
			}
			// An empty value matches nothing.
			if ( ! preg_match( '#^(?:/\**|\*+)$#', $value ) ) {
				continue;
			}
			if ( 'disallow' === $field ) {
				$blocked = true;
			} else {
				$allowed_all = true;
			}
		}

		return $blocked && ! $allowed_all;
	}

	/**
	 * Core sitemap index: off, or the result of its request.
	 *
	 * @return array Check.
	 */
	private function check_sitemap() {
		// get_sitemap_url() still returns a URL when sitemaps are off (for
		// example while search engines are discouraged), so ask the server.
		$enabled = function_exists( 'wp_sitemaps_get_server' ) && wp_sitemaps_get_server()->sitemaps_enabled();
		$url     = ( $enabled && function_exists( 'get_sitemap_url' ) ) ? get_sitemap_url( 'index' ) : false;
		return self::evaluate_sitemap( false === $url ? null : $this->fetch( $url ), (bool) get_option( 'blog_public' ), false === $url ? '' : self::path_of( $url ), 'production' === wp_get_environment_type() );
	}

	/**
	 * Result of the sitemap request.
	 *
	 * @param array|\WP_Error|null $response  Response from fetch(), or null when core sitemaps are off.
	 * @param bool                 $is_public Value of blog_public.
	 * @param string               $path       Path of the sitemap index, for messages.
	 * @param bool                 $production Whether the environment type is production.
	 * @return array Check.
	 */
	public static function evaluate_sitemap( $response, $is_public, $path, $production = true ) {
		$label = __( 'XML sitemap', 'morbeus-devtools' );

		if ( null === $response ) {
			$message = $is_public
				? __( 'The WordPress sitemap is turned off, for example by an SEO plugin. Check that the plugin provides its own sitemap.', 'morbeus-devtools' )
				: __( 'The WordPress sitemap is off because search engines are discouraged.', 'morbeus-devtools' );
			return self::check( 'sitemap', self::INFO, $label, $message );
		}
		if ( is_wp_error( $response ) ) {
			return self::check( 'sitemap', self::loopback_status( $production ), $label, self::loopback_failure( $path, $response ) );
		}
		if ( 200 !== $response['code'] ) {
			/* translators: 1: URL path, 2: HTTP status code. */
			return self::check( 'sitemap', self::WARNING, $label, sprintf( __( '%1$s answers with HTTP status %2$d instead of 200.', 'morbeus-devtools' ), $path, $response['code'] ) );
		}
		/* translators: %s: URL path of the sitemap. */
		return self::check( 'sitemap', self::GOOD, $label, sprintf( __( '%s answers 200.', 'morbeus-devtools' ), $path ) );
	}

	/**
	 * Status of a check whose loopback request failed.
	 *
	 * A request that times out or cannot reach the site says nothing about
	 * the file itself: local servers often answer their own requests slowly
	 * (cold caches, a single PHP worker, debuggers). Outside production it is
	 * therefore only a note; in production it stays a warning, since search
	 * engines may hit the same problem.
	 *
	 * @param bool $production Whether the environment type is production.
	 * @return string Status.
	 */
	private static function loopback_status( $production ) {
		return $production ? self::WARNING : self::INFO;
	}

	/**
	 * Message for a loopback request that failed, without the error text.
	 *
	 * @param string    $path  URL path.
	 * @param \WP_Error $error Error.
	 * @return string
	 */
	private static function loopback_failure( $path, \WP_Error $error ) {
		if ( 'http_request_timeout' === $error->get_error_code() || false !== stripos( $error->get_error_message(), 'timed out' ) ) {
			/* translators: 1: URL path, 2: number of seconds. */
			return sprintf( __( 'Could not check %1$s: the site did not answer its own request within %2$d seconds. Open it in the browser to check it by hand.', 'morbeus-devtools' ), $path, self::LOOPBACK_TIMEOUT );
		}
		/* translators: %s: URL path. */
		return sprintf( __( 'Could not check %s: the site cannot send requests to itself (loopback request failed). Site Health has a test with details.', 'morbeus-devtools' ), $path );
	}

	/*
	 * Keys and salts.
	 */

	/**
	 * Keys and salts: all set, not the sample text, long and unique.
	 *
	 * @param array<string, string|null> $values       Constant name => value, null when undefined.
	 * @param string[]                   $placeholders Sample texts of wp-config-sample.php.
	 * @return array Check.
	 */
	public static function evaluate_keys( array $values, array $placeholders ) {
		$label   = __( 'Keys and salts', 'morbeus-devtools' );
		$missing = array();
		$short   = array();
		$seen    = array();
		$dupes   = array();

		foreach ( self::KEYS as $name ) {
			$value = isset( $values[ $name ] ) ? (string) $values[ $name ] : '';
			if ( '' === $value || in_array( $value, $placeholders, true ) ) {
				$missing[] = $name;
				continue;
			}
			if ( strlen( $value ) < self::KEY_MIN_LENGTH ) {
				$short[] = $name;
			}
			// Compare hashes, so that no value is kept around longer than needed.
			$hash = hash( 'sha256', $value );
			if ( isset( $seen[ $hash ] ) ) {
				$dupes[] = $seen[ $hash ];
				$dupes[] = $name;
			}
			$seen[ $hash ] = $name;
		}
		$dupes = array_values( array_unique( $dupes ) );

		$problems = array();
		if ( $missing ) {
			/* translators: %s: comma-separated constant names. */
			$problems[] = sprintf( __( 'Not set or still the sample text: %s. WordPress then falls back to values stored in the database.', 'morbeus-devtools' ), implode( ', ', $missing ) );
		}
		if ( $short ) {
			/* translators: 1: comma-separated constant names, 2: number of characters. */
			$problems[] = sprintf( __( 'Shorter than %2$d characters: %1$s.', 'morbeus-devtools' ), implode( ', ', $short ), self::KEY_MIN_LENGTH );
		}
		if ( $dupes ) {
			/* translators: %s: comma-separated constant names. */
			$problems[] = sprintf( __( 'Same value used more than once: %s.', 'morbeus-devtools' ), implode( ', ', $dupes ) );
		}

		if ( ! $problems ) {
			/* translators: %d: number of characters. */
			return self::check( 'keys', self::GOOD, $label, sprintf( __( 'All 8 keys and salts are set, unique and at least %d characters long.', 'morbeus-devtools' ), self::KEY_MIN_LENGTH ) );
		}

		$problems[] = __( 'Replace them in wp-config.php with new values from the WordPress.org generator; everyone is logged out once.', 'morbeus-devtools' );

		return self::check(
			'keys',
			$missing ? self::CRITICAL : self::WARNING,
			$label,
			implode( ' ', $problems ),
			'https://api.wordpress.org/secret-key/1.1/salt/',
			__( 'Generate new keys', 'morbeus-devtools' )
		);
	}

	/**
	 * Current values of the keys and salts. Used for evaluate_keys() only
	 * and never returned, logged or printed.
	 *
	 * @return array<string, string|null>
	 */
	private function read_keys() {
		$values = array();
		foreach ( self::KEYS as $name ) {
			$values[ $name ] = defined( $name ) && is_scalar( constant( $name ) ) ? (string) constant( $name ) : null;
		}
		return $values;
	}

	/**
	 * The sample text of wp-config-sample.php, in English and in the site
	 * language, as wp_salt() checks it.
	 *
	 * @return string[]
	 */
	private function placeholders() {
		// Core's own translation, as wp_salt() uses it.
		$translated = __( 'put your unique phrase here' ); // phpcs:ignore WordPress.WP.I18n.MissingArgDomain
		return array_values( array_unique( array( 'put your unique phrase here', $translated ) ) );
	}

	/*
	 * Files and permissions.
	 */

	/**
	 * Where wp-config.php is and who may write it, without its path.
	 *
	 * @return array{found: bool, above_root: bool, writable: bool, world_writable: bool|null}
	 */
	private function wp_config_facts() {
		$file  = '';
		$above = false;

		// Same lookup as wp-load.php.
		if ( file_exists( ABSPATH . 'wp-config.php' ) ) {
			$file = ABSPATH . 'wp-config.php';
		} elseif ( @file_exists( dirname( ABSPATH ) . '/wp-config.php' ) && ! @file_exists( dirname( ABSPATH ) . '/wp-settings.php' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir may forbid the parent folder.
			$file  = dirname( ABSPATH ) . '/wp-config.php';
			$above = true;
		}

		if ( '' === $file ) {
			return array(
				'found'          => false,
				'above_root'     => false,
				'writable'       => false,
				'world_writable' => null,
			);
		}

		return array(
			'found'          => true,
			'above_root'     => $above,
			'writable'       => wp_is_writable( $file ),
			'world_writable' => self::is_world_writable( $file ),
		);
	}

	/**
	 * Whether a file or folder may be written by every user of the server.
	 *
	 * @param string $path Path.
	 * @return bool|null Null on Windows, where Unix permissions do not apply.
	 */
	private static function is_world_writable( $path ) {
		if ( '\\' === DIRECTORY_SEPARATOR ) {
			return null;
		}
		$perms = @fileperms( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A failure is reported as "not world-writable".
		return false !== $perms && (bool) ( $perms & 0002 );
	}

	/**
	 * Permissions of wp-config.php.
	 *
	 * @param array $facts      Facts from wp_config_facts().
	 * @param bool  $production Whether the environment type is production.
	 * @return array Check.
	 */
	public static function evaluate_wp_config( array $facts, $production ) {
		$label = 'wp-config.php';

		if ( ! $facts['found'] ) {
			return self::check( 'wp-config', self::INFO, $label, __( 'wp-config.php is not in a standard location, so its permissions were not checked.', 'morbeus-devtools' ) );
		}

		$where = $facts['above_root'] ? ' ' . __( 'It is kept one folder above WordPress.', 'morbeus-devtools' ) : '';

		if ( true === $facts['world_writable'] ) {
			return self::check( 'wp-config', self::CRITICAL, $label, __( 'wp-config.php can be changed by every user on the server. Set its permissions to 440 or 400.', 'morbeus-devtools' ) . $where );
		}
		if ( $facts['writable'] ) {
			if ( $production ) {
				return self::check( 'wp-config', self::WARNING, $label, __( 'wp-config.php is writable by the web server. If your host allows it, set its permissions to 440 or 400.', 'morbeus-devtools' ) . $where );
			}
			return self::check( 'wp-config', self::INFO, $label, __( 'wp-config.php is writable by the web server, which is common on a development site.', 'morbeus-devtools' ) . $where );
		}
		return self::check( 'wp-config', self::GOOD, $label, __( 'wp-config.php is read-only for the web server.', 'morbeus-devtools' ) . $where );
	}

	/**
	 * Whether the main folders are world-writable, by label.
	 *
	 * @return array<string, bool|null>
	 */
	private function folder_facts() {
		$uploads = wp_upload_dir( null, false );
		$folders = array(
			__( 'WordPress folder', 'morbeus-devtools' ) => ABSPATH,
			'wp-content'                                 => WP_CONTENT_DIR,
			__( 'plugins', 'morbeus-devtools' )          => WP_PLUGIN_DIR,
			__( 'themes', 'morbeus-devtools' )           => get_theme_root(),
			__( 'uploads', 'morbeus-devtools' )          => isset( $uploads['basedir'] ) ? $uploads['basedir'] : '',
		);

		$facts = array();
		foreach ( $folders as $label => $path ) {
			$facts[ $label ] = ( '' !== $path && is_dir( $path ) ) ? self::is_world_writable( $path ) : false;
		}
		return $facts;
	}

	/**
	 * World-writable folders.
	 *
	 * @param array<string, bool|null> $facts Folder label => world-writable, null when unknown.
	 * @return array Check.
	 */
	public static function evaluate_folders( array $facts ) {
		$label = __( 'Folder permissions', 'morbeus-devtools' );

		if ( $facts && count( array_filter( $facts, 'is_null' ) ) === count( $facts ) ) {
			return self::check( 'folders', self::INFO, $label, __( 'Folder permissions cannot be checked on a Windows server.', 'morbeus-devtools' ) );
		}

		$open = array_keys( array_filter( $facts, fn( $v ) => true === $v ) );
		if ( $open ) {
			/* translators: %s: comma-separated folder names. */
			return self::check( 'folders', self::WARNING, $label, sprintf( __( 'Writable by every user on the server (777): %s. 755 is enough for folders.', 'morbeus-devtools' ), implode( ', ', $open ) ) );
		}
		return self::check( 'folders', self::GOOD, $label, __( 'No main folder is writable by every user on the server.', 'morbeus-devtools' ) );
	}

	/**
	 * A debug.log left in wp-content.
	 *
	 * @param bool $exists     Whether wp-content/debug.log exists.
	 * @param bool $production Whether the environment type is production.
	 * @return array Check.
	 */
	public static function evaluate_debug_log_file( $exists, $production ) {
		$label = 'debug.log';
		if ( ! $exists ) {
			return self::check( 'debug-log-file', self::GOOD, $label, __( 'There is no debug.log in wp-content.', 'morbeus-devtools' ) );
		}
		if ( $production ) {
			return self::check( 'debug-log-file', self::WARNING, $label, __( 'wp-content/debug.log exists and visitors may be able to download it. Delete it, or move the log outside the web root.', 'morbeus-devtools' ) );
		}
		return self::check( 'debug-log-file', self::INFO, $label, __( 'wp-content/debug.log exists. Delete it before going live.', 'morbeus-devtools' ) );
	}

	/**
	 * Whether wp-content is in its standard place. The path is not shown.
	 *
	 * @param bool $standard Whether WP_CONTENT_DIR is ABSPATH/wp-content.
	 * @return array Check.
	 */
	public static function evaluate_content_location( $standard ) {
		$label = __( 'wp-content location', 'morbeus-devtools' );
		if ( $standard ) {
			return self::check( 'content-location', self::GOOD, $label, __( 'Standard: wp-content is inside the WordPress folder.', 'morbeus-devtools' ) );
		}
		return self::check( 'content-location', self::INFO, $label, __( 'Custom: wp-content is moved with WP_CONTENT_DIR. Check that migrations and backups include it.', 'morbeus-devtools' ) );
	}

	/**
	 * Whether the theme and plugin file editors are off.
	 *
	 * @return bool
	 */
	public static function file_edit_disabled() {
		return ( defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ) || ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS );
	}

	/**
	 * Theme and plugin file editors in production.
	 *
	 * @param bool $disabled   Whether the editors are off.
	 * @param bool $production Whether the environment type is production.
	 * @return array Check.
	 */
	public static function evaluate_file_edit( $disabled, $production ) {
		$label = __( 'File editors', 'morbeus-devtools' );
		if ( $disabled ) {
			return self::check( 'file-edit', self::GOOD, $label, __( 'The theme and plugin file editors are off (DISALLOW_FILE_EDIT).', 'morbeus-devtools' ) );
		}
		if ( $production ) {
			return self::check( 'file-edit', self::WARNING, $label, __( 'Administrators can edit theme and plugin PHP files from wp-admin. Add define( \'DISALLOW_FILE_EDIT\', true ); to wp-config.php.', 'morbeus-devtools' ) );
		}
		return self::check( 'file-edit', self::INFO, $label, __( 'The file editors are on. Turn them off with DISALLOW_FILE_EDIT before going live.', 'morbeus-devtools' ) );
	}

	/*
	 * PHP and server.
	 */

	/**
	 * PHP version against the end of its security support.
	 *
	 * @param string $version    PHP version.
	 * @param string $today      Today as Y-m-d (UTC).
	 * @param bool   $production Whether the environment type is production.
	 * @return array Check.
	 */
	public static function evaluate_php_version( $version, $today, $production ) {
		$label  = 'PHP';
		$branch = implode( '.', array_slice( explode( '.', (string) $version ), 0, 2 ) );
		$branch = preg_replace( '/[^0-9.]/', '', $branch );

		$branches = array_keys( self::PHP_EOL );
		if ( isset( self::PHP_EOL[ $branch ] ) ) {
			$eol = self::PHP_EOL[ $branch ];
		} elseif ( version_compare( $branch, $branches[0], '<' ) ) {
			$eol = '1970-01-01';
		} else {
			/* translators: %s: PHP version. */
			return self::check( 'php-version', self::GOOD, $label, sprintf( __( 'PHP %s is supported.', 'morbeus-devtools' ), $version ) );
		}

		$date = date_i18n( get_option( 'date_format' ), strtotime( $eol . ' 12:00:00 UTC' ) );

		if ( $today > $eol ) {
			if ( '1970-01-01' === $eol ) {
				/* translators: %s: PHP version. */
				$message = sprintf( __( 'PHP %s no longer receives security fixes. Ask your host for a supported version.', 'morbeus-devtools' ), $version );
			} else {
				/* translators: 1: PHP version, 2: date. */
				$message = sprintf( __( 'PHP %1$s has not received security fixes since %2$s. Ask your host for a newer version.', 'morbeus-devtools' ), $version, $date );
			}
			return self::check( 'php-version', $production ? self::CRITICAL : self::WARNING, $label, $message );
		}

		$days_left = (int) floor( ( strtotime( $eol ) - strtotime( $today ) ) / DAY_IN_SECONDS );
		if ( $days_left <= self::PHP_EOL_NOTICE_DAYS ) {
			/* translators: 1: PHP version, 2: date. */
			return self::check( 'php-version', self::WARNING, $label, sprintf( __( 'PHP %1$s receives security fixes only until %2$s. Plan the upgrade.', 'morbeus-devtools' ), $version, $date ) );
		}

		/* translators: 1: PHP version, 2: date. */
		return self::check( 'php-version', self::GOOD, $label, sprintf( __( 'PHP %1$s receives security fixes until %2$s.', 'morbeus-devtools' ), $version, $date ) );
	}

	/**
	 * OPcache.
	 *
	 * @param bool $enabled    Whether OPcache is on.
	 * @param bool $production Whether the environment type is production.
	 * @return array Check.
	 */
	public static function evaluate_opcache( $enabled, $production ) {
		if ( $enabled ) {
			return self::check( 'opcache', self::GOOD, 'OPcache', __( 'On: compiled PHP files are kept in memory.', 'morbeus-devtools' ) );
		}
		return self::check( 'opcache', $production ? self::WARNING : self::INFO, 'OPcache', __( 'Off: PHP files are compiled on every request. Ask your host to turn it on.', 'morbeus-devtools' ) );
	}

	/**
	 * PHP memory_limit against a threshold.
	 *
	 * @param string $value     Value of memory_limit.
	 * @param string $threshold Minimum, for example "256M".
	 * @return array Check.
	 */
	public static function evaluate_memory_limit( $value, $threshold ) {
		if ( '-1' === trim( $value ) ) {
			return self::check( 'memory-limit', self::GOOD, 'memory_limit', __( 'No limit.', 'morbeus-devtools' ) );
		}
		if ( wp_convert_hr_to_bytes( $value ) >= wp_convert_hr_to_bytes( $threshold ) ) {
			/* translators: 1: configured value, 2: recommended minimum. */
			return self::check( 'memory-limit', self::GOOD, 'memory_limit', sprintf( __( '%1$s (recommended: at least %2$s).', 'morbeus-devtools' ), $value, $threshold ) );
		}
		/* translators: 1: configured value, 2: recommended minimum. */
		return self::check( 'memory-limit', self::WARNING, 'memory_limit', sprintf( __( '%1$s is below the recommended %2$s.', 'morbeus-devtools' ), $value, $threshold ) );
	}

	/**
	 * PHP max_execution_time against a threshold.
	 *
	 * @param int $seconds   Value of max_execution_time.
	 * @param int $threshold Minimum in seconds.
	 * @return array Check.
	 */
	public static function evaluate_max_execution_time( $seconds, $threshold ) {
		if ( $seconds <= 0 ) {
			return self::check( 'max-execution-time', self::GOOD, 'max_execution_time', __( 'No limit.', 'morbeus-devtools' ) );
		}
		if ( $seconds >= $threshold ) {
			/* translators: 1: seconds, 2: recommended minimum in seconds. */
			return self::check( 'max-execution-time', self::GOOD, 'max_execution_time', sprintf( __( '%1$d s (recommended: at least %2$d s).', 'morbeus-devtools' ), $seconds, $threshold ) );
		}
		/* translators: 1: seconds, 2: recommended minimum in seconds. */
		return self::check( 'max-execution-time', self::WARNING, 'max_execution_time', sprintf( __( '%1$d s is below the recommended %2$d s: imports and updates may stop halfway.', 'morbeus-devtools' ), $seconds, $threshold ) );
	}

	/**
	 * Largest upload (the smaller of upload_max_filesize and post_max_size).
	 *
	 * @param int    $bytes     Result of wp_max_upload_size().
	 * @param string $threshold Minimum, for example "16M".
	 * @return array Check.
	 */
	public static function evaluate_upload_size( $bytes, $threshold ) {
		$size    = size_format( $bytes );
		$minimum = wp_convert_hr_to_bytes( $threshold );
		$min     = size_format( $minimum );
		if ( $bytes >= $minimum ) {
			/* translators: 1: file size, 2: recommended minimum. */
			return self::check( 'upload-size', self::GOOD, 'upload_max_filesize', sprintf( __( '%1$s (recommended: at least %2$s).', 'morbeus-devtools' ), $size, $min ) );
		}
		/* translators: 1: file size, 2: recommended minimum. */
		return self::check( 'upload-size', self::WARNING, 'upload_max_filesize', sprintf( __( 'Uploads are limited to %1$s, below the recommended %2$s (upload_max_filesize and post_max_size).', 'morbeus-devtools' ), $size, $min ) );
	}

	/*
	 * Theme.
	 */

	/**
	 * Slugs of the active theme's templates or template parts that were
	 * changed in the Site Editor and so override the theme file.
	 *
	 * @param string $type "wp_template" or "wp_template_part".
	 * @return string[]
	 */
	public static function modified_templates( $type ) {
		if ( ! function_exists( 'get_block_templates' ) || ! wp_is_block_theme() ) {
			return array();
		}

		$slugs = array();
		foreach ( get_block_templates( array(), $type ) as $template ) {
			if ( 'custom' === $template->source && ! empty( $template->has_theme_file ) ) {
				$slugs[] = (string) $template->slug;
			}
		}
		sort( $slugs );
		return $slugs;
	}

	/**
	 * Templates and template parts changed in the Site Editor.
	 *
	 * @param string[] $templates Template slugs.
	 * @param string[] $parts     Template part slugs.
	 * @return array Check.
	 */
	public static function evaluate_template_overrides( array $templates, array $parts ) {
		$label = __( 'Templates changed in the Site Editor', 'morbeus-devtools' );

		if ( ! $templates && ! $parts ) {
			return self::check( 'template-overrides', self::GOOD, $label, __( 'Templates and template parts come from the theme files.', 'morbeus-devtools' ) );
		}

		$names = array_merge( $templates, $parts );
		$shown = array_slice( $names, 0, 10 );
		$list  = implode( ', ', $shown ) . ( count( $names ) > count( $shown ) ? ', …' : '' );

		$message = sprintf(
			/* translators: 1: number of templates, 2: number of template parts, 3: comma-separated slugs. */
			__( '%1$d template(s) and %2$d template part(s) are saved in the database and override the theme files, so edits to those files do not show: %3$s. Reset them in the Site Editor, or copy the changes into the theme.', 'morbeus-devtools' ),
			count( $templates ),
			count( $parts ),
			$list
		);

		return self::check( 'template-overrides', self::WARNING, $label, $message, admin_url( 'site-editor.php' ), __( 'Open the Site Editor', 'morbeus-devtools' ) );
	}

	/*
	 * Helpers.
	 */

	/**
	 * Thresholds after the filter.
	 *
	 * @return array{memory_limit: string, max_execution_time: int, upload_max_size: string}
	 */
	private function thresholds() {
		$defaults = array( 'memory_limit' => (string) \Morbeus_DevTools\Options::get( 'memory_limit' ) ) + self::THRESHOLDS;

		/**
		 * Filters the thresholds of the PHP checks.
		 *
		 * The default memory_limit is the one set in the DevTools settings.
		 *
		 * @param array $thresholds memory_limit (e.g. "256M"), max_execution_time
		 *                          (seconds) and upload_max_size (e.g. "16M").
		 */
		$thresholds = apply_filters( 'morbeus_devtools_pre_launch_thresholds', $defaults );
		$thresholds = wp_parse_args( is_array( $thresholds ) ? $thresholds : array(), $defaults );

		return array(
			'memory_limit'       => is_scalar( $thresholds['memory_limit'] ) ? (string) $thresholds['memory_limit'] : $defaults['memory_limit'],
			'max_execution_time' => (int) $thresholds['max_execution_time'],
			'upload_max_size'    => is_scalar( $thresholds['upload_max_size'] ) ? (string) $thresholds['upload_max_size'] : self::THRESHOLDS['upload_max_size'],
		);
	}

	/**
	 * URL of robots.txt, read from the root of the host, where crawlers look for
	 * it, also when WordPress lives in a subfolder.
	 *
	 * @return string
	 */
	private function robots_url() {
		$home  = wp_parse_url( home_url() );
		$port  = isset( $home['port'] ) ? ':' . $home['port'] : '';
		$host  = isset( $home['host'] ) ? $home['host'] : '';
		$proto = isset( $home['scheme'] ) ? $home['scheme'] : 'http';
		return $proto . '://' . $host . $port . '/robots.txt';
	}

	/**
	 * Path and query of a URL, for messages.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function path_of( $url ) {
		$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		return ( '' === $path ? '/' : $path ) . ( '' === $query ? '' : '?' . $query );
	}

	/**
	 * Loopback GET request, without cookies.
	 *
	 * @param string $url URL on this site.
	 * @return array{code: int, body: string}|\WP_Error
	 */
	private function fetch( $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => self::LOOPBACK_TIMEOUT,
				'redirection'         => 3,
				'limit_response_size' => 256 * KB_IN_BYTES,
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify'           => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter for loopback requests.
				'headers'             => array( 'Cache-Control' => 'no-cache' ),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return array(
			'code' => (int) wp_remote_retrieve_response_code( $response ),
			'body' => (string) wp_remote_retrieve_body( $response ),
		);
	}
}
