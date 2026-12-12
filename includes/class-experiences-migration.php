<?php
/**
 * Moves an existing Atelier page from the hand-written experience cards (until
 * 0.8) to the experiences Query Loop, once.
 *
 * The cards are recognized by a fingerprint of their markup (LEGACY_HASH): the
 * page's "Cartões" group must be the one of that markup, apart from the images
 * (their ids and addresses belong to the site). The fingerprint is of the
 * stored Portuguese markup, so it does not depend on the language of the
 * request. When it matches, the
 * experiences are created (the cards' own images become their featured
 * images) and the group is replaced by the Query Loop of the current
 * content/atelier-page.php. When it is not (the section was edited by hand),
 * nothing is touched: the migration stops and an admin notice says so. It
 * waits (and tries again later) while the site's language pack does not have
 * the texts of this version yet, so the experiences are never created in
 * English on a Portuguese site.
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
	 * The md5 of the old cards group (from its first line to the next section),
	 * normalized by normalize() and trimmed.
	 */
	const LEGACY_HASH = 'f5b7eed4b04e6c4d9fdaa47157065cbd';

	/**
	 * Lock while one request migrates, and the pause after a try that has to
	 * wait (seconds).
	 */
	const LOCK  = 'axellcore_atelier_experiences_migration_lock';
	const PAUSE = 'axellcore_atelier_experiences_migration_wait';
	const WAIT  = 300;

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
		if ( get_option( self::OPTION ) || get_transient( self::PAUSE ) ) {
			return;
		}
		$landing = Settings::page();
		if ( ! $landing ) {
			return;
		}
		if ( ! add_option( self::LOCK, time(), '', false ) ) {
			if ( time() - (int) get_option( self::LOCK ) < 60 ) {
				return;
			}
			update_option( self::LOCK, time(), false );
		}
		try {
			// The page may have changed while this request waited for the lock.
			// Another request may have finished meanwhile.
			if ( get_option( self::OPTION ) ) { // @phpstan-ignore if.alwaysFalse
				return;
			}
			$result = Site_Language::run(
				static function () use ( $landing ) {
					return self::migrate( get_post( $landing->ID ) );
				}
			);
			if ( null === $result ) {
				set_transient( self::PAUSE, 1, self::WAIT );
			} else {
				update_option( self::OPTION, $result, false );
			}
		} finally {
			delete_option( self::LOCK );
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
			// Nothing of the old section: done. Something of it (the cards' group or the section's anchor) that is not whole: leave it to the administrator.
			$present = false !== strpos( $content, self::CARDS_OPEN ) || false !== strpos( $content, '"anchor":"experiencias"' );
			return $present ? 'manual' : 'done';
		}

		// The cards must be the known ones, apart from the images.
		if ( md5( trim( self::normalize( $span['text'] ) ) ) !== self::LEGACY_HASH ) {
			return 'manual';
		}
		if ( ! Site_Language::ready() ) {
			return null; // The language pack of this version is not installed yet.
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
	 * The Query Loop of the current landing content, localized, with the blank
	 * line that separates it from the next block (as the cards group has).
	 * Found by its own closing comment, so it does not depend on the language
	 * of the layer names.
	 *
	 * @return string '' when it cannot be found.
	 */
	public static function query_block() {
		$page  = Activator::localize( Content_Files::read( AXELLCORE_ATELIER_PATH . 'content/atelier-page.html' ) );
		$close = '<!-- /wp:query -->';
		$start = strpos( $page, '<!-- wp:query ' );
		$end   = false === $start ? false : strpos( $page, $close, $start );
		return false === $end ? '' : substr( $page, $start, $end + strlen( $close ) - $start ) . "\n\n";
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
