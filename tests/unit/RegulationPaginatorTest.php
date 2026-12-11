<?php
/**
 * @package Axellcore_Atelier\Tests
 */

declare( strict_types=1 );

namespace Axellcore_Atelier\Tests;

use Axellcore_Atelier\Regulation_Paginator;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * The PHP paginator gives the pages approved in the regulation's source
 * project: tests/fixtures/regulation/NN.html are the articles that its
 * tools/build.py wrote (bin/sync-regulation.sh copies them).
 */
final class RegulationPaginatorTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( 'esc_html' )->alias( static fn( $text ) => htmlspecialchars( (string) $text, ENT_QUOTES ) );
		Functions\when( 'esc_attr' )->alias( static fn( $text ) => htmlspecialchars( (string) $text, ENT_QUOTES ) );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	/**
	 * Same markup apart from whitespace and the spelling of the non-breaking space.
	 */
	private static function normalize( string $html ): string {
		$html = str_replace( array( '&nbsp;', "\xC2\xA0" ), '&#160;', $html );
		$html = (string) preg_replace( '/\s+/u', ' ', $html );
		$html = (string) preg_replace( '/>\s+</', '><', $html );
		$html = (string) preg_replace( '/\s+(<\/?)/', '$1', $html );
		return trim( $html );
	}

	private static function paginator(): Regulation_Paginator {
		return Regulation_Paginator::with_bundled_layout( (string) file_get_contents( AXELLCORE_ATELIER_PATH . 'tests/fixtures/regulation/reference.pt_BR.html' ) );
	}

	public function test_the_document_has_the_24_pages_of_the_pdf(): void {
		$this->assertSame( range( 1, 24 ), self::paginator()->pages() );
	}

	/**
	 * @return array<string,array{int}>
	 */
	public static function pages(): array {
		$out = array();
		foreach ( range( 1, 24 ) as $n ) {
			$out[ sprintf( 'page %02d', $n ) ] = array( $n );
		}
		return $out;
	}

	/**
	 * @dataProvider pages
	 */
	public function test_each_page_is_the_approved_page( int $n ): void {
		$fixture = (string) file_get_contents( sprintf( AXELLCORE_ATELIER_PATH . 'tests/fixtures/regulation/%02d.html', $n ) );
		$this->assertSame( self::normalize( $fixture ), self::normalize( self::paginator()->page_article( $n ) ) );
	}

	public function test_one_document_holds_every_page_without_duplicate_ids(): void {
		$doc = self::paginator()->document();

		$this->assertSame( 24, substr_count( $doc, 'class="page page--' ) );
		$this->assertStringNotContainsString( '<main', $doc, 'The view wraps the pages in its one main.' );
		$this->assertStringNotContainsString( '.html#', $doc, 'Links stay inside the document.' );
		preg_match_all( '/ id="([^"]+)"/', $doc, $ids );
		$this->assertSame( array_unique( $ids[1] ), $ids[1] );
		$this->assertStringContainsString( 'class="page page--cover" data-page="1" style="--page:1;--chapter:0;--clause:0"', $doc );
		$this->assertStringContainsString( '<li class="toc__item--terms" data-page="24">', $doc, 'The index has the page of each entry.' );
	}
}
