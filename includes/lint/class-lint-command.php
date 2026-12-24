<?php
/**
 * WP-CLI command: wp devtools lint.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Lint;

defined( 'ABSPATH' ) || exit;

/**
 * Checks a block theme's theme.json presets against its templates, parts and patterns.
 */
class Lint_Command {

	/**
	 * Output formats.
	 */
	const FORMATS = array( 'table', 'json', 'csv', 'summary' );

	/**
	 * Checks a block theme's design system. Read-only: it never changes files or the database.
	 *
	 * Rules:
	 *
	 * - schema: missing $schema, outdated or unsupported version, keys this WordPress version ignores.
	 * - unknown-presets: references to presets that no theme.json (or core) defines.
	 * - hardcoded-values: colours, font sizes and spacing values in block markup that match a preset.
	 * - unused-presets: presets in the theme's theme.json that no file references.
	 * - style-variations: style variations that redefine the colours or gradients but leave out ones the theme uses.
	 *
	 * Options can be set per theme in morbeus-devtools.json, in the theme root.
	 *
	 * Exit codes: 0 no errors (warnings allowed), 1 errors found, 2 invalid usage or configuration.
	 *
	 * ## OPTIONS
	 *
	 * [--theme[=<theme>]]
	 * : Directory name (stylesheet) of the theme to lint. Defaults to the active theme.
	 *
	 * [--only[=<rules>]]
	 * : Comma-separated list of rules to run. Runs them even if the configuration file turns them off.
	 *
	 * [--format=<format>]
	 * : Output format: table, json, csv or summary (only the totals line).
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # Lint the active theme.
	 *     $ wp devtools lint
	 *
	 *     # Lint another installed theme.
	 *     $ wp devtools lint --theme=my-block-theme
	 *
	 *     # Run only some rules.
	 *     $ wp devtools lint --only=unknown-presets,unused-presets
	 *
	 *     # Machine-readable output for CI.
	 *     $ wp devtools lint --format=json
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function __invoke( $args, $assoc_args ) {
		// --theme and --only are declared value-optional so that a missing value
		// reaches this method as true and fails with exit code 2, instead of
		// being dropped by WP-CLI with a warning.
		$format = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );
		if ( ! in_array( $format, self::FORMATS, true ) ) {
			/* translators: 1: format, 2: comma-separated list of formats. */
			\WP_CLI::error( sprintf( __( 'Invalid format "%1$s". Use one of: %2$s.', 'morbeus-devtools' ), $this->clean( $format ), implode( ', ', self::FORMATS ) ), 2 );
		}

		$theme = $this->resolve_theme( \WP_CLI\Utils\get_flag_value( $assoc_args, 'theme', null ) );
		$dirs  = array(
			'slug' => $theme->get_stylesheet(),
			'dir'  => $theme->get_stylesheet_directory(),
		);

		$parent = null;
		if ( $theme->parent() ) {
			$parent = array(
				'slug' => $theme->parent()->get_stylesheet(),
				'dir'  => $theme->parent()->get_stylesheet_directory(),
			);
		}

		if ( ! is_file( $dirs['dir'] . '/theme.json' ) && ! ( $parent && is_file( $parent['dir'] . '/theme.json' ) ) ) {
			/* translators: %s: theme directory name. */
			\WP_CLI::error( sprintf( __( 'Theme "%s" has no theme.json: there is nothing to lint.', 'morbeus-devtools' ), $this->clean( $dirs['slug'] ) ), 2 );
		}

		$config = Lint_Config::for_site( $dirs['dir'] );
		if ( is_wp_error( $config ) ) {
			\WP_CLI::error( $this->clean( $config->get_error_message() ), 2 );
		}

		$rules  = $this->resolve_rules( $config, \WP_CLI\Utils\get_flag_value( $assoc_args, 'only', null ) );
		$linter = new Linter( $dirs, $parent, $config, $rules );
		$result = $linter->run();

		$this->output( $result, $dirs['slug'], $format );
	}

	/**
	 * Finds the theme to lint.
	 *
	 * @param string|null $slug Value of --theme.
	 * @return \WP_Theme
	 */
	private function resolve_theme( $slug ) {
		if ( null === $slug || true === $slug ) {
			if ( true === $slug ) {
				\WP_CLI::error( __( '--theme needs a value, e.g. --theme=my-block-theme.', 'morbeus-devtools' ), 2 );
			}
			return wp_get_theme();
		}

		$slug = (string) $slug;
		if ( ! preg_match( '/^[A-Za-z0-9._-]+$/', $slug ) || false !== strpos( $slug, '..' ) ) {
			/* translators: %s: theme value given on the command line. */
			\WP_CLI::error( sprintf( __( 'Invalid theme "%s": use the theme directory name.', 'morbeus-devtools' ), $this->clean( $slug ) ), 2 );
		}

		$theme = wp_get_theme( $slug );
		if ( ! $theme->exists() ) {
			/* translators: %s: theme directory name. */
			\WP_CLI::error( sprintf( __( 'Theme "%s" is not installed.', 'morbeus-devtools' ), $slug ), 2 );
		}
		if ( $theme->errors() ) {
			/* translators: 1: theme directory name, 2: error message. */
			\WP_CLI::error( sprintf( __( 'Theme "%1$s" is broken: %2$s', 'morbeus-devtools' ), $slug, $this->clean( $theme->errors()->get_error_message() ) ), 2 );
		}

		return $theme;
	}

	/**
	 * Works out which rules run and at which level.
	 *
	 * @param Lint_Config $config Configuration.
	 * @param string|null $only   Value of --only.
	 * @return array<string,string|null> Rule id => level override or null.
	 */
	private function resolve_rules( Lint_Config $config, $only ) {
		$selected = Lint_Config::RULES;
		$explicit = array();

		if ( null !== $only ) {
			$explicit = array_values( array_unique( array_filter( array_map( 'trim', explode( ',', true === $only ? '' : (string) $only ) ) ) ) );
			if ( ! $explicit ) {
				\WP_CLI::error( __( '--only needs at least one rule.', 'morbeus-devtools' ), 2 );
			}
			$unknown = array_diff( $explicit, Lint_Config::RULES );
			if ( $unknown ) {
				/* translators: 1: comma-separated unknown rules, 2: comma-separated available rules. */
				\WP_CLI::error( sprintf( __( 'Unknown rule(s): %1$s. Available rules: %2$s.', 'morbeus-devtools' ), $this->clean( implode( ', ', $unknown ) ), implode( ', ', Lint_Config::RULES ) ), 2 );
			}
			$selected = $explicit;
		}

		$rules = array();
		foreach ( $selected as $rule ) {
			$level = $config->get_rule_level( $rule );
			if ( 'off' === $level ) {
				if ( ! in_array( $rule, $explicit, true ) ) {
					continue;
				}
				// --only wins over "off": run the rule with its default levels.
				$level = null;
			}
			$rules[ $rule ] = $level;
		}

		return $rules;
	}

	/**
	 * Prints the result and sets the exit code.
	 *
	 * @param array  $result Linter result.
	 * @param string $slug   Theme directory name.
	 * @param string $format Output format.
	 * @return void
	 */
	private function output( array $result, $slug, $format ) {
		$findings = array();
		foreach ( $result['findings'] as $finding ) {
			$findings[] = array_map( array( $this, 'clean' ), $finding );
		}

		$counts = array_count_values( wp_list_pluck( $findings, 'level' ) );
		$errors = isset( $counts['error'] ) ? $counts['error'] : 0;
		$warns  = isset( $counts['warning'] ) ? $counts['warning'] : 0;

		$summary = sprintf(
			/* translators: 1: theme directory name, 2: number of errors, 3: number of warnings, 4: number of files. */
			__( '%1$s: %2$d error(s), %3$d warning(s), %4$d file(s) checked.', 'morbeus-devtools' ),
			$this->clean( $slug ),
			$errors,
			$warns,
			$result['files_checked']
		);

		// JSON lists these in its own keys. In the other formats the warnings go
		// to STDERR, so they never mix with the CSV rows or the summary line.
		if ( 'json' !== $format ) {
			$this->warn_incomplete( $result );
		}

		if ( 'json' === $format ) {
			\WP_CLI::line(
				wp_json_encode(
					array(
						'theme'         => $this->clean( $slug ),
						'files_checked' => $result['files_checked'],
						'errors'        => $errors,
						'warnings'      => $warns,
						'skipped'       => array_map( array( $this, 'clean' ), $result['skipped'] ),
						'unverified'    => array_map( array( $this, 'clean' ), $result['unverified'] ),
						'findings'      => array_map(
							function ( $finding ) {
								$finding['line'] = (int) $finding['line'];
								return $finding;
							},
							$findings
						),
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
				)
			);
		} elseif ( 'csv' === $format ) {
			\WP_CLI\Utils\format_items( 'csv', $findings, array( 'level', 'rule', 'file', 'line', 'message' ) );
		} elseif ( 'summary' === $format ) {
			\WP_CLI::line( $summary );
		} else {
			if ( $findings ) {
				\WP_CLI\Utils\format_items( 'table', $findings, array( 'level', 'rule', 'file', 'line', 'message' ) );
			}
			if ( $errors ) {
				\WP_CLI::error( $summary, false );
			} elseif ( $warns ) {
				\WP_CLI::warning( $summary );
			} else {
				\WP_CLI::success( $summary );
			}
		}

		if ( $errors ) {
			\WP_CLI::halt( 1 );
		}
	}

	/**
	 * Warns about what the lint could not read or verify.
	 *
	 * @param array $result Linter result.
	 * @return void
	 */
	private function warn_incomplete( array $result ) {
		foreach ( $result['skipped'] as $file ) {
			/* translators: %s: file path relative to the themes directory. */
			\WP_CLI::warning( sprintf( __( '%s was skipped or only partly scanned: it is unreadable, larger than 1 MB or too complex to parse.', 'morbeus-devtools' ), $this->clean( $file ) ) );
		}
		if ( $result['unverified'] ) {
			/* translators: %s: comma-separated list of file:line, relative to the themes directory. */
			\WP_CLI::warning( sprintf( __( 'Not verified, because PHP builds the preset name or the block attributes are not valid JSON: %s', 'morbeus-devtools' ), $this->clean( implode( ', ', $result['unverified'] ) ) ) );
		}
	}

	/**
	 * Removes control characters (such as terminal escape sequences) from
	 * text that comes from theme files before it is printed.
	 *
	 * @param mixed $value Value.
	 * @return mixed Cleaned string, or the value unchanged when it is not a string.
	 */
	private function clean( $value ) {
		if ( ! is_string( $value ) ) {
			return $value;
		}
		return preg_replace( '/[\x00-\x1F\x7F]|\xC2[\x80-\x9F]/', '', $value );
	}
}
