<?php
/**
 * Prints a snapshot of the site state the plugin's init routines can change,
 * one `SNAP key=value` line each, so two snapshots (before and after a plugin
 * update) can be compared with diff.
 *
 * Run it ONLY on a throwaway site:
 *   studio wp --user=1 eval-file tests/scenarios/snapshot.php
 *
 * @package Axellcore_Atelier
 */

$lines = array();
foreach ( array( 'page', 'wp_template_part', 'wp_navigation', 'aa_experience' ) as $type ) {
	$posts = get_posts(
		array(
			'post_type'   => $type,
			'post_status' => 'any',
			'numberposts' => -1,
			'orderby'     => 'ID',
			'order'       => 'ASC',
		)
	);
	foreach ( $posts as $p ) {
		$meta = get_post_meta( $p->ID );
		ksort( $meta );
		$lines[] = sprintf( '%s/%d/%s status=%s content=%s title=%s meta=%s', $type, $p->ID, $p->post_name, $p->post_status, md5( $p->post_content ), md5( $p->post_title ), md5( wp_json_encode( $meta ) ) );
	}
}
$attachments = get_posts(
	array(
		'post_type'   => 'attachment',
		'post_status' => 'any',
		'numberposts' => -1,
		'fields'      => 'ids',
	)
);
$lines[] = 'attachments=' . count( $attachments );
global $wpdb;
$options = $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'axellcore\_atelier\_%' OR option_name LIKE 'axell\_%' ORDER BY option_name" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
foreach ( $options as $o ) {
	$lines[] = 'option/' . $o->option_name . '=' . ( strlen( $o->option_value ) > 60 ? 'md5:' . md5( $o->option_value ) : $o->option_value );
}
foreach ( $lines as $line ) {
	echo 'SNAP ' . $line . "\n";
}
