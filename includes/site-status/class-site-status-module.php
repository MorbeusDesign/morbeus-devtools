<?php
/**
 * Site status widget module (stub).
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Site_Status;

use Morbeus_DevTools\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only dashboard widget that summarises the technical state of the
 * site. Implemented in milestone 0.4.
 */
class Site_Status_Module extends Module {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'site-status';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name() {
		return __( 'Site status widget', 'morbeus-devtools' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Dashboard widget with theme, versions, debug flags and caching hints.', 'morbeus-devtools' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_contexts() {
		return array( self::CONTEXT_ADMIN );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot() {
		// The dashboard widget is registered here in milestone 0.4.
	}
}
