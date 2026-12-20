<?php
/**
 * Finds images without alternative text in block markup.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Alt_Text;

defined( 'ABSPATH' ) || exit;

/**
 * Parses post content into blocks and lists the images that have no
 * alternative text and are not marked as decorative.
 *
 * The rules mirror the editor script (editor.js), so the CLI report and the
 * editor notice agree on what counts as missing:
 *
 * - core/image: an image URL and an empty alt;
 * - core/cover: an image background printed as an <img> element (not a
 *   video, not the featured image, not fixed or repeated, which are CSS
 *   backgrounds) and an empty alt;
 * - core/media-text: an image (not a video, not the featured image) and an
 *   empty alt.
 *
 * An image is decorative when its block has core's isDecorative attribute
 * (Image block, WordPress 7.1+) or this plugin's morbeusDevtoolsDecorative
 * attribute set to true.
 *
 * Gallery images are core/image inner blocks, so they are covered too.
 * Synced patterns (core/block) are stored in their own post and are not
 * followed. Nothing is executed or changed: this class only reads strings.
 */
class Alt_Text_Scanner {

	/**
	 * Block attribute that marks an image as decorative on purpose.
	 */
	const DECORATIVE_ATTRIBUTE = 'morbeusDevtoolsDecorative';

	/**
	 * Core's own decorative flag, available on the Image block since
	 * WordPress 7.1. Either flag marks an image as decorative.
	 */
	const CORE_DECORATIVE_ATTRIBUTE = 'isDecorative';

	/**
	 * Blocks the guard checks.
	 */
	const BLOCKS = array( 'core/image', 'core/cover', 'core/media-text' );

	/**
	 * Maximum depth of nested blocks that is followed.
	 */
	const MAX_DEPTH = 50;

	/**
	 * Checks a post's featured image.
	 *
	 * The featured image block prints the attachment's own alt text (unless
	 * it links to the post, where core uses the post title), so an image
	 * attachment without alt text is reported.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null Entry with "block" set to "featured-image" and
	 *                    "image" to "#<attachment id>", or null.
	 */
	public function check_featured_image( $post_id ) {
		$id = (int) get_post_thumbnail_id( $post_id );
		if ( ! $id || ! wp_attachment_is_image( $id ) ) {
			return null;
		}

		$alt = get_post_meta( $id, '_wp_attachment_image_alt', true );
		if ( ! $this->is_blank( $alt ) ) {
			return null;
		}

		return array(
			'block' => 'featured-image',
			'image' => '#' . $id,
		);
	}

	/**
	 * Shortens text to a maximum number of characters, ending with a single
	 * ellipsis character (U+2026) so that table columns stay one cell wide.
	 *
	 * @param string $text Text.
	 * @param int    $max  Maximum length, ellipsis included.
	 * @return string
	 */
	public static function shorten( $text, $max ) {
		// WordPress provides mb_strlen() and mb_substr() when mbstring is missing.
		$text = (string) $text;
		return mb_strlen( $text ) > $max ? mb_substr( $text, 0, $max - 1 ) . "\u{2026}" : $text;
	}

	/**
	 * Lists the images without alternative text in a post's content.
	 *
	 * @param string $content Post content (serialized blocks).
	 * @return array[] One entry per image, in document order, with the keys
	 *                 "block" (block name) and "image" (attachment id as
	 *                 "#123", or the file name of the image URL).
	 */
	public function find_missing( $content ) {
		$content = (string) $content;
		if ( false === strpos( $content, '<!-- wp:' ) ) {
			return array();
		}

		$missing = array();
		$this->walk( parse_blocks( $content ), $missing, 0 );
		return $missing;
	}

	/**
	 * Walks a list of parsed blocks depth first.
	 *
	 * @param array[] $blocks  Parsed blocks.
	 * @param array[] $missing Collected entries, passed by reference.
	 * @param int     $depth   Current nesting depth.
	 * @return void
	 */
	private function walk( array $blocks, array &$missing, $depth ) {
		if ( $depth > self::MAX_DEPTH ) {
			return;
		}

		foreach ( $blocks as $block ) {
			if ( ! is_array( $block ) || empty( $block['blockName'] ) ) {
				continue;
			}

			$entry = $this->check_block( $block );
			if ( $entry ) {
				$missing[] = $entry;
			}

			if ( 'core/block' !== $block['blockName'] && ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				$this->walk( $block['innerBlocks'], $missing, $depth + 1 );
			}
		}
	}

	/**
	 * Checks one block.
	 *
	 * @param array $block Parsed block.
	 * @return array|null Entry when the image needs alternative text, null otherwise.
	 */
	private function check_block( array $block ) {
		$name = $block['blockName'];
		if ( ! in_array( $name, self::BLOCKS, true ) ) {
			return null;
		}

		$attrs = isset( $block['attrs'] ) && is_array( $block['attrs'] ) ? $block['attrs'] : array();
		foreach ( array( self::DECORATIVE_ATTRIBUTE, self::CORE_DECORATIVE_ATTRIBUTE ) as $flag ) {
			if ( isset( $attrs[ $flag ] ) && true === $attrs[ $flag ] ) {
				return null;
			}
		}

		$html = isset( $block['innerHTML'] ) ? (string) $block['innerHTML'] : '';

		if ( 'core/image' === $name ) {
			// url and alt are sourced from the <img> element, not from the comment.
			$img = $this->first_img( $html, false );
			if ( ! $img || '' === $img['src'] || ! $this->is_blank( $img['alt'] ) ) {
				return null;
			}
			return $this->entry( $name, $attrs, 'id', $img['src'] );
		}

		if ( 'core/cover' === $name ) {
			// url and alt live in the block comment for the cover block.
			$url  = isset( $attrs['url'] ) && is_string( $attrs['url'] ) ? $attrs['url'] : '';
			$type = isset( $attrs['backgroundType'] ) ? $attrs['backgroundType'] : 'image';
			if ( '' === $url || 'image' !== $type || ! empty( $attrs['useFeaturedImage'] ) || ! empty( $attrs['hasParallax'] ) || ! empty( $attrs['isRepeated'] ) ) {
				return null;
			}
			if ( ! $this->is_blank( isset( $attrs['alt'] ) ? $attrs['alt'] : '' ) ) {
				return null;
			}
			return $this->entry( $name, $attrs, 'id', $url );
		}

		// core/media-text: mediaType is in the comment, mediaUrl and mediaAlt in the markup.
		if ( ! isset( $attrs['mediaType'] ) || 'image' !== $attrs['mediaType'] || ! empty( $attrs['useFeaturedImage'] ) ) {
			return null;
		}
		$img = $this->first_img( $html, true );
		if ( ! $img || '' === $img['src'] || ! $this->is_blank( $img['alt'] ) ) {
			return null;
		}
		return $this->entry( $name, $attrs, 'mediaId', $img['src'] );
	}

	/**
	 * Reads src and alt of the first <img> element of a block's own markup.
	 *
	 * @param string $html      Block markup without inner blocks.
	 * @param bool   $in_figure Whether the image must be inside the first <figure>.
	 * @return array|null Array with "src" and "alt" (null when the attribute is absent), or null.
	 */
	private function first_img( $html, $in_figure ) {
		if ( '' === $html || false === stripos( $html, '<img' ) ) {
			return null;
		}

		$tags = new \WP_HTML_Tag_Processor( $html );
		if ( $in_figure ) {
			if ( ! $tags->next_tag( 'figure' ) ) {
				return null;
			}
			// Take the first <img> before the figure closes.
			$found = false;
			while ( $tags->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
				$tag = $tags->get_tag();
				if ( 'FIGURE' === $tag && $tags->is_tag_closer() ) {
					return null;
				}
				if ( 'IMG' === $tag ) {
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				return null;
			}
		} elseif ( ! $tags->next_tag( 'img' ) ) {
			return null;
		}

		$src = $tags->get_attribute( 'src' );
		$alt = $tags->get_attribute( 'alt' );

		return array(
			'src' => is_string( $src ) ? trim( $src ) : '',
			// A bare "alt" attribute (true) has an empty value.
			'alt' => true === $alt ? '' : $alt,
		);
	}

	/**
	 * Whether an alt value is empty or only whitespace.
	 *
	 * @param mixed $alt Alt value.
	 * @return bool
	 */
	private function is_blank( $alt ) {
		return ! is_string( $alt ) || '' === trim( $alt );
	}

	/**
	 * Builds a report entry.
	 *
	 * @param string $name    Block name.
	 * @param array  $attrs   Block attributes.
	 * @param string $id_attr Attribute holding the attachment id.
	 * @param string $url     Image URL.
	 * @return array
	 */
	private function entry( $name, array $attrs, $id_attr, $url ) {
		if ( ! empty( $attrs[ $id_attr ] ) && is_numeric( $attrs[ $id_attr ] ) ) {
			$image = '#' . absint( $attrs[ $id_attr ] );
		} else {
			$path  = wp_parse_url( $url, PHP_URL_PATH );
			$image = is_string( $path ) && '' !== $path ? wp_basename( $path ) : '';
			$image = self::shorten( $image, 80 );
		}

		return array(
			'block' => $name,
			'image' => $image,
		);
	}
}
