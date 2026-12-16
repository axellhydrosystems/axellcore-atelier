<?php
/**
 * @package Axellcore_Atelier\Tests
 */

declare( strict_types=1 );

namespace Axellcore_Atelier\Tests;

use Axellcore_Atelier\Access;
use Axellcore_Atelier\Member;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class AccessTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	private static function role( array $caps ): object {
		return new class( $caps ) {
			public $capabilities;
			public $added = array();
			public function __construct( $caps ) {
				$this->capabilities = $caps;
			}
			public function add_cap( $cap, $grant = true ) {
				$this->added[ $cap ] = $grant;
			}
		};
	}

	private static function user( array $roles, int $id, array $allcaps = array() ): \WP_User {
		$user          = new \WP_User();
		$user->ID      = $id;
		$user->roles   = $roles;
		$user->allcaps = $allcaps;
		return $user;
	}

	public function test_administrators_hold_the_capability_without_storing_it(): void {
		$access = Access::instance();
		$this->assertTrue( $access->grant_administrators( array( 'manage_options' => true ) )[ Access::CAPABILITY ] );
		$this->assertArrayNotHasKey( Access::CAPABILITY, $access->grant_administrators( array( 'edit_posts' => true ) ) );
	}

	public function test_sync_creates_the_role_from_the_editor_plus_the_capability(): void {
		$editor = self::role( array( 'edit_posts' => true, 'upload_files' => true, 'nope' => false ) );
		Functions\when( 'get_role' )->alias( static fn( $r ) => 'editor' === $r ? $editor : null );
		Functions\when( 'apply_filters' )->alias( static fn( $tag, $value ) => $value );
		Functions\expect( 'add_role' )->once()->with(
			Access::ROLE,
			'Axell Manager',
			array(
				'edit_posts'      => true,
				'upload_files'    => true,
				Access::CAPABILITY => true,
			)
		);
		Functions\expect( 'update_option' )->once()->with( Access::VERSION_OPTION, AXELLCORE_ATELIER_VERSION, false );

		Access::sync_role();
		$this->addToAssertionCount( 1 );
	}

	public function test_sync_only_adds_what_an_existing_role_lacks(): void {
		$editor  = self::role( array( 'edit_posts' => true, 'upload_files' => true ) );
		$manager = self::role( array( 'edit_posts' => true, 'other_plugin' => true ) );
		Functions\when( 'get_role' )->alias( static fn( $r ) => 'editor' === $r ? $editor : $manager );
		Functions\when( 'apply_filters' )->alias( static fn( $tag, $value ) => $value );
		Functions\expect( 'add_role' )->never();
		Functions\expect( 'remove_role' )->never();
		Functions\when( 'update_option' )->justReturn( true );

		Access::sync_role();

		$this->assertSame( array( 'upload_files', Access::CAPABILITY ), array_keys( $manager->added ) );
	}

	public function test_sync_runs_only_when_the_version_changed(): void {
		Functions\when( 'get_option' )->justReturn( AXELLCORE_ATELIER_VERSION );
		Functions\expect( 'get_role' )->never();
		Access::instance()->maybe_sync_role();
		$this->assertTrue( true );
	}

	/**
	 * @dataProvider targets
	 */
	public function test_a_manager_edits_only_users_who_are_just_members( array $roles, array $allcaps, int $id, bool $expected ): void {
		$target = self::user( $roles, $id, $allcaps );
		Functions\when( 'get_userdata' )->alias( static fn( $i ) => 99 === $i ? false : $target );
		Functions\when( 'get_current_user_id' )->justReturn( 50 );
		Functions\when( 'current_user_can' )->alias( static fn( $cap ) => Access::CAPABILITY === $cap );

		$this->assertSame( $expected, Access::can_edit_member( $id ) );
	}

	public static function targets(): array {
		return array(
			'pending'            => array( array( Member::ROLE_PENDING ), array(), 7, true ),
			'member'             => array( array( Member::ROLE ), array(), 7, true ),
			'administrator'      => array( array( 'administrator' ), array( 'manage_options' => true ), 7, false ),
			'administrator+member' => array( array( 'administrator', Member::ROLE ), array( 'manage_options' => true ), 7, false ),
			'another manager'    => array( array( Access::ROLE ), array( Access::CAPABILITY => true ), 7, false ),
			'editor'             => array( array( 'editor' ), array(), 7, false ),
			'member+editor'      => array( array( Member::ROLE, 'editor' ), array(), 7, false ),
			'no role'            => array( array(), array(), 7, false ),
			'themselves'         => array( array( Member::ROLE ), array(), 50, false ),
			'unknown user'       => array( array( Member::ROLE ), array(), 99, false ),
		);
	}

	public function test_without_the_capability_nobody_is_edited(): void {
		Functions\when( 'get_userdata' )->justReturn( self::user( array( Member::ROLE ), 7 ) );
		Functions\when( 'get_current_user_id' )->justReturn( 50 );
		Functions\when( 'current_user_can' )->justReturn( false );
		$this->assertFalse( Access::can_edit_member( 7 ) );
	}

	public function test_an_administrator_still_edits_through_edit_user(): void {
		Functions\when( 'get_userdata' )->justReturn( self::user( array( 'administrator' ), 7 ) );
		Functions\when( 'current_user_can' )->alias( static fn( $cap ) => 'edit_user' === $cap );
		$this->assertTrue( Access::can_edit_member( 7 ) );
	}

	public function test_lists_hide_administrators_and_managers_from_managers_only(): void {
		Functions\when( 'current_user_can' )->justReturn( true );
		$this->assertSame( array(), Access::hidden_roles() );
		Functions\when( 'current_user_can' )->justReturn( false );
		$this->assertSame( array( 'administrator', Access::ROLE ), Access::hidden_roles() );
	}
}
