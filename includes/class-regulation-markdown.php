<?php
/**
 * The regulation as Markdown, for agents (/atelier/regulamento/md,
 * /atelier/regulamento.md, or the page with Accept: text/markdown): the
 * rendered article converted, with the numbering the stylesheets draw
 * written out (chapters in roman numerals, clauses as N.M, terms items in
 * roman) and the printed layout's markers dropped.
 *
 * @package Axellcore_Atelier
 */

namespace Axellcore_Atelier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM properties (parentNode, childNodes...).

/**
 * Article HTML to Markdown.
 */
final class Regulation_Markdown {

	/**
	 * Labels of the numbering, translated as on the page.
	 *
	 * @var array<string,string>
	 */
	private $labels;

	/**
	 * The page's URL, for the contents links.
	 *
	 * @var string
	 */
	private $url;

	/**
	 * Converter.
	 *
	 * @param string $url Page URL.
	 */
	private function __construct( $url ) {
		$this->url    = $url;
		$this->labels = array(
			'chapter' => _x( 'Chapter ', 'regulation label', 'axellcore-atelier' ),
			'clause'  => _x( 'Clause ', 'regulation label', 'axellcore-atelier' ),
			'sep'     => _x( ' — ', 'regulation label', 'axellcore-atelier' ),
			'terms'   => _x( 'Terms', 'regulation contents label', 'axellcore-atelier' ),
		);
	}

	/**
	 * The article as Markdown.
	 *
	 * @param string $article Rendered article (<article class="regulation">).
	 * @param string $url     Page URL.
	 * @return string
	 */
	public static function from_article( $article, $url = '' ) {
		$doc      = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$doc->loadHTML( '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body>' . $article . '</body></html>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$root = $doc->getElementsByTagName( 'article' )->item( 0 );
		if ( ! $root ) {
			$root = $doc->getElementsByTagName( 'body' )->item( 0 );
		}
		$self = new self( $url );
		$out  = $self->blocks( $root );
		return trim( (string) preg_replace( "/\n{3,}/", "\n\n", $out ) ) . "\n";
	}

	/**
	 * Roman numeral.
	 *
	 * @param int $n Number.
	 * @return string
	 */
	private static function roman( $n ) {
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

	/**
	 * Whether an element has a class.
	 *
	 * @param \DOMElement $el   Element.
	 * @param string      $name Class.
	 * @return bool
	 */
	private static function has( \DOMElement $el, $name ) {
		return false !== strpos( ' ' . $el->getAttribute( 'class' ) . ' ', ' ' . $name . ' ' );
	}

	/**
	 * Chapter counter state.
	 *
	 * @var array{chapter:int,clause:int}
	 */
	private $count = array(
		'chapter' => 0,
		'clause'  => 0,
	);

	/**
	 * Block-level children as Markdown.
	 *
	 * @param \DOMNode $container Parent.
	 * @return string
	 */
	private function blocks( \DOMNode $container ) {
		$out = '';
		foreach ( $container->childNodes as $node ) {
			if ( ! $node instanceof \DOMElement ) {
				continue;
			}
			$out .= $this->block( $node );
		}
		return $out;
	}

	/**
	 * One block element as Markdown.
	 *
	 * @param \DOMElement $el Element.
	 * @return string
	 */
	private function block( \DOMElement $el ) {
		$tag = strtolower( $el->tagName );
		if ( self::has( $el, 'pb' ) || self::has( $el, 'chapter__label' ) || self::has( $el, 'terms__label' ) || self::has( $el, 'terms__stray' ) ) {
			return '';
		}
		if ( 'header' === $tag && self::has( $el, 'cover' ) ) {
			return $this->cover( $el );
		}
		if ( 'nav' === $tag && self::has( $el, 'toc' ) ) {
			return $this->contents( $el );
		}
		if ( 'section' === $tag && self::has( $el, 'chapter' ) ) {
			++$this->count['chapter'];
			$from                  = preg_match( '/--clause-from:\s*(\d+)/', $el->getAttribute( 'style' ), $m ) ? (int) $m[1] : 0;
			$this->count['clause'] = $from;
			return $this->blocks( $el );
		}
		if ( 'section' === $tag && self::has( $el, 'clause' ) ) {
			++$this->count['clause'];
			return $this->blocks( $el );
		}
		if ( 'section' === $tag || 'div' === $tag ) {
			return $this->blocks( $el );
		}
		if ( 'footer' === $tag ) {
			return "---\n\n" . $this->blocks( $el );
		}
		if ( 'aside' === $tag ) {
			$inner = trim( $this->blocks( $el ) );
			return '' === $inner ? '' : '> ' . str_replace( "\n", "\n> ", $inner ) . "\n\n";
		}
		if ( preg_match( '/^h([1-6])$/', $tag, $m ) ) {
			$text = $this->inline( $el );
			if ( self::has( $el, 'chapter__title' ) ) {
				$text = $this->labels['chapter'] . self::roman( $this->count['chapter'] ) . $this->labels['sep'] . $text;
			} elseif ( self::has( $el, 'clause__title' ) ) {
				$text = $this->labels['clause'] . $this->count['chapter'] . '.' . $this->count['clause'] . $this->labels['sep'] . $text;
			} elseif ( self::has( $el, 'terms__title' ) ) {
				$text = $this->labels['terms'] . $this->labels['sep'] . $text;
			}
			return str_repeat( '#', (int) $m[1] ) . ' ' . $text . "\n\n";
		}
		if ( 'ol' === $tag || 'ul' === $tag ) {
			$out   = '';
			$n     = 0;
			$roman = self::has( $el, 'terms__items' );
			foreach ( $el->childNodes as $li ) {
				if ( $li instanceof \DOMElement && 'li' === strtolower( $li->tagName ) ) {
					++$n;
					$mark = 'ol' === $tag ? ( $roman ? self::roman( $n ) . '.' : $n . '.' ) : '-';
					$out .= $mark . ' ' . $this->inline( $li ) . "\n";
				}
			}
			return $out . "\n";
		}
		$text = $this->inline( $el );
		return '' === $text ? '' : $text . "\n\n";
	}

	/**
	 * The cover: the title, the lead and the rest as lines.
	 *
	 * @param \DOMElement $cover Cover.
	 * @return string
	 */
	private function cover( \DOMElement $cover ) {
		$title = '';
		$lead  = '';
		$lines = array();
		foreach ( $cover->childNodes as $el ) {
			if ( ! $el instanceof \DOMElement ) {
				continue;
			}
			$text = $this->inline( $el );
			if ( self::has( $el, 'cover__title' ) ) {
				$title = $text;
			} elseif ( self::has( $el, 'cover__lead' ) ) {
				$lead = $text;
			} elseif ( '' !== $text ) {
				$lines[] = $text;
			}
		}
		return '# ' . $title . "\n\n" . ( '' !== $lead ? '*' . $lead . "*\n\n" : '' ) . implode( "  \n", $lines ) . "\n\n";
	}

	/**
	 * The contents: its title and the list of chapters and terms.
	 *
	 * @param \DOMElement $nav Contents.
	 * @return string
	 */
	private function contents( \DOMElement $nav ) {
		$out = '';
		$n   = 0;
		foreach ( $nav->childNodes as $el ) {
			if ( ! $el instanceof \DOMElement ) {
				continue;
			}
			$tag = strtolower( $el->tagName );
			if ( 'h2' === $tag ) {
				$out .= '## ' . $this->inline( $el ) . "\n\n";
			} elseif ( 'ol' === $tag ) {
				foreach ( $el->getElementsByTagName( 'li' ) as $li ) {
					$a     = $li->getElementsByTagName( 'a' )->item( 0 );
					$label = self::has( $li, 'toc__item--terms' ) ? $this->labels['terms'] : $this->labels['chapter'] . self::roman( ++$n );
					$text  = $label . $this->labels['sep'] . trim( $li->textContent );
					$href  = $a ? $a->getAttribute( 'href' ) : '';
					$out  .= '- ' . ( '' !== $href ? '[' . $text . '](' . $this->url . $href . ')' : $text ) . "\n";
				}
				$out .= "\n";
			} else {
				$out .= $this->block( $el );
			}
		}
		return $out;
	}

	/**
	 * Inline content as Markdown: strong, em, links; line-break markers
	 * dropped, white space collapsed.
	 *
	 * @param \DOMNode $node Node.
	 * @return string
	 */
	private function inline( \DOMNode $node ) {
		$out = '';
		foreach ( $node->childNodes as $child ) {
			if ( $child instanceof \DOMText ) {
				$out .= str_replace( array( '*', '_', '[', ']' ), array( '\\*', '\\_', '\\[', '\\]' ), $child->nodeValue );
				continue;
			}
			if ( ! $child instanceof \DOMElement ) {
				continue;
			}
			$tag = strtolower( $child->tagName );
			if ( self::has( $child, 'pb' ) ) {
				continue;
			}
			if ( 'br' === $tag ) {
				$out .= "\x1F"; // A hard line break, after the spaces collapse.
			} elseif ( 'strong' === $tag || 'b' === $tag ) {
				$inner = trim( $this->inline( $child ) );
				$out  .= '' !== $inner ? '**' . $inner . '**' : '';
			} elseif ( 'em' === $tag || 'i' === $tag ) {
				$inner = trim( $this->inline( $child ) );
				$out  .= '' !== $inner ? '*' . $inner . '*' : '';
			} elseif ( 'a' === $tag ) {
				$href = $child->getAttribute( 'href' );
				$text = $this->inline( $child );
				$out .= 0 === strpos( $href, 'mailto:' ) && substr( $href, 7 ) === trim( $child->textContent ) ? '<' . substr( $href, 7 ) . '>' : '[' . $text . '](' . $href . ')';
			} else {
				$out .= $this->inline( $child );
			}
		}
		$out = trim( (string) preg_replace( '/[ \t\r\n\x{00A0}]+/u', ' ', $out ) );
		return (string) preg_replace( '/ ?\x1F ?/', "  \n", $out );
	}
}
