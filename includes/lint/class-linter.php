<?php
/**
 * Design system linter for a block theme.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Lint;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the lint rules against the files of one theme and returns findings.
 *
 * Read-only: it lists and reads files inside the theme (and its parent, if
 * any) and never writes anything. Symbolic links are not followed, so the
 * linter cannot be pointed at files outside the theme directories.
 */
class Linter {

	/**
	 * Files larger than this are skipped (bytes).
	 */
	const MAX_FILE_SIZE = 1048576;

	/**
	 * Directory names that are never scanned.
	 */
	const SKIP_DIRS = array( 'node_modules', 'vendor' );

	/**
	 * File extensions searched for preset references (used by unused-presets).
	 */
	const REFERENCE_EXTENSIONS = array( 'html', 'php', 'css', 'json', 'js' );

	/**
	 * Preset types that a style variation is expected to restate in full:
	 * leaving one out keeps the base value, which breaks a colour scheme.
	 */
	const VARIATION_COMPLETE_TYPES = array( 'color', 'gradient' );

	/**
	 * Preset types that are offered as choices in the editor rather than
	 * referenced by slug, so they are never reported as unused.
	 */
	const UNUSED_EXEMPT_TYPES = array( 'aspect-ratio' );

	/**
	 * Linted theme: slug and dir.
	 *
	 * @var array
	 */
	private $theme;

	/**
	 * Parent theme (slug and dir), or null.
	 *
	 * @var array|null
	 */
	private $parent;

	/**
	 * Configuration.
	 *
	 * @var Lint_Config
	 */
	private $config;

	/**
	 * Rules to run, with their level override (null keeps each finding's default).
	 *
	 * @var array<string,string|null>
	 */
	private $rules;

	/**
	 * Collected findings.
	 *
	 * @var array[]
	 */
	private $findings = array();

	/**
	 * Files skipped (too large, unreadable) or not fully scanned.
	 *
	 * @var string[]
	 */
	private $skipped = array();

	/**
	 * Places that were read but could not be checked, as "file:line":
	 * preset slugs built with PHP and block attributes that are not JSON.
	 *
	 * @var string[]
	 */
	private $unverified = array();

	/**
	 * File contents cache, keyed by absolute path (null when skipped).
	 *
	 * @var array<string,string|null>
	 */
	private $contents = array();

	/**
	 * Files of the linted theme and of its parent.
	 *
	 * @var array<string,string[]>
	 */
	private $files = array(
		'theme'  => array(),
		'parent' => array(),
	);

	/**
	 * Preset references found in every file, keyed by "type|slug" (lazy).
	 *
	 * @var array<string,bool>|null
	 */
	private $used = null;

	/**
	 * Beginnings of preset slugs that PHP completes, such as "accent-" in
	 * accent-<?php echo $n; ?>, as "type|start" (filled with $used).
	 *
	 * @var array<string,bool>
	 */
	private $used_starts = array();

	/**
	 * Presets reported by unused-presets, as "type|slug", so that the
	 * DevTools settings can offer to keep them.
	 *
	 * @var string[]
	 */
	private $unused = array();

	/**
	 * Scanner cache, keyed by absolute path.
	 *
	 * @var array<string,Markup_Scanner>
	 */
	private $scanners = array();

	/**
	 * Constructor.
	 *
	 * @param array       $theme        Linted theme: array( 'slug' => ..., 'dir' => ... ).
	 * @param array|null  $parent_theme Parent theme with the same keys, or null.
	 * @param Lint_Config $config       Configuration.
	 * @param array       $rules        Rule id => level override ("error", "warning") or null.
	 */
	public function __construct( array $theme, $parent_theme, Lint_Config $config, array $rules ) {
		$this->theme  = $theme;
		$this->parent = $parent_theme;
		$this->config = $config;
		$this->rules  = $rules;
	}

	/**
	 * Runs the selected rules.
	 *
	 * @return array {
	 *     @type array[]  $findings      Each with level, rule, file, line, message.
	 *     @type int      $files_checked Number of theme files linted.
	 *     @type string[] $skipped       Files and folders that were not read.
	 *     @type string[] $unverified    Places that could not be checked, as "file:line".
	 *     @type string[] $unused        Unused presets, as "type|slug".
	 * }
	 */
	public function run() {
		$this->findings    = array();
		$this->skipped     = array();
		$this->unverified  = array();
		$this->used        = null;
		$this->used_starts = array();

		$files        = $this->list_files( $this->theme, true );
		$parent_files = $this->parent ? $this->list_files( $this->parent, false ) : array();
		$this->files  = array(
			'theme'  => $files,
			'parent' => $parent_files,
		);

		$markup     = array();
		$css        = array();
		$json       = array();
		$variations = array();
		foreach ( $files as $relative ) {
			$extension = strtolower( pathinfo( $relative, PATHINFO_EXTENSION ) );
			if ( in_array( $extension, array( 'html', 'php' ), true ) && $this->in_markup_paths( $relative ) ) {
				$markup[] = $relative;
			} elseif ( 'css' === $extension ) {
				$css[] = $relative;
			} elseif ( 'json' === $extension && preg_match( '#^styles/.+\.json$#', $relative ) ) {
				$variations[] = $relative;
			}
		}
		if ( in_array( 'theme.json', $files, true ) ) {
			$json[] = 'theme.json';
		}
		$json = array_merge( $json, $variations );

		// theme.json of the linted theme.
		$theme_data = null;
		if ( in_array( 'theme.json', $files, true ) ) {
			list( $theme_data, $error ) = $this->decode_json( $this->theme, 'theme.json' );
			if ( null === $theme_data ) {
				// Nothing else can be checked without the presets: always an error.
				$this->add( 'schema', 'error', $this->theme, 'theme.json', 1, $error, true );
				return $this->result( $markup, $css, $json );
			}
			if ( $this->runs( 'schema' ) ) {
				$this->check_schema( $theme_data );
			}
		}

		$own    = $theme_data ? Preset_Catalog::from_theme_json( $theme_data, 'theme' ) : new Preset_Catalog();
		$base   = ( new Preset_Catalog() )->merge( $own );
		$parent = null;
		if ( $this->parent && in_array( 'theme.json', $parent_files, true ) ) {
			list( $parent ) = $this->decode_json( $this->parent, 'theme.json' );
			if ( null !== $parent ) {
				$base->merge( Preset_Catalog::from_theme_json( $parent, 'parent' ) );
			}
		}
		$known = ( new Preset_Catalog() )->merge( $base )->merge( Preset_Catalog::from_core() );

		// Presets that style variations add are valid inside those files only.
		$variation_catalogs = array();
		foreach ( $variations as $relative ) {
			list( $data, $error ) = $this->decode_json( $this->theme, $relative );
			if ( null === $data ) {
				if ( $this->runs( 'style-variations' ) ) {
					$this->add( 'style-variations', 'error', $this->theme, $relative, 1, $error );
				}
				continue;
			}
			$variation_catalogs[ $relative ] = Preset_Catalog::from_theme_json( $data, 'variation' );
			if ( $this->runs( 'style-variations' ) ) {
				$this->check_variation( $relative, $variation_catalogs[ $relative ], $own );
			}
		}

		if ( $this->runs( 'unknown-presets' ) || $this->runs( 'hardcoded-values' ) ) {
			foreach ( array_merge( $markup, $css, $json ) as $relative ) {
				$catalog = $known;
				if ( isset( $variation_catalogs[ $relative ] ) ) {
					$catalog = ( new Preset_Catalog() )->merge( $known )->merge( $variation_catalogs[ $relative ] );
				}
				$this->check_file( $relative, in_array( $relative, $markup, true ), $catalog, $base );
			}
		}

		if ( $this->runs( 'unused-presets' ) && $theme_data ) {
			$this->check_unused( $own );
		}

		return $this->result( $markup, $css, $json );
	}

	/**
	 * Builds the run result, sorted by file and line.
	 *
	 * @param string[] $markup Markup files.
	 * @param string[] $css    CSS files.
	 * @param string[] $json   JSON files.
	 * @return array
	 */
	private function result( array $markup, array $css, array $json ) {
		$findings = $this->findings;
		usort(
			$findings,
			function ( $a, $b ) {
				return array( $a['file'], $a['line'], $a['rule'], $a['message'] ) <=> array( $b['file'], $b['line'], $b['rule'], $b['message'] );
			}
		);

		return array(
			'findings'      => $findings,
			'files_checked' => count( array_unique( array_merge( $markup, $css, $json ) ) ),
			'skipped'       => array_values( array_unique( $this->skipped ) ),
			'unverified'    => array_values( array_unique( $this->unverified ) ),
			'unused'        => array_values( array_unique( $this->unused ) ),
		);
	}

	/**
	 * Rule "schema": $schema, version and keys of theme.json.
	 *
	 * @param array $data Decoded theme.json.
	 * @return void
	 */
	private function check_schema( array $data ) {
		$scanner = $this->scanner( $this->theme, 'theme.json' );
		$latest  = \WP_Theme_JSON::LATEST_SCHEMA;

		if ( ! isset( $data['$schema'] ) ) {
			$this->add( 'schema', 'warning', $this->theme, 'theme.json', 1, __( 'Missing "$schema": add it to get validation and autocompletion in editors.', 'morbeus-devtools' ) );
		}

		if ( ! isset( $data['version'] ) ) {
			$this->add( 'schema', 'error', $this->theme, 'theme.json', 1, __( 'Missing "version".', 'morbeus-devtools' ) );
		} else {
			$line = max( 1, $scanner->line_of_pattern( '/"version"\s*:/' ) );
			if ( ! is_int( $data['version'] ) ) {
				$this->add( 'schema', 'error', $this->theme, 'theme.json', $line, __( '"version" must be an integer.', 'morbeus-devtools' ) );
			} elseif ( $data['version'] > $latest ) {
				/* translators: 1: version in theme.json, 2: latest version supported by WordPress. */
				$this->add( 'schema', 'error', $this->theme, 'theme.json', $line, sprintf( __( 'Version %1$d is not supported by this WordPress version (latest: %2$d).', 'morbeus-devtools' ), $data['version'], $latest ) );
			} elseif ( $data['version'] < $latest ) {
				/* translators: 1: version in theme.json, 2: latest version supported by WordPress. */
				$this->add( 'schema', 'warning', $this->theme, 'theme.json', $line, sprintf( __( 'Version %1$d is outdated: the latest is %2$d.', 'morbeus-devtools' ), $data['version'], $latest ) );
			}
		}

		$top_level = array_merge( \WP_Theme_JSON::VALID_TOP_LEVEL_KEYS, array( '$schema' ) );
		foreach ( array_keys( $data ) as $key ) {
			if ( ! in_array( $key, $top_level, true ) ) {
				$this->add_unknown_key( $scanner, (string) $key );
			}
		}

		if ( isset( $data['settings'] ) && is_array( $data['settings'] ) ) {
			$this->check_keys( $scanner, $data['settings'], \WP_Theme_JSON::VALID_SETTINGS, 'settings', array( 'blocks' ) );
		}
		if ( isset( $data['styles'] ) && is_array( $data['styles'] ) ) {
			$this->check_keys( $scanner, $data['styles'], \WP_Theme_JSON::VALID_STYLES, 'styles', array( 'blocks', 'elements', 'variations' ) );
		}
	}

	/**
	 * Reports keys that WordPress does not recognise, two levels deep.
	 *
	 * @param Markup_Scanner $scanner Scanner of theme.json.
	 * @param array          $data    Section data.
	 * @param array          $valid   Valid keys (a WP_Theme_JSON::VALID_* constant).
	 * @param string         $prefix  Path of the section, for messages.
	 * @param string[]       $extra   Keys that are valid but not listed in $valid.
	 * @return void
	 */
	private function check_keys( Markup_Scanner $scanner, array $data, array $valid, $prefix, array $extra ) {
		foreach ( $data as $key => $value ) {
			$key = (string) $key;
			if ( in_array( $key, $extra, true ) ) {
				continue;
			}
			if ( ! array_key_exists( $key, $valid ) ) {
				$this->add_unknown_key( $scanner, $prefix . '.' . $key );
				continue;
			}
			if ( is_array( $valid[ $key ] ) && is_array( $value ) && ! wp_is_numeric_array( $value ) ) {
				foreach ( array_keys( $value ) as $sub_key ) {
					if ( ! array_key_exists( (string) $sub_key, $valid[ $key ] ) ) {
						$this->add_unknown_key( $scanner, $prefix . '.' . $key . '.' . $sub_key );
					}
				}
			}
		}
	}

	/**
	 * Adds an "unknown key" schema finding.
	 *
	 * @param Markup_Scanner $scanner Scanner of theme.json.
	 * @param string         $path    Dotted key path.
	 * @return void
	 */
	private function add_unknown_key( Markup_Scanner $scanner, $path ) {
		$parts = explode( '.', $path );
		$last  = end( $parts );
		$line  = max( 1, $scanner->line_of_pattern( '/"' . preg_quote( $last, '/' ) . '"\s*:/' ) );

		/* translators: %s: dotted key path such as settings.color.foo. */
		$this->add( 'schema', 'warning', $this->theme, 'theme.json', $line, sprintf( __( 'Unknown key "%s": this WordPress version ignores it.', 'morbeus-devtools' ), $path ) );
	}

	/**
	 * Rule "style-variations": a variation that restates the colour or
	 * gradient presets but leaves out ones the theme uses.
	 *
	 * Those presets keep their base value when the variation is active, so
	 * they usually clash with the variation's colour scheme. Presets that
	 * exist only in a variation are not reported here: if block markup uses
	 * them, unknown-presets reports it, because they are undefined in the
	 * default style.
	 *
	 * @param string         $relative  Variation file.
	 * @param Preset_Catalog $variation Presets defined by the variation.
	 * @param Preset_Catalog $own       Presets of the theme's own theme.json.
	 * @return void
	 */
	private function check_variation( $relative, Preset_Catalog $variation, Preset_Catalog $own ) {
		$restated = array();
		foreach ( $variation->all() as $preset ) {
			if ( null === $preset['block'] ) {
				$restated[ $preset['type'] ] = true;
			}
		}

		$missing = array();
		foreach ( $own->all() as $preset ) {
			if ( null !== $preset['block'] || ! in_array( $preset['type'], self::VARIATION_COMPLETE_TYPES, true ) || empty( $restated[ $preset['type'] ] ) ) {
				continue;
			}
			if ( $variation->has( $preset['type'], $preset['slug'] ) || ! $this->is_used( $preset['type'], $preset['slug'] ) ) {
				continue;
			}
			$missing[ $preset['type'] ][] = $preset['slug'];
		}

		$types   = Preset_Catalog::get_preset_metadata();
		$scanner = $this->scanner( $this->theme, $relative );
		foreach ( $missing as $type => $slugs ) {
			$key  = (string) end( $types[ $type ]['path'] );
			$line = $scanner ? max( 1, $scanner->line_of_pattern( '/"' . preg_quote( $key, '/' ) . '"\s*:/' ) ) : 1;
			$this->add(
				'style-variations',
				'warning',
				$this->theme,
				$relative,
				$line,
				sprintf(
					/* translators: 1: preset type, 2: comma-separated preset slugs. */
					__( 'Redefines the %1$s presets but leaves out %2$s, used by the theme: with this variation they keep their theme.json values.', 'morbeus-devtools' ),
					$type,
					'"' . implode( '", "', $slugs ) . '"'
				)
			);
		}
	}

	/**
	 * Rules "unknown-presets" and "hardcoded-values" for one file.
	 *
	 * @param string         $relative  File relative to the theme root.
	 * @param bool           $is_markup Whether the file holds block markup.
	 * @param Preset_Catalog $known     Every preset that can be referenced.
	 * @param Preset_Catalog $base      Presets defined by the theme (and parent).
	 * @return void
	 */
	private function check_file( $relative, $is_markup, Preset_Catalog $known, Preset_Catalog $base ) {
		$scanner = $this->scanner( $this->theme, $relative );
		if ( null === $scanner ) {
			return;
		}

		$references = $scanner->find_variable_references();
		$blocks     = $is_markup ? $scanner->scan_blocks() : array(
			'references' => array(),
			'literals'   => array(),
			'unreadable' => array(),
		);
		$references = array_merge( $references, $blocks['references'] );
		$unverified = array_merge( $blocks['unreadable'], wp_list_pluck( wp_list_filter( $references, array( 'dynamic' => true ) ), 'line' ) );
		sort( $unverified );
		foreach ( $unverified as $line ) {
			$this->unverified[] = $this->theme['slug'] . '/' . $relative . ':' . $line;
		}
		if ( $scanner->failed() ) {
			$this->skipped[] = $this->theme['slug'] . '/' . $relative;
		}

		if ( $this->runs( 'unknown-presets' ) ) {
			$types   = Preset_Catalog::get_preset_metadata();
			$unknown = array();
			foreach ( $references as $reference ) {
				// The full slug is known only when the code runs.
				if ( $reference['dynamic'] ) {
					continue;
				}
				if ( isset( $types[ $reference['type'] ] ) && $known->has( $reference['type'], $reference['slug'] ) ) {
					continue;
				}
				$key = $reference['type'] . '|' . Preset_Catalog::normalize_slug( $reference['slug'] );
				if ( ! isset( $unknown[ $key ] ) ) {
					$unknown[ $key ] = $reference + array( 'count' => 0 );
				}
				$unknown[ $key ]['line']   = min( $unknown[ $key ]['line'], $reference['line'] );
				$unknown[ $key ]['count'] += 1;
			}

			foreach ( $unknown as $reference ) {
				if ( ! isset( $types[ $reference['type'] ] ) ) {
					/* translators: 1: preset type, 2: preset slug. */
					$message = sprintf( __( 'Unknown preset type "%1$s" (in reference to "%2$s").', 'morbeus-devtools' ), $reference['type'], $reference['slug'] );
				} else {
					/* translators: 1: preset type, 2: preset slug. */
					$message = sprintf( __( 'Unknown %1$s preset "%2$s": no theme.json defines it.', 'morbeus-devtools' ), $reference['type'], $reference['slug'] );
				}
				if ( $reference['count'] > 1 ) {
					/* translators: %d: number of occurrences in the file. */
					$message .= ' ' . sprintf( __( '(%d occurrences)', 'morbeus-devtools' ), $reference['count'] );
				}
				$this->add( 'unknown-presets', 'error', $this->theme, $relative, $reference['line'], $message );
			}
		}

		if ( $this->runs( 'hardcoded-values' ) ) {
			foreach ( $blocks['literals'] as $literal ) {
				$matches = $base->find_by_value( $literal['type'], Preset_Catalog::normalize_value( $literal['value'] ) );
				if ( ! $matches ) {
					continue;
				}
				$suggestions = array();
				foreach ( $matches as $preset ) {
					$suggestions[] = 'var:preset|' . $preset['type'] . '|' . $preset['slug'];
				}
				$this->add(
					'hardcoded-values',
					'warning',
					$this->theme,
					$relative,
					$literal['line'],
					sprintf(
						/* translators: 1: block name, 2: attribute path, 3: CSS value, 4: suggested preset references. */
						__( '%1$s %2$s uses "%3$s", which matches a preset: use %4$s.', 'morbeus-devtools' ),
						$literal['block'],
						$literal['attribute'],
						trim( $literal['value'] ),
						implode( ' / ', array_unique( $suggestions ) )
					)
				);
			}
		}
	}

	/**
	 * Preset references in every text file of the theme and its parent.
	 *
	 * @return array<string,bool> Keyed by "type|kebab-slug".
	 */
	private function get_used_references() {
		if ( null !== $this->used ) {
			return $this->used;
		}

		$this->used = array();
		$sources    = array();
		foreach ( $this->files['theme'] as $relative ) {
			$sources[] = array( $this->theme, $relative );
		}
		foreach ( $this->files['parent'] as $relative ) {
			$sources[] = array( $this->parent, $relative );
		}

		foreach ( $sources as $source ) {
			list( $theme, $relative ) = $source;
			if ( ! in_array( strtolower( pathinfo( $relative, PATHINFO_EXTENSION ) ), self::REFERENCE_EXTENSIONS, true ) ) {
				continue;
			}
			$scanner = $this->scanner( $theme, $relative );
			if ( null === $scanner ) {
				continue;
			}
			$blocks     = $scanner->scan_blocks();
			$references = array_merge( $scanner->find_variable_references(), $scanner->find_class_references(), $blocks['references'] );
			foreach ( $references as $reference ) {
				if ( empty( $reference['dynamic'] ) ) {
					$this->used[ $reference['type'] . '|' . Preset_Catalog::normalize_slug( $reference['slug'] ) ] = true;
				} elseif ( '' !== $reference['slug'] ) {
					$end = '-' === substr( $reference['slug'], -1 ) ? '-' : '';

					$this->used_starts[ $reference['type'] . '|' . Preset_Catalog::normalize_slug( $reference['slug'] ) . $end ] = true;
				}
			}
		}

		return $this->used;
	}

	/**
	 * Whether a file references a preset, or builds a slug with PHP that
	 * begins like it and so may reference it.
	 *
	 * @param string $type Preset type.
	 * @param string $slug Preset slug.
	 * @return bool
	 */
	private function is_used( $type, $slug ) {
		$used = $this->get_used_references();
		$key  = $type . '|' . Preset_Catalog::normalize_slug( $slug );
		if ( isset( $used[ $key ] ) ) {
			return true;
		}
		foreach ( array_keys( $this->used_starts ) as $start ) {
			if ( 0 === strpos( $key, $start ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Rule "unused-presets": presets of the theme's own theme.json that no file references.
	 *
	 * @param Preset_Catalog $own Presets defined by the linted theme.
	 * @return void
	 */
	private function check_unused( Preset_Catalog $own ) {
		$theme_json = $this->scanner( $this->theme, 'theme.json' );
		foreach ( $own->all() as $preset ) {
			if ( in_array( $preset['type'], self::UNUSED_EXEMPT_TYPES, true ) || $this->is_used( $preset['type'], $preset['slug'] ) ) {
				continue;
			}
			// Kept on purpose: listed in "allowUnused" or in the DevTools settings.
			if ( $this->config->allows_unused( $preset['type'], $preset['slug'] ) ) {
				continue;
			}
			$line = $theme_json ? $theme_json->line_of_pattern( $this->slug_pattern( $preset['slug'] ) ) : 0;
			if ( 0 === $line ) {
				// Generated from spacingScale, not written in theme.json.
				continue;
			}
			$this->unused[] = $preset['type'] . '|' . $preset['slug'];
			$this->add(
				'unused-presets',
				'warning',
				$this->theme,
				'theme.json',
				$line,
				/* translators: 1: preset type, 2: preset slug. */
				sprintf( __( 'The %1$s preset "%2$s" is not used by any template, part, pattern, style or script.', 'morbeus-devtools' ), $preset['type'], $preset['slug'] )
			);
		}
	}

	/**
	 * Lists the regular files of a theme, relative to its root.
	 *
	 * Skips dot directories, node_modules, vendor, symbolic links and, for the
	 * linted theme, the ignore patterns of the configuration. Folders that
	 * cannot be read are added to the skipped files.
	 *
	 * @param array $theme        Theme (slug and dir).
	 * @param bool  $apply_ignore Whether to apply the ignore patterns.
	 * @return string[] Relative paths with forward slashes, sorted.
	 */
	private function list_files( array $theme, $apply_ignore ) {
		$root  = realpath( $theme['dir'] );
		$files = array();
		if ( false === $root || ! is_dir( $root ) ) {
			return $files;
		}
		if ( ! is_readable( $root ) ) {
			$this->skipped[] = $theme['slug'];
			return $files;
		}

		$directory = new \RecursiveDirectoryIterator( $root, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_FILEINFO );
		$filter    = new \RecursiveCallbackFilterIterator(
			$directory,
			function ( $file ) use ( $root, $theme, $apply_ignore ) {
				/**
				 * Current entry.
				 *
				 * @var \SplFileInfo $file
				 */
				if ( $file->isLink() ) {
					return false;
				}
				if ( $file->isDir() ) {
					$name = $file->getFilename();
					if ( '.' === $name[0] || in_array( $name, self::SKIP_DIRS, true ) ) {
						return false;
					}
					if ( ! $file->isReadable() ) {
						$relative = self::relative_path( $file, $root );
						if ( ! $apply_ignore || ! $this->config->is_ignored( $relative ) ) {
							$this->skipped[] = $theme['slug'] . '/' . $relative;
						}
						return false;
					}
					return true;
				}
				return $file->isFile();
			}
		);

		foreach ( new \RecursiveIteratorIterator( $filter ) as $file ) {
			$relative = self::relative_path( $file, $root );
			if ( $apply_ignore && $this->config->is_ignored( $relative ) ) {
				continue;
			}
			$files[] = $relative;
		}

		sort( $files );
		return $files;
	}

	/**
	 * Path of a file relative to the theme root, with forward slashes.
	 *
	 * @param \SplFileInfo $file File.
	 * @param string       $root Real path of the theme root.
	 * @return string
	 */
	private static function relative_path( \SplFileInfo $file, $root ) {
		return str_replace( '\\', '/', substr( $file->getPathname(), strlen( $root ) + 1 ) );
	}

	/**
	 * Whether a file is inside one of the configured markup directories.
	 *
	 * @param string $relative File relative to the theme root.
	 * @return bool
	 */
	private function in_markup_paths( $relative ) {
		foreach ( $this->config->get_paths() as $path ) {
			if ( 0 === strpos( $relative, $path . '/' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Reads a file of a theme, with caching and size limits.
	 *
	 * @param array  $theme    Theme (slug and dir).
	 * @param string $relative File relative to the theme root.
	 * @return string|null Content, or null when the file is skipped.
	 */
	private function read( array $theme, $relative ) {
		$path = trailingslashit( $theme['dir'] ) . $relative;
		if ( array_key_exists( $path, $this->contents ) ) {
			return $this->contents[ $path ];
		}

		$content = null;
		$size    = is_link( $path ) ? false : filesize( $path );
		if ( false !== $size && $size <= self::MAX_FILE_SIZE && is_readable( $path ) ) {
			// Local file inside the theme directory, never a URL.
			$read    = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$content = false === $read ? null : $read;
		}

		if ( null === $content ) {
			$this->skipped[] = $theme['slug'] . '/' . $relative;
		}

		$this->contents[ $path ] = $content;
		return $content;
	}

	/**
	 * Scanner for a file, or null when it cannot be read.
	 *
	 * @param array  $theme    Theme (slug and dir).
	 * @param string $relative File relative to the theme root.
	 * @return Markup_Scanner|null
	 */
	private function scanner( array $theme, $relative ) {
		$path = trailingslashit( $theme['dir'] ) . $relative;
		if ( ! isset( $this->scanners[ $path ] ) ) {
			$content = $this->read( $theme, $relative );
			if ( null === $content ) {
				return null;
			}
			$this->scanners[ $path ] = new Markup_Scanner( $content );
		}
		return $this->scanners[ $path ];
	}

	/**
	 * Decodes a JSON file of a theme.
	 *
	 * @param array  $theme    Theme (slug and dir).
	 * @param string $relative File relative to the theme root.
	 * @return array Two items: the decoded object (or null) and an error message (or null).
	 */
	private function decode_json( array $theme, $relative ) {
		$content = $this->read( $theme, $relative );
		if ( null === $content ) {
			return array( null, __( 'The file could not be read or is larger than 1 MB.', 'morbeus-devtools' ) );
		}

		$data = json_decode( $content, true );
		if ( is_array( $data ) && ( ! $data || ! wp_is_numeric_array( $data ) ) ) {
			return array( $data, null );
		}

		$detail = JSON_ERROR_NONE === json_last_error() ? __( 'the document must be a JSON object', 'morbeus-devtools' ) : json_last_error_msg();

		/* translators: %s: JSON error message. */
		return array( null, sprintf( __( 'Invalid JSON: %s.', 'morbeus-devtools' ), $detail ) );
	}

	/**
	 * Regular expression that finds the definition of a slug in JSON.
	 *
	 * @param string $slug Slug.
	 * @return string
	 */
	private function slug_pattern( $slug ) {
		return '/"slug"\s*:\s*' . preg_quote( wp_json_encode( (string) $slug ), '/' ) . '/';
	}

	/**
	 * Whether a rule runs in this lint.
	 *
	 * @param string $rule Rule id.
	 * @return bool
	 */
	private function runs( $rule ) {
		return array_key_exists( $rule, $this->rules );
	}

	/**
	 * Records a finding.
	 *
	 * @param string $rule     Rule id.
	 * @param string $level    Default level for this finding.
	 * @param array  $theme    Theme the file belongs to.
	 * @param string $relative File relative to the theme root.
	 * @param int    $line     Line number.
	 * @param string $message  Message.
	 * @param bool   $locked   True when the level cannot be overridden.
	 * @return void
	 */
	private function add( $rule, $level, array $theme, $relative, $line, $message, $locked = false ) {
		$override = isset( $this->rules[ $rule ] ) ? $this->rules[ $rule ] : null;

		$this->findings[] = array(
			'level'   => ( null !== $override && ! $locked ) ? $override : $level,
			'rule'    => $rule,
			'file'    => $theme['slug'] . '/' . $relative,
			'line'    => (int) $line,
			'message' => $message,
		);
	}
}
