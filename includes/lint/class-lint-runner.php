<?php
/**
 * Runs the linter on the active theme for the admin page and Site Health.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Lint;

defined( 'ABSPATH' ) || exit;

/**
 * Lints the active theme with the same engine and configuration as
 * `wp devtools lint`, and caches the last result in a transient.
 *
 * The theme files are only read. The transient is the only thing written:
 * it holds counts and findings whose file names are relative to the themes
 * directory, never absolute paths.
 */
class Lint_Runner {

	/**
	 * Transient that holds the last result.
	 */
	const TRANSIENT = 'morbeus_devtools_lint';

	/**
	 * How long a result is kept, and how old it may be for Site Health.
	 */
	const MAX_AGE = DAY_IN_SECONDS;

	/**
	 * Most findings stored and returned; the counts always cover all of them.
	 */
	const MAX_FINDINGS = 1000;

	/**
	 * Lints the active theme and caches the result.
	 *
	 * @return array|\WP_Error Result (see build_result()) or an error whose
	 *                         message can be shown to the user.
	 */
	public function run_active_theme() {
		$theme = wp_get_theme();

		if ( $theme->errors() ) {
			return new \WP_Error( 'morbeus_devtools_lint_theme', __( 'The active theme is broken, so it cannot be analysed.', 'morbeus-devtools' ), array( 'status' => 409 ) );
		}

		list( $dirs, $parent ) = self::theme_dirs( $theme );
		if ( ! self::has_theme_json( $dirs, $parent ) ) {
			return new \WP_Error( 'morbeus_devtools_lint_no_theme_json', __( 'The active theme has no theme.json: there is nothing to lint.', 'morbeus-devtools' ), array( 'status' => 409 ) );
		}

		$config = Lint_Config::for_site( $dirs['dir'] );
		if ( is_wp_error( $config ) ) {
			$config->add_data( array( 'status' => 409 ) );
			return $config;
		}

		$result = ( new Linter( $dirs, $parent, $config, self::default_rules( $config ) ) )->run();
		$result = self::build_result( $result, $dirs['slug'], (string) $theme->get( 'Name' ), time() );

		set_transient( self::TRANSIENT, $result, self::MAX_AGE );

		return $result;
	}

	/**
	 * Updates the saved result of the active theme after a setting that
	 * changes it. Without a usable result nothing is analysed.
	 *
	 * @return void
	 */
	public static function refresh_cached() {
		if ( null === self::get_cached() || is_wp_error( ( new self() )->run_active_theme() ) ) {
			// Out of date and not replaced: better no result than a wrong one.
			delete_transient( self::TRANSIENT );
		}
	}

	/**
	 * Directory name and path of a theme and of its parent, for the linter.
	 *
	 * @param \WP_Theme $theme Theme.
	 * @return array Two items: the theme and its parent (or null), each with "slug" and "dir".
	 */
	public static function theme_dirs( \WP_Theme $theme ) {
		$dirs = array();
		foreach ( array( $theme, $theme->parent() ) as $item ) {
			$dirs[] = $item ? array(
				'slug' => $item->get_stylesheet(),
				'dir'  => $item->get_stylesheet_directory(),
			) : null;
		}
		return $dirs;
	}

	/**
	 * Whether a theme or its parent has a theme.json.
	 *
	 * @param array      $dirs        Theme from theme_dirs().
	 * @param array|null $parent_dirs Parent from theme_dirs().
	 * @return bool
	 */
	public static function has_theme_json( array $dirs, $parent_dirs ) {
		return is_file( $dirs['dir'] . '/theme.json' ) || ( $parent_dirs && is_file( $parent_dirs['dir'] . '/theme.json' ) );
	}

	/**
	 * Rules that run without --only: every rule the configuration does not
	 * turn off, at the level it sets. `wp devtools lint` uses it too.
	 *
	 * @param Lint_Config $config Configuration.
	 * @return array<string, string|null> Rule id => level override or null.
	 */
	public static function default_rules( Lint_Config $config ) {
		$rules = array();
		foreach ( Lint_Config::RULES as $rule ) {
			$level = $config->get_rule_level( $rule );
			if ( 'off' !== $level ) {
				$rules[ $rule ] = $level;
			}
		}
		return $rules;
	}

	/**
	 * Turns a linter result into the stored and returned shape.
	 *
	 * @param array  $result Result of Linter::run().
	 * @param string $slug   Theme directory name.
	 * @param string $name   Theme name.
	 * @param int    $time   Unix time of the analysis.
	 * @return array{theme: string, theme_name: string, locale: string, time: int, files_checked: int, errors: int, warnings: int, truncated: bool, skipped: string[], unverified: string[], unused: string[], findings: array[]}
	 */
	public static function build_result( array $result, $slug, $name, $time ) {
		$findings = array_values( (array) $result['findings'] );

		// Errors first, then the order of the linter (file, line, rule). The
		// index breaks ties, so the sort is stable on PHP 7.4 too.
		$keys = array_keys( $findings );
		array_multisort( array_map( fn( $f ) => 'error' === $f['level'] ? 0 : 1, $findings ), SORT_ASC, $keys, SORT_ASC, $findings );

		$counts = array_count_values( wp_list_pluck( $findings, 'level' ) );

		return array(
			'theme'         => (string) $slug,
			'theme_name'    => (string) $name,
			// The messages are text in this language.
			'locale'        => determine_locale(),
			'time'          => (int) $time,
			'files_checked' => (int) $result['files_checked'],
			'errors'        => isset( $counts['error'] ) ? (int) $counts['error'] : 0,
			'warnings'      => isset( $counts['warning'] ) ? (int) $counts['warning'] : 0,
			'truncated'     => count( $findings ) > self::MAX_FINDINGS,
			'skipped'       => array_values( array_map( 'strval', (array) $result['skipped'] ) ),
			// Places that could not be checked, as "file:line".
			'unverified'    => isset( $result['unverified'] ) ? array_slice( array_values( array_map( 'strval', (array) $result['unverified'] ) ), 0, self::MAX_FINDINGS ) : array(),
			// Unused presets as "type|slug", offered in the DevTools settings.
			'unused'        => isset( $result['unused'] ) ? array_values( array_map( 'strval', (array) $result['unused'] ) ) : array(),
			'findings'      => array_map(
				function ( $finding ) {
					return array(
						'level'   => (string) $finding['level'],
						'rule'    => (string) $finding['rule'],
						'file'    => (string) $finding['file'],
						'line'    => (int) $finding['line'],
						'message' => (string) $finding['message'],
					);
				},
				array_slice( $findings, 0, self::MAX_FINDINGS )
			),
		);
	}

	/**
	 * Last result for the active theme, or null.
	 *
	 * A result of another theme (after a theme switch) or in another language
	 * than the current one is ignored.
	 *
	 * @param int $max_age Oldest acceptable result in seconds, 0 for any age.
	 * @return array|null
	 */
	public static function get_cached( $max_age = 0 ) {
		$cached = get_transient( self::TRANSIENT );

		if ( ! is_array( $cached ) || ! isset( $cached['theme'], $cached['time'], $cached['findings'] ) ) {
			return null;
		}
		if ( get_stylesheet() !== $cached['theme'] ) {
			return null;
		}
		if ( isset( $cached['locale'] ) && determine_locale() !== $cached['locale'] ) {
			return null;
		}
		if ( $max_age > 0 && time() - (int) $cached['time'] > $max_age ) {
			return null;
		}

		return $cached;
	}

	/**
	 * Adds the human-readable age to a result, for the admin page.
	 *
	 * @param array $result Result.
	 * @return array
	 */
	public static function present( array $result ) {
		/* translators: %s: time span, for example "5 mins". */
		$result['age'] = sprintf( __( '%s ago', 'morbeus-devtools' ), human_time_diff( (int) $result['time'], time() ) );
		return $result;
	}

	/**
	 * Score from 0 to 100 for the dashboard widget, on the same scale as the
	 * site status: an error takes off the points of a serious finding (25 by
	 * default), a warning those of a minor finding (5). Both are set in the
	 * DevTools settings.
	 *
	 * @param int $errors   Number of errors.
	 * @param int $warnings Number of warnings.
	 * @return int
	 */
	public static function score( $errors, $warnings ) {
		$major = (int) \Morbeus_DevTools\Options::get( 'weight_major' );
		$minor = (int) \Morbeus_DevTools\Options::get( 'weight_minor' );
		return max( 0, 100 - $major * (int) $errors - $minor * (int) $warnings );
	}

	/**
	 * "0 errors, 2 warnings".
	 *
	 * @param int $errors   Number of errors.
	 * @param int $warnings Number of warnings.
	 * @return string
	 */
	public static function counts_text( $errors, $warnings ) {
		return sprintf(
			/* translators: 1: number of errors as text, for example 3 errors; 2: number of warnings as text. */
			__( '%1$s, %2$s', 'morbeus-devtools' ),
			/* translators: %d: number of errors. */
			sprintf( _n( '%d error', '%d errors', (int) $errors, 'morbeus-devtools' ), (int) $errors ),
			/* translators: %d: number of warnings. */
			sprintf( _n( '%d warning', '%d warnings', (int) $warnings, 'morbeus-devtools' ), (int) $warnings )
		);
	}
}
