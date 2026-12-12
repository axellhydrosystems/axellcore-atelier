<?php
/**
 * Exports the site's experiences into bin/content-i18n/source/experiences.json
 * (Portuguese: the texts as they are in the database), the source of
 * content/experiences.php (bin/content-to-php.py build). Run from the site
 * the experiences were edited in; bin/export-content.sh runs it.
 *
 * Usage: studio wp eval-file <plugin>/bin/export-experiences.php
 *
 * @package Axellcore_Atelier
 */

namespace Axellcore_Atelier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$posts = get_posts(
	array(
		'post_type'   => Experiences::POST_TYPE,
		'post_status' => array( 'publish', 'pending', 'draft', 'private' ),
		'numberposts' => -1,
		'meta_key'    => 'draw_date', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		'orderby'     => 'meta_value',
		'order'       => 'ASC',
	)
);

$rows = array();
foreach ( $posts as $post ) {
	$thumb  = (int) get_post_thumbnail_id( $post->ID );
	$file   = (string) get_post_meta( $thumb, Activator::MEDIA_META, true );
	$attach = $thumb ? get_attached_file( $thumb ) : '';
	$rows[] = array(
		'file'        => '' !== $file ? $file : ( $attach ? basename( $attach ) : '' ),
		'title'       => $post->post_title,
		'description' => Experience_Bindings::description( $post->post_content ),
		'city'        => (string) get_post_meta( $post->ID, 'city', true ),
		'state'       => (string) get_post_meta( $post->ID, 'state', true ),
		'draw_date'   => (string) get_post_meta( $post->ID, 'draw_date', true ),
		'trip_month'  => (string) get_post_meta( $post->ID, 'trip_month', true ),
		'image_alt'   => Experience_Bindings::image_alt( $post->ID ),
	);
}

$target = AXELLCORE_ATELIER_PATH . 'bin/content-i18n/source/experiences.json';
file_put_contents( $target, wp_json_encode( $rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- dev tool.
\WP_CLI::log( sprintf( 'source/experiences.json: %d experiences', count( $rows ) ) );
