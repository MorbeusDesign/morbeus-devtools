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
	 * @return array[] Each with type, slug, line.
	 */
	public function find_variable_references() {
		$found = array();

		$patterns = array(
			'/var:preset\|([a-z0-9-]+)\|([A-Za-z0-9_-]+)/',
			'/var\(\s*--wp--preset--([a-z0-9-]+?)--([A-Za-z0-9_-]+)/',
		);

		foreach ( $patterns as $pattern ) {
			$count = preg_match_all( $pattern, $this->content, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
			if ( false === $count ) {
				$this->failed = true;
				continue;
			}
			foreach ( $matches as $match ) {
				$found[] = $this->reference( $match[1][0], $match[2][0], $match[0][1] );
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
	 *     @type array[] $references Slug attributes: type, slug, line, block.
	 *     @type array[] $literals   Literal values: type, value, line, block, attribute.
	 * }
	 */
	public function scan_blocks() {
		$result = array(
			'references' => array(),
			'literals'   => array(),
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

			// Patterns may print values with PHP inside the attributes; drop the PHP
			// tags so the rest can be decoded. The code is never run.
			$json  = preg_replace( '/<\?(?:php\b|=)?.*?(?:\?>|$)/s', '', $match['attrs'][0] );
			$attrs = json_decode( (string) $json, true );
			if ( ! is_array( $attrs ) ) {
				continue;
			}

			$line  = $this->line_of( $match[0][1] );
			$block = ( '' !== $match['namespace'][0] ? $match['namespace'][0] : 'core/' ) . $match['name'][0];

			foreach ( self::SLUG_ATTRIBUTES as $attribute => $type ) {
				if ( isset( $attrs[ $attribute ] ) && is_string( $attrs[ $attribute ] ) && $this->looks_like_slug( $attrs[ $attribute ] ) ) {
					$result['references'][] = array(
						'type'  => $type,
						'slug'  => $attrs[ $attribute ],
						'line'  => $line,
						'block' => $block,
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

			if ( ! is_string( $value ) || '' === trim( $value ) || 0 === strpos( $value, 'var:' ) ) {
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

	/**
	 * Builds a reference entry.
	 *
	 * @param string $type   Preset type.
	 * @param string $slug   Slug.
	 * @param int    $offset Byte offset.
	 * @return array
	 */
	private function reference( $type, $slug, $offset ) {
		return array(
			'type' => $type,
			'slug' => $slug,
			'line' => $this->line_of( $offset ),
		);
	}
}
