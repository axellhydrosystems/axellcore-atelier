<?php
/**
 * The regulation's PDF, made on demand by dompdf from the page's blocks.
 *
 * The rendered article (blocks, fields, the site language) is cut into the
 * 24 A4 pages by Regulation_Paginator, turned into what dompdf can lay out
 * (input()) and printed. The file is kept in uploads, keyed by the article,
 * the language and the plugin version: an edit of the page makes a new one.
 *
 * @package Axellcore_Atelier
 */

namespace Axellcore_Atelier;

use Axellcore_Atelier\Vendor\Dompdf\Dompdf;
use Axellcore_Atelier\Vendor\Dompdf\Options;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM properties (parentNode, childNodes...).

/**
 * Regulation PDF.
 */
final class Regulation_Pdf {

	/**
	 * Folder in uploads for the PDFs and dompdf's font cache.
	 */
	const DIR = 'axellcore-atelier-regulation';

	/**
	 * A4 in points.
	 */
	const WIDTH  = 594.96;
	const HEIGHT = 841.92;

	/**
	 * The page width in CSS pixels (the cover's, pdf.css).
	 */
	const PAGE_WIDTH = 793.28;

	/**
	 * The PDF of an article, made when missing. Older PDFs of the same
	 * language are removed.
	 *
	 * @param string $article Rendered article.
	 * @return string Path of the file.
	 * @throws \RuntimeException When the folder cannot be written or dompdf fails.
	 */
	public static function file( $article ) {
		$dir    = self::dir();
		$locale = sanitize_key( determine_locale() );
		$hash   = md5( $article . '|' . AXELLCORE_ATELIER_VERSION . '|' . (string) filemtime( self::asset( 'pdf.css' ) ) );
		$file   = $dir . '/regulation-' . $locale . '-' . $hash . '.pdf';
		if ( file_exists( $file ) ) {
			return $file;
		}
		$bytes = self::render( self::input( $article ) );
		foreach ( (array) glob( $dir . '/regulation-' . $locale . '-*.pdf' ) as $old ) {
			wp_delete_file( (string) $old );
		}
		$tmp = $file . '.' . wp_generate_password( 8, false ) . '.tmp';
		// A cache file of our own, in uploads; written aside and renamed, so a request never reads half a file.
		if ( false === file_put_contents( $tmp, $bytes ) || ! rename( $tmp, $file ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.WP.AlternativeFunctions.rename_rename
			wp_delete_file( $tmp );
			throw new \RuntimeException( 'The regulation PDF could not be written.' );
		}
		return $file;
	}

	/**
	 * The uploads folder, made when missing, with an index.php.
	 *
	 * @return string
	 * @throws \RuntimeException When it cannot be made.
	 */
	private static function dir() {
		$uploads = wp_upload_dir( null, false );
		$dir     = trailingslashit( $uploads['basedir'] ) . self::DIR;
		if ( ! wp_mkdir_p( $dir . '/fonts' ) ) {
			throw new \RuntimeException( 'The regulation PDF folder could not be made.' );
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- an empty index of our own folder.
			file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
		}
		return $dir;
	}

	/**
	 * Path of a file of assets/regulation/pdf/.
	 *
	 * @param string $name File name.
	 * @return string
	 */
	private static function asset( $name ) {
		return AXELLCORE_ATELIER_PATH . 'assets/regulation/pdf/' . $name;
	}

	/**
	 * Print the dompdf input.
	 *
	 * @param string $html Input of input().
	 * @return string PDF bytes.
	 */
	public static function render( $html ) {
		require_once AXELLCORE_ATELIER_PATH . 'includes/third-party/autoload.php';
		$fonts   = self::dir() . '/fonts';
		$options = new Options();
		$options->set( 'chroot', array( AXELLCORE_ATELIER_PATH . 'assets/regulation/pdf', $fonts ) );
		$options->set( 'fontDir', $fonts );
		$options->set( 'fontCache', $fonts );
		$options->set( 'isFontSubsettingEnabled', true );
		$options->set( 'isRemoteEnabled', false );
		$options->set( 'isPhpEnabled', false );
		$options->set( 'dpi', 96 );
		// Liberation's ascent and descent make lines 1.149 times taller than Chrome's.
		$options->set( 'fontHeightRatio', 1 / 1.149 );

		$dompdf = new Dompdf( $options );
		$dompdf->setBasePath( AXELLCORE_ATELIER_PATH . 'assets/regulation/pdf/' );
		$dompdf->loadHtml( $html, 'UTF-8' );
		$dompdf->render();
		self::decorate( $dompdf );
		return (string) $dompdf->output();
	}

	/**
	 * Running header, page number and bottom band, on every page but the
	 * cover; the last page (the terms) has no band.
	 *
	 * @param Dompdf $dompdf Rendered document.
	 */
	private static function decorate( Dompdf $dompdf ) {
		$canvas  = $dompdf->getCanvas();
		$sans    = $dompdf->getFontMetrics()->getFont( 'Liberation Sans' );
		$running = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( self::running(), 'UTF-8' ) : strtoupper( self::running() );
		$canvas->page_script(
			static function ( $n, $count, $canvas, $metrics ) use ( $sans, $running ) {
				if ( 1 === $n ) {
					return;
				}
				$size    = 9.92 * 0.75;
				$spacing = 0.33 * $size;
				$width   = $metrics->getTextWidth( $running, $sans, $size, 0, $spacing );
				$canvas->text( ( self::WIDTH - $width ) / 2, 41.3 * 0.75, $running, $sans, $size, array( 0.6, 0.6, 0.6 ), 0, $spacing );

				$size  = 12.16 * 0.75;
				$width = $metrics->getTextWidth( (string) $n, $sans, $size );
				$canvas->text( ( self::WIDTH - $width ) / 2, 1074.99 * 0.75, (string) $n, $sans, $size, array( 0.467, 0.467, 0.467 ) );

				if ( $count > $n ) {
					$band = array(
						0,
						0,
						0,
						'alpha' => 0.0784,
					);
					$canvas->filled_rectangle( 0, 1104.6 * 0.75, self::WIDTH, self::HEIGHT - 1104.6 * 0.75, $band );
				}
			}
		);
	}

	/**
	 * Running header text.
	 *
	 * @return string
	 */
	public static function running() {
		return _x( 'Atelier Axell Club · Regulation', 'regulation PDF running header', 'axellcore-atelier' );
	}

	/**
	 * The dompdf input: the paginated pages, each a sheet, with the numbers
	 * and labels the web document draws with CSS counters written as text.
	 *
	 * @param string $article Rendered article.
	 * @return string HTML document.
	 */
	public static function input( $article ) {
		$book = Regulation_Paginator::with_bundled_layout( Regulation_Markup::flat_contents( $article ) )->document();

		$doc = new \DOMDocument();
		$old = libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><html><body>' . $book . '</body></html>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $old );
		$xpath = new \DOMXPath( $doc );

		$labels = array(
			'chapter' => _x( 'Chapter ', 'regulation label', 'axellcore-atelier' ),
			'clause'  => _x( 'Clause ', 'regulation label', 'axellcore-atelier' ),
			'sep'     => _x( ' — ', 'regulation label', 'axellcore-atelier' ),
			'terms'   => _x( 'Terms', 'regulation contents label', 'axellcore-atelier' ),
		);

		// The look of the cover and the callouts set as block attributes
		// (inline styles) is pdf.css's here: dompdf paints no gradient.
		foreach ( self::nodes( $xpath, '//*[' . self::cls( 'cover' ) . ' or ' . self::cls( 'callout' ) . ' or ' . self::cls( 'toc__list' ) . '][@style]' ) as $node ) {
			$node->removeAttribute( 'style' );
		}
		// A cover line with a width (style.dimensions.width) wraps in it,
		// centered on the page (pdf.css places the lines at left: 0).
		foreach ( self::nodes( $xpath, '//*[' . self::cls( 'cover' ) . ']/*[@style]' ) as $node ) {
			if ( preg_match( '/(?:^|;)\s*width:\s*([\d.]+)px/', $node->getAttribute( 'style' ), $m ) ) {
				$node->setAttribute( 'style', sprintf( 'left:%1$spx;width:%2$spx', round( ( self::PAGE_WIDTH - (float) $m[1] ) / 2, 2 ), (float) $m[1] ) );
			}
		}
		foreach ( self::nodes( $xpath, '//span[' . self::cls( 'pb' ) . ']' ) as $node ) {
			$node->parentNode->removeChild( $node );
		}
		foreach ( self::nodes( $xpath, '//p[' . self::cls( 'chapter__label' ) . ']' ) as $node ) {
			$section = $node->parentNode;
			if ( $section instanceof \DOMElement && preg_match( '/chapter-(\d+)/', $section->getAttribute( 'id' ), $m ) ) {
				$node->appendChild( $doc->createTextNode( $labels['chapter'] . self::roman( (int) $m[1] ) ) );
			}
		}
		foreach ( self::nodes( $xpath, '//h3[' . self::cls( 'clause__title' ) . ']' ) as $node ) {
			$section = $node->parentNode;
			if ( $section instanceof \DOMElement && preg_match( '/clause-(\d+)-(\d+)/', $section->getAttribute( 'id' ), $m ) ) {
				$node->insertBefore( $doc->createTextNode( $labels['clause'] . $m[1] . '.' . $m[2] . $labels['sep'] ), $node->firstChild );
			}
		}
		foreach ( self::nodes( $xpath, '//*[@data-cont]' ) as $node ) {
			$node->setAttribute( 'class', trim( $node->getAttribute( 'class' ) . ' cont' ) );
		}
		foreach ( self::nodes( $xpath, '//ul[' . self::cls( 'defs' ) . ']/li' ) as $node ) {
			$dot = $doc->createElement( 'span', '•' );
			$dot->setAttribute( 'class', 'defs__dot' );
			$node->insertBefore( $dot, $node->firstChild );
		}
		$chapter = 0;
		foreach ( self::nodes( $xpath, '//ol[' . self::cls( 'toc__list' ) . ']/li' ) as $node ) {
			$terms = false !== strpos( ' ' . $node->getAttribute( 'class' ) . ' ', ' toc__item--terms ' );
			$link  = $xpath->query( 'a', $node )->item( 0 );
			if ( $link ) {
				$link->insertBefore( $doc->createTextNode( $labels['sep'] ), $link->firstChild );
			}
			$num = $doc->createElement( 'span' );
			$num->appendChild( $doc->createTextNode( $terms ? $labels['terms'] : $labels['chapter'] . self::roman( ++$chapter ) ) );
			$num->setAttribute( 'class', 'toc__num' );
			$node->insertBefore( $num, $node->firstChild );
			if ( '' !== $node->getAttribute( 'data-page' ) ) {
				$page = $doc->createElement( 'span' );
				$page->appendChild( $doc->createTextNode( $node->getAttribute( 'data-page' ) ) );
				$page->setAttribute( 'class', 'toc__page' );
				$node->appendChild( $page );
			}
		}
		foreach ( self::nodes( $xpath, '//ol[' . self::cls( 'terms__items' ) . ']/li' ) as $i => $node ) {
			$node->insertBefore( $doc->createTextNode( self::roman( $i + 1 ) . ' – ' ), $node->firstChild );
		}
		foreach ( self::nodes( $xpath, '//section[' . self::cls( 'terms' ) . ']/p[not(@class)]' ) as $node ) {
			$node->setAttribute( 'class', 'terms__p' );
		}

		$cover = $xpath->query( '//header[' . self::cls( 'cover' ) . ']' )->item( 0 );
		if ( $cover ) {
			$img = $doc->createElement( 'img' );
			$img->setAttribute( 'src', 'cover.png' );
			$img->setAttribute( 'alt', '' );
			$img->setAttribute( 'class', 'cover__bg' );
			$cover->insertBefore( $img, $cover->firstChild );
			$rule = $doc->createElement( 'div' );
			$rule->setAttribute( 'class', 'cover__rule' );
			$cover->appendChild( $rule );
		}

		$sheets = '';
		foreach ( self::nodes( $xpath, '//div[' . self::cls( 'page' ) . ']' ) as $page ) {
			$article = $xpath->query( './/div[' . self::cls( 'page__content' ) . ']/article', $page )->item( 0 );
			if ( ! $article ) {
				continue;
			}
			$inner = '';
			foreach ( $article->childNodes as $child ) {
				$inner .= $doc->saveHTML( $child );
			}
			$cover_sheet = false !== strpos( ' ' . $page->getAttribute( 'class' ) . ' ', ' page--cover ' );
			$sheets     .= '<div class="sheet' . ( $cover_sheet ? ' sheet--cover' : '' ) . '">' . $inner . "</div>\n";
		}

		$faces    = '';
		$families = array(
			'Serif' => array( 'Regular', 'Bold', 'Italic', 'BoldItalic' ),
			'Sans'  => array( 'Regular', 'Bold' ),
		);
		foreach ( $families as $family => $files ) {
			foreach ( $files as $file ) {
				$faces .= sprintf(
					"@font-face{font-family:'Liberation %1\$s';font-weight:%2\$s;font-style:%3\$s;src:url('fonts/Liberation%1\$s-%4\$s.ttf') format('truetype');}\n",
					$family,
					str_contains( $file, 'Bold' ) ? 'bold' : 'normal',
					str_contains( $file, 'Italic' ) ? 'italic' : 'normal',
					$file
				);
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own stylesheet.
		$css = $faces . (string) file_get_contents( self::asset( 'pdf.css' ) );

		return '<!DOCTYPE html><html lang="' . esc_attr( str_replace( '_', '-', determine_locale() ) ) . '"><head><meta charset="utf-8"><title>'
			. esc_html( wp_strip_all_tags( _x( 'Atelier Axell regulation', 'regulation PDF title', 'axellcore-atelier' ) ) )
			. '</title><style>' . str_replace( '</style', '<\/style', $css ) . '</style></head><body>' . $sheets . '</body></html>';
	}

	/**
	 * Nodes of a query, as a list (safe to change while walking).
	 *
	 * @param \DOMXPath $xpath XPath.
	 * @param string    $query Query.
	 * @return \DOMElement[]
	 */
	private static function nodes( \DOMXPath $xpath, $query ) {
		$out    = array();
		$result = $xpath->query( $query );
		if ( $result ) {
			foreach ( $result as $node ) {
				if ( $node instanceof \DOMElement ) {
					$out[] = $node;
				}
			}
		}
		return $out;
	}

	/**
	 * XPath test for a class name.
	 *
	 * @param string $name Class.
	 * @return string
	 */
	private static function cls( $name ) {
		return "contains(concat(' ', normalize-space(@class), ' '), ' " . $name . " ')";
	}

	/**
	 * Upper-case roman numeral.
	 *
	 * @param int $n Number.
	 * @return string
	 */
	public static function roman( $n ) {
		$map = array(
			'M'  => 1000,
			'CM' => 900,
			'D'  => 500,
			'CD' => 400,
			'C'  => 100,
			'XC' => 90,
			'L'  => 50,
			'XL' => 40,
			'X'  => 10,
			'IX' => 9,
			'V'  => 5,
			'IV' => 4,
			'I'  => 1,
		);
		$out = '';
		foreach ( $map as $roman => $value ) {
			while ( $n >= $value ) {
				$out .= $roman;
				$n   -= $value;
			}
		}
		return $out;
	}
}
