<?php
/**
 * Module registry and loader.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps track of the available modules, which ones are enabled, and boots
 * enabled modules in the contexts they declare.
 */
class Module_Registry {

	/**
	 * Option that stores the list of enabled module ids.
	 */
	const OPTION = 'morbeus_devtools_modules';

	/**
	 * Registered modules, keyed by id.
	 *
	 * @var Module[]
	 */
	private $modules = array();

	/**
	 * Ids of modules that have already been booted in this request.
	 *
	 * @var bool[]
	 */
	private $booted = array();

	/**
	 * Registers a module.
	 *
	 * @param Module $module Module instance.
	 * @return bool True on success, false if the id is invalid or already taken.
	 */
	public function register( Module $module ) {
		$id = $module->get_id();

		if ( ! is_string( $id ) || ! preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $id ) ) {
			_doing_it_wrong(
				__METHOD__,
				esc_html__( 'Module ids may only contain lowercase letters, digits and single hyphens.', 'morbeus-devtools' ),
				'0.1.0'
			);
			return false;
		}

		if ( isset( $this->modules[ $id ] ) ) {
			_doing_it_wrong(
				__METHOD__,
				/* translators: %s: module id. */
				esc_html( sprintf( __( 'A module with the id "%s" is already registered.', 'morbeus-devtools' ), $id ) ),
				'0.1.0'
			);
			return false;
		}

		$this->modules[ $id ] = $module;
		return true;
	}

	/**
	 * Returns all registered modules, keyed by id.
	 *
	 * @return Module[]
	 */
	public function all() {
		return $this->modules;
	}

	/**
	 * Returns a module by id.
	 *
	 * @param string $id Module id.
	 * @return Module|null
	 */
	public function get( $id ) {
		return isset( $this->modules[ $id ] ) ? $this->modules[ $id ] : null;
	}

	/**
	 * Whether a module id is registered.
	 *
	 * @param string $id Module id.
	 * @return bool
	 */
	public function has( $id ) {
		return isset( $this->modules[ $id ] );
	}

	/**
	 * Returns the ids of enabled modules.
	 *
	 * Falls back to each module's default when no setting has been saved,
	 * and ignores ids of modules that are no longer registered.
	 *
	 * @return string[]
	 */
	public function get_enabled_ids() {
		$saved = get_option( self::OPTION, null );

		if ( ! is_array( $saved ) ) {
			$defaults = array();
			foreach ( $this->modules as $id => $module ) {
				if ( $module->is_enabled_by_default() ) {
					$defaults[] = $id;
				}
			}
			return $defaults;
		}

		return array_values( array_intersect( array_map( 'strval', $saved ), array_keys( $this->modules ) ) );
	}

	/**
	 * Whether a module is enabled.
	 *
	 * @param string $id Module id.
	 * @return bool
	 */
	public function is_enabled( $id ) {
		return in_array( $id, $this->get_enabled_ids(), true );
	}

	/**
	 * Keeps only the ids of registered modules, without duplicates.
	 *
	 * @param mixed $ids Raw list of ids (e.g. from a form or the CLI).
	 * @return string[]
	 */
	public function sanitize_ids( $ids ) {
		if ( ! is_array( $ids ) ) {
			return array();
		}

		// Drop nested arrays and objects (e.g. a crafted form field such as
		// name[x][y]) before casting, so they cannot raise PHP warnings.
		$ids = array_filter( $ids, 'is_scalar' );
		$ids = array_map( 'sanitize_key', array_map( 'strval', $ids ) );

		return array_values( array_unique( array_intersect( $ids, array_keys( $this->modules ) ) ) );
	}

	/**
	 * Saves the list of enabled module ids.
	 *
	 * @param string[] $ids Module ids.
	 * @return bool Whether the option was updated.
	 */
	public function save_enabled_ids( array $ids ) {
		return update_option( self::OPTION, $this->sanitize_ids( $ids ), true );
	}

	/**
	 * Boots every enabled module whose contexts match the current request.
	 *
	 * REST modules are deferred to rest_api_init, because a REST request
	 * cannot be detected reliably this early.
	 *
	 * @return void
	 */
	public function boot_enabled() {
		$current = $this->get_current_contexts();

		foreach ( $this->get_enabled_ids() as $id ) {
			$module   = $this->modules[ $id ];
			$contexts = (array) $module->get_contexts();

			if ( array_intersect( $contexts, $current ) ) {
				$this->boot_module( $module );
			} elseif ( in_array( Module::CONTEXT_REST, $contexts, true ) ) {
				add_action(
					'rest_api_init',
					function () use ( $module ) {
						$this->boot_module( $module );
					},
					0
				);
			}
		}
	}

	/**
	 * Boots a single module once.
	 *
	 * @param Module $module Module instance.
	 * @return void
	 */
	private function boot_module( Module $module ) {
		$id = $module->get_id();

		if ( isset( $this->booted[ $id ] ) ) {
			return;
		}

		$this->booted[ $id ] = true;
		$module->boot();

		/**
		 * Fires after a module has been booted.
		 *
		 * @param Module $module The booted module.
		 */
		do_action( 'morbeus_devtools_module_booted', $module );
	}

	/**
	 * Detects the contexts of the current request.
	 *
	 * @return string[]
	 */
	private function get_current_contexts() {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return array( Module::CONTEXT_CLI );
		}

		if ( is_admin() ) {
			return array( Module::CONTEXT_ADMIN );
		}

		if ( wp_doing_cron() ) {
			return array();
		}

		return array( Module::CONTEXT_FRONTEND );
	}
}
