<?php
/**
 * The regulation (Regulamento do Atelier Axell): its page under the Atelier
 * page (/atelier/regulamento/), its PDF (/atelier/regulamento/pdf/), the REST
 * route the landing's dialog loads it from, and the consent link of the
 * application form that opens it.
 *
 * The content is block content (axell/regulation and its groups, from the
 * translatable English blocks of content/regulation.php): an edit made in
 * WordPress is kept, and reaches the page, the
 * dialog, the Markdown (Regulation_Markdown) and the PDF.
 *
 * The page is a standalone document (no theme, no wp_head): the CSS is in
 * cascade layers and any unlayered theme or builder rule would win over it.
 * The PDF is made on demand by dompdf from the rendered article, in the site
 * language, and kept in uploads (Regulation_Pdf).
 *
 * @package Axellcore_Atelier
 */

namespace Axellcore_Atelier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Regulation page, PDF, REST route and consent link.
 */
final class Regulation {

	/**
	 * Post meta marking the regulation page (found by it, never by path).
	 */
	const META = '_axellcore_atelier_regulation';

	/**
	 * Option: page_id, written_hash (content the plugin last wrote) and
	 * consent_patched.
	 */
	const OPTION = 'axellcore_atelier_regulation';

	/**
	 * Option: bundled content hash and plugin version last applied.
	 */
	const VERSION_OPTION = 'axellcore_atelier_regulation_version';

	/**
	 * Option used as a lock while the upgrade runs.
	 */
	const LOCK = 'axellcore_atelier_regulation_lock';

	/**
	 * Rewrite endpoint of the PDF.
	 */
	const ENDPOINT = 'pdf';

	/**
	 * Endpoint (and .md suffix) of the Markdown version, for agents.
	 */
	const MD = 'md';

	/**
	 * Slug of the page under the Atelier page.
	 */
	const SLUG = 'regulamento';

	/**
	 * Class of a link that opens the regulation (the dialog on the landing).
	 */
	const LINK_CLASS = 'aa-regulation-link';

	/**
	 * The consent link as the landing was created before 0.8.0.
	 */
	const OLD_LINK = '<a href="#">regulamento do Atelier Axell</a>';

	/**
	 * Script module (close and print) of both views.
	 */
	const PAGE_MODULE = 'axell/regulation-page';

	/**
	 * The page's block template (templates/atelier-regulation.html).
	 */
	const TEMPLATE_SLUG = 'atelier-regulation';

	/**
	 * Singleton instance.
	 *
	 * @var Regulation|null
	 */
	private static $instance = null;

	/**
	 * Whether the dialog was already added to this request's output.
	 *
	 * @var bool
	 */
	private $dialog_added = false;

	/**
	 * Get the singleton instance.
	 *
	 * @return Regulation
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Use instance().
	 */
	private function __construct() {}

	/**
	 * Register hooks.
	 */
	public function register_hooks() {
		add_action( 'init', array( __CLASS__, 'register_endpoint' ) );
		add_action( 'init', array( __CLASS__, 'maybe_upgrade' ), 26 );
		add_action( 'init', array( $this, 'register_module' ) );
		add_action( 'load-post.php', array( __CLASS__, 'start_editor' ) );
		Regulation_Markup::register_hooks();
		add_action( 'template_redirect', array( $this, 'render' ), 0 );
		// The page itself: WordPress's template flow (Regulation::is_view()).
		add_filter( 'page_template_hierarchy', array( __CLASS__, 'template_hierarchy' ) );
		add_filter( 'template_include', array( __CLASS__, 'classic_template' ), 100 );
		add_filter( 'pre_render_block', array( __CLASS__, 'post_content' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_view' ) );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
		add_filter( 'wp_preload_resources', array( __CLASS__, 'preload_fonts' ) );
		add_action( 'wp_head', array( __CLASS__, 'markdown_link' ) );
		add_action( 'wp', array( __CLASS__, 'clean_head' ) );
		add_filter( 'redirect_canonical', array( __CLASS__, 'keep_markdown_url' ) );
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
		add_action( 'update_option_' . Settings::OPTION, array( __CLASS__, 'reparent' ), 20, 0 );
		add_filter( 'render_block_axell/form-check', array( $this, 'link_to_page' ) );
		add_filter( 'render_block_axell/form-label', array( $this, 'link_to_page' ) );
		add_filter( 'render_block_axell/form', array( $this, 'append_dialog' ) );
		add_filter( 'render_block_axell/form-atelier', array( $this, 'append_dialog' ) );
	}

	/**
	 * The /pdf/ and /md/ endpoints on pages, and the page's address with
	 * .md (/atelier/regulamento.md).
	 */
	public static function register_endpoint() {
		add_rewrite_endpoint( self::ENDPOINT, EP_PAGES );
		add_rewrite_endpoint( self::MD, EP_PAGES );
		$page = self::page();
		if ( $page ) {
			add_rewrite_rule( '^' . preg_quote( get_page_uri( $page ), '/' ) . '\\.md$', 'index.php?page_id=' . $page->ID . '&' . self::MD . '=1', 'top' );
		}
	}

	/**
	 * URL of the Markdown version, or '' without the page.
	 *
	 * @return string
	 */
	public static function markdown_url() {
		$url = self::url();
		if ( '' === $url ) {
			return '';
		}
		return get_option( 'permalink_structure' ) ? untrailingslashit( $url ) . '.' . self::MD : add_query_arg( self::MD, '1', $url );
	}

	/**
	 * Whether the request asks for Markdown: the md endpoint, or an Accept
	 * header that prefers text/markdown to HTML.
	 *
	 * @return bool
	 */
	private static function wants_markdown() {
		if ( null !== get_query_var( self::MD, null ) ) {
			return true;
		}
		$accept = isset( $_SERVER['HTTP_ACCEPT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) ) ) : '';
		$md     = strpos( $accept, 'text/markdown' );
		if ( false === $md ) {
			return false;
		}
		$html = strpos( $accept, 'text/html' );
		return false === $html || $md < $html;
	}

	/**
	 * Keep the .md and /md addresses (no redirect to the page's own).
	 *
	 * @param string|false $redirect Redirect URL.
	 * @return string|false
	 */
	public static function keep_markdown_url( $redirect ) {
		return null !== get_query_var( self::MD, null ) ? false : $redirect;
	}

	/**
	 * Send the regulation as Markdown and stop.
	 *
	 * @param \WP_Post $page The regulation page.
	 */
	private static function send_markdown( \WP_Post $page ) {
		$url      = (string) get_permalink( $page );
		$markdown = Regulation_Markdown::from_article( Regulation_Markup::flat_contents( self::article( $page ) ), $url );
		// Never into the page cache: the same address serves HTML too, and
		// the cache ignores Vary: Accept.
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		status_header( 200 );
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'Content-Length: ' . strlen( $markdown ) );
		header( 'Link: <' . esc_url_raw( $url ) . '>; rel="canonical"' );
		header( 'Vary: Accept' );
		header( 'Cache-Control: public, max-age=3600' );
		header( 'X-Content-Type-Options: nosniff' );
		echo $markdown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- text/markdown, not HTML.
		exit;
	}

	/**
	 * Script module of the page (close the tab).
	 */
	public function register_module() {
		wp_register_script_module(
			self::PAGE_MODULE,
			AXELLCORE_ATELIER_URL . 'build/regulation-page/view.js',
			array( array( 'id' => '@wordpress/interactivity' ) ),
			AXELLCORE_ATELIER_VERSION
		);
	}

	/**
	 * The regulation page, or null.
	 *
	 * @return \WP_Post|null
	 */
	public static function page() {
		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				'meta_key'       => self::META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'posts_per_page' => 1,
				'no_found_rows'  => true,
			)
		);
		return $pages ? $pages[0] : null;
	}

	/**
	 * URL of the page, or '' without one.
	 *
	 * @return string
	 */
	public static function url() {
		$page = self::page();
		return $page ? (string) get_permalink( $page ) : '';
	}

	/**
	 * URL of the PDF, or '' without the page.
	 *
	 * @return string
	 */
	public static function pdf_url() {
		$url = self::url();
		if ( '' === $url ) {
			return '';
		}
		return get_option( 'permalink_structure' ) ? trailingslashit( $url ) . self::ENDPOINT . '/' : add_query_arg( self::ENDPOINT, '1', $url );
	}

	/**
	 * Version of what the dialog loads: the plugin version and the page's
	 * last change, so a cached REST response is never stale.
	 *
	 * @return string
	 */
	public static function version() {
		$page = self::page();
		return substr( md5( AXELLCORE_ATELIER_VERSION . '|' . ( $page ? $page->post_modified_gmt : '' ) . '|' . (string) filemtime( AXELLCORE_ATELIER_PATH . 'assets/regulation/linear.css' ) ), 0, 10 );
	}

	/**
	 * The default page content: the regulation as blocks, in the site
	 * language (Regulation_Markup::default_content()).
	 *
	 * @return string
	 */
	public static function default_content() {
		$switched = switch_to_locale( get_locale() );
		$content  = Regulation_Markup::default_content();
		if ( $switched ) {
			restore_previous_locale();
		}
		return $content;
	}

	/**
	 * The article of a page: its axell/regulation block rendered, or the
	 * markup of a core/html block (content written before 0.9.0).
	 *
	 * @param \WP_Post $page Page.
	 * @return string
	 */
	public static function article( \WP_Post $page ) {
		return self::article_of( $page->post_content );
	}

	/**
	 * The article of post content.
	 *
	 * @param string $content Post content.
	 * @return string
	 */
	public static function article_of( $content ) {
		foreach ( parse_blocks( $content ) as $block ) {
			if ( Regulation_Markup::BLOCK === $block['blockName'] ) {
				return trim( render_block( $block ) );
			}
			if ( 'core/html' === $block['blockName'] ) {
				return trim( (string) $block['innerHTML'] );
			}
		}
		return trim( $content );
	}

	/**
	 * Icons of the regulation's actions: SVG paths of @wordpress/icons
	 * (WordPress/gutenberg packages/icons/src/library/*.svg), 24 × 24, stroke.
	 */
	/**
	 * Whether the regulation actions render in the dialog's header (its close
	 * is a button of the dialog's store, not a link of the page's).
	 *
	 * @var bool
	 */
	public static $in_dialog = false;

	/**
	 * The dialog header's buttons, as blocks.
	 *
	 * @return string
	 */
	public static function dialog_actions() {
		self::$in_dialog = true;
		$buttons         = array(
			array( 'page', 'tertiary', 'external', __( 'Open in a new tab', 'axellcore-atelier' ) ),
			array( 'pdf', 'secondary', 'file', __( 'Open PDF', 'axellcore-atelier' ) ),
			array( 'close', 'primary', 'close', __( 'Close', 'axellcore-atelier' ) ),
		);
		// The hover look is `style[':hover']`, the native shape (a workaround: see
		// src/regulation-action/button-style.ts).
		$looks = array(
			'secondary' => array(
				'style' => array(
					'color'  => array( 'text' => '#7f6339' ),
					'border' => array( 'color' => '#7f6339' ),
					':hover' => array(
						'color'  => array(
							'text'       => '#ffffff',
							'background' => '#7f6339',
						),
						'border' => array( 'color' => '#7f6339' ),
					),
				),
			),
			'primary'   => array(
				'style' => array(
					'color'  => array(
						'background' => '#7f6339',
						'text'       => '#ffffff',
					),
					'border' => array( 'color' => '#7f6339' ),
					':hover' => array(
						'color'  => array(
							'text'       => '#ffffff',
							'background' => '#634d2c',
						),
						'border' => array( 'color' => '#634d2c' ),
					),
				),
			),
			'tertiary'  => array(
				'style' => array(
					'color'  => array( 'text' => '#7f6339' ),
					'border' => array( 'color' => 'transparent' ),
					':hover' => array(
						'color'  => array(
							'text'       => '#634d2c',
							'background' => 'transparent',
						),
						'border' => array( 'color' => 'transparent' ),
					),
				),
			),
		);

		$markup = '<!-- wp:axell/regulation-actions -->';
		foreach ( $buttons as $button ) {
			$markup .= sprintf(
				'<!-- wp:axell/regulation-action %1$s --><!-- wp:icon {"icon":"axellcore/%2$s"} /--><!-- /wp:axell/regulation-action -->',
				wp_json_encode(
					array_merge(
						array(
							'action' => $button[0],
							'label'  => $button[3],
						),
						$looks[ $button[1] ]
					)
				),
				$button[2]
			);
		}
		$html            = do_blocks( $markup . '<!-- /wp:axell/regulation-actions -->' );
		self::$in_dialog = false;
		return $html;
	}

	const ICONS = array(
		'external' => '<path d="M9.5 6.25H6.5C5.80964 6.25 5.25 6.80964 5.25 7.5V17.5C5.25 18.1904 5.80964 18.75 6.5 18.75H16.5C17.1904 18.75 17.75 18.1904 17.75 17.5V14.5M11.5 12.5L18.75 5.25M12.5 5.25H18.75V11.5"/>',
		'file'     => '<path d="M14 4.75V7.75C14 8.44036 14.5596 9 15.25 9H18.25"/><path d="M5.75 18L5.75 6C5.75 5.30964 6.30964 4.75 7 4.75H14L18.25 9V18C18.25 18.6904 17.6904 19.25 17 19.25H7C6.30964 19.25 5.75 18.6904 5.75 18Z" stroke-linejoin="round"/>',
		'close'    => '<path d="M7.75 16.25L16.25 7.75M16.25 16.25L7.75 7.75"/>',
		'chevron'  => '<path d="M7 11L12 15L17 11"/>',
		'toc'      => '<path d="M11 8H20M15 16H20"/><path d="M6 9.25C6.69036 9.25 7.25 8.69036 7.25 8C7.25 7.30964 6.69036 6.75 6 6.75C5.30964 6.75 4.75 7.30964 4.75 8C4.75 8.69036 5.30964 9.25 6 9.25Z" fill="currentColor" stroke="none"/><path d="M6 17.25C6.69036 17.25 7.25 16.6904 7.25 16C7.25 15.3096 6.69036 14.75 6 14.75C5.30964 14.75 4.75 15.3096 4.75 16C4.75 16.6904 5.30964 17.25 6 17.25Z" fill="currentColor" stroke="none"/><path d="M11 17.25C11.6904 17.25 12.25 16.6904 12.25 16C12.25 15.3096 11.6904 14.75 11 14.75C10.3096 14.75 9.75 15.3096 9.75 16C9.75 16.6904 10.3096 17.25 11 17.25Z"/>',
	);

	/**
	 * An icon as inline SVG, hidden from assistive technology (the control
	 * holding it has its own text).
	 *
	 * @param string $name Key of ICONS.
	 * @return string
	 */
	public static function icon( $name ) {
		return '<svg class="aa-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="24" height="24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false">' . ( self::ICONS[ $name ] ?? '' ) . '</svg>';
	}

	/**
	 * @font-face rules of the landing's fonts (assets/fonts/font-faces.json),
	 * for the standalone page.
	 *
	 * @return string
	 */
	private static function font_faces_css() {
		$file  = AXELLCORE_ATELIER_PATH . 'assets/fonts/font-faces.json';
		$faces = file_exists( $file ) ? json_decode( (string) file_get_contents( $file ), true ) : array(); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$css   = '';
		foreach ( is_array( $faces ) ? $faces : array() as $face ) {
			$css .= sprintf(
				"@font-face{font-family:\"%s\";font-style:%s;font-weight:%s;font-display:swap;src:url('%s') format('woff2');%s}\n",
				$face['fontFamily'],
				$face['fontStyle'],
				$face['fontWeight'],
				esc_url_raw( AXELLCORE_ATELIER_URL . 'assets/fonts/' . basename( (string) $face['src'] ) ),
				isset( $face['unicodeRange'] ) ? 'unicode-range:' . $face['unicodeRange'] . ';' : ''
			);
		}
		return $css;
	}

	/**
	 * The article as a web document (page and dialog): the contents' collapse
	 * (core/details, closed, so the text starts right away) gets its icons
	 * around the title. The rest is unchanged; linear.css does the layout.
	 *
	 * @param string $article Article markup.
	 * @return string
	 */
	public static function linear_article( $article ) {
		return (string) preg_replace(
			'#(<summary class="toc__summary">)(<h2 class="toc__title"[^>]*>.*?</h2>)(</summary>)#s',
			'$1' . self::icon( 'toc' ) . '$2' . self::icon( 'chevron' ) . '$3',
			$article,
			1
		);
	}

	/**
	 * The page's block template.
	 *
	 * @return string
	 */
	public static function template_markup() {
		return (string) file_get_contents( AXELLCORE_ATELIER_PATH . 'templates/' . self::TEMPLATE_SLUG . '.html' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * The page's body under a classic theme: the block template with its
	 * template parts (the site's edited parts, else the bundled ones;
	 * Template_Parts); its Post Content is the article (post_content()).
	 * Rendered before wp_head(), as a block theme does, so the styles the
	 * blocks need are printed in the head.
	 *
	 * @return string
	 */
	public static function template_body() {
		// No group inner containers (a classic theme gets them): the bar's
		// logo and buttons are the header's own children.
		// The colophon first: rendering the regulation block restores the filter.
		self::colophon();
		$restore = remove_filter( 'render_block_core/group', 'wp_restore_group_inner_container' );
		$markup  = (string) preg_replace_callback(
			'#<!-- wp:template-part (\{.*?\}) /-->#',
			static function ( $m ) {
				$attrs = json_decode( $m[1], true );
				$slug  = is_array( $attrs ) ? (string) ( $attrs['slug'] ?? '' ) : '';
				return '<!-- wp:html --><div class="wp-block-template-part">' . Template_Parts::instance()->render( $slug ) . '</div><!-- /wp:html -->';
			},
			self::template_markup()
		);
		$body    = do_blocks( $markup );
		if ( $restore ) {
			add_filter( 'render_block_core/group', 'wp_restore_group_inner_container', 10, 2 );
		}
		return $body;
	}

	/**
	 * The colophon of the page's article (the footer template part shows it,
	 * axell/regulation-colophon).
	 *
	 * @return string
	 */
	public static function colophon() {
		static $colophon = null;
		if ( null === $colophon ) {
			$page     = self::page();
			$colophon = $page && preg_match( '#<footer class="colophon"[^>]*>.*?</footer>#s', self::article( $page ), $m ) ? $m[0] : '';
		}
		return $colophon;
	}

	/**
	 * The article without its colophon (the page shows it in the footer).
	 *
	 * @param string $article Article.
	 * @return string
	 */
	public static function without_colophon( $article ) {
		return (string) preg_replace( '#\s*<footer class="colophon"[^>]*>.*?</footer>#s', '', $article, 1 );
	}

	/**
	 * Counts of the markup that must survive storage (kses, editors): page
	 * markers, the clause offset, hidden labels, non-breaking spaces.
	 *
	 * @param string $html Markup.
	 * @return array<string,int>
	 */
	public static function fingerprint( $html ) {
		return array(
			'pb'          => substr_count( $html, 'class="pb"' ),
			'clause-from' => substr_count( $html, '--clause-from' ),
			'aria-hidden' => substr_count( $html, 'aria-hidden' ),
			'nbsp'        => substr_count( $html, "\xC2\xA0" ) + substr_count( $html, '&#160;' ) + substr_count( $html, '&nbsp;' ),
		);
	}

	/**
	 * Create the page under the Atelier page, update it when the bundled
	 * content changed and nobody edited it, and point the landing's consent
	 * link at it, once. Runs on init (updates) and on activation.
	 * Idempotent; never recreates a page that was deleted.
	 */
	public static function maybe_upgrade() {
		Site_Language::run(
			static function () {
				if ( Site_Language::ready() ) {
					self::upgrade();
				}
			}
		);
	}

	/**
	 * The upgrade of maybe_upgrade(), in the site's language once its texts
	 * are there.
	 */
	private static function upgrade() {
		$landing = Settings::page();
		if ( ! $landing ) {
			return;
		}
		// Its header and footer parts in the Site Editor, once per theme.
		$parts = get_stylesheet() . '|parts1';
		if ( get_option( 'axellcore_atelier_regulation_parts' ) !== $parts ) {
			Activator::create_regulation_parts();
			update_option( 'axellcore_atelier_regulation_parts', $parts, false );
		}
		$content = self::default_content();
		// The rewrite rules are flushed when this changes (the .md rule
		// depends on the page's address: 'md1').
		$version = md5( $content ) . '|' . AXELLCORE_ATELIER_VERSION . '|' . $landing->ID . '|' . get_locale() . '|md1';
		if ( get_option( self::VERSION_OPTION ) === $version ) {
			return;
		}
		if ( ! add_option( self::LOCK, time(), '', false ) ) {
			if ( time() - (int) get_option( self::LOCK ) < 60 ) {
				return;
			}
			update_option( self::LOCK, time(), false );
		}

		try {
			$state = wp_parse_args(
				(array) get_option( self::OPTION, array() ),
				array(
					'page_id'         => 0,
					'written_hash'    => '',
					'consent_patched' => false,
				)
			);
			$page  = self::page();

			if ( ! $page && ! $state['page_id'] ) {
				$id = self::insert_page( $content, $landing->ID );
				if ( $id ) {
					$state['page_id']      = $id;
					$state['written_hash'] = md5( $content );
				}
			} elseif ( $page && $page->post_content !== $content && md5( $page->post_content ) === $state['written_hash'] ) {
				if ( self::write(
					array(
						'ID'           => $page->ID,
						'post_content' => $content,
					)
				) ) {
					$state['written_hash'] = md5( $content );
				}
			}

			if ( ! $state['consent_patched'] ) {
				$state['consent_patched'] = self::patch_consent_link( $landing );
			}

			update_option( self::OPTION, $state, false );
			flush_rewrite_rules( false );
			Cache::purge();
			update_option( self::VERSION_OPTION, $version, false );
		} finally {
			delete_option( self::LOCK );
		}
	}

	/**
	 * A new regulation page with the default content, in the site language,
	 * child of the Atelier page when there is one: it becomes the regulation
	 * page (the meta moves to it).
	 *
	 * @param string $content   Block content.
	 * @param int    $parent_id Parent page, or 0.
	 * @return int Post ID, 0 on failure.
	 */
	private static function insert_page( $content, $parent_id ) {
		$switched = switch_to_locale( get_locale() );
		$postarr  = array(
			'post_type'    => 'page',
			'post_status'  => 'publish',
			'post_parent'  => (int) $parent_id,
			'post_name'    => _x( 'regulation', 'page slug', 'axellcore-atelier' ),
			'post_title'   => __( 'Atelier Axell regulation', 'axellcore-atelier' ),
			'post_excerpt' => __( 'Atelier Axell regulation, the relationship program of Axell with architects and designers: membership, levels, benefits, use of content, data protection and the membership terms.', 'axellcore-atelier' ),
			'post_content' => $content,
		);
		if ( $switched ) {
			restore_previous_locale();
		}
		$id = self::write( $postarr );
		if ( $id ) {
			self::set_page( $id );
		}
		return $id;
	}

	/**
	 * "Create regulation page" (Settings): a new page with the default
	 * content, made the regulation page; the plugin keeps it up to date
	 * while it is not edited.
	 *
	 * @return int Post ID, 0 on failure.
	 */
	public static function create_page() {
		$landing = Settings::page();
		$content = self::default_content();
		$id      = self::insert_page( $content, $landing ? $landing->ID : 0 );
		if ( $id ) {
			$state                 = (array) get_option( self::OPTION, array() );
			$state['page_id']      = $id;
			$state['written_hash'] = md5( $content );
			update_option( self::OPTION, $state, false );
			delete_option( self::VERSION_OPTION );
			flush_rewrite_rules( false );
			Cache::purge();
		}
		return $id;
	}

	/**
	 * Make a page the regulation page (0: none): the meta is on that page
	 * only.
	 *
	 * @param int $page_id Page ID, or 0.
	 * @return void
	 */
	public static function set_page( $page_id ) {
		$page_id = absint( $page_id );
		$current = self::page();
		if ( $current ? $current->ID === $page_id : ! $page_id ) {
			return;
		}
		delete_post_meta_by_key( self::META );
		if ( $page_id && 'page' === get_post_type( $page_id ) ) {
			update_post_meta( $page_id, self::META, '1' );
			$state            = (array) get_option( self::OPTION, array() );
			$state['page_id'] = $page_id;
			update_option( self::OPTION, $state, false );
		}
		delete_option( self::VERSION_OPTION );
		flush_rewrite_rules( false );
		Cache::purge();
	}

	/**
	 * Insert or update a page without kses or the block-CSS filter.
	 *
	 * @param array<string,mixed> $postarr Post data (unslashed).
	 * @return int Post ID, 0 on failure.
	 */
	private static function write( array $postarr ) {
		$id = Activator::write_trusted(
			static function () use ( $postarr ) {
				return isset( $postarr['ID'] ) ? wp_update_post( wp_slash( $postarr ), true ) : wp_insert_post( wp_slash( $postarr ), true );
			}
		);
		return is_wp_error( $id ) ? 0 : (int) $id;
	}

	/**
	 * Point the landing's consent link ("#" before 0.8.0) at the regulation,
	 * when the landing has exactly that link. Restores the content if
	 * anything but that link changed.
	 *
	 * @param \WP_Post $landing Atelier page.
	 * @return bool Whether the link is done (patched, or nothing to patch).
	 */
	private static function patch_consent_link( \WP_Post $landing ) {
		$before = $landing->post_content;
		if ( 1 !== substr_count( $before, self::OLD_LINK ) ) {
			return true;
		}
		$url   = wp_make_link_relative( self::url() );
		$link  = '<a href="' . esc_url( '' !== $url ? $url : '#' ) . '" target="_blank" rel="noopener" class="' . self::LINK_CLASS . '">regulamento do Atelier Axell</a>';
		$after = str_replace( self::OLD_LINK, $link, $before );
		if ( ! self::write(
			array(
				'ID'           => $landing->ID,
				'post_content' => $after,
			)
		) ) {
			return false;
		}
		$saved = (string) get_post_field( 'post_content', $landing->ID, 'raw' );
		if ( $saved !== $after ) {
			self::write(
				array(
					'ID'           => $landing->ID,
					'post_content' => $before,
				)
			);
			return false;
		}
		return true;
	}

	/**
	 * Keep the page under the chosen Atelier page.
	 */
	public static function reparent() {
		$landing = Settings::page();
		$page    = self::page();
		if ( $landing && $page && (int) $page->post_parent !== $landing->ID ) {
			wp_update_post(
				array(
					'ID'          => $page->ID,
					'post_parent' => $landing->ID,
				)
			);
		}
		delete_option( self::VERSION_OPTION );
	}

	/**
	 * Remove the endpoint's rewrite rules (deactivation).
	 */
	public static function deactivate() {
		delete_option( self::VERSION_OPTION );
		flush_rewrite_rules( false );
	}

	/**
	 * Send the PDF or the Markdown of the regulation page; the page itself
	 * goes on through WordPress's templates (is_view()).
	 */
	public function render() {
		$page = self::page();
		if ( ! $page || ! is_page( $page->ID ) ) {
			return;
		}
		if ( null !== get_query_var( self::ENDPOINT, null ) ) {
			self::send_pdf( $page );
		}
		if ( self::wants_markdown() ) {
			self::send_markdown( $page );
		}
		header( 'Vary: Accept' );
	}

	/**
	 * Whether this request is for the regulation page in any form: the page,
	 * its PDF or its Markdown.
	 *
	 * @return bool
	 */
	public static function is_document() {
		$page = self::page();
		return $page && is_page( $page->ID );
	}

	/**
	 * Whether this request shows the regulation page (not its PDF or
	 * Markdown).
	 *
	 * @return bool
	 */
	public static function is_view() {
		$page = self::page();
		return $page && is_page( $page->ID ) && null === get_query_var( self::ENDPOINT, null ) && ! self::wants_markdown();
	}

	/**
	 * A block theme renders the page with the plugin's block template
	 * (Template_Loader registers it) and its template parts.
	 *
	 * @param string[] $templates Template slugs, most specific first.
	 * @return string[]
	 */
	public static function template_hierarchy( $templates ) {
		if ( wp_is_block_theme() && self::is_view() ) {
			array_unshift( $templates, self::TEMPLATE_SLUG );
		}
		return $templates;
	}

	/**
	 * A classic theme renders it with the plugin's page template: the same
	 * block template, its parts from Template_Parts (templates/regulation/page.php).
	 *
	 * @param string $template Template file.
	 * @return string
	 */
	public static function classic_template( $template ) {
		return ! wp_is_block_theme() && self::is_view() ? AXELLCORE_ATELIER_PATH . 'templates/regulation/page.php' : $template;
	}

	/**
	 * The template's Post Content is the web document: the article without
	 * its colophon (the footer part shows it), its contents with icons.
	 *
	 * @param string|null         $pre   Rendered block, or null.
	 * @param array<string,mixed> $block Parsed block.
	 * @return string|null
	 */
	public static function post_content( $pre, $block ) {
		if ( null !== $pre || 'core/post-content' !== $block['blockName'] || ! self::is_view() ) {
			return $pre;
		}
		$page = self::page();
		return $page ? self::linear_article( self::without_colophon( self::article( $page ) ) ) : $pre;
	}

	/**
	 * The page's stylesheets (the document, the web document, the frame),
	 * inlined by WordPress, the fonts and the printed page's header, and the
	 * script module (close the tab).
	 */
	public static function enqueue_view() {
		if ( ! self::is_view() ) {
			return;
		}
		wp_register_style( 'axellcore-atelier-regulation-fonts', false, array(), AXELLCORE_ATELIER_VERSION );
		wp_add_inline_style( 'axellcore-atelier-regulation-fonts', self::font_faces_css() );
		$deps = array( 'axellcore-atelier-regulation-fonts' );
		foreach ( array( 'regulation', 'linear', 'page' ) as $name ) {
			$handle = 'axellcore-atelier-regulation-' . $name;
			wp_register_style( $handle, AXELLCORE_ATELIER_URL . 'assets/regulation/' . $name . '.css', $deps, AXELLCORE_ATELIER_VERSION );
			wp_style_add_data( $handle, 'path', AXELLCORE_ATELIER_PATH . 'assets/regulation/' . $name . '.css' );
			// Enqueued each (not only as dependencies): WordPress inlines
			// only queued handles.
			wp_enqueue_style( $handle );
			$deps = array( $handle );
		}
		wp_add_inline_style( 'axellcore-atelier-regulation-page', self::print_header_css() );
		// Inline (about 35 KB): one round trip less before the first paint.
		add_filter(
			'styles_inline_size_limit',
			static function ( $limit ) {
				return max( (int) $limit, 200000 );
			}
		);
		wp_enqueue_script_module( self::PAGE_MODULE );
	}

	/**
	 * The document's classes: the stylesheets style .doc (the regulation),
	 * .linear (as a web document) and .hicontrast (its colors).
	 *
	 * @param string[] $classes Body classes.
	 * @return string[]
	 */
	public static function body_class( $classes ) {
		return self::is_view() ? array_merge( $classes, array( 'doc', 'linear', 'hicontrast' ) ) : $classes;
	}

	/**
	 * The fonts of the first screen, preloaded.
	 *
	 * @param array<int,array<string,string>> $resources Resources.
	 * @return array<int,array<string,string>>
	 */
	public static function preload_fonts( $resources ) {
		if ( ! self::is_view() ) {
			return $resources;
		}
		foreach ( array( 'cormorant-garamond-normal-300-latin.woff2', 'cormorant-garamond-italic-300-latin.woff2', 'inter-normal-300-latin.woff2' ) as $font ) {
			$resources[] = array(
				'href'        => AXELLCORE_ATELIER_URL . 'assets/fonts/' . $font,
				'as'          => 'font',
				'type'        => 'font/woff2',
				'crossorigin' => '',
			);
		}
		return $resources;
	}

	/**
	 * What WordPress prints in the head that a document page has no use
	 * for: feed, oEmbed, RSD, REST and short links, the generator, the
	 * emoji script and styles (the page has no emoji to replace). The SEO
	 * plugin's tags, the canonical and the site icon stay.
	 */
	public static function clean_head() {
		if ( ! self::is_view() ) {
			return;
		}
		remove_action( 'wp_head', 'feed_links', 2 );
		remove_action( 'wp_head', 'feed_links_extra', 3 );
		remove_action( 'wp_head', 'rsd_link' );
		remove_action( 'wp_head', 'wp_shortlink_wp_head', 10 );
		remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_action( 'wp_head', 'wp_generator' );
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_enqueue_scripts', 'wp_enqueue_emoji_styles' );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		add_filter( 'emoji_svg_url', '__return_false' );
	}

	/**
	 * The Markdown version of the page, for agents.
	 */
	public static function markdown_link() {
		$url = self::is_view() ? self::markdown_url() : '';
		if ( '' !== $url ) {
			printf( '<link rel="alternate" type="text/markdown" href="%s">' . "\n", esc_url( $url ) );
		}
	}

	/**
	 * Send the regulation's PDF, made on demand by dompdf from the page's
	 * blocks in the site language (Regulation_Pdf), shown in the browser
	 * (inline), and stop.
	 *
	 * @param \WP_Post $page The regulation page.
	 */
	private static function send_pdf( \WP_Post $page ) {
		try {
			$file = Regulation_Pdf::file( self::article( $page ) );
		} catch ( \Throwable $e ) {
			status_header( 500 );
			nocache_headers();
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo esc_html__( 'The regulation PDF could not be made.', 'axellcore-atelier' );
			exit;
		}
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // The PDF follows each edit; it is cached in uploads instead.
		}
		status_header( 200 );
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: inline; filename="' . sanitize_file_name( get_post_field( 'post_name', $page ) . '-atelier-axell.pdf' ) . '"' );
		header( 'Content-Length: ' . filesize( $file ) );
		header( 'Link: <' . esc_url_raw( get_permalink( $page ) ) . '>; rel="canonical"' );
		header( 'Cache-Control: no-cache' );
		header( 'ETag: "' . md5_file( $file ) . '"' );
		header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', (int) filemtime( $file ) ) . ' GMT' );
		header( 'X-Content-Type-Options: nosniff' );
		readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}

	/**
	 * The running header of the printed page, in the site language (the
	 * PDF's, upper case).
	 *
	 * @return string
	 */
	private static function print_header_css() {
		$text = function_exists( 'mb_strtoupper' ) ? mb_strtoupper( Regulation_Pdf::running(), 'UTF-8' ) : strtoupper( Regulation_Pdf::running() );
		return '@layer print { @page doc { @top-center { content: "' . str_replace( array( '\\', '"', '<' ), array( '\\\\', '\\"', '\\3c ' ), $text ) . '"; } } }' . "\n";
	}

	/**
	 * Stylesheets of assets/regulation/, joined, for a <style> element.
	 *
	 * @param string[] $files File names.
	 * @return string
	 */
	private static function styles( array $files ) {
		$css = '';
		foreach ( $files as $file ) {
			$path = AXELLCORE_ATELIER_PATH . 'assets/regulation/' . $file;
			$css .= file_exists( $path ) ? (string) file_get_contents( $path ) . "\n" : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}
		return str_replace( '</style', '<\/style', $css );
	}

	/**
	 * The editor of the regulation page shows the page as the page does: no
	 * classic layout styles (840px blocks, 28px margins).
	 */
	public static function start_editor() {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, to pick the editor's styles.
		$page    = self::page();
		if ( ! $page || $post_id !== $page->ID ) {
			return;
		}
		wp_deregister_style( 'wp-editor-classic-layout-styles' );
		wp_register_style( 'wp-editor-classic-layout-styles', false, array(), AXELLCORE_ATELIER_VERSION );
		add_filter( 'block_editor_settings_all', array( __CLASS__, 'editor_settings' ), 20, 2 );
		add_filter( 'wp_theme_json_data_theme', array( __CLASS__, 'editor_style_controls' ) );
		\WP_Theme_JSON_Resolver::clean_cached_data();
		// The width of headings and paragraphs (the cover's lines), only in
		// this editor: src/regulation/index.tsx adds the support.
		wp_add_inline_script( 'wp-blocks', 'window.axellRegulationEditor = true;' );
	}

	/**
	 * The style controls of the blocks' attributes the regulation uses (the
	 * callout's bar, background and italic; the cover's gradient and the
	 * width of its lines), which
	 * the classic theme leaves off: only in the regulation's editor.
	 *
	 * @param \WP_Theme_JSON_Data $theme_json Theme data.
	 * @return \WP_Theme_JSON_Data
	 */
	public static function editor_style_controls( $theme_json ) {
		return $theme_json->update_with(
			array(
				'version'  => 3,
				'settings' => array(
					'border'     => array(
						'color' => true,
						'style' => true,
						'width' => true,
					),
					'color'      => array(
						'custom'         => true,
						'customGradient' => true,
						'background'     => true,
						'text'           => true,
					),
					'typography' => array(
						'fontStyle' => true,
					),
					'dimensions' => array(
						'width' => true,
					),
				),
			)
		);
	}

	/**
	 * CSS without its cascade layers (the @layer blocks' rules kept, in
	 * order), for the editor: layered rules lose to any unlayered one, and
	 * the editor's own (block positions, layout margins in :where()) are
	 * unlayered; without layers, specificity decides and the page's rules win.
	 *
	 * @param string $css Stylesheet.
	 * @return string
	 */
	public static function unlayer( $css ) {
		$css = (string) preg_replace( '/@layer\s+[\w\s,.-]+;/', '', $css );
		$out = '';
		$pos = 0;
		while ( preg_match( '/@layer\s+[\w.-]+\s*\{/', $css, $m, PREG_OFFSET_CAPTURE, $pos ) ) {
			$start = $m[0][1];
			$open  = $start + strlen( $m[0][0] );
			$depth = 1;
			$i     = $open;
			$len   = strlen( $css );
			while ( $i < $len && $depth > 0 ) {
				if ( '{' === $css[ $i ] ) {
					++$depth;
				} elseif ( '}' === $css[ $i ] ) {
					--$depth;
				}
				++$i;
			}
			$out .= substr( $css, $pos, $start - $pos ) . substr( $css, $open, $i - 1 - $open );
			$pos  = $i;
		}
		return $out . substr( $css, $pos );
	}

	/**
	 * Editor settings of the regulation page: layout support (no group inner
	 * container, so the stylesheets' child selectors match) and, as the
	 * canvas styles, only the page's: the fonts, regulation.css and
	 * linear.css (the theme's and core's editor styles are not layered and
	 * would win over them).
	 *
	 * @param array<string,mixed>      $settings Editor settings.
	 * @param \WP_Block_Editor_Context $context  Editor context.
	 * @return array<string,mixed>
	 */
	public static function editor_settings( $settings, $context ) {
		$page = self::page();
		if ( ! $page || ! isset( $context->post ) || (int) $context->post->ID !== $page->ID ) {
			return $settings;
		}
		$settings['supportsLayout'] = true;
		$settings['styles']         = array(
			array(
				'css'            => self::font_faces_css() . self::unlayer( self::styles( array( 'regulation.css', 'linear.css' ) ) )
					// The canvas as the page's column (page.css).
					. '.editor-styles-wrapper{background:#fff;padding:2.5rem clamp(1.25rem,4vw,4rem) 4rem}'
					. '.editor-styles-wrapper .is-root-container{max-width:80rem;margin-inline:auto}',
				'__unstableType' => 'theme',
				'isGlobalStyles' => false,
			),
		);
		return $settings;
	}

	/**
	 * REST route the landing's dialog loads the article from.
	 */
	public function register_route() {
		register_rest_route(
			'axellcore-atelier/v1',
			'/regulation',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'callback'            => array( $this, 'rest_regulation' ),
			)
		);
	}

	/**
	 * The article, its version and URLs.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function rest_regulation() {
		$page = self::page();
		if ( ! $page || 'publish' !== $page->post_status ) {
			return new \WP_Error( 'axellcore_atelier_no_regulation', __( 'The regulation could not be loaded.', 'axellcore-atelier' ), array( 'status' => 404 ) );
		}
		$article  = self::article( $page );
		$response = new \WP_REST_Response(
			array(
				'html'    => self::linear_article( $article ),
				'version' => md5( $article ),
				'url'     => self::url(),
				'pdfUrl'  => self::pdf_url(),
			)
		);
		$response->header( 'Cache-Control', 'public, max-age=3600' );
		return $response;
	}

	/**
	 * Point regulation links at the page (its slug can change), opening in a
	 * new tab.
	 *
	 * @param string $html Rendered block.
	 * @return string
	 */
	public function link_to_page( $html ) {
		if ( false === strpos( $html, self::LINK_CLASS ) ) {
			return $html;
		}
		$url = self::url();
		if ( '' === $url ) {
			return $html;
		}
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag(
			array(
				'tag_name'   => 'A',
				'class_name' => self::LINK_CLASS,
			)
		) ) {
			$tags->set_attribute( 'href', $url );
			$tags->set_attribute( 'target', '_blank' );
			$tags->set_attribute( 'rel', 'noopener' );
		}
		return $tags->get_updated_html();
	}

	/**
	 * After a form holding a regulation link, the dialog that opens it (once
	 * per request, outside the form).
	 *
	 * @param string $html Rendered form.
	 * @return string
	 */
	public function append_dialog( $html ) {
		if ( $this->dialog_added || false === strpos( $html, self::LINK_CLASS ) || ! self::page() ) {
			return $html;
		}
		$this->dialog_added = true;
		return $html . render_block(
			array(
				'blockName'    => 'axell/regulation-dialog',
				'attrs'        => array(),
				'innerBlocks'  => array(),
				'innerHTML'    => '',
				'innerContent' => array(),
			)
		);
	}
}
