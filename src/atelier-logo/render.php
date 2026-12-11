<?php
/**
 * The Atelier Axell logo: the chosen image, else the bundled one (media
 * library, imported on activation), linked to the Atelier page.
 *
 * @package Axellcore_Atelier
 *
 * @var array $attributes Block attributes.
 */

use Axellcore_Atelier\Activator;
use Axellcore_Atelier\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$axellcore_atelier_logo_id = (int) ( $attributes['mediaId'] ?? 0 );
if ( ! $axellcore_atelier_logo_id || ! wp_attachment_is_image( $axellcore_atelier_logo_id ) ) {
	$axellcore_atelier_logo_id = Activator::find_media( 'atelier-axell.svg' );
}
$axellcore_atelier_logo_url = $axellcore_atelier_logo_id ? (string) wp_get_attachment_url( $axellcore_atelier_logo_id ) : '';
if ( '' === $axellcore_atelier_logo_url ) {
	return;
}

$axellcore_atelier_width = max( 20, min( 400, (int) ( $attributes['width'] ?? 68 ) ) );
$axellcore_atelier_alt   = (string) get_post_meta( $axellcore_atelier_logo_id, '_wp_attachment_image_alt', true );
$axellcore_atelier_size  = wp_get_attachment_image_src( $axellcore_atelier_logo_id, 'full' );
$axellcore_atelier_ratio = ( $axellcore_atelier_size && $axellcore_atelier_size[1] > 1 && $axellcore_atelier_size[2] > 1 ) ? $axellcore_atelier_size[2] / $axellcore_atelier_size[1] : 0;
if ( ! $axellcore_atelier_ratio && 'image/svg+xml' === get_post_mime_type( $axellcore_atelier_logo_id ) ) {
	// An SVG has no size in the media library: its viewBox gives the ratio.
	$axellcore_atelier_file = get_attached_file( $axellcore_atelier_logo_id );
	$axellcore_atelier_svg  = $axellcore_atelier_file && is_readable( $axellcore_atelier_file ) ? (string) file_get_contents( $axellcore_atelier_file ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	if ( preg_match( '/viewBox="[\d.\-]+[ ,]+[\d.\-]+[ ,]+([\d.]+)[ ,]+([\d.]+)"/i', $axellcore_atelier_svg, $axellcore_atelier_box ) && (float) $axellcore_atelier_box[1] > 0 ) {
		$axellcore_atelier_ratio = (float) $axellcore_atelier_box[2] / (float) $axellcore_atelier_box[1];
	}
}
$axellcore_atelier_height = $axellcore_atelier_ratio ? round( $axellcore_atelier_width * $axellcore_atelier_ratio ) : 0;

$axellcore_atelier_img = sprintf(
	'<img src="%1$s" alt="%2$s" width="%3$d"%4$s style="width:%3$dpx;%5$s">',
	esc_url( $axellcore_atelier_logo_url ),
	esc_attr( $axellcore_atelier_alt ),
	$axellcore_atelier_width,
	$axellcore_atelier_height ? ' height="' . (int) $axellcore_atelier_height . '"' : '',
	$axellcore_atelier_height ? 'height:' . (int) $axellcore_atelier_height . 'px' : 'height:auto'
);

if ( ! empty( $attributes['isLink'] ) ) {
	$axellcore_atelier_landing = Settings::page();
	$axellcore_atelier_target  = '_blank' === ( $attributes['linkTarget'] ?? '' ) ? ' target="_blank" rel="noopener"' : '';
	$axellcore_atelier_img     = sprintf(
		'<a href="%1$s"%2$s>%3$s</a>',
		esc_url( $axellcore_atelier_landing ? get_permalink( $axellcore_atelier_landing ) : home_url( '/' ) ),
		$axellcore_atelier_target,
		$axellcore_atelier_img
	);
}

printf( '<div %1$s>%2$s</div>', get_block_wrapper_attributes(), $axellcore_atelier_img ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core-escaped attributes and escaped markup above.
