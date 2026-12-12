<?php
/**
 * Block bindings source `axellcore-atelier/experience`: gives the cards of the
 * Experiences Query Loop their text and image from the experience post.
 *
 * Keys: `draw` ("Prize draw · January 20"), `title`, `place` (city | state, in
 * an `em`), `trip` ("Trip in February"), `description` (the post's first
 * paragraph, with its inline markup), `image_id`, `image_url`, `image_alt`.
 *
 * @package Axellcore_Atelier
 */

namespace Axellcore_Atelier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the source and formats its values.
 */
final class Experience_Bindings {

	const SOURCE = 'axellcore-atelier/experience';

	/**
	 * Register hooks.
	 */
	public static function register_hooks() {
		add_action( 'init', array( self::class, 'register' ) );
	}

	/**
	 * Register the bindings source.
	 */
	public static function register() {
		if ( ! function_exists( 'register_block_bindings_source' ) ) {
			return;
		}
		register_block_bindings_source(
			self::SOURCE,
			array(
				'label'              => __( 'Experience', 'axellcore-atelier' ),
				'get_value_callback' => array( self::class, 'get_value' ),
				'uses_context'       => array( 'postId', 'postType' ),
			)
		);
	}

	/**
	 * The value of a key for the experience in context.
	 *
	 * @param array<string,mixed> $args  Source arguments (`key`).
	 * @param \WP_Block           $block The bound block.
	 * @return string|int|null Null when the block is not in an experience.
	 */
	public static function get_value( $args, $block ) {
		$post_id = isset( $block->context['postId'] ) ? (int) $block->context['postId'] : 0;
		if ( ! $post_id || Experiences::POST_TYPE !== get_post_type( $post_id ) ) {
			return null;
		}
		return self::value( (string) ( $args['key'] ?? '' ), $post_id );
	}

	/**
	 * Value of a key for an experience post.
	 *
	 * @param string $key     Key.
	 * @param int    $post_id Experience post ID.
	 * @return string|int|null
	 */
	public static function value( $key, $post_id ) {
		switch ( $key ) {
			case 'draw':
				return self::format_draw( (string) get_post_meta( $post_id, 'draw_date', true ) );
			case 'title':
				return esc_html( (string) get_post_field( 'post_title', $post_id ) );
			case 'place':
				return self::format_place(
					(string) get_post_meta( $post_id, 'city', true ),
					(string) get_post_meta( $post_id, 'state', true )
				);
			case 'trip':
				return self::format_trip( (string) get_post_meta( $post_id, 'trip_month', true ) );
			case 'description':
				return self::description( (string) get_post_field( 'post_content', $post_id ) );
			case 'image_id':
				return (int) get_post_thumbnail_id( $post_id );
			case 'image_url':
				$thumb = (int) get_post_thumbnail_id( $post_id );
				return $thumb ? (string) wp_get_attachment_url( $thumb ) : '';
			case 'image_alt':
				return self::image_alt( $post_id );
		}
		return null;
	}

	/**
	 * A timestamp for a Y-m-d date at midday in the site's timezone (midday
	 * keeps the day right where the timezone has a daylight-saving change).
	 *
	 * @param string $date Y-m-d.
	 * @return int 0 when the date is not valid.
	 */
	public static function timestamp( $date ) {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return 0;
		}
		$time = date_create_immutable( $date . ' 12:00:00', wp_timezone() );
		return $time ? $time->getTimestamp() : 0;
	}

	/**
	 * "Prize draw · January 20", in the site language.
	 *
	 * @param string $date Draw date, Y-m-d.
	 * @return string
	 */
	public static function format_draw( $date ) {
		$ts = self::timestamp( $date );
		if ( ! $ts ) {
			return '';
		}
		return sprintf(
			/* translators: %s: the draw date, e.g. "January 20" (see the date format). */
			_x( 'Prize draw · %s', 'experience draw label', 'axellcore-atelier' ),
			wp_date( _x( 'F j', 'experience draw date format', 'axellcore-atelier' ), $ts )
		);
	}

	/**
	 * "Trip in February", in the site language.
	 *
	 * @param string $month Trip month, Y-m.
	 * @return string
	 */
	public static function format_trip( $month ) {
		$ts = preg_match( '/^\d{4}-\d{2}$/', $month ) ? self::timestamp( $month . '-15' ) : 0;
		if ( ! $ts ) {
			return '';
		}
		return sprintf(
			/* translators: %s: the month name, e.g. "February". */
			_x( 'Trip in %s', 'experience trip label', 'axellcore-atelier' ),
			wp_date( 'F', $ts )
		);
	}

	/**
	 * "City | ST" in an `em`, as the cards show it.
	 *
	 * @param string $city  City name.
	 * @param string $state State code.
	 * @return string
	 */
	public static function format_place( $city, $state ) {
		if ( '' === $city && '' === $state ) {
			return '';
		}
		return '<em>' . esc_html( $city ) . ' | ' . esc_html( $state ) . '</em>';
	}

	/**
	 * The inner HTML of the post's first paragraph.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function description( $content ) {
		foreach ( parse_blocks( $content ) as $block ) {
			if ( 'core/paragraph' !== $block['blockName'] ) {
				continue;
			}
			$html = trim( $block['innerHTML'] );
			if ( preg_match( '#^<p[^>]*>(.*)</p>$#s', $html, $m ) ) {
				return $m[1];
			}
			return $html;
		}
		return '';
	}

	/**
	 * The image alt: the attachment's, or "Title — City".
	 *
	 * @param int $post_id Experience post ID.
	 * @return string
	 */
	public static function image_alt( $post_id ) {
		$thumb = (int) get_post_thumbnail_id( $post_id );
		$alt   = $thumb ? (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true ) : '';
		if ( '' !== $alt ) {
			return $alt;
		}
		$city = (string) get_post_meta( $post_id, 'city', true );
		$text = (string) get_post_field( 'post_title', $post_id );
		return '' !== $city ? $text . ' — ' . $city : $text;
	}
}
