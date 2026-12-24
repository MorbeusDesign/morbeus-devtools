<?php
/**
 * Alt-text guard module.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Alt_Text;

use Morbeus_DevTools\Module;

defined( 'ABSPATH' ) || exit;

/**
 * Warns authors in the block editor about images without alternative text
 * and offers a read-only CLI report.
 *
 * The editor part is a single script with no build step. It adds no AJAX,
 * REST or form handler: it only reads the editor's own state and changes
 * block attributes when the author asks for it, so there is no request for
 * an anonymous visitor to reach.
 */
class Alt_Text_Module extends Module {

	/**
	 * Script handle of the editor guard.
	 */
	const SCRIPT_HANDLE = 'morbeus-devtools-alt-text';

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
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			// Loaded only here, so web requests never load the report.
			require_once __DIR__ . '/class-alt-text-scanner.php';
			require_once __DIR__ . '/class-alt-text-command.php';

			\WP_CLI::add_command( 'devtools alt-text', new Alt_Text_Command() );
			return;
		}

		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );

		// gettext_default runs only for core's own strings, not for every
		// text domain, which keeps the cost of the label fix low.
		add_filter( 'gettext_default', array( $this, 'shorten_german_alt_label' ), 10, 2 );
	}

	/**
	 * Shows core's "Alt Text" label as "Alt-Text" in German.
	 *
	 * The media modal's attachment sidebar is narrow, so core uses the short
	 * "Alt Text" there; German translates it as "Alternativtext", which
	 * breaks in the middle of the word. "Alt-Text" is a common German term
	 * and fits. Only this exact core string changes ("Alternative Text" on
	 * the wider screens stays "Alternativtext", as in English), and only in
	 * German locales (de_DE, de_DE_formal, de_AT, de_CH, de_CH_informal).
	 * The module boots only in wp-admin, so the front end keeps core's text.
	 *
	 * @param string $translation Translated text.
	 * @param string $text        Original text.
	 * @return string
	 */
	public function shorten_german_alt_label( $translation, $text ) {
		// Compare the cheap string first: the locale is read only on a match.
		if ( 'Alt Text' !== $text || 0 !== strpos( determine_locale(), 'de_' ) ) {
			return $translation;
		}

		return 'Alt-Text';
	}

	/**
	 * Loads the guard in the post editor.
	 *
	 * The enqueue_block_editor_assets hook also fires in the Site Editor and
	 * the widgets screen; the guard runs only where a post is edited, because
	 * the pre-publish check belongs to the post editor.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base || ! $screen->is_block_editor() ) {
			return;
		}

		$type = get_post_type_object( $screen->post_type );
		if ( ! $type || ! current_user_can( $type->cap->edit_posts ) ) {
			return;
		}

		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			plugins_url( 'includes/alt-text/editor.js', MORBEUS_DEVTOOLS_FILE ),
			array(
				'wp-api-fetch',
				'wp-block-editor',
				'wp-blocks',
				'wp-components',
				'wp-compose',
				'wp-data',
				'wp-edit-post',
				'wp-editor',
				'wp-element',
				'wp-hooks',
				'wp-i18n',
				'wp-notices',
				'wp-plugins',
				'wp-url',
			),
			MORBEUS_DEVTOOLS_VERSION . '-' . (string) filemtime( __DIR__ . '/editor.js' ),
			true
		);

		// WordPress 7.0 added a "Content" tab to the block sidebar, where core
		// shows the media and alt controls; earlier versions have only the
		// default group. An unknown group would render nothing, so tell the
		// script which one exists.
		$settings = array(
			'inspectorGroup' => version_compare( get_bloginfo( 'version' ), '7.0-alpha', '>=' ) ? 'content' : 'default',
		);
		wp_add_inline_script( self::SCRIPT_HANDLE, 'var morbeusDevtoolsAltText = ' . wp_json_encode( $settings ) . ';', 'before' );

		wp_set_script_translations( self::SCRIPT_HANDLE, 'morbeus-devtools', MORBEUS_DEVTOOLS_DIR . 'languages' );
	}
}
