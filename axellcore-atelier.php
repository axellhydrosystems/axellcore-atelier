<?php
/**
 * Plugin Name:       Atelier Axell
 * Plugin URI:        https://github.com/axellhydrosystems/axellcore-atelier
 * Description:       Landing page and membership applications for Atelier Axell.
 * Version:           0.8.4
 * Requires at least: 6.7
 * Tested up to:      7.2
 * Requires PHP:      7.4
 * Author:            Axell
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       axellcore-atelier
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AXELLCORE_ATELIER_VERSION', '0.8.4' );
define( 'AXELLCORE_ATELIER_FILE', __FILE__ );
define( 'AXELLCORE_ATELIER_PATH', plugin_dir_path( __FILE__ ) );
define( 'AXELLCORE_ATELIER_URL', plugin_dir_url( __FILE__ ) );

// WordPress only auto-loads translations for plugins fetched from
// wordpress.org's own translation API — a plugin distributed any other way
// (like this one) must load its own .mo explicitly, or every __()/_e() call
// silently stays in the source (English) string regardless of site locale
// or how complete the .po/.mo actually is. Hooked directly here (not on
// plugins_loaded/init) so it's guaranteed to run before anything in
// includes/ — which registers on `init` — ever calls __().
add_action(
	'plugins_loaded',
	function () {
		load_plugin_textdomain( 'axellcore-atelier', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	},
	1
);

require_once AXELLCORE_ATELIER_PATH . 'includes/class-plugin.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-content-files.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-label-template.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-options-rest.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-kses.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-template-loader.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-assets.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-blocks.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-icons.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-inline-icon.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-design-tokens.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-access.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-member.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-locations.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-document.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-format.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-members.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-settings.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-form-block.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-form-directives.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-form-submission.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-recaptcha.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-places.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-enhanced-select.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-seo.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-rest.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-admin-rest.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-members-export.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-member-profile.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-notifications.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-resellers.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-reseller-store.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-resellers-import.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-resellers-rest.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-resellers-admin.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-experiences.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-experiences-import.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-experiences-migration.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-site-language.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-experience-bindings.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-template-parts.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-callbacks.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-cache.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-classic-template.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-classic-styles.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-reveal.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-weglot.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-admin-notices.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-regulation-paginator.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-regulation-fields.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-regulation-markup.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-regulation-markdown.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-regulation-pdf.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-regulation.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-activator.php';
require_once AXELLCORE_ATELIER_PATH . 'includes/class-rename.php';

register_activation_hook( AXELLCORE_ATELIER_FILE, array( 'Axellcore_Atelier\\Activator', 'activate' ) );
// Pages change back without the plugin: page caches must not keep its HTML,
// and the regulation's /pdf/ endpoint leaves the rewrite rules.
register_deactivation_hook(
	AXELLCORE_ATELIER_FILE,
	static function () {
		Axellcore_Atelier\Regulation::deactivate();
		Axellcore_Atelier\Cache::purge();
	}
);

// SelfDirectory: updates from the GitHub releases of the Plugin URI repository,
// in the Plugins screen, and their pt_BR language packs. A git submodule,
// optional: without it (a clone without `git submodule update --init`) the
// plugin works, only without updates. Release zips always include it.
$axellcore_atelier_selfd = AXELLCORE_ATELIER_PATH . 'lib/selfdirectory/class-selfdirectory.php';
if ( file_exists( $axellcore_atelier_selfd ) ) {
	require_once $axellcore_atelier_selfd;
	add_action(
		'selfd_register',
		static function () {
			selfd( AXELLCORE_ATELIER_FILE );
		}
	);
}
unset( $axellcore_atelier_selfd );

// Data saved under the former name, axellcore-atelierclub (once).
Axellcore_Atelier\Rename::migrate();

Axellcore_Atelier\Plugin::instance()->boot();
