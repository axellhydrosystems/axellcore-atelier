<?php
/**
 * @package Axellcore_Atelier\Tests
 */

declare( strict_types=1 );

namespace Axellcore_Atelier\Tests;

use Axellcore_Atelier\Experiences_Migration;
use PHPUnit\Framework\TestCase;

final class ExperiencesMigrationTest extends TestCase {

	private function page( string $cards ): string {
		return "<!-- wp:group {\"metadata\":{\"name\":\"Subtítulo\"}} -->\nx\n<!-- /wp:group -->\n\n" . $cards . "\n\n<!-- wp:group {\"metadata\":{\"name\":\"Chamada final\"}} -->\nend";
	}

	public function test_cards_span_is_the_group_up_to_the_next_section(): void {
		$cards = '<!-- wp:group {"metadata":{"name":"Cartões"},"x":1} --><div>card</div><!-- /wp:group -->';
		$span  = Experiences_Migration::cards_span( $this->page( $cards ) );
		$this->assertNotNull( $span );
		$this->assertSame( $cards . "\n\n", $span['text'] );
		$this->assertSame( $span['length'], strlen( $span['text'] ) );
	}

	public function test_cards_span_is_null_without_the_group_or_the_next_section(): void {
		$this->assertNull( Experiences_Migration::cards_span( 'nothing here' ) );
		$this->assertNull( Experiences_Migration::cards_span( '<!-- wp:group {"metadata":{"name":"Cartões"}} -->' ) );
	}

	public function test_cards_span_is_null_when_the_group_appears_twice(): void {
		$cards = '<!-- wp:group {"metadata":{"name":"Cartões"}} --><!-- /wp:group -->';
		$this->assertNull( Experiences_Migration::cards_span( $this->page( $cards . $cards ) ) );
	}

	public function test_normalize_ignores_the_sites_image_ids_and_addresses(): void {
		$a = '<!-- wp:image {"id":7587,"x":1} --><img src="https://axell.com.br/a.jpg" alt="A" class="wp-image-7587"/>';
		$b = '<!-- wp:image {"id":7633,"x":1} --><img src="http://localhost/b.jpg" alt="A" class="wp-image-7633"/>';
		$this->assertSame( Experiences_Migration::normalize( $a ), Experiences_Migration::normalize( $b ) );
	}

	public function test_normalize_keeps_the_text_and_the_alt(): void {
		$a = '<img src="x.jpg" alt="One" class="wp-image-1"/><p>Text</p>';
		$b = '<img src="x.jpg" alt="Two" class="wp-image-1"/><p>Text</p>';
		$this->assertNotSame( Experiences_Migration::normalize( $a ), Experiences_Migration::normalize( $b ) );
	}

	public function test_image_ids_follow_the_cards_order(): void {
		$this->assertSame( array( 7587, 7589, 7590 ), Experiences_Migration::image_ids( 'wp-image-7587 x wp-image-7589 y wp-image-7590' ) );
	}
}
