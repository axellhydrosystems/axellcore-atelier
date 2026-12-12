<?php
/**
 * Experiences: the prize draws and trips listed in the Atelier landing's
 * "Experiences" section. Each one is a post of a private post type, shown by a
 * core Query Loop (`core/query` with `core/post-template`) whose cards read
 * their text and image through the `axellcore-atelier/experience` block
 * bindings source (see Experience_Bindings).
 *
 * @package Axellcore_Atelier
 */

namespace Axellcore_Atelier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the experience post type and meta, orders its queries by the draw
 * date and purges the page cache when an experience changes.
 */
final class Experiences {

	const POST_TYPE = 'aa_experience';

	/**
	 * Namespace of the `core/query` block variation that lists the experiences.
	 */
	const QUERY_NAMESPACE = 'axellcore-atelier/experiences';

	/**
	 * Singleton instance.
	 *
	 * @var Experiences|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return Experiences
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private constructor — use instance().
	 */
	private function __construct() {}

	/**
	 * Put Experiences right after Members in the Atelier menu (the post type's
	 * item would otherwise come first, as core adds it before the page items).
	 */
	public static function order_menu() {
		global $submenu;
		if ( empty( $submenu[ Member::ADMIN_PAGE ] ) ) {
			return;
		}
		$items = $submenu[ Member::ADMIN_PAGE ];
		$slug  = 'edit.php?post_type=' . self::POST_TYPE;
		$mine  = null;
		foreach ( $items as $key => $item ) {
			if ( $slug === $item[2] ) {
				$mine = $item;
				unset( $items[ $key ] );
			}
		}
		if ( null === $mine ) {
			return;
		}
		$ordered = array();
		foreach ( $items as $item ) {
			$ordered[] = $item;
			if ( Member::ADMIN_PAGE === $item[2] ) {
				$ordered[] = $mine;
			}
		}
		$submenu[ Member::ADMIN_PAGE ] = $ordered; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Register hooks.
	 */
	public function register_hooks() {
		add_action( 'init', array( self::class, 'register' ) );
		add_action( 'admin_menu', array( self::class, 'order_menu' ), 99 );
		add_filter( 'query_loop_block_query_vars', array( self::class, 'query_loop_vars' ), 10, 2 );
		add_filter( 'rest_' . self::POST_TYPE . '_query', array( self::class, 'rest_query' ), 10, 2 );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueue_editor' ) );
		add_action( 'pre_get_posts', array( self::class, 'admin_order' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( self::class, 'column' ), 10, 2 );
		add_filter( 'manage_edit-' . self::POST_TYPE . '_sortable_columns', array( self::class, 'sortable_columns' ) );
		foreach ( array( 'save_post_' . self::POST_TYPE, 'trashed_post', 'untrashed_post', 'deleted_post' ) as $hook ) {
			add_action( $hook, array( self::class, 'purge_cache' ), 10, 1 );
		}
	}

	/**
	 * The editor script: the bindings source for the cards, the Query Loop
	 * variation and the experience's sidebar panel.
	 */
	public static function enqueue_editor() {
		$asset_file = AXELLCORE_ATELIER_PATH . 'build/experiences/editor.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			return;
		}
		$asset = require $asset_file; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_require -- Local build file, version and deps.
		wp_enqueue_script(
			'axellcore-atelier-experiences-editor',
			AXELLCORE_ATELIER_URL . 'build/experiences/editor.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
		wp_set_script_translations( 'axellcore-atelier-experiences-editor', 'axellcore-atelier' );
	}

	/**
	 * Register the post type and its meta.
	 */
	public static function register() {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'          => __( 'Experiences', 'axellcore-atelier' ),
					'singular_name' => __( 'Experience', 'axellcore-atelier' ),
					'add_new_item'  => __( 'Add new experience', 'axellcore-atelier' ),
					'edit_item'     => __( 'Edit experience', 'axellcore-atelier' ),
					'all_items'     => __( 'Experiences', 'axellcore-atelier' ),
				),
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => Member::ADMIN_PAGE,
				'show_in_rest'        => true,
				'rewrite'             => false,
				'has_archive'         => false,
				'supports'            => array( 'title', 'editor', 'thumbnail', 'custom-fields', 'revisions' ),
				'template'            => array(
					array(
						'core/paragraph',
						array(
							'placeholder' => __( 'Describe the experience.', 'axellcore-atelier' ),
						),
					),
				),
				'template_lock'       => 'all',
			)
		);

		foreach ( self::meta_fields() as $key => $field ) {
			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'default'           => '',
					'show_in_rest'      => true,
					'sanitize_callback' => $field['sanitize'],
					'auth_callback'     => static function ( $allowed, $meta_key, $post_id ) {
						return current_user_can( 'edit_post', (int) $post_id );
					},
				)
			);
		}
	}

	/**
	 * The meta fields: the draw date (Y-m-d), the city, the state code and the
	 * trip month (Y-m).
	 *
	 * @return array<string,array{sanitize:callable}>
	 */
	public static function meta_fields() {
		return array(
			'draw_date'  => array( 'sanitize' => array( self::class, 'sanitize_date' ) ),
			'city'       => array( 'sanitize' => 'sanitize_text_field' ),
			'state'      => array( 'sanitize' => array( self::class, 'sanitize_state' ) ),
			'trip_month' => array( 'sanitize' => array( self::class, 'sanitize_month' ) ),
		);
	}

	/**
	 * Keep a Y-m-d date, or nothing.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_date( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : '';
	}

	/**
	 * Keep a Y-m month, or nothing.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_month( $value ) {
		$value = is_string( $value ) ? trim( $value ) : '';
		return preg_match( '/^\d{4}-(0[1-9]|1[0-2])$/', $value ) ? $value : '';
	}

	/**
	 * Keep a two-letter state code in upper case, or nothing.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_state( $value ) {
		$value = is_string( $value ) ? strtoupper( trim( $value ) ) : '';
		return preg_match( '/^[A-Z]{2}$/', $value ) ? $value : '';
	}

	/**
	 * The query arguments that order experiences by draw date (ascending), then
	 * by menu order and title. Experiences without a date still show, last.
	 *
	 * @param array<string,mixed> $args Query arguments.
	 * @return array<string,mixed>
	 */
	public static function ordered_args( array $args ) {
		$args['post_type']      = self::POST_TYPE;
		$args['posts_per_page'] = 100;
		$args['no_found_rows']  = true;
		// A handful of posts, ordered by one meta key: no performance concern.
		$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'relation' => 'OR',
			'draw'     => array(
				'key'     => 'draw_date',
				'compare' => 'EXISTS',
				'type'    => 'DATE',
			),
			array(
				'key'     => 'draw_date',
				'compare' => 'NOT EXISTS',
			),
		);
		$args['orderby']    = array(
			'draw'       => 'ASC',
			'menu_order' => 'ASC',
			'title'      => 'ASC',
		);
		unset( $args['order'] );
		return $args;
	}

	/**
	 * Force the post type and the draw-date order on the Query Loop that lists
	 * the experiences (the post type is not public, so the block would fall
	 * back to posts).
	 *
	 * @param array<string,mixed> $query Query arguments built by the block.
	 * @param \WP_Block           $block The query block.
	 * @return array<string,mixed>
	 */
	public static function query_loop_vars( $query, $block ) {
		$context = isset( $block->context['query'] ) && is_array( $block->context['query'] ) ? $block->context['query'] : array();
		if ( ( $context['postType'] ?? '' ) !== self::POST_TYPE ) {
			return $query;
		}
		return self::ordered_args( (array) $query );
	}

	/**
	 * Same order in the editor's preview (REST), unless another order is asked.
	 *
	 * @param array<string,mixed> $args    Query arguments.
	 * @param \WP_REST_Request    $request Request.
	 * @return array<string,mixed>
	 */
	public static function rest_query( $args, $request ) {
		if ( 'date' !== $request->get_param( 'orderby' ) ) {
			return $args;
		}
		$ordered = self::ordered_args( (array) $args );
		unset( $ordered['posts_per_page'], $ordered['no_found_rows'] );
		return $ordered;
	}

	/**
	 * Order the admin list by draw date unless another column is chosen.
	 *
	 * @param \WP_Query $query The query.
	 */
	public static function admin_order( $query ) {
		if ( ! is_admin() || ! $query->is_main_query() || self::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}
		$orderby = $query->get( 'orderby' );
		if ( '' === $orderby || 'draw_date' === $orderby ) {
			$query->set( 'meta_key', 'draw_date' );
			$query->set( 'orderby', 'meta_value' );
			if ( '' === $query->get( 'order' ) ) {
				$query->set( 'order', 'ASC' );
			}
		}
	}

	/**
	 * Admin list columns: the draw date after the title.
	 *
	 * @param array<string,string> $columns Columns.
	 * @return array<string,string>
	 */
	public static function columns( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['draw_date'] = __( 'Draw date', 'axellcore-atelier' );
			}
		}
		return $out;
	}

	/**
	 * Admin list column content.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Post ID.
	 */
	public static function column( $column, $post_id ) {
		if ( 'draw_date' !== $column ) {
			return;
		}
		$date = (string) get_post_meta( $post_id, 'draw_date', true );
		echo esc_html( $date ? mysql2date( get_option( 'date_format' ), $date ) : '—' );
	}

	/**
	 * The draw date column sorts.
	 *
	 * @param array<string,string> $columns Sortable columns.
	 * @return array<string,string|array<int,string|bool>>
	 */
	public static function sortable_columns( $columns ) {
		$columns['draw_date'] = 'draw_date';
		return $columns;
	}

	/**
	 * Purge the page cache when an experience is saved, trashed, restored or
	 * deleted (the landing shows them).
	 *
	 * @param int $post_id Post ID.
	 */
	public static function purge_cache( $post_id ) {
		if ( self::POST_TYPE === get_post_type( (int) $post_id ) ) {
			Cache::purge();
		}
	}
}
