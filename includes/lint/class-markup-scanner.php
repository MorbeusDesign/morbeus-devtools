<?php
/**
 * Extracts preset references and literal style values from theme files.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Lint;

defined( 'ABSPATH' ) || exit;

/**
 * Text scanner for block markup, CSS and JSON.
 *
 * Files are read as plain text and never executed: pattern files are PHP,
 * but including them would run their code. Block comments are matched with
 * the same expression the core block parser uses.
 */
class Markup_Scanner {

	/**
	 * Block comment delimiter, as in WP_Block_Parser::next_token().
	 */
	const BLOCK_COMMENT = '/<!--\s+(?P<closer>\/)?wp:(?P<namespace>[a-z][a-z0-9_-]*\/)?(?P<name>[a-z][a-z0-9_-]*)\s+(?P<attrs>{(?:(?:[^}]+|}+(?=})|(?!}\s+\/?-->).)*+)?}\s+)?(?P<void>\/)?-->/s';

	/**
	 * Top-level block attributes whose value is a preset slug.
	 */
	const SLUG_ATTRIBUTES = array(
		'backgroundColor'        => 'color',
		'textColor'              => 'color',
		'borderColor'            => 'color',
		'overlayColor'           => 'color',
		'iconColor'              => 'color',
		'iconBackgroundColor'    => 'color',
		'overlayBackgroundColor' => 'color',
		'overlayTextColor'       => 'color',
		'gradient'               => 'gradient',
		'fontSize'               => 'font-size',
		'fontFamily'             => 'font-family',
	);

	/**
	 * Keys under style.spacing whose values are spacing sizes.
	 */
	const SPACING_KEYS = array( 'padding', 'margin', 'blockGap', 'top', 'right', 'bottom', 'left', 'horizontal', 'vertical' );

	/**
	 * CSS keywords that some blocks store in slug attributes (e.g. iconColor).
	 */
	const CSS_KEYWORDS = array( 'currentcolor', 'transparent', 'inherit', 'initial', 'unset', 'revert', 'revert-layer' );

	/**
	 * Stands for a PHP tag inside block attributes. A control character is
	 * not allowed unescaped in JSON, so it cannot be part of the attributes.
	 */
	const PHP_MARK = "\x1A";

	/**
	 * Offsets of line starts, for offset-to-line lookups.
	 *
	 * @var int[]
	 */
	private $line_starts = array();

	/**
	 * File content.
	 *
	 * @var string
	 */
	private $content;

	/**
	 * Whether a regular expression failed (e.g. PCRE backtracking limit).
	 *
	 * @var bool
	 */
	private $failed = false;

	/**
	 * Constructor.
	 *
	 * @param string $content File content.
	 */
	public function __construct( $content ) {
		$this->content     = (string) $content;
		$this->line_starts = array( 0 );

		if ( preg_match_all( '/\n/', $this->content, $matches, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $matches[0] as $match ) {
				$this->line_starts[] = $match[1] + 1;
			}
		}
	}

	/**
	 * Preset references written as var:preset|type|slug or var(--wp--preset--type--slug).
	 *
	 * A slug completed by code, such as accent-<?php echo $n; ?>, is dynamic:
	 * "slug" then holds only the part that is written in the file.
	 *
	 * @return array[] Each with type, slug, line, dynamic.
	 */
	public function find_variable_references() {
		$found = array();

		// WordPress writes "--" as \u002d\u002d inside block attributes. The
		// replacement never adds or removes a line, but it moves offsets, so
		// lines are counted in the text that is searched.
		$text = str_ireplace( '\u002d', '-', $this->content );
		$self = $text === $this->content ? $this : new self( $text );

		$patterns = array(
			'/var:preset\|([a-z0-9-]+)\|([A-Za-z0-9_-]*)/',
			'/var\(\s*--wp--preset--([a-z0-9-]+?)--([A-Za-z0-9_-]*)/',
		);

		foreach ( $patterns as $pattern ) {
			$count = preg_match_all( $pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
			if ( false === $count ) {
				$this->failed = true;
				continue;
			}
			foreach ( $matches as $match ) {
				$slug    = $match[2][0];
				$dynamic = $this->is_completed_by_code( $slug, substr( $text, $match[0][1] + strlen( $match[0][0] ), 2 ) );
				if ( '' === $slug && ! $dynamic ) {
					continue;
				}
				$found[] = array(
					'type'    => $match[1][0],
					'slug'    => $slug,
					'line'    => $self->line_of( $match[0][1] ),
					'dynamic' => $dynamic,
				);
			}
		}

		return $found;
	}

	/**
	 * Slugs used in core class names such as has-contrast-color.
	 *
	 * The split between slug and suffix can be ambiguous, so both readings are
	 * returned. This list is only used to decide that a preset is in use.
	 *
	 * @return array[] Each with type and slug.
	 */
	public function find_class_references() {
		$suffixes = array(
			'background-color'    => 'color',
			'border-color'        => 'color',
			'color'               => 'color',
			'font-size'           => 'font-size',
			'font-family'         => 'font-family',
			'gradient-background' => 'gradient',
		);
		$pattern  = '/has-([a-z0-9-]+?)-(' . implode( '|', array_map( 'preg_quote', array_keys( $suffixes ) ) ) . ')\b/';
		$greedy   = '/has-([a-z0-9-]+)-(' . implode( '|', array_map( 'preg_quote', array_keys( $suffixes ) ) ) . ')\b/';
		$found    = array();

		foreach ( array( $pattern, $greedy ) as $regex ) {
			if ( preg_match_all( $regex, $this->content, $matches, PREG_SET_ORDER ) ) {
				foreach ( $matches as $match ) {
					$found[] = array(
						'type' => $suffixes[ $match[2] ],
						'slug' => $match[1],
					);
				}
			}
		}

		return $found;
	}

	/**
	 * Scans block comments for slug attributes and literal style values.
	 *
	 * @return array {
	 *     @type array[] $references Slug attributes: type, slug, line, block, dynamic.
	 *     @type array[] $literals   Literal values: type, value, line, block, attribute.
	 *     @type int[]   $unreadable Lines of blocks whose attributes could not be decoded.
	 * }
	 */
	public function scan_blocks() {
		$result = array(
			'references' => array(),
			'literals'   => array(),
			'unreadable' => array(),
		);

		$count = preg_match_all( self::BLOCK_COMMENT, $this->content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
		if ( false === $count ) {
			$this->failed = true;
		}
		if ( ! $count ) {
			return $result;
		}

		foreach ( $matches as $match ) {
			if ( empty( $match['attrs'][0] ) || '' !== $match['closer'][0] ) {
				continue;
			}

			$line  = $this->line_of( $match[0][1] );
			$attrs = $this->decode_attributes( $match['attrs'][0] );
			if ( null === $attrs ) {
				$result['unreadable'][] = $line;
				continue;
			}

			$block = ( '' !== $match['namespace'][0] ? $match['namespace'][0] : 'core/' ) . $match['name'][0];

			foreach ( self::SLUG_ATTRIBUTES as $attribute => $type ) {
				if ( ! isset( $attrs[ $attribute ] ) || ! is_string( $attrs[ $attribute ] ) ) {
					continue;
				}
				$parts   = explode( self::PHP_MARK, $attrs[ $attribute ], 2 );
				$dynamic = isset( $parts[1] );
				if ( $this->looks_like_slug( $parts[0] ) || ( $dynamic && '' === $parts[0] ) ) {
					$result['references'][] = array(
						'type'    => $type,
						'slug'    => $parts[0],
						'line'    => $line,
						'block'   => $block,
						'dynamic' => $dynamic,
					);
				}
			}

			if ( isset( $attrs['style'] ) && is_array( $attrs['style'] ) ) {
				$this->collect_literals( $attrs['style'], array( 'style' ), $line, $block, $result['literals'] );
			}
		}

		return $result;
	}

	/**
	 * Decodes block attributes that may contain PHP tags, without running them.
	 *
	 * Inside a string a tag becomes PHP_MARK, so callers can tell that the
	 * value is incomplete; elsewhere it stands for a whole value and becomes
	 * null. When that is not valid JSON, for example because PHP prints
	 * whole attributes, the tags are dropped instead.
	 *
	 * @param string $raw Attributes as written in the block comment.
	 * @return array|null Attributes, or null when they cannot be decoded.
	 */
	private function decode_attributes( $raw ) {
		$marked = (string) preg_replace( '/<\?(?:php\b|=)?.*?(?:\?>|$)/s', self::PHP_MARK, $raw );
		$json   = preg_replace_callback(
			'/"(?:[^"\\\\]|\\\\.)*+"|' . self::PHP_MARK . '/s',
			function ( $token ) {
				return self::PHP_MARK === $token[0] ? 'null' : str_replace( self::PHP_MARK, '\u001a', $token[0] );
			},
			$marked
		);

		$attrs = json_decode( (string) $json, true );
		if ( ! is_array( $attrs ) ) {
			$attrs = json_decode( str_replace( self::PHP_MARK, '', $marked ), true );
		}
		return is_array( $attrs ) ? $attrs : null;
	}

	/**
	 * Whether the slug found in a file is completed by code: a PHP tag, a
	 * placeholder or a string that is joined to something else.
	 *
	 * @param string $slug Slug as written, possibly empty.
	 * @param string $next The two characters after it.
	 * @return bool
	 */
	private function is_completed_by_code( $slug, $next ) {
		if ( in_array( $next, array( '<?', '${', '{$' ), true ) || ( '' !== $next && false !== strpos( '%$', $next[0] ) ) ) {
			return true;
		}
		return ( '' === $slug || '-' === substr( $slug, -1 ) ) && '' !== $next && false !== strpos( '\'"', $next[0] );
	}

	/**
	 * Whether part of the file could not be scanned.
	 *
	 * @return bool
	 */
	public function failed() {
		return $this->failed;
	}

	/**
	 * Line number (1-based) of a byte offset.
	 *
	 * @param int $offset Byte offset.
	 * @return int
	 */
	public function line_of( $offset ) {
		$low  = 0;
		$high = count( $this->line_starts ) - 1;

		while ( $low < $high ) {
			$mid = (int) ceil( ( $low + $high ) / 2 );
			if ( $this->line_starts[ $mid ] <= $offset ) {
				$low = $mid;
			} else {
				$high = $mid - 1;
			}
		}

		return $low + 1;
	}

	/**
	 * Line of the first match of a regular expression, or 0 when there is none.
	 *
	 * @param string $regex Regular expression.
	 * @return int
	 */
	public function line_of_pattern( $regex ) {
		if ( preg_match( $regex, $this->content, $match, PREG_OFFSET_CAPTURE ) ) {
			return $this->line_of( $match[0][1] );
		}
		return 0;
	}

	/**
	 * Line where a preset is defined in a theme.json file, or 0 when it is
	 * not written there (for example when it comes from spacingScale).
	 *
	 * Only the lists of the preset's own type are searched, because presets
	 * of different types often share a slug.
	 *
	 * @param string $key  Key that holds the list of presets, such as "palette".
	 * @param string $slug Preset slug.
	 * @return int
	 */
	public function line_of_preset( $key, $slug ) {
		$slug_regex = '/"slug"\s*:\s*' . preg_quote( wp_json_encode( (string) $slug ), '/' ) . '/';
		// A key followed by a balanced JSON list; brackets in strings do not count.
		$list_regex = '/"' . preg_quote( $key, '/' ) . '"\s*:\s*(\[(?:[^\[\]"]++|"(?:[^"\\\\]|\\\\.)*+"|(?1))*+\])/s';

		$count = preg_match_all( $list_regex, $this->content, $lists, PREG_OFFSET_CAPTURE );
		if ( false === $count ) {
			// Too complex for PCRE: the first match in the file is a fair guess.
			return $this->line_of_pattern( $slug_regex );
		}
		foreach ( $lists[1] as $list ) {
			if ( preg_match( $slug_regex, $list[0], $match, PREG_OFFSET_CAPTURE ) ) {
				return $this->line_of( $list[1] + $match[0][1] );
			}
		}
		return 0;
	}

	/**
	 * Replaces CSS comments with spaces, so that what they mention does not
	 * count as code. Line breaks stay, so line numbers do not change.
	 *
	 * @param string $css CSS.
	 * @return string
	 */
	public static function blank_css_comments( $css ) {
		// Strings and url() are matched first: a comment cannot start in them.
		$blanked = preg_replace_callback(
			'~"(?:[^"\\\\\n]|\\\\.)*+"|\'(?:[^\'\\\\\n]|\\\\.)*+\'|url\(\s*+[^"\'\s)][^)]*+\)|/\*.*?(?:\*/|$)~is',
			function ( $token ) {
				return 0 === strpos( $token[0], '/*' ) ? preg_replace( '/[^\n]/', ' ', $token[0] ) : $token[0];
			},
			(string) $css
		);
		return null === $blanked ? (string) $css : $blanked;
	}

	/**
	 * Walks a style attribute and records literal colours, font sizes and spacing values.
	 *
	 * @param array    $node     Current node.
	 * @param string[] $path     Keys from the attributes root to the node.
	 * @param int      $line     Line of the block comment.
	 * @param string   $block    Block name.
	 * @param array    $literals Collected literals (by reference).
	 * @return void
	 */
	private function collect_literals( array $node, array $path, $line, $block, array &$literals ) {
		foreach ( $node as $key => $value ) {
			$key_path = array_merge( $path, array( (string) $key ) );

			if ( is_array( $value ) ) {
				$this->collect_literals( $value, $key_path, $line, $block, $literals );
				continue;
			}

			if ( ! is_string( $value ) || '' === trim( $value ) || 0 === strpos( $value, 'var:' ) || false !== strpos( $value, self::PHP_MARK ) ) {
				continue;
			}

			$type = null;
			if ( preg_match( '/^\s*#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})\s*$/i', $value ) ) {
				$type = 'color';
			} elseif ( 'fontSize' === $key && in_array( 'typography', $path, true ) ) {
				$type = 'font-size';
			} elseif ( in_array( 'spacing', $path, true ) && in_array( (string) $key, self::SPACING_KEYS, true ) ) {
				$type = 'spacing';
			}

			if ( null !== $type ) {
				$literals[] = array(
					'type'      => $type,
					'value'     => $value,
					'line'      => $line,
					'block'     => $block,
					'attribute' => implode( '.', $key_path ),
				);
			}
		}
	}

	/**
	 * Whether an attribute value is a slug rather than a CSS value.
	 *
	 * Some blocks store either a slug or a literal in the same attribute.
	 *
	 * @param string $value Attribute value.
	 * @return bool
	 */
	private function looks_like_slug( $value ) {
		return preg_match( '/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $value ) && ! in_array( strtolower( $value ), self::CSS_KEYWORDS, true );
	}
}
