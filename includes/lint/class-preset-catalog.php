<?php
/**
 * Preset catalog built from theme.json data.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Lint;

defined( 'ABSPATH' ) || exit;

/**
 * Lists the presets (colours, font sizes, spacing sizes, ...) that a
 * theme.json document defines, at the root and per block.
 *
 * The data goes through WP_Theme_JSON first, so the catalog follows the
 * running WordPress version: schema migration, sanitisation, presets
 * generated from spacingScale and the list of preset types
 * (WP_Theme_JSON::PRESETS_METADATA) all come from core.
 */
class Preset_Catalog {

	/**
	 * Presets keyed by type, then by kebab-case slug.
	 *
	 * Each entry: slug (as written), value (string or null), block (block
	 * name or null for the root), source (label of the document).
	 *
	 * @var array<string,array<string,array>>
	 */
	private $presets = array();

	/**
	 * Builds a catalog from a decoded theme.json document.
	 *
	 * @param array  $data   Decoded theme.json (or style variation) data.
	 * @param string $source Label stored with each preset, e.g. "theme".
	 * @return Preset_Catalog
	 */
	public static function from_theme_json( array $data, $source ) {
		$theme_json = new \WP_Theme_JSON( $data, 'theme' );
		return self::from_raw( $theme_json->get_raw_data(), 'theme', $source );
	}

	/**
	 * Builds a catalog of the presets WordPress core ships by default.
	 *
	 * @return Preset_Catalog
	 */
	public static function from_core() {
		$core = \WP_Theme_JSON_Resolver::get_core_data();
		return self::from_raw( $core->get_raw_data(), 'default', 'core' );
	}

	/**
	 * Builds a catalog from WP_Theme_JSON raw data, where presets are keyed by origin.
	 *
	 * @param array  $raw    Raw data from WP_Theme_JSON::get_raw_data().
	 * @param string $origin Origin key to read ("theme" or "default").
	 * @param string $source Label stored with each preset.
	 * @return Preset_Catalog
	 */
	private static function from_raw( array $raw, $origin, $source ) {
		$catalog  = new self();
		$settings = isset( $raw['settings'] ) && is_array( $raw['settings'] ) ? $raw['settings'] : array();

		$nodes = array( '' => $settings );
		if ( isset( $settings['blocks'] ) && is_array( $settings['blocks'] ) ) {
			foreach ( $settings['blocks'] as $block => $block_settings ) {
				if ( is_array( $block_settings ) ) {
					$nodes[ $block ] = $block_settings;
				}
			}
		}

		foreach ( $nodes as $block => $node ) {
			foreach ( self::get_preset_metadata() as $type => $meta ) {
				$list = _wp_array_get( $node, array_merge( $meta['path'], array( $origin ) ), null );
				if ( ! is_array( $list ) ) {
					continue;
				}
				foreach ( $list as $preset ) {
					if ( ! is_array( $preset ) || ! isset( $preset['slug'] ) || ! is_scalar( $preset['slug'] ) ) {
						continue;
					}
					$slug  = (string) $preset['slug'];
					$value = isset( $preset[ $meta['value_key'] ] ) && is_scalar( $preset[ $meta['value_key'] ] ) ? (string) $preset[ $meta['value_key'] ] : null;

					$catalog->add( $type, $slug, $value, '' === $block ? null : $block, $source );
				}
			}
		}

		return $catalog;
	}

	/**
	 * Preset types supported by the running WordPress version.
	 *
	 * @return array<string,array> Keyed by type (e.g. "color", "font-size"),
	 *                             each with "path" and "value_key".
	 */
	public static function get_preset_metadata() {
		static $types = null;

		if ( null !== $types ) {
			return $types;
		}

		$types = array();
		foreach ( \WP_Theme_JSON::PRESETS_METADATA as $meta ) {
			if ( ! empty( $meta['css_vars'] ) && preg_match( '/^--wp--preset--([a-z0-9-]+)--\$slug$/', $meta['css_vars'], $match ) ) {
				$type = $match[1];
			} else {
				// Duotone has no CSS variable of its own but is still referenced as var:preset|duotone|slug.
				$type = (string) end( $meta['path'] );
			}

			$types[ $type ] = array(
				'path'      => $meta['path'],
				// Font sizes use a value function instead of a value key; their value is "size".
				'value_key' => isset( $meta['value_key'] ) ? $meta['value_key'] : 'size',
			);
		}

		return $types;
	}

	/**
	 * Adds a preset.
	 *
	 * @param string      $type   Preset type.
	 * @param string      $slug   Slug as written.
	 * @param string|null $value  Preset value.
	 * @param string|null $block  Block name for block-level presets.
	 * @param string      $source Source label.
	 * @return void
	 */
	public function add( $type, $slug, $value, $block, $source ) {
		$key = self::normalize_slug( $slug );
		if ( '' === $key || isset( $this->presets[ $type ][ $key ] ) ) {
			return;
		}
		$this->presets[ $type ][ $key ] = array(
			'type'   => $type,
			'slug'   => $slug,
			'value'  => $value,
			'block'  => $block,
			'source' => $source,
		);
	}

	/**
	 * Adds every preset of another catalog that is not defined here yet.
	 *
	 * @param Preset_Catalog $other Catalog to merge.
	 * @return Preset_Catalog This catalog.
	 */
	public function merge( Preset_Catalog $other ) {
		foreach ( $other->all() as $preset ) {
			$this->add( $preset['type'], $preset['slug'], $preset['value'], $preset['block'], $preset['source'] );
		}
		return $this;
	}

	/**
	 * Whether a preset exists.
	 *
	 * @param string $type Preset type.
	 * @param string $slug Slug, in any case style.
	 * @return bool
	 */
	public function has( $type, $slug ) {
		return isset( $this->presets[ $type ][ self::normalize_slug( $slug ) ] );
	}

	/**
	 * All presets as a flat list.
	 *
	 * @return array[]
	 */
	public function all() {
		$all = array();
		foreach ( $this->presets as $by_slug ) {
			foreach ( $by_slug as $preset ) {
				$all[] = $preset;
			}
		}
		return $all;
	}

	/**
	 * Presets of one type whose normalised value equals the given value.
	 *
	 * @param string $type  Preset type.
	 * @param string $value Normalised value (see normalize_value()).
	 * @return array[]
	 */
	public function find_by_value( $type, $value ) {
		$found = array();
		if ( empty( $this->presets[ $type ] ) ) {
			return $found;
		}
		foreach ( $this->presets[ $type ] as $preset ) {
			if ( null !== $preset['value'] && self::normalize_value( $preset['value'] ) === $value ) {
				$found[] = $preset;
			}
		}
		return $found;
	}

	/**
	 * Normalises a slug the way core builds CSS variables and class names.
	 *
	 * @param string $slug Slug.
	 * @return string
	 */
	public static function normalize_slug( $slug ) {
		return _wp_to_kebab_case( (string) $slug );
	}

	/**
	 * Normalises a CSS value for comparison: lowercase, no whitespace,
	 * hex colours expanded to six or eight digits.
	 *
	 * @param string $value CSS value.
	 * @return string
	 */
	public static function normalize_value( $value ) {
		$value = strtolower( preg_replace( '/\s+/', '', (string) $value ) );

		if ( preg_match( '/^#([0-9a-f]{3,4})$/', $value, $match ) ) {
			$expanded = '';
			foreach ( str_split( $match[1] ) as $char ) {
				$expanded .= $char . $char;
			}
			$value = '#' . $expanded;
		}

		return $value;
	}
}
