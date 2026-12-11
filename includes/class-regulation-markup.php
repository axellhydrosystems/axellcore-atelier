<?php
/**
 * The regulation as blocks: the default content (content/regulation.php:
 * axell/regulation holding core groups, headings, paragraphs and lists,
 * plus axell/page-break), and the render of axell/regulation, which turns
 * those blocks back into the article of the web document and the PDF:
 *
 * - no block classes (wp-block-group, wp-block-heading, layout classes),
 *   no group inner container;
 * - <!--pb--> markers and the page-break blocks become the spans of
 *   regulation.css, the page breaks numbered from 2;
 * - the contents group becomes the nav with its list, and the cover and
 *   the contents end a page (their breaks are added, not written);
 * - each chapter gets its hidden label paragraph and aria-labelledby, the
 *   class clause-from-N becomes --clause-from: N;
 * - the contents list is built from the chapters and the terms (the label
 *   is the block's name in the List View, else its heading);
 * - {clause:slug} and the other references become the numbers where the
 *   clauses and chapters are now;
 * - {placeholders} become the block's fields (Regulation_Fields).
 *
 * @package Axellcore_Atelier
 */

namespace Axellcore_Atelier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM properties (parentNode, childNodes...).

/**
 * Serializer and renderer of the regulation blocks.
 */
final class Regulation_Markup {

	const BLOCK = 'axell/regulation';

	/**
	 * A cross reference in the text: {kind:slug} or {kinds:slug,slug}.
	 */
	const REFERENCE = '/\{([^{}:<>"]+):([^{}<>"]+)\}/u';

	/**
	 * Hooks: while axell/regulation renders, its groups render without the
	 * classic themes' inner container and without layout classes or styles.
	 */
	public static function register_hooks() {
		add_filter( 'pre_render_block', array( __CLASS__, 'before_render' ), 10, 2 );
		add_filter( 'render_block_' . self::BLOCK, array( __CLASS__, 'after_render' ), 1 );
	}

	/**
	 * Remove the layout filters before axell/regulation renders.
	 *
	 * @param string|null         $pre   Short-circuit value.
	 * @param array<string,mixed> $block Parsed block.
	 * @return string|null
	 */
	public static function before_render( $pre, $block ) {
		if ( null === $pre && isset( $block['blockName'] ) && self::BLOCK === $block['blockName'] ) {
			remove_filter( 'render_block_core/group', 'wp_restore_group_inner_container', 10 );
			remove_filter( 'render_block', 'wp_render_layout_support_flag', 10 );
		}
		return $pre;
	}

	/**
	 * Restore the layout filters after axell/regulation rendered.
	 *
	 * @param string $html Rendered block.
	 * @return string
	 */
	public static function after_render( $html ) {
		if ( ! has_filter( 'render_block', 'wp_render_layout_support_flag' ) && function_exists( 'wp_render_layout_support_flag' ) ) {
			add_filter( 'render_block', 'wp_render_layout_support_flag', 10, 2 );
		}
		if ( ! has_filter( 'render_block_core/group', 'wp_restore_group_inner_container' ) && function_exists( 'wp_restore_group_inner_container' ) ) {
			add_filter( 'render_block_core/group', 'wp_restore_group_inner_container', 10, 2 );
		}
		return $html;
	}

	/**
	 * The default page content, in the current locale.
	 *
	 * @return string
	 */
	public static function default_content() {
		return require AXELLCORE_ATELIER_PATH . 'content/regulation.php';
	}

	/**
	 * Render axell/regulation: the article.
	 *
	 * @param array<string,mixed> $attributes Block attributes.
	 * @param string              $content    Rendered inner blocks.
	 * @param \WP_Block|null      $block      Block instance.
	 * @return string
	 */
	public static function render( array $attributes, $content, $block = null ) {
		$names = array();
		if ( $block instanceof \WP_Block ) {
			foreach ( $block->parsed_block['innerBlocks'] as $inner ) {
				if ( 'core/group' === $inner['blockName'] && ! empty( $inner['attrs']['metadata']['name'] ) && preg_match( '/\bid="([^"]+)"/', (string) $inner['innerHTML'], $m ) ) {
					$names[ $m[1] ] = (string) $inner['attrs']['metadata']['name'];
				}
			}
		}

		$article = self::article( (string) $content, $names );
		$article = Regulation_Fields::replace( $article, $attributes );

		$style = sprintf(
			'--label-chapter: "%1$s"; --label-clause: "%2$s"; --label-clause-sep: "%3$s"; --label-terms: "%4$s"',
			/* translators: before the chapter number (roman) in the regulation, with its space. */
			self::css_string( _x( 'Chapter ', 'regulation label', 'axellcore-atelier' ) ),
			/* translators: before the clause number in the regulation, with its space. */
			self::css_string( _x( 'Clause ', 'regulation label', 'axellcore-atelier' ) ),
			/* translators: between the clause number and its title, with its spaces. */
			self::css_string( _x( ' — ', 'regulation label', 'axellcore-atelier' ) ),
			/* translators: label of the terms in the regulation's contents. */
			self::css_string( _x( 'Terms', 'regulation contents label', 'axellcore-atelier' ) )
		);
		return '<article class="regulation" style="' . esc_attr( $style ) . '">' . $article . '</article>';
	}

	/**
	 * The contents without its collapse (the PDF and the Markdown): the
	 * title and the list straight in the nav, as printed.
	 *
	 * @param string $article Article markup.
	 * @return string
	 */
	public static function flat_contents( $article ) {
		return (string) preg_replace(
			'#<details class="toc__details"[^>]*>\s*<summary class="toc__summary">(<h2 class="toc__title"[^>]*>.*?</h2>)</summary>(\s*<ol class="toc__list"[^>]*>.*?</ol>)\s*</details>#s',
			'$1$2',
			$article,
			1
		);
	}

	/**
	 * A string for a CSS content value (quotes and backslashes escaped).
	 *
	 * @param string $value Text.
	 * @return string
	 */
	private static function css_string( $value ) {
		return str_replace( array( '\\', '"' ), array( '\\\\', '\\"' ), $value );
	}

	/**
	 * The rendered inner blocks as the regulation's article content.
	 *
	 * @param string               $html  Rendered inner blocks.
	 * @param array<string,string> $names Section id => contents label.
	 * @return string
	 */
	public static function article( $html, array $names = array() ) {
		$doc      = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$doc->loadHTML( '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div id="regulation-root">' . $html . '</div></body></html>' );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		$root  = $doc->getElementById( 'regulation-root' );
		$xpath = new \DOMXPath( $doc );
		if ( ! $root ) {
			return $html;
		}

		// Group inner containers, if any: their children move up.
		foreach ( iterator_to_array( $xpath->query( './/div[contains(concat(" ", @class, " "), " wp-block-group__inner-container ")]', $root ) ) as $div ) {
			while ( $div->firstChild ) {
				$div->parentNode->insertBefore( $div->firstChild, $div );
			}
			$div->parentNode->removeChild( $div );
		}

		// Markers.
		foreach ( iterator_to_array( $xpath->query( './/comment()', $root ) ) as $comment ) {
			$kind = trim( $comment->nodeValue );
			if ( 'pb' === $kind ) {
				$span = $doc->createElement( 'span' );
				$span->setAttribute( 'class', $kind );
				$comment->parentNode->replaceChild( $span, $comment );
			}
		}

		// Classes.
		foreach ( iterator_to_array( $xpath->query( './/*[@class]', $root ) ) as $el ) {
			$keep = array();
			foreach ( preg_split( '/\s+/', trim( $el->getAttribute( 'class' ) ) ) as $name ) {
				if ( preg_match( '/^clause-from-(\d+)$/', $name, $m ) ) {
					$el->setAttribute( 'style', trim( '--clause-from: ' . $m[1] . '; ' . $el->getAttribute( 'style' ), '; ' ) );
					continue;
				}
				// Block classes, and the color support's (no core CSS here: the
				// inline style the support writes is kept).
				if ( '' === $name || preg_match( '/^(wp-block-|is-layout-|wp-container-|has-global-padding$|has-text-color$|has-background$|has-border-color$)/', $name ) ) {
					continue;
				}
				$keep[] = $name;
			}
			if ( $keep ) {
				$el->setAttribute( 'class', implode( ' ', $keep ) );
			} else {
				$el->removeAttribute( 'class' );
			}
		}

		// The contents: a section group (core/group has no nav tag in its
		// panel) becomes the nav, labelled by its title, with the list the
		// entries fill below. The title is the summary of a core/details
		// (the collapse): its text becomes the heading inside the summary.
		foreach ( iterator_to_array( $xpath->query( './section[contains(concat(" ", @class, " "), " toc ")]', $root ) ) as $section ) {
			$nav = $doc->createElement( 'nav' );
			$nav->setAttribute( 'class', $section->getAttribute( 'class' ) );
			$summary = $xpath->query( './details/summary', $section )->item( 0 );
			if ( $summary instanceof \DOMElement && ! $xpath->query( './h2', $summary )->length ) {
				$heading = $doc->createElement( 'h2' );
				$heading->setAttribute( 'class', 'toc__title' );
				$heading->setAttribute( 'id', 'toc-title' );
				while ( $summary->firstChild ) {
					$heading->appendChild( $summary->firstChild );
				}
				$summary->appendChild( $heading );
				$summary->setAttribute( 'class', 'toc__summary' );
			}
			$title = $xpath->query( './h2 | ./details/summary/h2', $section )->item( 0 );
			if ( $title instanceof \DOMElement && '' !== $title->getAttribute( 'id' ) ) {
				$nav->setAttribute( 'aria-labelledby', $title->getAttribute( 'id' ) );
			}
			// Block separators between the title, the list and the callout
			// go; the last one stays (the markup of the former block).
			while ( $section->firstChild ) {
				$child = $section->firstChild;
				if ( XML_TEXT_NODE === $child->nodeType && '' === trim( $child->nodeValue ) && $child !== $section->lastChild ) {
					$section->removeChild( $child );
					continue;
				}
				$nav->appendChild( $child );
			}
			$section->parentNode->replaceChild( $nav, $section );
			if ( ! $xpath->query( './ol | ./details/ol', $nav )->length ) {
				$list = $doc->createElement( 'ol' );
				$list->setAttribute( 'class', 'toc__list' );
				$after = $title instanceof \DOMElement ? $title->nextSibling : $nav->firstChild;
				$nav->insertBefore( $list, $after );
			}
		}

		// The cover and the contents always end a PDF page: their breaks
		// are added here, not written in the content.
		foreach ( iterator_to_array( $xpath->query( './header[contains(concat(" ", @class, " "), " cover ")] | ./nav[contains(concat(" ", @class, " "), " toc ")]', $root ) ) as $section ) {
			$next = $section->nextSibling;
			while ( $next && XML_TEXT_NODE === $next->nodeType && '' === trim( $next->nodeValue ) ) {
				$next = $next->nextSibling;
			}
			if ( ! ( $next instanceof \DOMElement && 'span' === $next->tagName && 'pb' === $next->getAttribute( 'class' ) ) ) {
				$pb = $doc->createElement( 'span' );
				$pb->setAttribute( 'class', 'pb' );
				$section->parentNode->insertBefore( $pb, $section->nextSibling );
				$section->parentNode->insertBefore( $doc->createTextNode( "\n" ), $pb );
			}
		}

		// Page breaks, numbered.
		$page = 1;
		foreach ( iterator_to_array( $xpath->query( './/span[@class="pb"]', $root ) ) as $pb ) {
			$pb->setAttribute( 'data-page', (string) ++$page );
		}

		// Chapters and terms.
		$entries = array();
		foreach ( iterator_to_array( $xpath->query( './section', $root ) ) as $section ) {
			$classes = ' ' . $section->getAttribute( 'class' ) . ' ';
			$id      = $section->getAttribute( 'id' );
			$heading = $xpath->query( './h2', $section )->item( 0 );
			if ( ! $heading instanceof \DOMElement ) {
				$heading = null;
			}
			if ( $heading && $heading->getAttribute( 'id' ) ) {
				$section->setAttribute( 'aria-labelledby', $heading->getAttribute( 'id' ) );
			}
			if ( false !== strpos( $classes, ' chapter ' ) ) {
				$label = $doc->createElement( 'p' );
				$label->setAttribute( 'class', 'chapter__label' );
				$label->setAttribute( 'aria-hidden', 'true' );
				$section->insertBefore( $label, $section->firstChild );
			}
			foreach ( $xpath->query( './p[@class="terms__label"]', $section ) as $terms_label ) {
				if ( $terms_label instanceof \DOMElement ) {
					$terms_label->setAttribute( 'aria-hidden', 'true' );
				}
			}
			if ( '' !== $id && ( false !== strpos( $classes, ' chapter ' ) || false !== strpos( $classes, ' terms ' ) ) ) {
				$entries[] = array(
					'id'    => $id,
					'terms' => false !== strpos( $classes, ' terms ' ),
					'label' => isset( $names[ $id ] ) ? $names[ $id ] : ( $heading ? trim( $heading->textContent ) : $id ),
				);
			}
		}

		// The contents list.
		$list = $xpath->query( './/nav[contains(concat(" ", @class, " "), " toc ")]//ol[contains(concat(" ", @class, " "), " toc__list ")]', $root )->item( 0 );
		if ( $list ) {
			foreach ( $entries as $entry ) {
				$li = $doc->createElement( 'li' );
				if ( $entry['terms'] ) {
					$li->setAttribute( 'class', 'toc__item--terms' );
				}
				$a = $doc->createElement( 'a' );
				$a->setAttribute( 'href', '#' . $entry['id'] );
				$a->appendChild( $doc->createTextNode( $entry['label'] ) );
				$li->appendChild( $a );
				$list->appendChild( $li );
			}
		}

		$targets = preg_match( self::REFERENCE, $html ) ? self::targets( $xpath, $root, $names ) : null;

		$out = '';
		foreach ( $root->childNodes as $child ) {
			$out .= $doc->saveHTML( $child );
		}
		return null === $targets ? $out : self::references( $out, $targets );
	}

	/**
	 * Numbers of the chapters and clauses, by their normalized titles
	 * (and contents names): what the references point to. Counted like
	 * the CSS counters: a chapter's clauses start after its --clause-from.
	 *
	 * @param \DOMXPath           $xpath XPath of the article.
	 * @param \DOMElement         $root  Article root.
	 * @param array<string,string> $names Section id => contents label.
	 * @return array{chapter: array<string,string>, clause: array<string,string>}
	 */
	private static function targets( \DOMXPath $xpath, \DOMElement $root, array $names ) {
		$targets = array(
			'chapter' => array(),
			'clause'  => array(),
		);
		$chapter = 0;
		foreach ( $xpath->query( './section[contains(concat(" ", @class, " "), " chapter ")]', $root ) as $section ) {
			if ( ! $section instanceof \DOMElement ) {
				continue;
			}
			++$chapter;
			$number = Regulation_Pdf::roman( $chapter );
			$title  = $xpath->query( './h2', $section )->item( 0 );
			foreach ( array( $title ? $title->textContent : '', isset( $names[ $section->getAttribute( 'id' ) ] ) ? $names[ $section->getAttribute( 'id' ) ] : '' ) as $name ) {
				if ( '' !== Regulation_Fields::normalize( $name ) ) {
					$targets['chapter'][ Regulation_Fields::normalize( $name ) ] = $number;
				}
			}
			$clause = preg_match( '/--clause-from:\s*(\d+)/', $section->getAttribute( 'style' ), $m ) ? (int) $m[1] : 0;
			foreach ( $xpath->query( './section[contains(concat(" ", @class, " "), " clause ")]', $section ) as $item ) {
				++$clause;
				$heading = $xpath->query( './h3', $item )->item( 0 );
				if ( $heading && '' !== Regulation_Fields::normalize( $heading->textContent ) ) {
					$targets['clause'][ Regulation_Fields::normalize( $heading->textContent ) ] = $chapter . '.' . $clause;
				}
			}
		}
		return $targets;
	}

	/**
	 * Cross references in the text: {clause:slug} and {chapter:slug}
	 * become "Clause 13.4" and "Chapter V"; {clauses:a,b} and
	 * {chapters:a,b} a list ("Clauses 5.5, 5.6 and 10.2"). The kinds can
	 * also be written as translated; a slug is the title of the clause or
	 * chapter, as normalized, or its start when only one title begins so.
	 * A reference that finds nothing stays as written.
	 *
	 * @param string                                                            $html    Article.
	 * @param array{chapter: array<string,string>, clause: array<string,string>} $targets Numbers by title.
	 * @return string
	 */
	public static function references( $html, array $targets ) {
		$kinds = array();
		foreach ( self::reference_kinds() as $kind => $names ) {
			foreach ( $names as $name ) {
				$kinds[ Regulation_Fields::normalize( $name ) ] = $kind;
			}
		}
		return (string) preg_replace_callback(
			self::REFERENCE,
			static function ( $m ) use ( $kinds, $targets ) {
				$kind = Regulation_Fields::normalize( $m[1] );
				if ( ! isset( $kinds[ $kind ] ) ) {
					return $m[0];
				}
				$kind   = $kinds[ $kind ];
				$plural = 's' === substr( $kind, -1 );
				$table  = $targets[ $plural ? substr( $kind, 0, -1 ) : $kind ];
				$slugs  = $plural ? explode( ',', $m[2] ) : array( $m[2] );
				$found  = array();
				foreach ( $slugs as $slug ) {
					$number = self::target( $table, Regulation_Fields::normalize( $slug ) );
					if ( null === $number ) {
						return $m[0];
					}
					$found[] = $number;
				}
				switch ( $kind ) {
					case 'chapter':
						/* translators: a reference to a chapter of the regulation; %s: its number (roman). */
						return sprintf( _x( 'Chapter %s', 'regulation reference', 'axellcore-atelier' ), $found[0] );
					case 'chapters':
						/* translators: a reference to chapters of the regulation; %l: their numbers, as a list ("V, VI and VIII"). */
						return wp_sprintf( _x( 'Chapters %l', 'regulation reference', 'axellcore-atelier' ), $found );
					case 'clauses':
						/* translators: a reference to clauses of the regulation; %l: their numbers, as a list ("5.5, 5.6 and 10.2"). */
						return wp_sprintf( _x( 'Clauses %l', 'regulation reference', 'axellcore-atelier' ), $found );
				}
				/* translators: a reference to a clause of the regulation; %s: its number ("13.4"). */
				return sprintf( _x( 'Clause %s', 'regulation reference', 'axellcore-atelier' ), $found[0] );
			},
			$html
		);
	}

	/**
	 * The names of the reference kinds: English and translated.
	 *
	 * @return array<string,array<int,string>>
	 */
	public static function reference_kinds() {
		return array(
			/* translators: name of a cross reference to a clause in the regulation text, as {clause:express_acceptance}; lower case, no spaces. */
			'clause'   => array( 'clause', _x( 'clause', 'regulation reference kind', 'axellcore-atelier' ) ),
			/* translators: name of a cross reference to several clauses, as {clauses:a,b}; lower case, no spaces. */
			'clauses'  => array( 'clauses', _x( 'clauses', 'regulation reference kind', 'axellcore-atelier' ) ),
			/* translators: name of a cross reference to a chapter, as {chapter:final_provisions}; lower case, no spaces. */
			'chapter'  => array( 'chapter', _x( 'chapter', 'regulation reference kind', 'axellcore-atelier' ) ),
			/* translators: name of a cross reference to several chapters, as {chapters:a,b}; lower case, no spaces. */
			'chapters' => array( 'chapters', _x( 'chapters', 'regulation reference kind', 'axellcore-atelier' ) ),
		);
	}

	/**
	 * The number of a normalized slug: the title equal to it or, if only
	 * one, the title that begins with it.
	 *
	 * @param array<string,string> $table Numbers by normalized title.
	 * @param string               $slug  Normalized slug.
	 * @return string|null
	 */
	private static function target( array $table, $slug ) {
		if ( '' === $slug ) {
			return null;
		}
		if ( isset( $table[ $slug ] ) ) {
			return $table[ $slug ];
		}
		$found = array();
		foreach ( $table as $title => $number ) {
			if ( 0 === strpos( (string) $title, $slug ) ) {
				$found[ $number ] = true;
			}
		}
		return 1 === count( $found ) ? (string) key( $found ) : null;
	}
}
