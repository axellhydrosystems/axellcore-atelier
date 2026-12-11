<?php
/**
 * Exports only the Atelier page (the landing) into bin/content-i18n/source/atelier-page.html;
 * bin/content-to-php.py then builds content/atelier-page.php, the file Activator
 * creates the landing from on a new install. It also adds the
 * images it uses to content/media.json. Nothing else is touched: unlike
 * bin/export-content.sh it does not rewrite the template
 * parts, navigation, media files or src/form/form-atelier/template.ts, so it
 * is safe on a site without the development pages (e.g. a copy of production).
 *
 * Usage (from the site): studio wp eval-file wp-content/plugins/axellcore-atelier/bin/export-landing.php
 *
 * media.json: for each <img> with a wp-image-{id} class, an entry with that
 * id and src (as they are in the exported content), when content/media/ has
 * a file of the same name; Activator then imports the file and points the
 * content at it. Images without a bundled file are listed and keep their
 * absolute URL.
 *
 * @package Axellcore_Atelier
 */

$landing = Axellcore_Atelier\Settings::page();
if ( ! $landing ) {
	WP_CLI::error( 'No Atelier page is set (Atelier > Settings).' );
}
$dir     = AXELLCORE_ATELIER_PATH . 'content/';
$content = $landing->post_content;
file_put_contents( AXELLCORE_ATELIER_PATH . 'bin/content-i18n/source/atelier-page.html', $content );
WP_CLI::log( sprintf( 'source/atelier-page.html: post %d, %d bytes, %d block custom CSS', $landing->ID, strlen( $content ), substr_count( $content, '"css":' ) ) );

$media = json_decode( (string) file_get_contents( $dir . 'media.json' ), true );
$media = is_array( $media ) ? $media : array();
$known = array();
foreach ( $media as $entry ) {
	$known[ (int) $entry['id'] . '|' . $entry['url'] ] = true;
}
preg_match_all( '#<img\b[^>]*>#', $content, $images );
$missing = array();
foreach ( $images[0] as $img ) {
	if ( ! preg_match( '/\bwp-image-(\d+)\b/', $img, $id ) || ! preg_match( '/\bsrc="([^"]+)"/', $img, $src ) ) {
		continue;
	}
	$file = basename( wp_parse_url( $src[1], PHP_URL_PATH ) );
	if ( ! file_exists( $dir . 'media/' . $file ) ) {
		$missing[] = $src[1];
		continue;
	}
	if ( isset( $known[ (int) $id[1] . '|' . $src[1] ] ) ) {
		continue;
	}
	preg_match( '/\balt="([^"]*)"/', $img, $alt );
	$media[] = array(
		'file'  => $file,
		'id'    => (int) $id[1],
		'url'   => $src[1],
		'title' => ucwords( str_replace( array( '-', '_' ), ' ', pathinfo( $file, PATHINFO_FILENAME ) ) ),
		'alt'   => html_entity_decode( $alt[1] ?? '', ENT_QUOTES, 'UTF-8' ),
	);
	$known[ (int) $id[1] . '|' . $src[1] ] = true;
	WP_CLI::log( "media.json: + {$file} (id {$id[1]})" );
}
file_put_contents( $dir . 'media.json', wp_json_encode( $media, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n" );
foreach ( array_unique( $missing ) as $url ) {
	WP_CLI::warning( "no file in content/media/ for {$url} (kept as an absolute URL)" );
}
WP_CLI::success( 'Landing exported.' );
