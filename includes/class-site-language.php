<?php
/**
 * Work in the site's language, and only once its texts are there.
 *
 * Content the plugin writes into the database (menus, experiences) is data:
 * it must not be written in the language of whoever made the request (an
 * administrator may have another profile language), nor in English while
 * the site's language pack of this version is still being installed (the
 * plugin's files and its language pack arrive in separate steps of an
 * update).
 *
 * @package Axellcore_Atelier
 */

namespace Axellcore_Atelier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The site's language for writes.
 */
final class Site_Language {

	/**
	 * Option: when the plugin first found its language pack incomplete.
	 */
	const WAIT_OPTION = 'axellcore_atelier_language_wait';

	/**
	 * How long to wait for the language pack (seconds) before going on in
	 * English: a site that never gets it must not wait forever.
	 */
	const WAIT_MAX = 3 * DAY_IN_SECONDS;

	/**
	 * Run something in the site's language, not the language of the request.
	 *
	 * @param callable $callback What to run.
	 * @return mixed What it returns.
	 */
	public static function run( callable $callback ) {
		$locale = static function () {
			return get_locale();
		};
		add_filter( 'determine_locale', $locale, 99 );
		unload_textdomain( 'axellcore-atelier', true );
		try {
			return $callback();
		} finally {
			remove_filter( 'determine_locale', $locale, 99 );
			unload_textdomain( 'axellcore-atelier', true );
		}
	}

	/**
	 * Whether the texts of this version are available in the site's language:
	 * always in English, otherwise when a text new in this version translates
	 * (or when the wait for them is over). Call it inside run().
	 *
	 * @return bool
	 */
	public static function ready() {
		if ( 0 === strpos( get_locale(), 'en' ) ) {
			return true;
		}
		$sentinel = 'Prize draw · %s';
		/* translators: %s: a date, such as January 20. */
		if ( _x( 'Prize draw · %s', 'experience draw label', 'axellcore-atelier' ) !== $sentinel ) {
			delete_option( self::WAIT_OPTION );
			return true;
		}
		$since = (int) get_option( self::WAIT_OPTION );
		if ( ! $since ) {
			update_option( self::WAIT_OPTION, time(), false );
			return false;
		}
		return time() - $since > self::WAIT_MAX;
	}
}
