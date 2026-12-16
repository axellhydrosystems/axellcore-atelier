<?php
/**
 * Members are WordPress users: an adesão submission creates a user with the
 * `member_pending` role (Members::create_from_params()), and the curadoria
 * approves it by switching the role to `member`. This class registers both
 * roles and the Members admin page (the DataViews/DataForms app over those
 * users, src/admin/members/).
 *
 * @package Axellcore_Atelier
 */

namespace Axellcore_Atelier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Member roles and admin page.
 */
final class Member {

	/**
	 * Role of a submitted application, waiting for the curadoria.
	 */
	const ROLE_PENDING = 'member_pending';

	/**
	 * Role of an approved member.
	 */
	const ROLE = 'member';

	/**
	 * Slug of the Members admin page (admin.php?page=members).
	 */
	const ADMIN_PAGE = 'members';

	/**
	 * Action that approves pending members on the users' list (row and bulk).
	 */
	const APPROVE_ACTION = 'aa-approve';

	/**
	 * Query arg with how many were approved, for the notice.
	 */
	const APPROVED_ARG = 'aa-approved';

	/**
	 * Singleton instance.
	 *
	 * @var Member|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return Member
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
		add_action( 'init', array( $this, 'register_roles' ) );
		add_action( 'admin_menu', array( $this, 'register_admin_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin' ) );
		add_filter( 'admin_body_class', array( $this, 'admin_body_class' ) );
		// Users' list: approve pending members (row action and bulk action).
		add_filter( 'user_row_actions', array( $this, 'row_actions' ), 10, 2 );
		add_filter( 'bulk_actions-users', array( $this, 'bulk_actions' ) );
		add_filter( 'handle_bulk_actions-users', array( $this, 'handle_bulk_approve' ), 10, 3 );
		add_action( 'load-users.php', array( $this, 'handle_approve' ) );
		add_action( 'admin_notices', array( $this, 'approved_notice' ) );
		add_filter( 'removable_query_args', array( $this, 'removable_query_args' ) );
		// Dashboard access: never pending members; members only when allowed.
		add_filter( 'authenticate', array( $this, 'authenticate' ), 30 );
		add_filter( 'determine_current_user', array( $this, 'current_user' ), 99 );
		add_filter( 'allow_password_reset', array( $this, 'allow_password_reset' ), 10, 2 );
		add_filter( 'wp_is_application_passwords_available_for_user', array( $this, 'application_passwords' ), 10, 2 );
		// User Switching: no "Switch To" a blocked user (after its own filter).
		add_filter( 'map_meta_cap', array( $this, 'no_switch_to_blocked' ), 20, 4 );
	}

	/**
	 * No switching to a blocked user (the User Switching plugin's
	 * switch_to_user): its session would not count, and the links go away.
	 *
	 * @param string[] $caps    Required capabilities.
	 * @param string   $cap     Capability checked.
	 * @param int      $user_id Current user.
	 * @param array    $args    Arguments: the target user first.
	 * @return string[]
	 */
	public function no_switch_to_blocked( $caps, $cap, $user_id, $args ) {
		if ( 'switch_to_user' === $cap && ! empty( $args[0] ) && ! self::can_access( (int) $args[0] ) ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	}

	/**
	 * Whether a user may log in and reset the password: never a pending
	 * member, a member only when Atelier > Settings allows it. Who manages
	 * the site always may.
	 *
	 * @param \WP_User|int $user User or ID.
	 * @return bool
	 */
	public static function can_access( $user ) {
		$user = $user instanceof \WP_User ? $user : get_userdata( (int) $user );
		// The role's own capabilities, without filters: this runs while
		// WordPress works out the current user (determine_current_user).
		if ( ! $user instanceof \WP_User || ! empty( $user->allcaps['manage_options'] ) || ! empty( $user->allcaps[ Access::CAPABILITY ] ) ) {
			return true;
		}
		$roles = (array) $user->roles;
		if ( in_array( self::ROLE_PENDING, $roles, true ) ) {
			return false;
		}
		return ! in_array( self::ROLE, $roles, true ) || (bool) Settings::get( 'members_can_log_in' );
	}

	/**
	 * Login: a blocked member gets why, after WordPress checked the password.
	 *
	 * @param \WP_User|\WP_Error|null $user Result so far.
	 * @return \WP_User|\WP_Error|null
	 */
	public function authenticate( $user ) {
		if ( ! $user instanceof \WP_User || self::can_access( $user ) ) {
			return $user;
		}
		if ( in_array( self::ROLE_PENDING, (array) $user->roles, true ) ) {
			return new \WP_Error( 'aa_member_pending', __( 'Your membership application is under review. You will be told once it is approved.', 'axellcore-atelier' ) );
		}
		return new \WP_Error( 'aa_member_no_access', __( 'Members\' access to the dashboard is turned off.', 'axellcore-atelier' ) );
	}

	/**
	 * A session (or cookie) of a blocked user no longer counts: approving or
	 * turning the setting off takes effect on the next request.
	 *
	 * @param int|false $user_id User found so far.
	 * @return int|false
	 */
	public function current_user( $user_id ) {
		return $user_id && ! self::can_access( (int) $user_id ) ? 0 : $user_id;
	}

	/**
	 * No password reset for a blocked user ("Lost your password?" and the
	 * admin's "Send password reset").
	 *
	 * @param bool|\WP_Error $allow   Allowed so far.
	 * @param int            $user_id User.
	 * @return bool|\WP_Error
	 */
	public function allow_password_reset( $allow, $user_id ) {
		return self::can_access( (int) $user_id ) ? $allow : false;
	}

	/**
	 * No application passwords for a blocked user.
	 *
	 * @param bool     $available Available so far.
	 * @param \WP_User $user      User.
	 * @return bool
	 */
	public function application_passwords( $available, $user ) {
		return $available && self::can_access( $user );
	}

	/**
	 * Approve a pending member: the member role in place of the pending one
	 * (the status, as Atelier > Members sets it).
	 *
	 * @param int $user_id User ID.
	 * @return bool Whether the user was pending and is now a member.
	 */
	public static function approve( $user_id ) {
		$user = get_userdata( (int) $user_id );
		if ( ! $user instanceof \WP_User || ! in_array( self::ROLE_PENDING, (array) $user->roles, true ) ) {
			return false;
		}
		// Only the status roles change: another role the user holds stays.
		$user->remove_role( self::ROLE_PENDING );
		$user->add_role( self::ROLE );

		/**
		 * A pending member was approved (the e-mail goes out here).
		 *
		 * @param int $user_id Member.
		 */
		do_action( 'axellcore_atelier_member_approved', $user->ID );
		return true;
	}

	/**
	 * Whether the current user can approve a user (change its role).
	 *
	 * @param int $user_id User ID.
	 * @return bool
	 */
	public static function can_approve( $user_id ) {
		return current_user_can( 'promote_user', $user_id ) && current_user_can( 'edit_user', $user_id );
	}

	/**
	 * "Approve" among a pending member's actions on the users' list.
	 *
	 * @param array<string,string> $actions Row actions.
	 * @param \WP_User             $user    User of the row.
	 * @return array<string,string>
	 */
	public function row_actions( $actions, $user ) {
		if ( ! $user instanceof \WP_User ) {
			return $actions;
		}
		// A reset the user could not use.
		if ( ! self::can_access( $user ) ) {
			unset( $actions['resetpassword'] );
		}
		if ( ! in_array( self::ROLE_PENDING, (array) $user->roles, true ) || ! self::can_approve( $user->ID ) ) {
			return $actions;
		}
		$actions[ self::APPROVE_ACTION ] = sprintf(
			'<a href="%1$s" aria-label="%2$s">%3$s</a>',
			esc_url( self::approve_url( $user->ID ) ),
			/* translators: %s: user's display name. */
			esc_attr( sprintf( __( 'Approve %s', 'axellcore-atelier' ), $user->display_name ) ),
			esc_html__( 'Approve', 'axellcore-atelier' )
		);
		return $actions;
	}

	/**
	 * The link that approves a pending member (with its nonce), used on the
	 * users' list and on the profile.
	 *
	 * @param int $user_id Member.
	 * @return string
	 */
	public static function approve_url( $user_id ) {
		return wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::APPROVE_ACTION,
					'user'   => (int) $user_id,
				),
				admin_url( 'users.php' )
			),
			self::APPROVE_ACTION . '-user_' . (int) $user_id
		);
	}

	/**
	 * "Approve" among the users' list bulk actions.
	 *
	 * @param array<string,string> $actions Bulk actions.
	 * @return array<string,string>
	 */
	public function bulk_actions( $actions ) {
		if ( current_user_can( 'promote_users' ) ) {
			$actions[ self::APPROVE_ACTION ] = __( 'Approve', 'axellcore-atelier' );
		}
		return $actions;
	}

	/**
	 * Approve the pending members chosen (WordPress checked the bulk nonce).
	 *
	 * @param string $redirect Where WordPress goes back.
	 * @param string $action   Bulk action.
	 * @param int[]  $user_ids Users chosen.
	 * @return string
	 */
	public function handle_bulk_approve( $redirect, $action, $user_ids ) {
		if ( self::APPROVE_ACTION !== $action ) {
			return $redirect;
		}
		$approved = 0;
		foreach ( (array) $user_ids as $user_id ) {
			if ( self::can_approve( (int) $user_id ) && self::approve( (int) $user_id ) ) {
				++$approved;
			}
		}
		return add_query_arg( self::APPROVED_ARG, $approved, $redirect );
	}

	/**
	 * The row action's link: approve one member and go back to the list.
	 */
	public function handle_approve() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the nonce is checked below.
		if ( ! isset( $_GET['action'], $_GET['user'] ) || self::APPROVE_ACTION !== $_GET['action'] ) {
			return;
		}
		$user_id = absint( $_GET['user'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		check_admin_referer( self::APPROVE_ACTION . '-user_' . $user_id );
		if ( ! self::can_approve( $user_id ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to edit this user.', 'axellcore-atelier' ), 403 );
		}
		$approved = self::approve( $user_id ) ? 1 : 0;
		$back     = wp_get_referer();
		wp_safe_redirect( add_query_arg( self::APPROVED_ARG, $approved, remove_query_arg( array( 'action', 'user', '_wpnonce' ), $back ? $back : admin_url( 'users.php' ) ) ) );
		exit;
	}

	/**
	 * After approving: how many, on the users' list.
	 */
	public function approved_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only a count to show.
		if ( ! $screen || ! in_array( $screen->id, array( 'users', 'user-edit', 'profile' ), true ) || ! isset( $_GET[ self::APPROVED_ARG ] ) ) {
			return;
		}
		$approved = absint( $_GET[ self::APPROVED_ARG ] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! $approved ) {
			return;
		}
		printf(
			'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
			esc_html(
				1 === $approved
					? __( 'Member approved.', 'axellcore-atelier' )
					/* translators: %d: number of members approved. */
					: sprintf( _n( '%d member approved.', '%d members approved.', $approved, 'axellcore-atelier' ), $approved )
			)
		);
	}

	/**
	 * The count leaves the address once shown (as WordPress's own).
	 *
	 * @param string[] $args Query args removed from the address.
	 * @return string[]
	 */
	public function removable_query_args( $args ) {
		$args[] = self::APPROVED_ARG;
		return $args;
	}

	/**
	 * Both member roles, with their status label.
	 *
	 * @return array<string,string> Role => label.
	 */
	public static function roles() {
		return array(
			self::ROLE_PENDING => __( 'Pending', 'axellcore-atelier' ),
			self::ROLE         => __( 'Member', 'axellcore-atelier' ),
		);
	}

	/**
	 * Register the roles (add_role() stores them in the options), and
	 * redo one whose stored name or capabilities are not the current ones.
	 * An approved member has a subscriber's capabilities.
	 */
	public function register_roles() {
		$roles = array(
			self::ROLE_PENDING => array( __( 'Pending Member', 'axellcore-atelier' ), array() ),
			self::ROLE         => array(
				__( 'Member', 'axellcore-atelier' ),
				array(
					'read'    => true,
					'level_0' => true,
				),
			),
		);
		foreach ( $roles as $role => list( $name, $caps ) ) {
			$current = get_role( $role );
			if ( $current && wp_roles()->role_names[ $role ] === $name && (array) $current->capabilities == $caps ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- same capabilities in any order.
				continue;
			}
			if ( $current ) {
				// Users keep the role (it is stored on them by slug).
				remove_role( $role );
			}
			add_role( $role, $name, $caps );
		}
	}

	/**
	 * The Atelier admin menu, whose first page is Members: the list, and
	 * one member with `&member=<id>`.
	 */
	public function register_admin_page() {
		// "Atelier" menu; its first item (same slug) is Members.
		add_menu_page(
			__( 'Members', 'axellcore-atelier' ),
			__( 'Atelier', 'axellcore-atelier' ),
			Access::CAPABILITY,
			self::ADMIN_PAGE,
			array( $this, 'render_admin_page' ),
			'dashicons-groups',
			26
		);
		add_submenu_page(
			self::ADMIN_PAGE,
			__( 'Members', 'axellcore-atelier' ),
			__( 'Members', 'axellcore-atelier' ),
			Access::CAPABILITY,
			self::ADMIN_PAGE,
			array( $this, 'render_admin_page' )
		);
	}

	/**
	 * Page shell; the app mounts after its heading.
	 */
	public function render_admin_page() {
		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Members', 'axellcore-atelier' ) . '</h1>';
		if ( ! $this->current_member_id() && current_user_can( Members_Export::CAPABILITY ) ) {
			printf(
				' <a href="%s" class="page-title-action">%s</a>',
				esc_url( admin_url( 'admin.php?page=' . Members_Export::PAGE ) ),
				esc_html__( 'Export', 'axellcore-atelier' )
			);
		}
		echo '<hr class="wp-header-end"></div>';
	}

	/**
	 * Whether the current screen is the Members page.
	 *
	 * @return bool
	 */
	private function is_admin_page() {
		$screen = get_current_screen();
		return $screen && 'toplevel_page_' . self::ADMIN_PAGE === $screen->id;
	}

	/**
	 * Member being viewed (`&member=<id>`), 0 on the list.
	 *
	 * @return int
	 */
	private function current_member_id() {
		return isset( $_GET['member'] ) ? absint( $_GET['member'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view selection.
	}

	/**
	 * Enqueue the DataViews/DataForms admin app on the Members page only.
	 */
	public function enqueue_admin() {
		if ( ! $this->is_admin_page() ) {
			return;
		}

		$asset_file = AXELLCORE_ATELIER_PATH . 'build/admin/members/index.asset.php';
		if ( ! file_exists( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file;

		$handle = 'axellcore-atelier-admin-members';
		wp_add_inline_script(
			'wp-api-fetch',
			'window.aaMembers = ' . wp_json_encode( $this->admin_config() ) . ';',
			'before'
		);
		wp_enqueue_script(
			$handle,
			AXELLCORE_ATELIER_URL . 'build/admin/members/index.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
		// Translations of its __() strings: the plugin's languages/ or the installed language pack.
		wp_set_script_translations( $handle, 'axellcore-atelier' );
		wp_enqueue_style(
			$handle,
			AXELLCORE_ATELIER_URL . 'build/admin/members/style-index.css',
			array( 'wp-components', Assets::admin_dataviews_style() ),
			$asset['version']
		);
	}

	/**
	 * Config the admin app reads from window.aaMembers.
	 *
	 * @return array
	 */
	private function admin_config() {
		$states = array();
		foreach ( Locations::instance()->states() as $uf => $name ) {
			$states[] = array(
				'value' => $uf,
				'label' => $name,
			);
		}

		$options = static function ( array $map ) {
			return array_map(
				static function ( $value, $label ) {
					return array(
						'value' => $value,
						'label' => $label,
					);
				},
				array_keys( $map ),
				$map
			);
		};

		// The list's state filter offers only the states that have members.
		$used = self::used_states();

		$page = admin_url( 'admin.php?page=' . self::ADMIN_PAGE );
		return array(
			'listUrl'      => $page,
			'editUrl'      => $page . '&member=',
			'memberId'     => $this->current_member_id(),
			'states'       => $states,
			'usedStates'   => array_values(
				array_filter(
					$states,
					static function ( $state ) use ( $used ) {
						return isset( $used[ $state['value'] ] );
					}
				)
			),
			'primaryFocus' => $options( Admin_Rest::PRIMARY_FOCUS_OPTIONS ),
			'statuses'     => $options( self::roles() ),
		);
	}

	/**
	 * The states (UF) of the members, pending or approved, as keys.
	 *
	 * @return array<string,true>
	 */
	private static function used_states() {
		$used = array();
		$ids  = get_users(
			array(
				'role__in' => array_keys( self::roles() ),
				'fields'   => 'ID',
			)
		);
		foreach ( $ids as $id ) {
			$uf = strtoupper( (string) Members::get( (int) $id, 'state' ) );
			if ( '' !== $uf ) {
				$used[ $uf ] = true;
			}
		}
		return $used;
	}

	/**
	 * Add the body class the app's CSS keys off on the Members page.
	 *
	 * @param string $classes Space-separated body classes.
	 * @return string
	 */
	public function admin_body_class( $classes ) {
		if ( ! $this->is_admin_page() ) {
			return $classes;
		}
		return $classes . ' ' . ( $this->current_member_id() ? 'aa-members-edit' : 'aa-members-list' );
	}
}
