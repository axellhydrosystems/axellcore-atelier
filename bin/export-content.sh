#!/usr/bin/env bash
# Exports the live site's landing, template parts, menus and images:
# - bin/content-i18n/source/*.html (a working folder git ignores): the Portuguese
#   markup of the landing (atelier-page.html), the header and footer parts and
#   the menus, which bin/content-to-php.py turns into the translatable
#   content/*.php (the committed files; `content-to-php.py render` writes the
#   sources back from them);
# - content/media/ + media.json: the images the content uses;
# - bin/content-i18n/source/experiences.json: the experiences (bin/export-experiences.php), also a working file;
# - content/navigation.json: the menus its navigation blocks reference;
# - content/global-styles.json: the block theme's saved global styles.
# Run from anywhere while the Studio site is running. The database is the
# source of truth; this only copies it into the repository. On a copy of
# production, bin/export-landing.php exports the landing alone.
set -euo pipefail

PLUGIN_DIR="$(cd "$(dirname "$0")/.." && pwd)"
SITE_DIR="$(cd "$PLUGIN_DIR/../../.." && pwd)"

PHP="$(cat <<'PHP'
$dir = AXELLCORE_ATELIER_PATH . 'content/';
$landing = get_page_by_path( 'atelier', OBJECT, 'page' );
if ( ! $landing ) { echo "landing not found\n"; return; }
// The landing, the parts and the menus are exported as Portuguese sources: bin/content-to-php.py
// turns them into the translatable content/*.php.
$source = AXELLCORE_ATELIER_PATH . 'bin/content-i18n/source/';
file_put_contents( $source . 'atelier-page.html', $landing->post_content );
echo "bin/content-i18n/source/atelier-page.html\n";
$parts = array( 'axellcore-header' => 'header-part.html', 'axellcore-footer' => 'footer-part.html' );
foreach ( $parts as $slug => $file ) {
	$part = get_posts( array( 'post_type' => 'wp_template_part', 'name' => $slug, 'post_status' => 'any', 'numberposts' => 1 ) );
	if ( $part ) {
		file_put_contents( $source . $file, $part[0]->post_content );
		echo 'bin/content-i18n/source/' . $file . "\n";
	}
}

// Global styles the user saved in the Site Editor of the block theme the
// page is built on (body typography, font sizes, fonts): Classic_Styles uses
// them for the Atelier page under a classic theme. Uploaded font files are
// copied to assets/fonts/ and referenced by their path in the plugin.
if ( wp_is_block_theme() ) {
	$styles_post = get_post( WP_Theme_JSON_Resolver::get_user_global_styles_post_id() );
	$styles      = $styles_post ? json_decode( $styles_post->post_content, true ) : null;
	if ( is_array( $styles ) ) {
		$uploads = wp_get_upload_dir();
		foreach ( $styles['settings']['typography']['fontFamilies'] ?? array() as $origin => $families ) {
			foreach ( $families as $f => $family ) {
				foreach ( $family['fontFace'] ?? array() as $i => $face ) {
					$srcs = (array) $face['src'];
					foreach ( $srcs as $s => $src ) {
						if ( 0 !== strpos( $src, $uploads['baseurl'] ) ) {
							continue;
						}
						$name = sanitize_title( $family['slug'] ) . '-' . ( $face['fontStyle'] ?? 'normal' ) . '-' . ( $face['fontWeight'] ?? '400' ) . '.' . pathinfo( $src, PATHINFO_EXTENSION );
						copy( $uploads['basedir'] . substr( $src, strlen( $uploads['baseurl'] ) ), AXELLCORE_ATELIER_PATH . 'assets/fonts/' . $name );
						$srcs[ $s ] = 'assets/fonts/' . $name;
						echo 'assets/fonts/' . $name . "\n";
					}
					$styles['settings']['typography']['fontFamilies'][ $origin ][ $f ]['fontFace'][ $i ]['src'] = is_array( $face['src'] ) ? $srcs : $srcs[0];
				}
			}
		}
		file_put_contents( $dir . 'global-styles.json', wp_json_encode( $styles, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n" );
		echo "global-styles.json\n";
	}
}

// Media used by the exported content (images with a wp-image-{id} class):
// the files go to media/ and media.json keeps the id and URL they had here,
// so Activator can import them on a clean install and point the content at
// the new attachments.
$exported = '';
foreach ( glob( $source . '*.html' ) as $html ) {
	$exported .= file_get_contents( $html );
}
preg_match_all( '/\bwp-image-(\d+)\b/', $exported, $found );
$media_dir = $dir . 'media/';
if ( ! is_dir( $media_dir ) ) {
	mkdir( $media_dir, 0755, true );
}
foreach ( glob( $media_dir . '*' ) as $stale ) {
	unlink( $stale );
}
$media = array();
// The experiences' featured images (the landing's Query Loop shows them).
$images = array_map( 'intval', $found[1] );
foreach ( get_posts( array( 'post_type' => 'aa_experience', 'post_status' => array( 'publish', 'pending', 'draft', 'private' ), 'numberposts' => -1, 'fields' => 'ids' ) ) as $experience ) {
	$images[] = (int) get_post_thumbnail_id( $experience );
}
foreach ( array_filter( array_unique( $images ) ) as $id ) {
	$file = get_attached_file( $id );
	if ( ! $file || ! file_exists( $file ) ) {
		echo "media {$id} missing\n";
		continue;
	}
	copy( $file, $media_dir . basename( $file ) );
	update_post_meta( $id, '_axellcore_atelier_media', basename( $file ) );
	$media[] = array(
		'file'  => basename( $file ),
		'id'    => $id,
		'url'   => wp_get_attachment_url( $id ),
		'title' => get_the_title( $id ),
		'alt'   => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
	);
	echo 'media/' . basename( $file ) . "\n";
}
// Navigation menus the content references ("ref" of a navigation block): the
// menu content goes to navigation/{slug}.html and navigation.json keeps the id
// it had here, so Activator can create it and fix the "ref".
preg_match_all( '/<!-- wp:navigation (\{.*?\}) \/?-->/', $exported, $navs );
$nav_dir = $source; // the menus are Portuguese sources too (bin/content-to-php.py writes content/navigation/*.php).
$navigation = array();
foreach ( $navs[1] as $json ) {
	$attrs = json_decode( $json, true );
	$menu  = ! empty( $attrs['ref'] ) ? get_post( (int) $attrs['ref'] ) : null;
	if ( ! $menu || 'wp_navigation' !== $menu->post_type || isset( $navigation[ $menu->ID ] ) ) {
		continue;
	}
	$file = $menu->post_name . '.html';
	file_put_contents( $nav_dir . $file, $menu->post_content );
	update_post_meta( $menu->ID, '_axellcore_atelier_navigation', $file );
	$navigation[ $menu->ID ] = array(
		'file'  => $file,
		'id'    => $menu->ID,
		'title' => $menu->post_title,
	);
	echo 'bin/content-i18n/source/' . $file . "\n";
}
file_put_contents( $dir . 'navigation.json', wp_json_encode( array_values( $navigation ), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n" );
echo "navigation.json\n";

file_put_contents( $dir . 'media.json', wp_json_encode( $media, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . "\n" );
echo "media.json\n";
PHP
)"

cd "$SITE_DIR"
studio wp eval "$PHP"
studio wp eval-file "$PLUGIN_DIR/bin/export-experiences.php"
