<?php
/**
 * Plugin settings stored in one option, with their defaults and validation.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and sanitizes the settings of the DevTools "Settings" view.
 *
 * All settings live in one array option, so that a site gets a single row
 * in wp_options. Values are always read through get(), which falls back to
 * the default when a value is missing or invalid.
 */
final class Options {

	/**
	 * Option name.
	 */
	const OPTION = 'morbeus_devtools_settings';

	/**
	 * Most entries kept in the list of presets allowed to stay unused.
	 */
	const MAX_PRESETS = 200;

	/**
	 * Highest number of points a finding can take off a score.
	 */
	const MAX_WEIGHT = 100;

	/**
	 * Settings and their defaults.
	 *
	 * - lint_allow_unused: presets the unused-presets lint rule skips, as
	 *   "slug" (any type) or "type|slug";
	 * - memory_limit:      minimum PHP memory_limit of the pre-launch check;
	 * - weight_major:      points a serious finding takes off a score
	 *                      (site status warning, lint error);
	 * - weight_minor:      points a minor finding takes off a score
	 *                      (site status note, lint warning);
	 * - keep_data:         keep the settings when the plugin is deleted.
	 */
	const DEFAULTS = array(
		'lint_allow_unused' => array(),
		'memory_limit'      => '256M',
		'weight_major'      => 25,
		'weight_minor'      => 5,
		'keep_data'         => false,
	);

	/**
	 * Every setting, stored values over defaults.
	 *
	 * @return array{lint_allow_unused: string[], memory_limit: string, weight_major: int, weight_minor: int, keep_data: bool}
	 */
	public static function all() {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();

		$out = self::DEFAULTS;

		if ( isset( $stored['lint_allow_unused'] ) ) {
			$out['lint_allow_unused'] = self::preset_list( $stored['lint_allow_unused'] )['valid'];
		}
		if ( isset( $stored['memory_limit'] ) && null !== self::memory_limit( $stored['memory_limit'] ) ) {
			$out['memory_limit'] = self::memory_limit( $stored['memory_limit'] );
		}
		foreach ( array( 'weight_major', 'weight_minor' ) as $key ) {
			if ( isset( $stored[ $key ] ) && null !== self::weight( $stored[ $key ] ) ) {
				$out[ $key ] = self::weight( $stored[ $key ] );
			}
		}
		if ( isset( $stored['keep_data'] ) ) {
			$out['keep_data'] = (bool) $stored['keep_data'];
		}

		return $out;
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting name, a key of DEFAULTS.
	 * @return mixed Value, or null for an unknown key.
	 */
	public static function get( $key ) {
		$all = self::all();
		return array_key_exists( $key, $all ) ? $all[ $key ] : null;
	}

	/**
	 * Sanitize callback of the option (Settings API).
	 *
	 * Starts from the stored values, so a field missing from the request
	 * keeps its value, and an invalid value is refused with an error message
	 * instead of being saved.
	 *
	 * @param mixed $input Submitted value.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$out   = self::all();
		$input = is_array( $input ) ? $input : array();

		if ( array_key_exists( 'lint_allow_unused', $input ) ) {
			$list                     = self::preset_list( $input['lint_allow_unused'] );
			$out['lint_allow_unused'] = $list['valid'];
			if ( $list['invalid'] ) {
				self::error(
					'lint_allow_unused',
					sprintf(
						/* translators: %s: comma-separated list of entries. */
						__( 'These presets were left out because they are not a slug or "type|slug": %s', 'morbeus-devtools' ),
						implode( ', ', $list['invalid'] )
					)
				);
			}
		}

		// Presets ticked in the list of the last analysis are added to the list.
		if ( isset( $input['lint_allow_unused_pick'] ) && is_array( $input['lint_allow_unused_pick'] ) ) {
			$picked                   = self::preset_list( $input['lint_allow_unused_pick'] )['valid'];
			$out['lint_allow_unused'] = array_slice( array_values( array_unique( array_merge( $out['lint_allow_unused'], $picked ) ) ), 0, self::MAX_PRESETS );
		}

		if ( array_key_exists( 'memory_limit', $input ) ) {
			$value = self::memory_limit( $input['memory_limit'] );
			if ( null === $value ) {
				self::error( 'memory_limit', __( 'The minimum memory_limit must be a number of bytes, or a number followed by K, M or G, for example 256M. The previous value was kept.', 'morbeus-devtools' ) );
			} else {
				$out['memory_limit'] = $value;
			}
		}

		foreach ( array( 'weight_major', 'weight_minor' ) as $key ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$value = self::weight( $input[ $key ] );
			if ( null === $value ) {
				self::error(
					$key,
					sprintf(
						/* translators: %d: highest accepted number. */
						__( 'Points per finding must be a whole number from 0 to %d. The previous value was kept.', 'morbeus-devtools' ),
						self::MAX_WEIGHT
					)
				);
			} else {
				$out[ $key ] = $value;
			}
		}

		if ( array_key_exists( 'keep_data', $input ) ) {
			$out['keep_data'] = is_scalar( $input['keep_data'] ) && '1' === (string) $input['keep_data'];
		}

		return $out;
	}

	/**
	 * Splits and validates a list of presets.
	 *
	 * Accepts a string with one entry per line (commas also separate) or an
	 * array. An entry is a slug, for example "warning", or a type and a slug,
	 * for example "color|warning". Duplicates are dropped.
	 *
	 * @param mixed $value Submitted or stored value.
	 * @return array{valid: string[], invalid: string[]}
	 */
	public static function preset_list( $value ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\r\n,]+/', $value );
		}
		$valid   = array();
		$invalid = array();

		foreach ( is_array( $value ) ? $value : array() as $entry ) {
			if ( ! is_scalar( $entry ) ) {
				continue;
			}
			$entry = trim( (string) $entry );
			if ( '' === $entry ) {
				continue;
			}
			$clean = self::preset_entry( $entry );
			if ( null === $clean ) {
				// Shown back to the user: keep it short and plain text.
				$invalid[] = sanitize_text_field( mb_substr( $entry, 0, 60 ) );
			} elseif ( ! in_array( $clean, $valid, true ) && count( $valid ) < self::MAX_PRESETS ) {
				$valid[] = $clean;
			}
		}

		return array(
			'valid'   => $valid,
			'invalid' => array_values( array_filter( $invalid, 'strlen' ) ),
		);
	}

	/**
	 * Validates one preset entry: "slug" or "type|slug".
	 *
	 * The type is lowercase kebab case as in theme.json ("font-size");
	 * the slug may also use camel case and underscores, as theme.json allows.
	 *
	 * @param string $entry Entry.
	 * @return string|null Normalized entry, or null when it is not valid.
	 */
	public static function preset_entry( $entry ) {
		$entry = trim( (string) $entry );
		if ( ! preg_match( '/^(?:([a-z][a-z0-9-]*)\s*\|\s*)?([A-Za-z0-9][A-Za-z0-9_-]*)$/', $entry, $match ) || strlen( $entry ) > 100 ) {
			return null;
		}
		return '' === $match[1] ? $match[2] : $match[1] . '|' . $match[2];
	}

	/**
	 * Validates a memory size: bytes, or a number with K, M or G.
	 *
	 * @param mixed $value Value.
	 * @return string|null Normalized value such as "256M", or null.
	 */
	public static function memory_limit( $value ) {
		if ( ! is_scalar( $value ) ) {
			return null;
		}
		$value = strtoupper( trim( (string) $value ) );
		if ( ! preg_match( '/^[1-9][0-9]{0,8}[KMG]?$/', $value ) ) {
			return null;
		}
		return $value;
	}

	/**
	 * Validates points per finding: a whole number from 0 to MAX_WEIGHT.
	 *
	 * @param mixed $value Value.
	 * @return int|null
	 */
	public static function weight( $value ) {
		if ( is_int( $value ) ) {
			$value = (string) $value;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^\s*[0-9]{1,3}\s*$/', $value ) ) {
			return null;
		}
		$value = (int) $value;
		return $value <= self::MAX_WEIGHT ? $value : null;
	}

	/**
	 * Adds a Settings API error message for a field.
	 *
	 * @param string $field   Setting name.
	 * @param string $message Message.
	 * @return void
	 */
	private static function error( $field, $message ) {
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( self::OPTION, 'morbeus-devtools-' . str_replace( '_', '-', $field ), $message, 'error' );
		}
	}
}
