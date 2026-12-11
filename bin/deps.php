<?php
/**
 * `axc deps`: copies the third-party PHP libraries (dompdf and what it needs, from
 * composer.lock) into includes/third-party/ under the plugin's own namespace, and writes their autoloader.
 * The work is in bin/deps-lib.php.
 *
 * Needs the packages installed (`composer install`, which keeps them in vendor/ for development only) and
 * PHP's tokenizer extension.
 *
 * Usage, from the plugin folder:
 *   wp --require=bin/deps.php axc deps
 *   wp --require=bin/deps.php axc deps --target=/tmp/axellcore-atelier-third-party
 *
 * includes/third-party/ is not committed (.gitignore): bin/install.sh makes it after cloning, and the
 * release workflow makes it before packing and adds it to the `git archive` zip. Run this again after a
 * library update (`composer update <package>`).
 *
 * Not shipped (bin/ is export-ignored).
 *
 * @package Axellcore_Atelier
 */

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

require_once __DIR__ . '/deps-lib.php';

/**
 * Makes the third-party PHP libraries.
 */
class Axellcore_Atelier_Deps_Command {

	/**
	 * Copy the runtime packages under Axellcore_Atelier\Vendor\ into includes/third-party/.
	 *
	 * ## OPTIONS
	 *
	 * [--target=<dir>]
	 * : Where to write. Default: includes/third-party. Made again from nothing; only a folder named
	 *   third-party, or one starting with axellcore-atelier-, is ever emptied.
	 *
	 * ## EXAMPLES
	 *
	 *   wp --require=bin/deps.php axc deps
	 *
	 * @when before_wp_load
	 *
	 * @param string[]             $args       Positional arguments.
	 * @param array<string, mixed> $assoc_args Flags.
	 */
	public function __invoke( array $args, array $assoc_args ): void {
		if ( ! function_exists( 'token_get_all' ) ) {
			WP_CLI::error( "PHP's tokenizer extension is needed to prefix the libraries." );
		}
		$root   = dirname( __DIR__ );
		$target = isset( $assoc_args['target'] ) ? (string) $assoc_args['target'] : $root . '/includes/third-party';
		try {
			$report = axellcore_atelier_deps_build( $root . '/composer.lock', $root . '/vendor', $target );
		} catch ( RuntimeException $e ) {
			WP_CLI::error( $e->getMessage() );
		}
		WP_CLI::success( sprintf( '%d packages, %d files, %d classes under Axellcore_Atelier\\Vendor in %s.', count( $report['packages'] ), $report['files'], $report['classes'], $target ) );
	}
}

WP_CLI::add_command( 'axc deps', 'Axellcore_Atelier_Deps_Command' );
