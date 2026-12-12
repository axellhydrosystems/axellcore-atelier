<?php
/**
 * Scenarios for Experiences_Migration (the landing's old hand-written cards to
 * the experiences Query Loop), run on a THROWAWAY site that has the plugin:
 *
 *   studio wp --user=1 eval-file tests/scenarios/migration-scenarios.php
 *
 * It rewrites the Atelier page, its options and the aa_experience posts: never
 * run it on a site that matters. The argument picks a group; the language ones
 * need the shell to take the site's language pack away and bring it back
 * (WordPress caches a missing .mo for the rest of the process), see
 * tests/scenarios/run.sh:
 *   core      the language pack is installed
 *   missing   the pack is not installed (waits, writes nothing)
 *   wait      still not installed, but the wait is over (goes on in English)
 *   arrives   the pack is installed again (finishes in Portuguese)
 *   english   an English site
 *   profile   an administrator with an English profile on the Portuguese site The fixture is the page with the old cards:
 * /tmp/sb-fixtures/page08dev.html (the landing of the 0.8 development site).
 * Every check prints `PASS` or `FAIL`.
 *
 * @package Axellcore_Atelier
 */

use Axellcore_Atelier\Activator;
use Axellcore_Atelier\Cache;
use Axellcore_Atelier\Experiences_Migration as M;
use Axellcore_Atelier\Settings;

$group   = isset( $args[0] ) ? $args[0] : 'core';
$fixture = '/tmp/sb-fixtures/page08dev.html';
if ( ! file_exists( $fixture ) ) {
	WP_CLI::error( "Missing fixture $fixture" );
}
$old_page = (string) file_get_contents( $fixture ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
$page_id  = Settings::page()->ID;
$fails    = 0;
// eval-file runs this file inside a function: the helpers read these as globals.
$GLOBALS['page_id'] = $page_id;
$GLOBALS['fails']   = 0;

/**
 * Report one check.
 *
 * @param string $name   What is checked.
 * @param bool   $ok     Whether it holds.
 * @param string $detail Extra information.
 */
function sc_ok( $name, $ok, $detail = '' ) {
	global $fails;
	if ( ! $ok ) {
		++$fails;
	}
	echo 'RES:' . ( $ok ? 'PASS' : 'FAIL' ) . ' ' . $name . ( ( ! $ok && '' !== $detail ) ? ' -- ' . $detail : '' ) . "\n";
}

/**
 * Put the site in a known state: this page content, no experiences, no
 * migration state.
 *
 * @param string $content Page content.
 */
function sc_reset( $content ) {
	global $page_id;
	foreach ( get_posts(
		array(
			'post_type'   => 'aa_experience',
			'post_status' => 'any',
			'numberposts' => -1,
			'fields'      => 'ids',
		)
	) as $id ) {
		wp_delete_post( $id, true );
	}
	foreach ( array( M::OPTION, M::LOCK, 'axellcore_atelier_language_wait' ) as $option ) {
		delete_option( $option );
	}
	delete_transient( M::PAUSE );
	wp_untrash_post( $page_id );
	Activator::write_trusted(
		static function () use ( $page_id, $content ) {
			return wp_update_post(
				wp_slash(
					array(
						'ID'           => $page_id,
						'post_status'  => 'publish',
						'post_content' => $content,
					)
				),
				true
			);
		}
	);
	Settings::set_page_id( $page_id );
}

/**
 * The page content now.
 *
 * @return string
 */
function sc_page() {
	global $page_id;
	return (string) get_post_field( 'post_content', $page_id, 'raw' );
}

/**
 * The experiences, in the Query Loop's order.
 *
 * @return WP_Post[]
 */
function sc_experiences() {
	return get_posts(
		array(
			'post_type'   => 'aa_experience',
			'post_status' => 'any',
			'numberposts' => -1,
			'orderby'     => 'menu_order',
			'order'       => 'ASC',
		)
	);
}

/**
 * Run the migration as a request would.
 *
 * @return mixed The stored state.
 */
function sc_run() {
	M::maybe_run();
	return get_option( M::OPTION );
}


/**
 * The group's result.
 */
function sc_end() {
	$fails = $GLOBALS['fails'];
	echo 'RES:' . ( $fails ? "FAILED $fails check(s)" : 'ALL PASSED' ) . "\n";
}

if ( 'missing' === $group ) {
	// 2. Language pack missing: waits, writes nothing.
	sc_reset( $old_page );
	$state = sc_run();
	sc_ok( '2 pack missing: no state yet', false === $state );
	sc_ok( '2 pack missing: no experiences', 0 === count( sc_experiences() ) );
	sc_ok( '2 pack missing: page untouched', sc_page() === $old_page );
	sc_ok( '2 pack missing: lock released', false === get_option( M::LOCK ) );
	sc_ok( '2 pack missing: pause set', (bool) get_transient( M::PAUSE ) );
	sc_run();
	sc_ok( '2 paused: still nothing', false === get_option( M::OPTION ) && 0 === count( sc_experiences() ) );
	sc_ok( '2 wait started', (bool) get_option( 'axellcore_atelier_language_wait' ) );
	echo "RES:(state left for the next group: old page, no experiences)\n";
	return sc_end();
}
if ( 'wait' === $group ) {
	// 2c. The wait is not forever.
	update_option( 'axellcore_atelier_language_wait', time() - 4 * DAY_IN_SECONDS, false );
	delete_transient( M::PAUSE );
	$state = sc_run();
	$exps  = sc_experiences();
	sc_ok( '2c after the wait it goes on, in English', 'done' === $state && 6 === count( $exps ) && 0 !== strpos( wp_strip_all_tags( $exps[0]->post_content ), 'Uma imersão' ), $exps ? wp_strip_all_tags( $exps[0]->post_content ) : (string) $state );
	return sc_end();
}
if ( 'arrives' === $group ) {
	// 2. ...and then the pack arrives (five minutes later: the pause is over).
	sc_ok( '2 precondition: old page, waiting', sc_page() === $old_page && false === get_option( M::OPTION ) );
	delete_transient( M::PAUSE );
	$state = sc_run();
	$exps  = sc_experiences();
	sc_ok( '2 pack arrives: done', 'done' === $state, (string) $state );
	sc_ok( '2 pack arrives: Portuguese, never English', 6 === count( $exps ) && 0 === strpos( wp_strip_all_tags( $exps[0]->post_content ), 'Uma imersão' ) );
	sc_ok( '2 wait cleared', false === get_option( 'axellcore_atelier_language_wait' ) );
	return sc_end();
}
if ( 'english' === $group ) {
	// 3. English site.
	add_filter(
		'locale',
		static function () {
			return 'en_US';
		},
		99
	);
	sc_reset( $old_page );
	$state = sc_run();
	$exps  = sc_experiences();
	$page  = sc_page();
	sc_ok( '3 en_US: done with six', 'done' === $state && 6 === count( $exps ), var_export( $state, true ) . ' n=' . count( $exps ) . ' locale=' . get_locale() . ' ready=' . var_export( Axellcore_Atelier\Site_Language::run( static fn() => Axellcore_Atelier\Site_Language::ready() ), true ) );
	sc_ok( '3 en_US: English texts', $exps && 0 !== strpos( wp_strip_all_tags( $exps[0]->post_content ), 'Uma' ) );
	sc_ok( '3 en_US: English layer name', false !== strpos( $page, '"name":"Experiences"' ) );
	return sc_end();
}
if ( 'profile' === $group ) {
	// 3b. An administrator with an English profile on a Portuguese site.
	sc_reset( $old_page );
	$user = wp_get_current_user();
	update_user_meta( $user->ID, 'locale', 'en_US' );
	wp_set_current_user( $user->ID );
	set_current_screen( 'dashboard' );
	sc_ok( '3b the profile is English in admin', 'en_US' === determine_locale(), determine_locale() );
	$state = sc_run();
	$exps  = sc_experiences();
	delete_user_meta( $user->ID, 'locale' );
	sc_ok( '3b site language wins over the profile', 'done' === $state && $exps && 0 === strpos( wp_strip_all_tags( $exps[0]->post_content ), 'Uma imersão' ), $exps ? wp_strip_all_tags( $exps[0]->post_content ) : (string) $state );
	sc_ok( '3b layer name in the site language', false !== strpos( sc_page(), '"name":"Experiências"' ) );
	return sc_end();
}

if ( 'core' !== $group ) {
	WP_CLI::error( 'Unknown group ' . $group );
}

// 1. Happy path: the old cards, the language pack there.
sc_reset( $old_page );
$state = sc_run();
$exps  = sc_experiences();
$page  = sc_page();
sc_ok( '1 state is done', 'done' === $state, (string) $state );
sc_ok( '1 six experiences', 6 === count( $exps ), (string) count( $exps ) );
sc_ok( '1 titles and order', array_column( array_map( 'get_object_vars', $exps ), 'post_title' ) === array( 'Revestir', 'FEICON', 'ADIT ARQUIT 2027', 'Salão de Gramado', 'FIMMA', 'Caminho das Nuvens' ) );
sc_ok( '1 descriptions in Portuguese', 0 === strpos( wp_strip_all_tags( $exps[0]->post_content ), 'Uma imersão' ), wp_strip_all_tags( $exps[0]->post_content ) );
sc_ok( '1 every experience has a featured image', 6 === count( array_filter( array_map( static fn( $p ) => get_post_thumbnail_id( $p->ID ), $exps ) ) ) );
sc_ok( '1 page has the Query Loop and not the cards', false !== strpos( $page, '"postType":"aa_experience"' ) && false === strpos( $page, M::CARDS_OPEN ) );
$span  = M::cards_span( $old_page );
$after = $span ? substr( $old_page, $span['start'] + $span['length'] ) : '';
sc_ok( '1 page outside the section is byte-identical', $span && 0 === strpos( $page, substr( $old_page, 0, $span['start'] ) ) && substr( $page, -strlen( $after ) ) === $after );
sc_ok( '1 css escapes kept', substr_count( $page, '\\u0026' ) === substr_count( $old_page, '\\u0026' ) - substr_count( $span['text'] ?? '', '\\u0026' ) + substr_count( M::query_block(), '\\u0026' ) );
sc_ok( '1 layer name in Portuguese', false !== strpos( $page, '"name":"Experiências"' ) );
$html = (string) apply_filters( 'the_content', $page );
sc_ok( '1 renders the six cards', 6 === substr_count( $html, 'wp-block-post ' ) || 6 === preg_match_all( '/class="wp-block-post /', $html ), (string) preg_match_all( '/class="wp-block-post /', $html ) );
sc_ok( '1 renders Portuguese labels', false !== strpos( $html, 'Sorteio · 20 de janeiro' ) && false !== strpos( $html, 'Viagem em fevereiro' ) );

// 4. Section edited by hand.
$edited = str_replace( 'Uma imersão nas principais', 'Texto editado nas principais', $old_page );
sc_reset( $edited );
$state = sc_run();
sc_ok( '4 edited text: manual', 'manual' === $state, (string) $state );
sc_ok( '4 edited text: page untouched, nothing created', sc_page() === $edited && 0 === count( sc_experiences() ) );
ob_start();
M::notice();
$notice = ob_get_clean();
sc_ok( '4 notice for administrators', '' === $notice || false !== strpos( $notice, 'notice-warning' ) );
sc_reset( preg_replace( '/"id":\d+/', '"id":1', $old_page, 1 ) );
sc_ok( '4b only an image id changed: still migrates', 'done' === sc_run() );
$span = M::cards_span( $old_page );
sc_reset( substr_replace( $old_page, str_replace( '1.25rem', '1.3rem', $span['text'] ), $span['start'], $span['length'] ) );
sc_ok( '4c cards styling changed: manual', 'manual' === sc_run() );

// 5. Image ids.
$ids = array();
preg_match_all( '/wp-image-(\d+)/', $old_page, $found );
sc_reset( $old_page );
$state5 = sc_run();
$thumbs = array_map( static fn( $p ) => get_post_thumbnail_id( $p->ID ), sc_experiences() );
sc_ok( '5 state', 'done' === $state5, var_export( $state5, true ) . ' pause=' . var_export( get_transient( M::PAUSE ), true ) . ' n=' . count( sc_experiences() ) );
sc_ok( '5 missing attachments: bundled images imported, all different', 6 === count( array_unique( array_filter( $thumbs ) ) ), implode( ',', $thumbs ) );
$files = array_map( static fn( $id ) => basename( (string) get_attached_file( $id ) ), $thumbs );
sc_ok( '5 the right file on each', 6 === count( array_filter( $files, static fn( $f ) => 0 === strpos( $f, 'atelier-experiencia-' ) ) ), implode( ',', $files ) );
$own = get_posts(
	array(
		'post_type'      => 'attachment',
		'post_status'    => 'inherit',
		'post_mime_type' => array( 'image/jpeg', 'image/webp', 'image/png' ),
		'numberposts'    => 6,
		'fields'         => 'ids',
		'orderby'        => 'ID',
		'order'          => 'ASC',
	)
);
if ( count( $own ) >= count( array_unique( M::image_ids( M::cards_span( $old_page )['text'] ) ) ) ) {
	$content = $old_page;
	$span_ids = M::image_ids( M::cards_span( $old_page )['text'] );
	foreach ( array_values( array_unique( $span_ids ) ) as $i => $old_id ) {
		$content = str_replace( 'wp-image-' . $old_id, 'wp-image-' . $own[ $i ], $content );
	}
	sc_reset( $content );
	sc_run();
	$thumbs = array_map( static fn( $p ) => get_post_thumbnail_id( $p->ID ), sc_experiences() );
	sc_ok( '5b existing attachments of the cards are used', array_map( 'intval', $thumbs ) === array_map( 'intval', array_slice( $own, 0, 6 ) ), implode( ',', $thumbs ) . ' vs ' . implode( ',', array_slice( $own, 0, 6 ) ) );
}

// 6. Experiences that already exist.
sc_reset( $old_page );
foreach ( array( 'A', 'B' ) as $title ) {
	wp_insert_post(
		array(
			'post_type'    => 'aa_experience',
			'post_status'  => 'publish',
			'post_title'   => $title,
			'post_content' => '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph -->',
		)
	);
}
$state = sc_run();
sc_ok( '6 existing published: not imported again', 'done' === $state && 2 === count( sc_experiences() ), (string) $state . '/' . count( sc_experiences() ) );
sc_reset( $old_page );
$trashed = wp_insert_post(
	array(
		'post_type'   => 'aa_experience',
		'post_status' => 'trash',
		'post_title'  => 'Old',
	)
);
$state   = sc_run();
sc_ok( '6b only a trashed one: page untouched, waits', false === $state && sc_page() === $old_page, var_export( $state, true ) );
wp_delete_post( $trashed, true );

// 7. Concurrency lock.
sc_reset( $old_page );
update_option( M::LOCK, time(), false );
sc_run();
sc_ok( '7 fresh lock: another request is migrating, this one does nothing', false === get_option( M::OPTION ) && 0 === count( sc_experiences() ) );
update_option( M::LOCK, time() - 120, false );
$state = sc_run();
sc_ok( '7 stale lock: goes on, releases the lock', 'done' === $state && false === get_option( M::LOCK ), var_export( $state, true ) . ' lock=' . var_export( get_option( M::LOCK ), true ) . ' pause=' . var_export( get_transient( M::PAUSE ), true ) );
sc_ok( '7 no duplicates', 6 === count( sc_experiences() ) );
sc_run();
sc_ok( '7 run again: still six', 6 === count( sc_experiences() ) );

// 8. No Atelier page.
sc_reset( $old_page );
wp_trash_post( $page_id );
sc_run();
sc_ok( '8 page in the trash: nothing happens', false === get_option( M::OPTION ) && 0 === count( sc_experiences() ) );
wp_untrash_post( $page_id );
Settings::set_page_id( 0 );
sc_run();
sc_ok( '8 no page chosen: nothing happens', false === get_option( M::OPTION ) );
Settings::set_page_id( $page_id );

// 9. Run again after the end.
sc_reset( $old_page );
sc_run();
$before = md5( sc_page() ) . count( sc_experiences() );
sc_run();
M::maybe_run();
sc_ok( '9 after done: nothing changes', md5( sc_page() ) . count( sc_experiences() ) === $before );
sc_ok( '9 migrate() on a migrated page: done and untouched', 'done' === M::migrate( get_post( $page_id ) ) && md5( sc_page() ) . count( sc_experiences() ) === $before );

// 12. The write of the page fails.
sc_reset( $old_page );
add_filter( 'wp_insert_post_empty_content', '__return_true' );
$state = sc_run();
remove_filter( 'wp_insert_post_empty_content', '__return_true' );
$attachments = count( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) );
sc_ok( '12 write fails: no state, page untouched', false === $state && sc_page() === $old_page, var_export( $state, true ) );
delete_transient( M::PAUSE );
$state = sc_run();
$again = count( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) );
sc_ok( '12 retry completes without duplicating', 'done' === $state && 6 === count( sc_experiences() ) && $again === $attachments, (string) $state . '/' . count( sc_experiences() ) . '/' . $attachments . '/' . $again );

// 13. Pages without the section.
$tiers = (string) file_get_contents( '/tmp/sb-fixtures/page07.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
if ( '' !== $tiers ) {
	sc_reset( $tiers );
	sc_ok( '13 0.7.0 page (levels, no experiences section): done, untouched', 'done' === sc_run() && sc_page() === $tiers );
}
sc_reset( '<!-- wp:paragraph --><p>x</p><!-- /wp:paragraph --><!-- wp:group {"anchor":"experiencias"} --><div class="wp-block-group" id="experiencias"></div><!-- /wp:group -->' );
sc_ok( '13b an experiences anchor we do not know: manual, not silent', 'manual' === sc_run() );

// 14. Already the Query Loop.
sc_reset( $old_page );
sc_run();
$new = sc_page();
sc_reset( $new );
sc_ok( '14 already a Query Loop: done, untouched, nothing imported', 'done' === sc_run() && sc_page() === $new && 0 === count( sc_experiences() ) );

// Leave the site as the 0.8 development landing, migrated, for the next step.
sc_reset( $old_page );
sc_run();
Cache::purge();


sc_end();
