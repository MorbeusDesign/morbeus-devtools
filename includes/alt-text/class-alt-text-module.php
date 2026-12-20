<?php
/**
 * Alt-text guard module (stub).
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Alt_Text;

use Morbeus_DevTools\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Warns authors in the block editor about images without alternative text
 * and offers a read-only CLI report. Implemented in milestone 0.3.
 */
class Alt_Text_Module extends Module {

	/**
	 * {@inheritDoc}
	 */
	public function get_id() {
		return 'alt-text';
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_name() {
		return __( 'Alt-text guard', 'morbeus-devtools' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_description() {
		return __( 'Non-blocking editor notice and pre-publish check for images without alt text.', 'morbeus-devtools' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_contexts() {
		return array( self::CONTEXT_ADMIN, self::CONTEXT_CLI );
	}

	/**
	 * {@inheritDoc}
	 */
	public function boot() {
		// Editor assets and the CLI report are registered here in milestone 0.3.
	}
}
