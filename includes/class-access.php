<?php
/**
 * Who may use the Atelier's admin screens: Members, Export, Settings (every
 * tab) and Experiences. The plugin's own capability, held by administrators
 * and by the Axell Manager role (an Editor's capabilities plus this one, as
 * WooCommerce's Shop manager is to the Editor). Nothing from the site's users
 * screens (list_users, edit_users, promote_users) is granted.
 *
 * @package Axellcore_Atelier
 */

namespace Axellcore_Atelier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The Axell Manager role and the capability behind the Atelier's screens.
 */
final class Access {

	/**
	 * The role slug.
	 */
	const ROLE = 'axell_manager';

	/**
	 * The capability of the Atelier's admin screens.
	 */
	const CAPABILITY = 'manage_axellcore_atelier';

	/**
	 * The plugin version the role was last synced for.
	 */
	const VERSION_OPTION = 'axellcore_atelier_roles_version';

	/**
	 * Singleton.
	 *
	 * @var Access|null
	 */
	private static $instance = null;

	/**
	 * Get the instance.
	 *
	 * @return Access
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor — use instance().
	 */
	private function __construct() {}

	/**
	 * Register hooks.
	 */
	public function register_hooks() {
		// An update does not run the activation: sync once per version.
		add_action( 'init', array( $this, 'maybe_sync_role' ), 5 );
		add_filter( 'user_has_cap', array( $this, 'grant_administrators' ) );
		// Saving the settings goes through options.php, which asks core's capability.
		add_filter( 'option_page_capability_' . Settings::GROUP, array( $this, 'capability' ) );
	}

	/**
	 * The capability (for filters).
	 *
	 * @return string
	 */
	public function capability() {
		return self::CAPABILITY;
	}

	/**
	 * Administrators (whoever manages the site's options) hold the capability
	 * without it being stored on their role.
	 *
	 * @param array<string,bool> $allcaps The user's capabilities.
	 * @return array<string,bool>
	 */
	public function grant_administrators( $allcaps ) {
		if ( ! empty( $allcaps['manage_options'] ) ) {
			$allcaps[ self::CAPABILITY ] = true;
		}
		return $allcaps;
	}

	/**
	 * Sync the role when the plugin's version is not the one last synced.
	 */
	public function maybe_sync_role() {
		if ( AXELLCORE_ATELIER_VERSION !== get_option( self::VERSION_OPTION ) ) {
			self::sync_role();
		}
	}

	/**
	 * Create the Axell Manager role from the Editor's capabilities plus the
	 * plugin's, or add the ones it lacks. Idempotent, and it never removes a
	 * capability another plugin or a role editor gave the role.
	 */
	public static function sync_role() {
		$editor = get_role( 'editor' );
		$caps   = $editor ? array_filter( (array) $editor->capabilities ) : array(
			'read'    => true,
			'level_0' => true,
		);

		$caps[ self::CAPABILITY ] = true;

		/**
		 * The capabilities of the Axell Manager role.
		 *
		 * @param array<string,bool> $caps Capabilities.
		 */
		$caps = (array) apply_filters( 'axellcore_atelier_manager_capabilities', $caps );

		$role = get_role( self::ROLE );
		if ( ! $role ) {
			// A proper name, not translated: roles are stored once, whoever asks.
			add_role( self::ROLE, 'Axell Manager', $caps );
		} else {
			foreach ( $caps as $cap => $grant ) {
				if ( empty( $role->capabilities[ $cap ] ) ) {
					$role->add_cap( $cap, (bool) $grant );
				}
			}
		}
		update_option( self::VERSION_OPTION, AXELLCORE_ATELIER_VERSION, false );
	}

	/**
	 * Whether the current user may use the Atelier's screens.
	 *
	 * @return bool
	 */
	public static function can() {
		return current_user_can( self::CAPABILITY );
	}

	/**
	 * Whether the current user may read and change a user as a member: an
	 * administrator as before (edit_user); a manager only a user whose every
	 * role is a member role (never an administrator, another manager, a user
	 * with another role besides, or themselves).
	 *
	 * @param int $id User ID.
	 * @return bool
	 */
	public static function can_edit_member( $id ) {
		$id   = (int) $id;
		$user = get_userdata( $id );
		if ( ! $user instanceof \WP_User ) {
			return false;
		}
		if ( current_user_can( 'edit_user', $id ) ) {
			return true;
		}
		if ( ! self::can() || get_current_user_id() === $user->ID ) {
			return false;
		}
		if ( ! empty( $user->allcaps['manage_options'] ) || ! empty( $user->allcaps[ self::CAPABILITY ] ) ) {
			return false;
		}
		$roles = (array) $user->roles;
		return array() !== $roles && array() === array_diff( $roles, array_keys( Member::roles() ) );
	}

	/**
	 * Roles whose users the lists and the export leave out for whoever does
	 * not manage the site: an administrator or manager who is also a member.
	 *
	 * @return string[]
	 */
	public static function hidden_roles() {
		return current_user_can( 'manage_options' ) ? array() : array( 'administrator', self::ROLE );
	}
}
