<?php
/**
 * @package Axellcore_Atelier\Tests
 */

declare( strict_types=1 );

namespace Axellcore_Atelier\Tests;

use Axellcore_Atelier\Content_Files;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

/**
 * The bundled content files: an .html path is read from its .php sibling when
 * there is one, and the generated files (content/*.php, from
 * bin/content-to-php.py) return block markup with every text through _x().
 */
final class ContentFilesTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\when( '_x' )->alias( static fn( $text ) => $text );
		Functions\when( 'serialize_block_attributes' )->alias( static fn( $attrs ) => (string) wp_json_encode_for_test( $attrs ) );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_read_prefers_the_php_sibling_of_an_html_path(): void {
		$dir = sys_get_temp_dir() . '/aa-content-' . uniqid();
		mkdir( $dir );
		file_put_contents( $dir . '/a.html', 'from html' );
		file_put_contents( $dir . '/a.php', '<?php return "from php";' );
		file_put_contents( $dir . '/b.html', 'only html' );

		$this->assertSame( 'from php', Content_Files::read( $dir . '/a.html' ) );
		$this->assertSame( 'only html', Content_Files::read( $dir . '/b.html' ) );
		$this->assertSame( '', Content_Files::read( $dir . '/missing.html' ) );

		array_map( 'unlink', glob( $dir . '/*' ) );
		rmdir( $dir );
	}

	public function test_attr_is_a_quoted_json_string(): void {
		$this->assertSame( '"Back to site"', Content_Files::attr( 'Back to site' ) );
	}

	/**
	 * @dataProvider generated_files
	 *
	 * @param string $file Path below the plugin.
	 */
	public function test_generated_files_return_block_markup( string $file ): void {
		if ( ! defined( 'ABSPATH' ) ) {
			define( 'ABSPATH', '/' );
		}
		$markup = include AXELLCORE_ATELIER_PATH . $file;

		$this->assertIsString( $markup );
		$this->assertStringStartsWith( '<!-- wp:', $markup );
		$this->assertSame(
			substr_count( $markup, '<!-- wp:' ) - preg_match_all( '#<!-- wp:[\w/-]+ (?:\{.*?\} )?/-->#', $markup ),
			substr_count( $markup, '<!-- /wp:' ),
			'every opened block is closed'
		);
	}

	/**
	 * @return array<string,array{string}>
	 */
	public static function generated_files(): array {
		return array(
			'landing'     => array( 'content/atelier-page.php' ),
			'header'      => array( 'content/header-part.php' ),
			'footer'      => array( 'content/footer-part.php' ),
			'menu'        => array( 'content/navigation/menu.php' ),
			'footer menu' => array( 'content/navigation/rodape.php' ),
		);
	}
}

/**
 * Stand-in for core's serialize_block_attributes() in these tests.
 *
 * @param array $attrs Attributes.
 * @return string
 */
function wp_json_encode_for_test( array $attrs ): string {
	return (string) json_encode( $attrs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
}
