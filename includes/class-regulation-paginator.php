<?php
/**
 * Splits the regulation (Regulamento do Atelier Axell) into the 24 pages of
 * its PDF.
 *
 * A PHP port of tools/build.py in the regulation's source project, kept
 * equivalent on purpose: tests/fixtures/regulation/NN.html are the articles
 * of the approved pages that build.py wrote, and RegulationPaginatorTest
 * checks this class gives the same markup for every page.
 *
 * The content has <span class="pb" data-page="N"></span> where page N
 * starts. For page N the article is cloned and pruned to what lies between
 * the markers N and N+1. Every ancestor that already had content before the
 * start marker gets data-cont (it continues from the previous page): the CSS
 * does not increment counters for it. Each page wrapper sets the counters'
 * start values (--page, --chapter, --clause) and holds the running header,
 * the footer band and the page number, which never live in the content.
 *
 * @package Axellcore_Atelier
 */

namespace Axellcore_Atelier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM properties (parentNode, childNodes...).

/**
 * Pages of the regulation, from its single article and its layout.
 */
final class Regulation_Paginator {

	/**
	 * Running header of every page but the cover.
	 */
	const RUNNING = 'Atelier Axell Club · Regulamento';

	/**
	 * The <article class="regulation"> markup.
	 *
	 * @var string
	 */
	private $article;

	/**
	 * Layout: first_page, default and per-page config ("01" => [template,
	 * vars, no_running, no_band, no_number]).
	 *
	 * @var array<string,mixed>
	 */
	private $layout;

	/**
	 * Constructor.
	 *
	 * @param string              $article The <article class="regulation"> markup.
	 * @param array<string,mixed> $layout  Decoded content/regulation/layout.json.
	 */
	public function __construct( string $article, array $layout ) {
		$this->article = $article;
		$this->layout  = $layout;
	}

	/**
	 * Paginator for the bundled layout.
	 *
	 * @param string $article The <article class="regulation"> markup.
	 * @return self
	 */
	public static function with_bundled_layout( string $article ) {
		$file   = AXELLCORE_ATELIER_PATH . 'content/regulation/layout.json';
		$layout = file_exists( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return new self( $article, is_array( $layout ) ? $layout : array() );
	}

	/**
	 * Page numbers, in order.
	 *
	 * @return int[]
	 */
	public function pages() {
		list( , $article ) = $this->load();
		$pages             = array( $this->first_page() );
		foreach ( $this->markers( $article ) as $marker ) {
			$pages[] = (int) $marker->getAttribute( 'data-page' );
		}
		return $pages;
	}

	/**
	 * The article of page $n, as tools/build.py writes it in html/NN.html
	 * (links to another page point to "NN.html#id").
	 *
	 * @param int $n Page number.
	 * @return string
	 */
	public function page_article( int $n ) {
		$page = $this->build( $n, true );
		return $page['article'];
	}

	/**
	 * Every page, each a .page wrapper with its article, for one document:
	 * links stay "#id", the content area is a div (one main per document)
	 * and continued elements lose their id (the page where they start keeps it).
	 *
	 * @return string
	 */
	public function document() {
		$out = array();
		foreach ( $this->pages() as $n ) {
			$page  = $this->build( $n, false );
			$out[] = $this->wrap( $n, $page );
		}
		return implode( "\n", $out );
	}

	/**
	 * One page: its pruned article and the counter values it starts with.
	 *
	 * @param int  $n           Page number.
	 * @param bool $split_links Whether links to other pages get the "NN.html" prefix.
	 * @return array{article:string,chapter:int,clause:int,template:string}
	 */
	private function build( int $n, bool $split_links ) {
		list( $doc, $article ) = $this->load();
		$ids                   = $this->page_of_ids( $article );
		$this->number_toc( $doc, $article, $ids );

		$markers = array();
		foreach ( $this->markers( $article ) as $marker ) {
			$markers[ (int) $marker->getAttribute( 'data-page' ) ] = $marker;
		}
		$numbers = array_keys( $markers );
		$start   = isset( $markers[ $n ] ) ? $n : null;
		$end     = null;
		foreach ( $numbers as $number ) {
			if ( $number > $n ) {
				$end = $number;
				break;
			}
		}

		$chapter = 0;
		$clause  = 0;
		if ( null !== $start ) {
			list( $chapter, $clause ) = $this->counters_at( $article, $markers[ $start ] );
		}
		if ( null !== $end ) {
			$this->cut_after( $article, $markers[ $end ] );
		}
		if ( null !== $start ) {
			$this->cut_before( $article, $markers[ $start ] );
		}
		foreach ( $this->markers( $article ) as $marker ) {
			$marker->parentNode->removeChild( $marker );
		}
		$this->drop_empty_cont( $article );

		$xpath = new \DOMXPath( $doc );
		foreach ( $xpath->query( './/a[starts-with(@href, "#")]', $article ) as $link ) {
			if ( ! $link instanceof \DOMElement ) {
				continue;
			}
			$target = $ids[ substr( $link->getAttribute( 'href' ), 1 ) ] ?? null;
			if ( $split_links && null !== $target && $target !== $n ) {
				$link->setAttribute( 'href', sprintf( '%02d.html%s', $target, $link->getAttribute( 'href' ) ) );
			}
		}
		if ( ! $split_links ) {
			foreach ( $xpath->query( './/*[@data-cont][@id]', $article ) as $continued ) {
				if ( $continued instanceof \DOMElement ) {
					$continued->removeAttribute( 'id' );
				}
			}
		}

		$first          = $this->first_element( $article );
		$starts_chapter = $first && $this->has_class( $first, 'chapter' ) && ! $first->hasAttribute( 'data-cont' );
		$config         = $this->config( $n );
		$template       = '' !== (string) ( $config['template'] ?? '' ) ? (string) $config['template'] : ( $starts_chapter ? 'chapter-start' : 'cont' );

		return array(
			'article'  => $doc->saveHTML( $article ),
			'chapter'  => (int) ( $config['chapter'] ?? $chapter ),
			'clause'   => (int) ( $config['clause'] ?? $clause ),
			'template' => $template,
		);
	}

	/**
	 * The .page wrapper of one page, as tools/build.py renders it (with a div
	 * for the content area: one document holds every page).
	 *
	 * @param int                                                          $n    Page number.
	 * @param array{article:string,chapter:int,clause:int,template:string} $page Built page.
	 * @return string
	 */
	private function wrap( int $n, array $page ) {
		$config = $this->config( $n );
		$style  = sprintf( '--page:%d;--chapter:%d;--clause:%d', $n, $page['chapter'], $page['clause'] );
		foreach ( (array) ( $config['vars'] ?? array() ) as $name => $value ) {
			$style .= ';' . $name . ':' . $value;
		}
		$running = empty( $config['no_running'] ) ? "\n  <p class=\"page__running\" aria-hidden=\"true\">" . esc_html( self::RUNNING ) . '</p>' : '';
		$band    = empty( $config['no_band'] ) ? "\n  <div class=\"page__band\" aria-hidden=\"true\"></div>" : '';
		$number  = empty( $config['no_number'] ) ? "\n  <p class=\"page__number\" aria-hidden=\"true\"></p>" : '';
		return sprintf(
			"<div class=\"page page--%s\" data-page=\"%d\" style=\"%s\">%s\n  <div class=\"page__content\">\n%s\n  </div>%s%s\n</div>",
			esc_attr( $page['template'] ),
			$n,
			esc_attr( $style ),
			$running,
			$page['article'],
			$band,
			$number
		);
	}

	/**
	 * Config of page $n: default merged with its own entry.
	 *
	 * @param int $n Page number.
	 * @return array<string,mixed>
	 */
	private function config( int $n ) {
		$default = (array) ( $this->layout['default'] ?? array() );
		$own     = (array) ( $this->layout['pages'][ sprintf( '%02d', $n ) ] ?? array() );
		return array_merge( $default, $own );
	}

	/**
	 * Number of the page before the first marker.
	 *
	 * @return int
	 */
	private function first_page() {
		return (int) ( $this->layout['first_page'] ?? 1 );
	}

	/**
	 * A fresh parse of the article.
	 *
	 * @return array{0:\DOMDocument,1:\DOMElement}
	 */
	private function load() {
		$doc      = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$doc->loadHTML( '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $this->article . '</body></html>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$xpath   = new \DOMXPath( $doc );
		$article = $xpath->query( '//article[contains(concat(" ", normalize-space(@class), " "), " regulation ")]' )->item( 0 );
		if ( ! $article instanceof \DOMElement ) {
			$article = $doc->createElement( 'article' );
			$article->setAttribute( 'class', 'regulation' );
			$doc->appendChild( $article );
		}
		return array( $doc, $article );
	}

	/**
	 * Page markers in document order.
	 *
	 * @param \DOMElement $article Article.
	 * @return \DOMElement[]
	 */
	private function markers( \DOMElement $article ) {
		$out = array();
		foreach ( $this->elements( $article ) as $el ) {
			if ( $this->is_marker( $el ) ) {
				$out[] = $el;
			}
		}
		return $out;
	}

	/**
	 * Descendant elements of $root in document order.
	 *
	 * @param \DOMElement $root Root.
	 * @return \DOMElement[]
	 */
	private function elements( \DOMElement $root ) {
		$out = array();
		foreach ( $root->getElementsByTagName( '*' ) as $el ) {
			$out[] = $el;
		}
		return $out;
	}

	/**
	 * Whether $node is a page marker.
	 *
	 * @param \DOMNode $node Node.
	 * @return bool
	 */
	private function is_marker( \DOMNode $node ) {
		return $node instanceof \DOMElement && 'span' === $node->nodeName && $this->has_class( $node, 'pb' );
	}

	/**
	 * Whether $el has the class $class.
	 *
	 * @param \DOMElement $el   Element.
	 * @param string      $name Class name.
	 * @return bool
	 */
	private function has_class( \DOMElement $el, string $name ) {
		return in_array( $name, (array) preg_split( '/\s+/', trim( $el->getAttribute( 'class' ) ) ), true );
	}

	/**
	 * First element child.
	 *
	 * @param \DOMElement $el Element.
	 * @return \DOMElement|null
	 */
	private function first_element( \DOMElement $el ) {
		foreach ( $el->childNodes as $child ) {
			if ( $child instanceof \DOMElement ) {
				return $child;
			}
		}
		return null;
	}

	/**
	 * Id => page number, walking the content in document order.
	 *
	 * @param \DOMElement $article Article.
	 * @return array<string,int>
	 */
	private function page_of_ids( \DOMElement $article ) {
		$page = $this->first_page();
		$out  = array();
		foreach ( $this->elements( $article ) as $el ) {
			if ( $this->is_marker( $el ) ) {
				$page = (int) $el->getAttribute( 'data-page' );
			} elseif ( '' !== $el->getAttribute( 'id' ) && ! isset( $out[ $el->getAttribute( 'id' ) ] ) ) {
				$out[ $el->getAttribute( 'id' ) ] = $page;
			}
		}
		return $out;
	}

	/**
	 * Index: the page number of each entry, shown by CSS from data-page.
	 *
	 * @param \DOMDocument      $doc     Document.
	 * @param \DOMElement       $article Article.
	 * @param array<string,int> $ids     Id => page.
	 */
	private function number_toc( \DOMDocument $doc, \DOMElement $article, array $ids ) {
		$xpath = new \DOMXPath( $doc );
		foreach ( $xpath->query( './/ol[contains(@class, "toc__list")]/li/a[starts-with(@href, "#")]', $article ) as $link ) {
			if ( ! $link instanceof \DOMElement ) {
				continue;
			}
			$id = substr( $link->getAttribute( 'href' ), 1 );
			if ( isset( $ids[ $id ] ) && $link->parentNode instanceof \DOMElement ) {
				$link->parentNode->setAttribute( 'data-page', (string) $ids[ $id ] );
			}
		}
	}

	/**
	 * Counter values just before $marker, following the CSS rules.
	 *
	 * @param \DOMElement $article Article.
	 * @param \DOMElement $marker  Marker.
	 * @return int[] Chapter and clause.
	 */
	private function counters_at( \DOMElement $article, \DOMElement $marker ) {
		$chapter = 0;
		$clause  = 0;
		foreach ( $this->elements( $article ) as $el ) {
			if ( $el->isSameNode( $marker ) ) {
				break;
			}
			if ( 'section' !== $el->nodeName || $el->hasAttribute( 'data-cont' ) ) {
				continue;
			}
			if ( $this->has_class( $el, 'chapter' ) ) {
				++$chapter;
				$clause = preg_match( '/--clause-from:\s*(\d+)/', $el->getAttribute( 'style' ), $m ) ? (int) $m[1] : 0;
			} elseif ( $this->has_class( $el, 'clause' ) ) {
				++$clause;
			}
		}
		return array( $chapter, $clause );
	}

	/**
	 * Whether $ancestor holds an element (other than a marker) or non-blank
	 * text before $node, in document order.
	 *
	 * @param \DOMElement $ancestor Ancestor.
	 * @param \DOMNode    $node     Node inside it.
	 * @return bool
	 */
	private function has_content_before( \DOMElement $ancestor, \DOMNode $node ) {
		$found = false;
		$walk  = function ( \DOMNode $container ) use ( &$walk, $node, &$found ) {
			foreach ( $container->childNodes as $child ) {
				if ( $child->isSameNode( $node ) ) {
					return true;
				}
				if ( $child instanceof \DOMElement && ! $this->is_marker( $child ) ) {
					$found = true;
					return true;
				}
				if ( ( $child instanceof \DOMText || $child instanceof \DOMComment ) && '' !== trim( $child->nodeValue ) ) {
					$found = true;
					return true;
				}
				if ( $child->hasChildNodes() && $walk( $child ) ) {
					return true;
				}
			}
			return false;
		};
		$walk( $ancestor );
		return $found;
	}

	/**
	 * Keep only what comes after $marker: ancestors that had content before
	 * it get data-cont.
	 *
	 * @param \DOMElement $article Article.
	 * @param \DOMElement $marker  Start marker.
	 */
	private function cut_before( \DOMElement $article, \DOMElement $marker ) {
		$anc = $marker->parentNode;
		while ( $anc instanceof \DOMElement && ! $anc->isSameNode( $article ) ) {
			if ( $this->has_content_before( $anc, $marker ) ) {
				$anc->setAttribute( 'data-cont', '' );
			}
			$anc = $anc->parentNode;
		}
		$node = $marker;
		while ( $node->parentNode && ! $node->isSameNode( $article ) ) {
			while ( $node->previousSibling ) {
				$node->parentNode->removeChild( $node->previousSibling );
			}
			$node = $node->parentNode;
		}
		$marker->parentNode->removeChild( $marker );
	}

	/**
	 * Keep only what comes before $marker.
	 *
	 * @param \DOMElement $article Article.
	 * @param \DOMElement $marker  End marker.
	 */
	private function cut_after( \DOMElement $article, \DOMElement $marker ) {
		$node = $marker;
		while ( $node->parentNode && ! $node->isSameNode( $article ) ) {
			while ( $node->nextSibling ) {
				$node->parentNode->removeChild( $node->nextSibling );
			}
			$node = $node->parentNode;
		}
		$marker->parentNode->removeChild( $marker );
	}

	/**
	 * A continued element with nothing left (the break fell at its very end) is
	 * removed; a continued element never points to a label that stayed on the
	 * previous page.
	 *
	 * @param \DOMElement $article Article.
	 */
	private function drop_empty_cont( \DOMElement $article ) {
		foreach ( array_reverse( $this->elements( $article ) ) as $el ) {
			if ( ! $el->hasAttribute( 'data-cont' ) ) {
				continue;
			}
			if ( '' === trim( $el->textContent ) && 0 === $el->getElementsByTagName( 'img' )->length ) {
				$el->parentNode->removeChild( $el );
			} else {
				$el->removeAttribute( 'aria-labelledby' );
			}
		}
	}
}
