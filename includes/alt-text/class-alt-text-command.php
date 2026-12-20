<?php
/**
 * WP-CLI command: wp devtools alt-text.
 *
 * @package Morbeus_DevTools
 */

namespace Morbeus_DevTools\Modules\Alt_Text;

defined( 'ABSPATH' ) || exit;

/**
 * Reports images without alternative text in post content.
 */
class Alt_Text_Command {

	/**
	 * Output formats.
	 */
	const FORMATS = array( 'table', 'json', 'csv', 'summary' );

	/**
	 * Statuses checked when --post_status is not given.
	 */
	const DEFAULT_STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private' );

	/**
	 * Posts read per database query.
	 */
	const BATCH_SIZE = 100;

	/**
	 * Lists Image, Cover and Media & Text blocks, and featured images, without alternative text. Read-only: it never changes the database.
	 *
	 * A featured image is reported when its attachment has no alt text: the
	 * featured image block prints the attachment's alt text. It shows as
	 * "featured-image" in the block column.
	 *
	 * Images marked as decorative in the editor are not reported. Gallery
	 * images are checked one by one. Synced patterns are checked only when
	 * their post type (wp_block) is listed in --post_type.
	 *
	 * Exit codes: 0 no image without alt text, 1 images without alt text found, 2 invalid usage.
	 *
	 * ## OPTIONS
	 *
	 * [--post_type[=<types>]]
	 * : Comma-separated post types to check. Defaults to every public post type that uses the editor, except attachments.
	 *
	 * [--post_status[=<statuses>]]
	 * : Comma-separated post statuses to check. Defaults to publish, future, draft, pending and private.
	 *
	 * [--format=<format>]
	 * : Output format: table, json, csv or summary (only the totals line).
	 * ---
	 * default: table
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     # Check posts and pages.
	 *     $ wp devtools alt-text report --post_type=post,page
	 *
	 *     # Only published content, as JSON.
	 *     $ wp devtools alt-text report --post_status=publish --format=json
	 *
	 *     # Include synced patterns.
	 *     $ wp devtools alt-text report --post_type=post,page,wp_block
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Associative arguments.
	 * @return void
	 */
	public function report( $args, $assoc_args ) {
		// --post_type and --post_status are declared value-optional so that a
		// missing value reaches this method as true and fails with exit code 2.
		$format = (string) \WP_CLI\Utils\get_flag_value( $assoc_args, 'format', 'table' );
		if ( ! in_array( $format, self::FORMATS, true ) ) {
			/* translators: 1: format, 2: comma-separated list of formats. */
			\WP_CLI::error( sprintf( __( 'Invalid format "%1$s". Use one of: %2$s.', 'morbeus-devtools' ), $this->clean( $format ), implode( ', ', self::FORMATS ) ), 2 );
		}

		$types    = $this->resolve_post_types( \WP_CLI\Utils\get_flag_value( $assoc_args, 'post_type', null ) );
		$statuses = $this->resolve_statuses( \WP_CLI\Utils\get_flag_value( $assoc_args, 'post_status', null ) );

		$scanner = new Alt_Text_Scanner();
		$rows    = array();
		$checked = 0;
		$posts   = 0;
		$page    = 1;

		do {
			$query = new \WP_Query(
				array(
					'post_type'              => $types,
					'post_status'            => $statuses,
					'posts_per_page'         => self::BATCH_SIZE,
					'paged'                  => $page,
					'orderby'                => 'ID',
					'order'                  => 'ASC',
					'no_found_rows'          => true,
					'ignore_sticky_posts'    => true,
					'suppress_filters'       => true,
					// The featured image id is post meta: prime it in one query per batch.
					'update_post_meta_cache' => true,
					'update_post_term_cache' => false,
				)
			);

			foreach ( $query->posts as $post ) {
				++$checked;
				$found    = $scanner->find_missing( $post->post_content );
				$featured = $scanner->check_featured_image( $post->ID );
				if ( $featured ) {
					array_unshift( $found, $featured );
				}
				if ( ! $found ) {
					continue;
				}
				++$posts;
				foreach ( $found as $entry ) {
					$rows[] = array(
						'post_id'     => (int) $post->ID,
						'post_type'   => $post->post_type,
						'post_status' => $post->post_status,
						'title'       => $this->clean( trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $post->post_title ) ) ) ),
						'block'       => $entry['block'],
						'image'       => $this->clean( $entry['image'] ),
					);
				}
			}

			$count = count( $query->posts );
			++$page;
			// Release the batch before the next query.
			wp_cache_flush_runtime();
		} while ( self::BATCH_SIZE === $count );

		$this->output( $rows, $posts, $checked, $format );
	}

	/**
	 * Works out the post types to check.
	 *
	 * @param string|true|null $value Value of --post_type.
	 * @return string[]
	 */
	private function resolve_post_types( $value ) {
		if ( null === $value ) {
			$types = array();
			foreach ( get_post_types( array( 'public' => true ), 'names' ) as $type ) {
				if ( 'attachment' !== $type && post_type_supports( $type, 'editor' ) ) {
					$types[] = $type;
				}
			}
			if ( ! $types ) {
				\WP_CLI::error( __( 'No public post type uses the editor: use --post_type.', 'morbeus-devtools' ), 2 );
			}
			return $types;
		}

		$types = $this->split( $value );
		if ( ! $types ) {
			\WP_CLI::error( __( '--post_type needs at least one post type, e.g. --post_type=post,page.', 'morbeus-devtools' ), 2 );
		}

		$unknown = array_filter(
			$types,
			function ( $type ) {
				return ! post_type_exists( $type );
			}
		);
		if ( $unknown ) {
			/* translators: %s: comma-separated post types. */
			\WP_CLI::error( sprintf( __( 'Unknown post type(s): %s.', 'morbeus-devtools' ), $this->clean( implode( ', ', $unknown ) ) ), 2 );
		}

		return $types;
	}

	/**
	 * Works out the post statuses to check.
	 *
	 * @param string|true|null $value Value of --post_status.
	 * @return string[]
	 */
	private function resolve_statuses( $value ) {
		if ( null === $value ) {
			return self::DEFAULT_STATUSES;
		}

		$statuses = $this->split( $value );
		if ( ! $statuses ) {
			\WP_CLI::error( __( '--post_status needs at least one status, e.g. --post_status=publish.', 'morbeus-devtools' ), 2 );
		}

		$known   = array_keys( get_post_stati() );
		$unknown = array_diff( $statuses, $known );
		if ( $unknown ) {
			/* translators: %s: comma-separated post statuses. */
			\WP_CLI::error( sprintf( __( 'Unknown post status(es): %s.', 'morbeus-devtools' ), $this->clean( implode( ', ', $unknown ) ) ), 2 );
		}

		return $statuses;
	}

	/**
	 * Splits a comma-separated option value.
	 *
	 * @param string|true $value Option value; true when the option has no value.
	 * @return string[] Unique, non-empty items.
	 */
	private function split( $value ) {
		if ( true === $value ) {
			return array();
		}
		return array_values( array_unique( array_filter( array_map( 'trim', explode( ',', (string) $value ) ), 'strlen' ) ) );
	}

	/**
	 * Prints the report and sets the exit code.
	 *
	 * @param array[] $rows    Report rows.
	 * @param int     $posts   Posts with at least one image without alt text.
	 * @param int     $checked Posts checked.
	 * @param string  $format  Output format.
	 * @return void
	 */
	private function output( array $rows, $posts, $checked, $format ) {
		$fields  = array( 'post_id', 'post_type', 'post_status', 'title', 'block', 'image' );
		$summary = sprintf(
			/* translators: 1: number of images, 2: number of posts with such images, 3: number of posts checked. */
			__( '%1$d image(s) without alt text in %2$d post(s), %3$d post(s) checked.', 'morbeus-devtools' ),
			count( $rows ),
			$posts,
			$checked
		);

		if ( 'json' === $format ) {
			\WP_CLI::line(
				wp_json_encode(
					array(
						'posts_checked' => $checked,
						'posts'         => $posts,
						'images'        => count( $rows ),
						'findings'      => $rows,
					),
					JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
				)
			);
		} elseif ( 'csv' === $format ) {
			\WP_CLI\Utils\format_items( 'csv', array_map( array( $this, 'csv_safe' ), $rows ), $fields );
		} elseif ( 'summary' === $format ) {
			\WP_CLI::line( $summary );
		} elseif ( $rows ) {
			// Titles are shortened only in the table; JSON and CSV keep them whole.
			\WP_CLI\Utils\format_items(
				'table',
				array_map(
					function ( $row ) {
						$row['title'] = Alt_Text_Scanner::shorten( $row['title'], 40 );
						return $row;
					},
					$rows
				),
				$fields
			);
			\WP_CLI::error( $summary, false );
		} else {
			\WP_CLI::success( $summary );
		}

		if ( $rows ) {
			\WP_CLI::halt( 1 );
		}
	}

	/**
	 * Neutralises spreadsheet formulas in a CSV row.
	 *
	 * Post titles are written by authors; a title such as "=HYPERLINK(...)"
	 * would run as a formula when the CSV is opened in a spreadsheet. Such
	 * cells get a leading apostrophe, as OWASP recommends for CSV exports.
	 *
	 * @param array $row Report row.
	 * @return array
	 */
	private function csv_safe( array $row ) {
		foreach ( $row as $key => $value ) {
			if ( is_string( $value ) && '' !== $value && false !== strpos( "=+-@\t\r", $value[0] ) ) {
				$row[ $key ] = "'" . $value;
			}
		}
		return $row;
	}

	/**
	 * Removes control characters (such as terminal escape sequences) from
	 * text that comes from the database before it is printed.
	 *
	 * @param mixed $value Value.
	 * @return mixed Cleaned string, or the value unchanged when it is not a string.
	 */
	private function clean( $value ) {
		if ( ! is_string( $value ) ) {
			return $value;
		}
		return preg_replace( '/[\x00-\x1F\x7F]|\xC2[\x80-\x9F]/', '', $value );
	}
}
