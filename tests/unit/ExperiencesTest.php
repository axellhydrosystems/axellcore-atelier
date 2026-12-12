<?php
/**
 * @package Axellcore_Atelier\Tests
 */

declare( strict_types=1 );

namespace Axellcore_Atelier\Tests;

use Axellcore_Atelier\Experience_Bindings;
use Axellcore_Atelier\Experiences;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class ExperiencesTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'wp_timezone' )->justReturn( new \DateTimeZone( 'America/Sao_Paulo' ) );
		Functions\when( '_x' )->returnArg( 1 );
		Functions\when( 'esc_html' )->alias( 'htmlspecialchars' );
		Functions\when( 'wp_date' )->alias(
			static function ( string $format, int $ts ): string {
				return ( new \DateTimeImmutable( '@' . $ts ) )->setTimezone( new \DateTimeZone( 'America/Sao_Paulo' ) )->format( $format );
			}
		);
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_draw_keeps_the_day_in_the_site_timezone(): void {
		$this->assertSame( 'Prize draw · January 20', Experience_Bindings::format_draw( '2027-01-20' ) );
	}

	public function test_draw_of_an_invalid_date_is_empty(): void {
		$this->assertSame( '', Experience_Bindings::format_draw( '' ) );
		$this->assertSame( '', Experience_Bindings::format_draw( '20/01/2027' ) );
	}

	public function test_trip_is_the_month_name(): void {
		$this->assertSame( 'Trip in February', Experience_Bindings::format_trip( '2027-02' ) );
		$this->assertSame( '', Experience_Bindings::format_trip( '2027-13x' ) );
	}

	public function test_place_keeps_the_em_and_escapes_the_text(): void {
		$this->assertSame( '<em>São Paulo | SP</em>', Experience_Bindings::format_place( 'São Paulo', 'SP' ) );
		$this->assertSame( '<em>A &amp; B | RS</em>', Experience_Bindings::format_place( 'A & B', 'RS' ) );
		$this->assertSame( '', Experience_Bindings::format_place( '', '' ) );
	}

	public function test_description_is_the_inner_html_of_the_first_paragraph(): void {
		Functions\when( 'parse_blocks' )->justReturn(
			array(
				array( 'blockName' => null, 'innerHTML' => "\n\n" ),
				array( 'blockName' => 'core/paragraph', 'innerHTML' => "\n<p>Uma <strong>viagem</strong>.</p>\n" ),
				array( 'blockName' => 'core/paragraph', 'innerHTML' => '<p>Second</p>' ),
			)
		);
		$this->assertSame( 'Uma <strong>viagem</strong>.', Experience_Bindings::description( 'x' ) );
	}

	public function test_meta_sanitizers(): void {
		$this->assertSame( '2027-01-20', Experiences::sanitize_date( ' 2027-01-20 ' ) );
		$this->assertSame( '', Experiences::sanitize_date( 'tomorrow' ) );
		$this->assertSame( '2027-02', Experiences::sanitize_month( '2027-02' ) );
		$this->assertSame( '', Experiences::sanitize_month( '2027-13' ) );
		$this->assertSame( 'SP', Experiences::sanitize_state( 'sp' ) );
		$this->assertSame( '', Experiences::sanitize_state( 'São Paulo' ) );
	}

	public function test_ordered_args_sort_by_draw_date_and_keep_undated_posts(): void {
		$args = Experiences::ordered_args( array( 'order' => 'desc', 'post_type' => 'post' ) );
		$this->assertSame( 'aa_experience', $args['post_type'] );
		$this->assertSame( 'ASC', $args['orderby']['draw'] );
		$this->assertArrayNotHasKey( 'order', $args );
		$this->assertSame( 'OR', $args['meta_query']['relation'] );
		$this->assertSame( 'NOT EXISTS', $args['meta_query'][0]['compare'] );
	}

	public function test_query_loop_only_changes_the_experiences_query(): void {
		$other = new \stdClass();
		$other->context = array( 'query' => array( 'postType' => 'post' ) );
		$this->assertSame( array( 'post_type' => 'post' ), Experiences::query_loop_vars( array( 'post_type' => 'post' ), $other ) );

		$own = new \stdClass();
		$own->context = array( 'query' => array( 'postType' => 'aa_experience' ) );
		$this->assertSame( 'aa_experience', Experiences::query_loop_vars( array( 'post_type' => 'post' ), $own )['post_type'] );
	}
}
