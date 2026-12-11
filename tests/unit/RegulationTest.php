<?php
/**
 * @package Axellcore_Atelier\Tests
 */

declare( strict_types=1 );

namespace Axellcore_Atelier\Tests;

use Axellcore_Atelier\Form_Submission;
use Axellcore_Atelier\Regulation;
use Axellcore_Atelier\Regulation_Fields;
use Axellcore_Atelier\Regulation_Markdown;
use Axellcore_Atelier\Regulation_Markup;
use Axellcore_Atelier\Regulation_Pdf;
use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;

final class RegulationTest extends TestCase {

	protected function setUp(): void {
		parent::setUp();
		Monkey\setUp();
		Functions\stubTranslationFunctions();
		Functions\when( 'wp_strip_all_tags' )->alias( 'strip_tags' );
		Functions\when( 'get_posts' )->justReturn( array( (object) array( 'ID' => 7567 ) ) );
		Functions\when( 'get_permalink' )->justReturn( 'https://axell.com.br/atelier/regulamento/' );
	}

	protected function tearDown(): void {
		Monkey\tearDown();
		parent::tearDown();
	}

	public function test_the_consent_records_the_regulation_page_address(): void {
		$form = array(
			'innerHTML' => '<div class="wp-block-axell-form-check"><input type="checkbox" id="consent" name="consent" required/><label for="consent">Li e concordo com o <a href="/atelier/regulamento/" target="_blank" rel="noopener" class="aa-regulation-link">regulamento do Atelier Axell</a> e com a LGPD.</label></div>',
		);

		$terms = Form_Submission::consent_terms( $form );

		$this->assertSame(
			array(
				array(
					'label' => 'regulamento do Atelier Axell',
					'url'   => 'https://axell.com.br/atelier/regulamento/',
				),
			),
			$terms['links'],
			'The page address, not the relative href.'
		);
	}

	public function test_the_fingerprint_counts_what_storage_must_keep(): void {
		$this->assertSame(
			array(
				'pb'          => 23,
				'clause-from' => 1,
				'aria-hidden' => 14,
				'nbsp'        => 5,
			),
			Regulation::fingerprint( (string) file_get_contents( AXELLCORE_ATELIER_PATH . 'tests/fixtures/regulation/reference.pt_BR.html' ) )
		);
	}

	public function test_the_article_of_the_blocks_is_the_regulation_markup(): void {
		$html = '<header class="wp-block-group cover is-layout-flow"><h1 class="wp-block-heading cover__title" style="width:330px">Regulation of the Atelier</h1></header>'
			. '<span class="pb"></span>'
			. '<nav class="toc" aria-labelledby="toc-title"><h2 class="toc__title" id="toc-title">Contents</h2><ol class="toc__list"></ol></nav>'
			. '<section id="chapter-1" class="wp-block-group chapter clause-from-2"><h2 class="wp-block-heading chapter__title" id="chapter-1-title">One</h2>'
			. '<section id="clause-1-3" class="wp-block-group clause"><p>Text<!--pb--> more</p></section></section>'
			. '<section id="terms" class="wp-block-group terms"><p class="terms__label">Terms</p><h2 class="wp-block-heading terms__title" id="terms-title">T</h2></section>';

		$article = Regulation_Markup::article( $html, array( 'chapter-1' => 'Chapter one' ) );

		$this->assertStringNotContainsString( 'wp-block', $article );
		$this->assertStringNotContainsString( 'is-layout', $article );
		$this->assertStringContainsString( '<h1 class="cover__title" style="width:330px">Regulation of the Atelier</h1>', $article );
		$this->assertStringContainsString( '<span class="pb" data-page="2"></span>', $article );
		$this->assertStringContainsString( 'Text<span class="pb" data-page="4"></span> more', $article );
		$this->assertStringContainsString( '<section id="chapter-1" class="chapter" style="--clause-from: 2" aria-labelledby="chapter-1-title"><p class="chapter__label" aria-hidden="true"></p>', $article );
		$this->assertStringContainsString( '<p class="terms__label" aria-hidden="true">Terms</p>', $article );
		$this->assertStringContainsString( '<ol class="toc__list"><li><a href="#chapter-1">Chapter one</a></li><li class="toc__item--terms"><a href="#terms">T</a></li></ol>', $article, 'The name in the List View, else the heading.' );
	}

	public function test_the_contents_group_becomes_the_nav_and_the_cover_and_contents_end_a_page(): void {
		$html = '<header class="wp-block-group cover"><h1 class="wp-block-heading cover__title">Regulation</h1></header>' . "\n\n"
			. '<section class="wp-block-group toc">' . "\n" . '<h2 class="wp-block-heading toc__title" id="toc-title">Contents</h2>' . "\n\n"
			. '<aside class="wp-block-group callout"><p>Read.</p></aside>' . "\n" . '</section>' . "\n\n"
			. '<section id="chapter-1" class="wp-block-group chapter"><h2 class="wp-block-heading chapter__title" id="chapter-1-title">One</h2></section>';

		$article = Regulation_Markup::article( $html );

		$this->assertStringContainsString( '</header>' . "\n" . '<span class="pb" data-page="2"></span>', $article );
		$this->assertStringContainsString( '<nav class="toc" aria-labelledby="toc-title"><h2 class="toc__title" id="toc-title">Contents</h2><ol class="toc__list"><li><a href="#chapter-1">One</a></li></ol><aside class="callout">', $article );
		$this->assertStringContainsString( '</nav>' . "\n" . '<span class="pb" data-page="3"></span>', $article );
		$this->assertSame( 2, substr_count( $article, 'class="pb"' ) );
	}

	public function test_the_contents_collapse_keeps_its_colors_on_the_web_and_is_flat_for_the_pdf(): void {
		$html = '<section class="wp-block-group toc">' . "\n"
			. '<details class="wp-block-details toc__details has-text-color" style="color:#123456"><summary>Contents</summary><ol class="wp-block-axell-regulation-contents toc__list"></ol></details>' . "\n"
			. '<aside class="wp-block-group callout"><p>Read.</p></aside>' . "\n" . '</section>' . "\n\n"
			. '<section id="chapter-1" class="wp-block-group chapter"><h2 class="wp-block-heading chapter__title" id="chapter-1-title">One</h2></section>';

		$article = Regulation_Markup::article( $html );

		$this->assertStringContainsString( '<nav class="toc" aria-labelledby="toc-title"><details class="toc__details" style="color:#123456"><summary class="toc__summary"><h2 class="toc__title" id="toc-title">Contents</h2></summary><ol class="toc__list"><li><a href="#chapter-1">One</a></li></ol></details>', $article );
		$this->assertSame( 1, substr_count( $article, '<ol' ), 'The list the block renders is the one filled.' );
		$this->assertStringContainsString( '<nav class="toc" aria-labelledby="toc-title"><h2 class="toc__title" id="toc-title">Contents</h2><ol class="toc__list"><li><a href="#chapter-1">One</a></li></ol><aside class="callout">', Regulation_Markup::flat_contents( $article ) );
	}

	public function test_references_take_the_number_of_the_clause_or_chapter_where_it_is(): void {
		Functions\when( 'remove_accents' )->returnArg();
		Functions\when( '_x' )->returnArg();
		Functions\when( 'wp_sprintf' )->alias(
			static function ( $pattern, $items ) {
				$last = array_pop( $items );
				return str_replace( '%l', ( $items ? implode( ', ', $items ) . ' and ' : '' ) . $last, $pattern );
			}
		);
		$chapter = static function ( $n, $title, array $clauses ) {
			$html = '<section id="chapter-' . $n . '" class="chapter"><h2 class="chapter__title">' . $title . '</h2>';
			foreach ( $clauses as $i => $clause ) {
				$html .= '<section id="clause-' . $n . '-' . ( $i + 1 ) . '" class="clause"><h3 class="clause__title">' . $clause . '</h3><p>x</p></section>';
			}
			return $html . '</section>';
		};
		$text = '<p>{clause:express_acceptance}, {chapter:final}, {clauses:object,express_acceptance} {clause:zzz}</p>';

		$this->assertStringContainsString(
			'<p>Clause 2.2, Chapter II, Clauses 1.1 and 2.2 {clause:zzz}</p>',
			Regulation_Markup::article( $text . $chapter( 1, 'Object', array( 'Object' ) ) . $chapter( 2, 'Final provisions', array( 'Jurisdiction', 'Express acceptance' ) ) )
		);
		$this->assertStringContainsString(
			'<p>Clause 1.1, Chapter I, Clauses 2.1 and 1.1 {clause:zzz}</p>',
			Regulation_Markup::article( $text . $chapter( 1, 'Final provisions', array( 'Express acceptance' ) ) . $chapter( 2, 'Object', array( 'Object' ) ) ),
			'Moved, the references follow.'
		);
	}

	public function test_placeholders_take_the_fields_by_slug_or_label_with_or_without_accents(): void {
		Functions\stubEscapeFunctions();
		Functions\when( 'determine_locale' )->justReturn( 'pt_BR' );
		Functions\when( '_x' )->alias(
			static function ( $text ) {
				$pt_br = array(
					'Address'  => 'Endereço',
					'document' => 'cnpj',
					'company'  => 'razao_social',
				);
				return $pt_br[ $text ] ?? $text;
			}
		);
		Functions\when( 'remove_accents' )->alias(
			static function ( $text ) {
				return strtr( $text, array( 'ç' => 'c', 'ã' => 'a', 'é' => 'e', 'Ç' => 'C', 'Ã' => 'A' ) );
			}
		);
		$attrs = array(
			'company' => 'ACME & Co',
			'address' => 'Rua A, 1',
		);

		$this->assertSame( 'ACME &amp; Co · ACME &amp; Co', Regulation_Fields::replace( '{company} · {Company}', $attrs ) );
		$this->assertSame( 'Rua A, 1 Rua A, 1 Rua A, 1', Regulation_Fields::replace( '{address} {endereço} {endereco}', array( 'address' => 'Rua A, 1' ) + $attrs ), 'The English slug, and the translated label (Endereço) with or without accents.' );
		$this->assertSame( 'ACME &amp; Co ACME &amp; Co ACME &amp; Co', Regulation_Fields::replace( '{razao_social} {razão_social} {Razão Social}', $attrs ), 'The translated name of the placeholder (i18n), accents and case aside (remove_accents()).' );
		$this->assertSame( '<span class="nowrap">1</span> <span class="nowrap">1</span>', Regulation_Fields::replace( '{cnpj} {CNPJ}', array( 'document' => '1' ) ), 'The CNPJ never breaks at its hyphen.' );
		$this->assertSame( '2026 2026', Regulation_Fields::replace( '{year} {Year}', array( 'year' => '2026' ) ), 'The year is a field of its own, not the date\'s.' );
		$this->assertSame( '{email} {bonus_rate}', Regulation_Fields::replace( '{email} {bonus_rate}', $attrs ), 'Values used once are text, not fields.' );
		$this->assertSame( '{unknown} {}', Regulation_Fields::replace( '{unknown} {}', $attrs ), 'Unknown names stay.' );
	}

	public function test_the_markdown_writes_out_the_numbering(): void {
		$markdown = Regulation_Markdown::from_article( (string) file_get_contents( AXELLCORE_ATELIER_PATH . 'tests/fixtures/regulation/reference.pt_BR.html' ), 'https://axell.com.br/atelier/regulamento/' );

		$this->assertStringStartsWith( '# Regulamento do Atelier Axell', $markdown );
		$this->assertStringContainsString( "\n## Chapter III — Placa de Membro\n", $markdown );
		$this->assertStringContainsString( "\n### Clause 3.3 — Placa de Membro\n", $markdown, 'Chapter III starts at clause 3 (--clause-from).' );
		$this->assertStringContainsString( "\n### Clause 13.6 — Contato\n", $markdown );
		$this->assertStringContainsString( '- [Chapter I — Disposições Preliminares, Objeto e Natureza do Programa](https://axell.com.br/atelier/regulamento/#chapter-1)', $markdown );
		$this->assertStringContainsString( "\nV. Compromete-se", $markdown, 'Terms items in roman numerals.' );
		$this->assertStringContainsString( '<marketing@axell.com.br>', $markdown );
		$this->assertStringNotContainsString( '<span', $markdown );
	}

	public function test_the_pdf_input_has_the_24_sheets_with_the_numbers_as_text(): void {
		Functions\stubEscapeFunctions();
		Functions\when( 'determine_locale' )->justReturn( 'pt_BR' );
		$html = Regulation_Pdf::input( (string) file_get_contents( AXELLCORE_ATELIER_PATH . 'tests/fixtures/regulation/reference.pt_BR.html' ) );

		$this->assertSame( 24, substr_count( $html, '<div class="sheet' ) );
		$this->assertSame( 1, substr_count( $html, '<div class="sheet sheet--cover">' ) );
		$this->assertStringContainsString( '<p class="chapter__label" aria-hidden="true">Chapter XIII</p>', $html );
		$this->assertStringContainsString( 'Clause 3.3 — ', $html, 'Chapter III starts at clause 3.' );
		$this->assertStringContainsString( '<span class="toc__page">24</span>', $html );
		$this->assertStringContainsString( 'V – ', $html, 'Terms items in roman numerals.' );
		$this->assertStringContainsString( 'src="cover.png"', $html );
		$this->assertStringContainsString( "url('fonts/LiberationSerif-Regular.ttf')", $html );
	}
}
