<?php
/**
 * Creates the landing's experiences from content/experiences.php (the six
 * prize draws and trips of the Atelier launch), once: when there is no
 * experience at all (any status, trash included). After that they are the
 * site's data: edits in the admin are kept and never rewritten, and a later
 * change of the site language does not translate them again.
 *
 * @package Axellcore_Atelier
 */

namespace Axellcore_Atelier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Imports the bundled experiences.
 */
final class Experiences_Import {

	/**
	 * The bundled experiences (the texts are `_x()` calls: they come out in
	 * the site language when the file is included).
	 */
	const FILE = 'content/experiences.php';

	/**
	 * Import when there is no experience yet.
	 *
	 * @return int Experiences created (0 when skipped).
	 */
	public static function maybe_run() {
		// The activation hook runs before init.
		Experiences::register();
		if ( ! post_type_exists( Experiences::POST_TYPE ) || self::has_experiences() ) {
			return 0;
		}
		$rows = include AXELLCORE_ATELIER_PATH . self::FILE;
		return self::run( is_array( $rows ) ? $rows : array() );
	}

	/**
	 * Whether any experience exists in any status (a query, not the cached
	 * post counts: they can be stale within a request).
	 *
	 * @return bool
	 */
	public static function has_experiences() {
		return self::exist( array( 'publish', 'pending', 'draft', 'private', 'future', 'trash' ) );
	}

	/**
	 * Whether an experience is published (the landing would show something).
	 *
	 * @return bool
	 */
	public static function has_published() {
		return self::exist( array( 'publish' ) );
	}

	/**
	 * Whether an experience exists in one of these statuses.
	 *
	 * @param string[] $statuses Post statuses.
	 * @return bool
	 */
	private static function exist( array $statuses ) {
		return (bool) get_posts(
			array(
				'post_type'        => Experiences::POST_TYPE,
				'post_status'      => $statuses,
				'numberposts'      => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
			)
		);
	}

	/**
	 * Create one post per row, in the order given (menu_order keeps it).
	 *
	 * @param array<int,array<string,string>> $rows        Experiences.
	 * @param int[]                           $attachments Featured image of each row (the site's own attachment, e.g. the old card's); the bundled file when missing.
	 * @return int Created.
	 */
	public static function run( array $rows, array $attachments = array() ) {
		$created = 0;
		foreach ( array_values( $rows ) as $order => $row ) {
			$id = Activator::write_trusted(
				static function () use ( $row, $order ) {
					return wp_insert_post(
						wp_slash(
							array(
								'post_type'    => Experiences::POST_TYPE,
								'post_status'  => 'publish',
								'post_title'   => (string) $row['title'],
								'post_content' => "<!-- wp:paragraph -->\n<p>" . (string) $row['description'] . "</p>\n<!-- /wp:paragraph -->",
								'menu_order'   => $order,
								'meta_input'   => array(
									'draw_date'  => (string) $row['draw_date'],
									'city'       => (string) $row['city'],
									'state'      => (string) $row['state'],
									'trip_month' => (string) $row['trip_month'],
								),
							)
						),
						true
					);
				}
			);
			if ( is_wp_error( $id ) || ! $id ) {
				continue;
			}
			self::set_image( (int) $id, (string) $row['file'], (string) $row['image_alt'], (int) ( $attachments[ $order ] ?? 0 ) );
			++$created;
		}
		if ( $created ) {
			Cache::purge();
		}
		return $created;
	}

	/**
	 * The featured image: the imported attachment of the bundled file; its alt
	 * text is set only when it has none.
	 *
	 * @param int    $post_id    Experience.
	 * @param string $file       File name in content/media/.
	 * @param string $alt        Alt text.
	 * @param int    $attachment The site's attachment to use, when known.
	 */
	private static function set_image( $post_id, $file, $alt, $attachment = 0 ) {
		if ( ! $attachment || 'attachment' !== get_post_type( $attachment ) ) {
			$attachment = Activator::ensure_media( $file, $alt, $alt );
		}
		if ( ! $attachment ) {
			return;
		}
		set_post_thumbnail( $post_id, $attachment );
		if ( '' !== $alt && '' === (string) get_post_meta( $attachment, '_wp_attachment_image_alt', true ) ) {
			update_post_meta( $attachment, '_wp_attachment_image_alt', $alt );
		}
	}
}
