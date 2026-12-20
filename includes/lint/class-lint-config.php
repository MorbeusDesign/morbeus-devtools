<?php
/**
 * Lint configuration (optional morbeus-devtools.json in the theme root).
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Lint;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and validates the "lint" section of the optional configuration file.
 *
 * Example:
 *
 *     {
 *       "lint": {
 *         "paths": [ "templates", "parts", "patterns" ],
 *         "ignore": [ "patterns/legacy-*.php" ],
 *         "rules": { "unused-presets": "off", "hardcoded-values": "error" },
 *         "allowUnused": [ "warning", "color|error" ]
 *       }
 *     }
 *
 * Problems in the file are returned as a WP_Error, which the command turns
 * into exit code 2 (invalid configuration). Unknown keys are refused rather
 * than ignored, so a typo never silently changes what is checked.
 */
class Lint_Config {

	/**
	 * Configuration file name, looked up in the root of the linted theme.
	 */
	const FILE_NAME = 'morbeus-devtools.json';

	/**
	 * Rule ids, in the order they run.
	 */
	const RULES = array( 'schema', 'unknown-presets', 'hardcoded-values', 'unused-presets', 'style-variations' );

	/**
	 * Accepted values for a rule in "rules".
	 */
	const LEVELS = array( 'error', 'warning', 'off' );

	/**
	 * Error code of configuration errors.
	 */
	const ERROR_CODE = 'morbeus_devtools_lint_config';

	/**
	 * Directories (relative to the theme root) that hold block markup.
	 *
	 * @var string[]
	 */
	private $paths = array( 'templates', 'parts', 'patterns' );

	/**
	 * Glob patterns (relative to the theme root) of files to skip.
	 *
	 * @var string[]
	 */
	private $ignore = array();

	/**
	 * Level overrides keyed by rule id.
	 *
	 * @var array<string,string>
	 */
	private $rules = array();

	/**
	 * Presets the unused-presets rule skips: "slug" or "type|slug".
	 *
	 * @var string[]
	 */
	private $allow_unused = array();

	/**
	 * Whether the configuration file sets "allowUnused". The file then wins
	 * over the list saved in the DevTools settings.
	 *
	 * @var bool
	 */
	private $allow_unused_from_file = false;

	/**
	 * Whether a configuration file was found.
	 *
	 * @var bool
	 */
	private $loaded = false;

	/**
	 * Loads the configuration of a theme, or the defaults when there is no file.
	 *
	 * @param string $theme_dir Absolute path of the theme root.
	 * @return Lint_Config|\WP_Error Error when the file exists but is invalid.
	 */
	public static function from_theme_dir( $theme_dir ) {
		$config = new self();
		$file   = trailingslashit( $theme_dir ) . self::FILE_NAME;

		if ( ! file_exists( $file ) && ! is_link( $file ) ) {
			return $config;
		}

		if ( is_link( $file ) || ! is_file( $file ) || ! is_readable( $file ) ) {
			return self::error( __( 'the file cannot be read (symbolic links are not followed).', 'morbeus-devtools' ) );
		}

		// Local file inside the theme directory, never a URL.
		$json = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$data = json_decode( (string) $json, true );

		if ( ! is_array( $data ) ) {
			/* translators: %s: JSON error message. */
			return self::error( sprintf( __( 'not valid JSON: %s.', 'morbeus-devtools' ), json_last_error_msg() ) );
		}

		$config->loaded = true;

		if ( ! array_key_exists( 'lint', $data ) ) {
			return $config;
		}

		$applied = $config->apply( $data['lint'] );
		return is_wp_error( $applied ) ? $applied : $config;
	}

	/**
	 * Loads the configuration of a theme, then fills what the file leaves
	 * out with the site's DevTools settings.
	 *
	 * This is what `wp devtools lint` and the Lint tab use. from_theme_dir()
	 * alone reads only the file.
	 *
	 * @param string $theme_dir Absolute path of the theme root.
	 * @return Lint_Config|\WP_Error Error when the file exists but is invalid.
	 */
	public static function for_site( $theme_dir ) {
		$config = self::from_theme_dir( $theme_dir );
		if ( is_wp_error( $config ) ) {
			return $config;
		}
		if ( ! $config->allow_unused_from_file ) {
			$config->allow_unused = (array) \Morbeus_DevTools\Options::get( 'lint_allow_unused' );
		}
		return $config;
	}

	/**
	 * Builds a configuration from an already decoded "lint" section.
	 *
	 * @param mixed $lint Decoded "lint" value.
	 * @return Lint_Config|\WP_Error
	 */
	public static function from_array( $lint ) {
		$config  = new self();
		$applied = $config->apply( $lint );
		return is_wp_error( $applied ) ? $applied : $config;
	}

	/**
	 * Validates and applies the "lint" section.
	 *
	 * @param mixed $lint Decoded "lint" value.
	 * @return true|\WP_Error
	 */
	private function apply( $lint ) {
		if ( ! is_array( $lint ) || ( $lint && wp_is_numeric_array( $lint ) ) ) {
			return self::error( __( '"lint" must be an object.', 'morbeus-devtools' ) );
		}

		$unknown = array_diff( array_keys( $lint ), array( 'paths', 'ignore', 'rules', 'allowUnused' ) );
		if ( $unknown ) {
			/* translators: %s: comma-separated list of keys. */
			return self::error( sprintf( __( 'unknown key(s) in "lint": %s. Allowed: paths, ignore, rules, allowUnused.', 'morbeus-devtools' ), implode( ', ', $unknown ) ) );
		}

		if ( array_key_exists( 'paths', $lint ) ) {
			$paths = self::string_list( $lint['paths'], 'paths' );
			if ( is_wp_error( $paths ) ) {
				return $paths;
			}
			if ( ! $paths ) {
				return self::error( __( '"lint.paths" must list at least one directory.', 'morbeus-devtools' ) );
			}
			$this->paths = array();
			foreach ( $paths as $path ) {
				$normalized = self::validate_path( $path );
				if ( is_wp_error( $normalized ) ) {
					return $normalized;
				}
				$this->paths[] = $normalized;
			}
		}

		if ( array_key_exists( 'ignore', $lint ) ) {
			$ignore = self::string_list( $lint['ignore'], 'ignore' );
			if ( is_wp_error( $ignore ) ) {
				return $ignore;
			}
			$this->ignore = array_map( array( __CLASS__, 'normalize_relative' ), $ignore );
		}

		if ( array_key_exists( 'rules', $lint ) ) {
			if ( ! is_array( $lint['rules'] ) || ( $lint['rules'] && wp_is_numeric_array( $lint['rules'] ) ) ) {
				return self::error( __( '"lint.rules" must be an object.', 'morbeus-devtools' ) );
			}
			foreach ( $lint['rules'] as $rule => $level ) {
				if ( ! in_array( $rule, self::RULES, true ) ) {
					/* translators: 1: rule id, 2: comma-separated list of rule ids. */
					return self::error( sprintf( __( 'unknown rule "%1$s". Available rules: %2$s.', 'morbeus-devtools' ), $rule, implode( ', ', self::RULES ) ) );
				}
				if ( ! is_string( $level ) || ! in_array( $level, self::LEVELS, true ) ) {
					/* translators: %s: rule id. */
					return self::error( sprintf( __( 'rule "%s" must be "error", "warning" or "off".', 'morbeus-devtools' ), $rule ) );
				}
				$this->rules[ $rule ] = $level;
			}
		}

		if ( array_key_exists( 'allowUnused', $lint ) ) {
			$list = $lint['allowUnused'];
			if ( ! is_array( $list ) || ( $list && ! wp_is_numeric_array( $list ) ) ) {
				return self::error( __( '"lint.allowUnused" must be a list of preset slugs, such as "warning" or "color|warning".', 'morbeus-devtools' ) );
			}
			$this->allow_unused = array();
			foreach ( $list as $entry ) {
				$clean = is_string( $entry ) ? \Morbeus_DevTools\Options::preset_entry( $entry ) : null;
				if ( null === $clean ) {
					/* translators: %s: entry from the configuration file. */
					return self::error( sprintf( __( '"lint.allowUnused" entry %s is not a slug or "type|slug".', 'morbeus-devtools' ), wp_json_encode( $entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) );
				}
				$this->allow_unused[] = $clean;
			}
			$this->allow_unused           = array_values( array_unique( $this->allow_unused ) );
			$this->allow_unused_from_file = true;
		}

		return true;
	}

	/**
	 * Returns a list of non-empty strings, or an error.
	 *
	 * @param mixed  $value Decoded value.
	 * @param string $key   Key name, for the error message.
	 * @return string[]|\WP_Error
	 */
	private static function string_list( $value, $key ) {
		if ( ! is_array( $value ) ) {
			$value = array( $value );
		}
		foreach ( $value as $item ) {
			if ( ! is_string( $item ) || '' === trim( $item ) ) {
				/* translators: %s: configuration key. */
				return self::error( sprintf( __( '"lint.%s" must be a list of non-empty strings.', 'morbeus-devtools' ), $key ) );
			}
		}
		return array_values( array_unique( $value ) );
	}

	/**
	 * Validates a directory relative to the theme root.
	 *
	 * Absolute paths and ".." segments are refused so that the linter never
	 * reads outside the theme.
	 *
	 * @param string $path Relative path.
	 * @return string|\WP_Error Normalised relative path.
	 */
	private static function validate_path( $path ) {
		$normalized = self::normalize_relative( $path );
		$segments   = explode( '/', $normalized );

		if ( '' === $normalized || preg_match( '#^([a-zA-Z]:|/|\\\\)#', trim( $path ) ) || in_array( '..', $segments, true ) ) {
			/* translators: %s: path from the configuration file. */
			return self::error( sprintf( __( '"lint.paths" entry "%s" must be a directory inside the theme.', 'morbeus-devtools' ), $path ) );
		}

		return $normalized;
	}

	/**
	 * Normalises a relative path: forward slashes, no leading "./" or slashes.
	 *
	 * @param string $path Relative path.
	 * @return string
	 */
	private static function normalize_relative( $path ) {
		$path = str_replace( '\\', '/', trim( $path ) );
		$path = preg_replace( '#/+#', '/', $path );
		$path = preg_replace( '#^(\./)+#', '', $path );
		return trim( $path, '/' );
	}

	/**
	 * Builds a configuration error, prefixed with the file name.
	 *
	 * @param string $text Message.
	 * @return \WP_Error
	 */
	private static function error( $text ) {
		return new \WP_Error( self::ERROR_CODE, self::FILE_NAME . ': ' . $text );
	}

	/**
	 * Markup directories.
	 *
	 * @return string[]
	 */
	public function get_paths() {
		return $this->paths;
	}

	/**
	 * Ignore patterns.
	 *
	 * @return string[]
	 */
	public function get_ignore() {
		return $this->ignore;
	}

	/**
	 * Level override for a rule, or null when the file does not set one.
	 *
	 * @param string $rule Rule id.
	 * @return string|null "error", "warning", "off" or null.
	 */
	public function get_rule_level( $rule ) {
		return isset( $this->rules[ $rule ] ) ? $this->rules[ $rule ] : null;
	}

	/**
	 * Presets the unused-presets rule skips.
	 *
	 * @return string[] Entries "slug" or "type|slug".
	 */
	public function get_allow_unused() {
		return $this->allow_unused;
	}

	/**
	 * Whether the configuration file sets "allowUnused".
	 *
	 * @return bool
	 */
	public function has_allow_unused_in_file() {
		return $this->allow_unused_from_file;
	}

	/**
	 * Whether a preset may stay unused.
	 *
	 * Slugs are compared in kebab case, as the linter does everywhere.
	 *
	 * @param string $type Preset type, for example "color".
	 * @param string $slug Preset slug.
	 * @return bool
	 */
	public function allows_unused( $type, $slug ) {
		$slug = Preset_Catalog::normalize_slug( $slug );
		foreach ( $this->allow_unused as $entry ) {
			$parts = explode( '|', $entry, 2 );
			if ( 2 === count( $parts ) ) {
				if ( $parts[0] === $type && Preset_Catalog::normalize_slug( $parts[1] ) === $slug ) {
					return true;
				}
			} elseif ( Preset_Catalog::normalize_slug( $parts[0] ) === $slug ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a configuration file was found.
	 *
	 * @return bool
	 */
	public function is_loaded() {
		return $this->loaded;
	}

	/**
	 * Whether a theme-relative file path matches an ignore pattern.
	 *
	 * A pattern matches with shell wildcards (* also crosses "/"), or as a
	 * directory prefix: "patterns/legacy" skips everything inside it.
	 *
	 * @param string $relative Path relative to the theme root, forward slashes.
	 * @return bool
	 */
	public function is_ignored( $relative ) {
		foreach ( $this->ignore as $pattern ) {
			if ( fnmatch( $pattern, $relative ) || 0 === strpos( $relative, rtrim( $pattern, '/' ) . '/' ) ) {
				return true;
			}
		}
		return false;
	}
}
