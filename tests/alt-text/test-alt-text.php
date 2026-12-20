<?php
/**
 * Tests for the Alt-text guard scanner.
 *
 * Run from a WordPress install with the plugin active:
 *
 *     wp eval-file wp-content/plugins/morbeus-devtools/tests/alt-text/test-alt-text.php
 *
 * Read-only: it scans the fixture in tests/fixtures/alt-text/content.html and
 * a few inline snippets, and touches neither the database nor any file.
 * Exits with code 1 when an assertion fails.
 *
 * The fixture was produced by the block editor itself (wp.blocks.serialize),
 * so it is valid block markup; the editor script must find the same seven
 * images.
 *
 * @package Morbeus_DevTools
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	exit( 1 );
}

require_once dirname( __DIR__, 2 ) . '/includes/alt-text/class-alt-text-scanner.php';

use Morbeus_DevTools\Modules\Alt_Text\Alt_Text_Scanner;

$morbeus_devtools_state = array(
	'passed'   => 0,
	'failures' => array(),
);

// Assertion helper, as a closure so that this script declares no global functions.
$morbeus_devtools_check = function ( $condition, $label ) use ( &$morbeus_devtools_state ) {
	if ( $condition ) {
		++$morbeus_devtools_state['passed'];
	} else {
		$morbeus_devtools_state['failures'][] = $label;
	}
};

$morbeus_devtools_scanner = new Alt_Text_Scanner();

// ---------------------------------------------------------------------------
// Fixture: every supported case, written by the block editor.
// ---------------------------------------------------------------------------
$morbeus_devtools_content = file_get_contents( dirname( __DIR__ ) . '/fixtures/alt-text/content.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture file.
$morbeus_devtools_found   = $morbeus_devtools_scanner->find_missing( $morbeus_devtools_content );

$morbeus_devtools_expected = array(
	array( 'core/image', '#11' ),             // Empty alt.
	array( 'core/image', '#13' ),             // Whitespace-only alt.
	array( 'core/image', '#15' ),             // Gallery image.
	array( 'core/cover', '#16' ),             // Cover with an <img> background.
	array( 'core/media-text', '#21' ),        // Media & Text image.
	array( 'core/image', '#24' ),             // Nested two groups deep.
	array( 'core/image', 'no-id-photo.jpg' ), // Linked image without attachment id.
);

$morbeus_devtools_check( count( $morbeus_devtools_expected ) === count( $morbeus_devtools_found ), 'fixture: 7 images without alt, got ' . count( $morbeus_devtools_found ) );
foreach ( $morbeus_devtools_expected as $morbeus_devtools_i => $morbeus_devtools_want ) {
	$morbeus_devtools_got = isset( $morbeus_devtools_found[ $morbeus_devtools_i ] ) ? $morbeus_devtools_found[ $morbeus_devtools_i ] : array(
		'block' => '',
		'image' => '',
	);
	$morbeus_devtools_check(
		$morbeus_devtools_want[0] === $morbeus_devtools_got['block'] && $morbeus_devtools_want[1] === $morbeus_devtools_got['image'],
		sprintf( 'fixture entry %d: expected %s %s, got %s %s', $morbeus_devtools_i + 1, $morbeus_devtools_want[0], $morbeus_devtools_want[1], $morbeus_devtools_got['block'], $morbeus_devtools_got['image'] )
	);
}

// Not reported: described images, both decorative flags (this plugin's and
// core's isDecorative), placeholder, parallax, video and featured-image
// covers, video media, synced pattern reference.
$morbeus_devtools_images = wp_list_pluck( $morbeus_devtools_found, 'image' );
foreach ( array( '#10', '#12', '#14', '#17', '#18', '#19', '#20', '#22', '#23', '#25' ) as $morbeus_devtools_ok ) {
	$morbeus_devtools_check( ! in_array( $morbeus_devtools_ok, $morbeus_devtools_images, true ), 'fixture: ' . $morbeus_devtools_ok . ' is not reported' );
}

// ---------------------------------------------------------------------------
// Inline cases.
// ---------------------------------------------------------------------------
$morbeus_devtools_check( array() === $morbeus_devtools_scanner->find_missing( '' ), 'empty content' );
$morbeus_devtools_check( array() === $morbeus_devtools_scanner->find_missing( '<p><img src="a.jpg"></p>' ), 'classic content is not checked' );
$morbeus_devtools_check( array() === $morbeus_devtools_scanner->find_missing( null ), 'null content' );

// An <img> without any alt attribute.
$morbeus_devtools_r = $morbeus_devtools_scanner->find_missing( '<!-- wp:image --><figure class="wp-block-image"><img src="https://example.com/a.jpg"/></figure><!-- /wp:image -->' );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_r ) && 'a.jpg' === $morbeus_devtools_r[0]['image'], 'image without alt attribute' );

// A bare alt attribute has an empty value.
$morbeus_devtools_r = $morbeus_devtools_scanner->find_missing( '<!-- wp:image --><figure class="wp-block-image"><img src="https://example.com/b.jpg" alt/></figure><!-- /wp:image -->' );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_r ), 'bare alt attribute counts as empty' );

// The flag must be exactly true.
$morbeus_devtools_r = $morbeus_devtools_scanner->find_missing( '<!-- wp:image {"morbeusDevtoolsDecorative":"yes"} --><figure class="wp-block-image"><img src="https://example.com/c.jpg" alt=""/></figure><!-- /wp:image -->' );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_r ), 'decorative flag must be boolean true' );

// A described image with a decorative flag left behind is fine.
$morbeus_devtools_r = $morbeus_devtools_scanner->find_missing( '<!-- wp:image {"morbeusDevtoolsDecorative":true} --><figure class="wp-block-image"><img src="https://example.com/d.jpg" alt="Described"/></figure><!-- /wp:image -->' );
$morbeus_devtools_check( array() === $morbeus_devtools_r, 'described image with flag' );

// Cover alt read from the comment, repeated background skipped.
$morbeus_devtools_r = $morbeus_devtools_scanner->find_missing( '<!-- wp:cover {"url":"https://example.com/e.jpg","isRepeated":true} --><div class="wp-block-cover is-repeated"></div><!-- /wp:cover -->' );
$morbeus_devtools_check( array() === $morbeus_devtools_r, 'repeated cover background is skipped' );

// Media & Text: an <img> in the inner content is not the media.
$morbeus_devtools_r = $morbeus_devtools_scanner->find_missing( '<!-- wp:media-text {"mediaType":"image"} --><div class="wp-block-media-text"><figure class="wp-block-media-text__media"></figure><div class="wp-block-media-text__content"><img src="https://example.com/f.jpg"/></div></div><!-- /wp:media-text -->' );
$morbeus_devtools_check( array() === $morbeus_devtools_r, 'media-text: only an image inside the media figure counts' );

// Very deep nesting stops at MAX_DEPTH instead of recursing forever.
$morbeus_devtools_deep = str_repeat( '<!-- wp:group --><div class="wp-block-group">', 60 )
	. '<!-- wp:image --><figure class="wp-block-image"><img src="https://example.com/g.jpg" alt=""/></figure><!-- /wp:image -->'
	. str_repeat( '</div><!-- /wp:group -->', 60 );
$morbeus_devtools_check( array() === $morbeus_devtools_scanner->find_missing( $morbeus_devtools_deep ), 'nesting deeper than MAX_DEPTH is not followed' );

// A long data: URL is shortened.
$morbeus_devtools_r = $morbeus_devtools_scanner->find_missing( '<!-- wp:image --><figure class="wp-block-image"><img src="data:image/png;base64,' . str_repeat( 'A', 500 ) . '" alt=""/></figure><!-- /wp:image -->' );
$morbeus_devtools_check( 1 === count( $morbeus_devtools_r ) && mb_strlen( $morbeus_devtools_r[0]['image'] ) <= 80, 'long image names are shortened' );

// Shortening uses one ellipsis character and counts characters, not bytes.
$morbeus_devtools_short = Alt_Text_Scanner::shorten( str_repeat( 'ä', 70 ), 60 );
$morbeus_devtools_check( 60 === mb_strlen( $morbeus_devtools_short ) && "\u{2026}" === mb_substr( $morbeus_devtools_short, -1 ) && false === strpos( $morbeus_devtools_short, '...' ), 'shorten: 60 characters ending with a single ellipsis' );
$morbeus_devtools_check( 'Short title' === Alt_Text_Scanner::shorten( 'Short title', 60 ), 'shorten: short text unchanged' );
$morbeus_devtools_check( 1 === preg_match( '/A\x{2026}$/u', $morbeus_devtools_r[0]['image'] ), 'long image names end with a single ellipsis' );

// Featured image: a post that does not exist has none.
$morbeus_devtools_check( null === $morbeus_devtools_scanner->check_featured_image( PHP_INT_MAX ), 'featured image: missing post' );

// German media label: only core's exact string, only in German locales.
// The module class is loaded with the plugin, so no require is needed.
$morbeus_devtools_module = new \Morbeus_DevTools\Modules\Alt_Text\Alt_Text_Module();
$morbeus_devtools_label  = function ( $locale, $text ) use ( $morbeus_devtools_module ) {
	$force = function () use ( $locale ) {
		return $locale;
	};
	add_filter( 'locale', $force, PHP_INT_MAX );
	$result = $morbeus_devtools_module->shorten_german_alt_label( 'translated', $text );
	remove_filter( 'locale', $force, PHP_INT_MAX );
	return $result;
};
foreach ( array( 'de_DE', 'de_DE_formal', 'de_AT', 'de_CH', 'de_CH_informal' ) as $morbeus_devtools_locale ) {
	$morbeus_devtools_check( 'Alt-Text' === $morbeus_devtools_label( $morbeus_devtools_locale, 'Alt Text' ), "label: $morbeus_devtools_locale shows Alt-Text" );
}
$morbeus_devtools_check( 'translated' === $morbeus_devtools_label( 'it_IT', 'Alt Text' ), 'label: Italian unchanged' );
$morbeus_devtools_check( 'translated' === $morbeus_devtools_label( 'en_US', 'Alt Text' ), 'label: English unchanged' );
$morbeus_devtools_check( 'translated' === $morbeus_devtools_label( 'de_DE', 'Alternative Text' ), 'label: the long core label is unchanged' );

// ---------------------------------------------------------------------------
// Result.
// ---------------------------------------------------------------------------
if ( $morbeus_devtools_state['failures'] ) {
	foreach ( $morbeus_devtools_state['failures'] as $morbeus_devtools_failure ) {
		WP_CLI::warning( 'FAIL: ' . $morbeus_devtools_failure );
	}
	WP_CLI::error( sprintf( '%d of %d assertions failed.', count( $morbeus_devtools_state['failures'] ), count( $morbeus_devtools_state['failures'] ) + $morbeus_devtools_state['passed'] ) );
}

WP_CLI::success( sprintf( 'All %d assertions passed.', $morbeus_devtools_state['passed'] ) );
