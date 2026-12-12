<?php
/**
 * Moves an existing Atelier page from the hand-written experience cards (until
 * 0.8) to the experiences Query Loop, once.
 *
 * The cards are recognized by their markup: the page's "Cartões" group must be
 * the one content/legacy/experiences-cards-0.8.php describes, apart from the
 * images (their ids and addresses belong to the site). When it is, the
 * experiences are created (the cards' own images become their featured
 * images) and the group is replaced by the Query Loop of the current
 * content/atelier-page.php. When it is not (the section was edited by hand),
 * nothing is touched: the migration stops and an admin notice says so.
 *
 * @package Axellcore_Atelier
 */

namespace Axellcore_Atelier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One-time migration of the landing's experiences section.
 */
final class Experiences_Migration {

	/**
	 * Option: 'done', or 'manual' when the section had to be left alone.
	 */
	const OPTION = 'axellcore_atelier_experiences_migration';

	/**
	 * The frozen cards of the old section.
	 */
	const LEGACY_FILE = 'content/legacy/experiences-cards-0.8.php';

	/**
	 * First line of the section's cards group, and of the group after it.
	 */
	const CARDS_OPEN = '<!-- wp:group {"metadata":{"name":"Cartões"}';
	const CARDS_NEXT = '<!-- wp:group {"metadata":{"name":"Chamada final"}';

	/**
	 * Register hooks.
	 */
	public static function register_hooks() {
		add_action( 'init', array( self::class, 'maybe_run' ), 30 );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	/**
	 * Migrate the Atelier page once.
	 */
	public static function maybe_run() {
		if ( get_option( self::OPTION ) ) {
			return;
		}
		$landing = Settings::page();
		if ( ! $landing ) {
			return;
		}
		$result = self::migrate( $landing );
		if ( null !== $result ) {
			update_option( self::OPTION, $result, false );
		}
	}

	/**
	 * Migrate one page.
	 *
	 * @param \WP_Post $page The Atelier page.
	 * @return string|null 'done', 'manual', or null to try again later.
	 */
	public static function migrate( $page ) {
		$content = (string) $page->post_content;
		if ( false !== strpos( $content, '"postType":"' . Experiences::POST_TYPE . '"' ) ) {
			return 'done'; // Already the Query Loop (a new install, or done by hand).
		}
		$span = self::cards_span( $content );
		if ( null === $span ) {
			return false === strpos( $content, self::CARDS_OPEN ) ? 'done' : 'manual';
		}

		// The cards must be the frozen ones, apart from the images.
		$legacy = include AXELLCORE_ATELIER_PATH . self::LEGACY_FILE;
		if ( ! is_string( $legacy ) || trim( self::normalize( $span['text'] ) ) !== trim( self::normalize( $legacy ) ) ) {
			return 'manual';
		}

		$new = self::query_block();
		if ( '' === $new ) {
			return null;
		}

		// The experiences, with the cards' own images when the site has none yet.
		Experiences::register();
		if ( ! Experiences_Import::has_experiences() ) {
			$rows = include AXELLCORE_ATELIER_PATH . Experiences_Import::FILE;
			Experiences_Import::run( is_array( $rows ) ? $rows : array(), self::image_ids( $span['text'] ) );
		}
		if ( ! Experiences_Import::has_published() ) {
			return null;
		}

		$updated = Activator::write_trusted(
			static function () use ( $page, $content, $span, $new ) {
				return wp_update_post(
					wp_slash(
						array(
							'ID'           => $page->ID,
							'post_content' => substr_replace( $content, $new, $span['start'], $span['length'] ),
						)
					),
					true
				);
			}
		);
		if ( is_wp_error( $updated ) || ! $updated ) {
			return null;
		}
		Cache::purge();
		return 'done';
	}

	/**
	 * Where the cards group is in a page: from its first line to the next
	 * section's group.
	 *
	 * @param string $content Page content.
	 * @return array{start:int,length:int,text:string}|null
	 */
	public static function cards_span( $content ) {
		$start = strpos( $content, self::CARDS_OPEN );
		if ( false === $start || substr_count( $content, self::CARDS_OPEN ) > 1 ) {
			return null;
		}
		$end = strpos( $content, self::CARDS_NEXT, $start );
		if ( false === $end ) {
			return null;
		}
		return array(
			'start'  => $start,
			'length' => $end - $start,
			'text'   => substr( $content, $start, $end - $start ),
		);
	}

	/**
	 * The Query Loop of the current landing content, localized, up to the group
	 * after it.
	 *
	 * @return string '' when it cannot be found.
	 */
	public static function query_block() {
		$page  = Activator::localize( Content_Files::read( AXELLCORE_ATELIER_PATH . 'content/atelier-page.html' ) );
		$start = strpos( $page, '<!-- wp:query ' );
		$end   = false === $start ? false : strpos( $page, self::CARDS_NEXT, $start );
		return false === $end ? '' : substr( $page, $start, $end - $start );
	}

	/**
	 * The markup without what belongs to the site's media: image ids and
	 * addresses.
	 *
	 * @param string $markup Block markup.
	 * @return string
	 */
	public static function normalize( $markup ) {
		$markup = (string) preg_replace( '/wp-image-\d+/', 'wp-image-0', $markup );
		$markup = (string) preg_replace( '/"id":\d+/', '"id":0', $markup );
		return (string) preg_replace( '/ src="[^"]*"/', ' src=""', $markup );
	}

	/**
	 * The attachment of each card's image, in the cards' order.
	 *
	 * @param string $cards Cards markup.
	 * @return int[]
	 */
	public static function image_ids( $cards ) {
		preg_match_all( '/wp-image-(\d+)/', $cards, $found );
		return array_map( 'intval', $found[1] );
	}

	/**
	 * Tell the administrator when the section was left alone.
	 */
	public static function notice() {
		if ( 'manual' !== get_option( self::OPTION ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html__( 'The Experiences section of the Atelier page was edited by hand, so it was not switched to the experiences list. Replace it with a Query Loop of the "Experiences" variation to manage it from Atelier › Experiences.', 'axellcore-atelier' )
		);
	}
}
