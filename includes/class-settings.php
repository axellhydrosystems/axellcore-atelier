<?php
/**
 * Atelier → Settings: the plugin's options, in one option array, on tabs as
 * WooCommerce's settings (General, Members, E-mails; the e-mails listed and
 * one section per e-mail).
 *
 * @package Axellcore_Atelier
 */

namespace Axellcore_Atelier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Settings page (Settings API) and access to the stored values.
 */
final class Settings {

	/**
	 * Option name.
	 */
	const OPTION = 'axellcore_atelier_settings';

	/**
	 * Admin page slug.
	 */
	const PAGE = 'aa-settings';

	/**
	 * Settings group.
	 */
	const GROUP = 'axellcore_atelier_settings';

	/**
	 * Defaults: the plugin's behavior before each setting existed.
	 *
	 * @var array<string,mixed>
	 */
	const DEFAULTS = array(
		// New members wait for approval (role member_pending).
		'pending_on_create'           => true,
		// Approved members log in and reset their password (pending never).
		'members_can_log_in'          => false,
		// The Atelier page; 0 = none.
		'page_id'                     => 0,
		// reCAPTCHA on the forms (Recaptcha): on (it works once the keys are
		// filled), v3, never on a local address.
		'recaptcha_enabled'           => true,
		'recaptcha_version'           => 'v3',
		'recaptcha_skip_local'        => true,
		// Google's address suggestions (Places): on (it works once the key is filled).
		'places_enabled'              => true,
		// The regulation's {date} and {date_long} formats; empty = their
		// default (Regulation_Fields::default_date_format()).
		'regulation_date_format'      => '',
		'regulation_date_long_format' => '',
	);

	/**
	 * Tabs: slug => settings sections page (the Settings API page id).
	 */
	const TABS = array( 'general', 'members', 'emails', 'integrations' );

	/**
	 * The keys of the Integrations tab (text fields): reCAPTCHA's and the
	 * Google Maps Platform's.
	 */
	const INTEGRATION_KEYS = array( 'recaptcha_site_key', 'recaptcha_secret_key', 'recaptcha_v3_site_key', 'recaptcha_v3_secret_key', 'places_api_key' );

	/**
	 * The admin-post action of "Create Atelier page".
	 */
	const CREATE_ACTION = 'axellcore_atelier_create_page';

	/**
	 * The admin-post action of "Create regulation page".
	 */
	const CREATE_REGULATION_ACTION = 'axellcore_atelier_create_regulation_page';

	/**
	 * The admin-post action of "Recreate header and footer".
	 */
	const RECREATE_PARTS_ACTION = 'axellcore_atelier_recreate_parts';

	/**
	 * Singleton instance.
	 *
	 * @var Settings|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance.
	 *
	 * @return Settings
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
	 * Register hooks.
	 */
	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'register_page' ), 30 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_' . self::CREATE_ACTION, array( $this, 'handle_create_page' ) );
		add_action( 'admin_post_' . self::CREATE_REGULATION_ACTION, array( $this, 'handle_create_regulation_page' ) );
		add_action( 'admin_post_' . self::RECREATE_PARTS_ACTION, array( $this, 'handle_recreate_parts' ) );
		add_filter( 'display_post_states', array( $this, 'post_state' ), 10, 2 );
	}

	/**
	 * "— Atelier Page" after the Atelier page's title in the pages list, as
	 * WordPress marks the front page.
	 *
	 * @param array<string,string> $states Post states.
	 * @param \WP_Post|mixed       $post   Post.
	 * @return array<string,string>
	 */
	public function post_state( $states, $post ) {
		if ( self::is_page( $post ) ) {
			$states['axellcore_atelier_page'] = __( 'Atelier Page', 'axellcore-atelier' );
		}
		return $states;
	}

	/**
	 * The Atelier page: the one chosen in Atelier > Settings, or null when
	 * none is (the setting may be empty: then no page is the Atelier page,
	 * nothing is guessed from slugs or IDs). Its slug can change; everything
	 * that needs the page asks here.
	 *
	 * @return \WP_Post|null
	 */
	public static function page() {
		$page_id = absint( self::get( 'page_id' ) );
		// Not get_post( 0 ): that returns the global post, any page being viewed.
		$page = $page_id ? get_post( $page_id ) : null;
		if ( $page instanceof \WP_Post && 'page' === $page->post_type && 'trash' !== $page->post_status ) {
			return $page;
		}
		return null;
	}

	/**
	 * Whether the Atelier page was never set (activation then creates one).
	 * An empty choice saved later counts as set.
	 *
	 * @return bool
	 */
	public static function never_configured() {
		$values = get_option( self::OPTION, false );
		return ! is_array( $values ) || ! array_key_exists( 'page_id', $values );
	}

	/**
	 * Whether a post is the Atelier page.
	 *
	 * @param \WP_Post|int|null $post Post or ID.
	 * @return bool
	 */
	public static function is_page( $post ) {
		$post = $post ? get_post( $post ) : null;
		$page = self::page();
		return $post instanceof \WP_Post && $page && $post->ID === $page->ID;
	}

	/**
	 * Make a page the Atelier page.
	 *
	 * @param int $page_id Page ID.
	 */
	public static function set_page_id( $page_id ) {
		$values            = get_option( self::OPTION, array() );
		$values            = is_array( $values ) ? $values : array();
		$values['page_id'] = absint( $page_id );
		update_option( self::OPTION, $values );
	}

	/**
	 * One setting's value, or its default.
	 *
	 * @param string $key Setting key (see DEFAULTS).
	 * @return mixed
	 */
	public static function get( $key ) {
		$values = get_option( self::OPTION, array() );
		$values = is_array( $values ) ? $values : array();
		return array_key_exists( $key, $values ) ? $values[ $key ] : ( self::DEFAULTS[ $key ] ?? null );
	}

	/**
	 * Atelier → Settings, after Members and Export.
	 */
	public function register_page() {
		add_submenu_page(
			Member::ADMIN_PAGE,
			__( 'Atelier settings', 'axellcore-atelier' ),
			__( 'Settings', 'axellcore-atelier' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' )
		);
	}

	/**
	 * The option, its section and fields.
	 */
	public function register_settings() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => self::DEFAULTS,
			)
		);

		add_settings_section( 'atelier', __( 'Atelier', 'axellcore-atelier' ), '__return_false', self::PAGE . '-general' );

		add_settings_field(
			'email_atelier_name',
			__( 'Atelier name', 'axellcore-atelier' ),
			array( $this, 'render_atelier_name' ),
			self::PAGE . '-general',
			'atelier',
			array( 'label_for' => self::OPTION . '-email_atelier_name' )
		);

		add_settings_field(
			'email_tagline',
			__( 'Description', 'axellcore-atelier' ),
			array( $this, 'render_tagline' ),
			self::PAGE . '-general',
			'atelier',
			array( 'label_for' => self::OPTION . '-email_tagline' )
		);

		add_settings_section( 'page', __( 'Page', 'axellcore-atelier' ), '__return_false', self::PAGE . '-general' );

		add_settings_field(
			'page_id',
			__( 'Atelier page', 'axellcore-atelier' ),
			array( $this, 'render_page_id' ),
			self::PAGE . '-general',
			'page',
			array( 'label_for' => self::OPTION . '-page_id' )
		);

		add_settings_field(
			'regulation_page_id',
			__( 'Regulation page', 'axellcore-atelier' ),
			array( $this, 'render_regulation_page_id' ),
			self::PAGE . '-general',
			'page',
			array( 'label_for' => self::OPTION . '-regulation_page_id' )
		);

		add_settings_field(
			'regulation_date_format',
			__( 'Regulation date format', 'axellcore-atelier' ),
			array( $this, 'render_regulation_date_format' ),
			self::PAGE . '-general',
			'page',
			array(
				'label_for' => self::OPTION . '-regulation_date_format',
				'key'       => 'regulation_date_format',
				'slug'      => 'date',
			)
		);

		add_settings_field(
			'regulation_date_long_format',
			__( 'Regulation long date format', 'axellcore-atelier' ),
			array( $this, 'render_regulation_date_format' ),
			self::PAGE . '-general',
			'page',
			array(
				'label_for' => self::OPTION . '-regulation_date_long_format',
				'key'       => 'regulation_date_long_format',
				'slug'      => 'date_long',
			)
		);

		add_settings_section( 'members', __( 'Members', 'axellcore-atelier' ), '__return_false', self::PAGE . '-members' );

		add_settings_field(
			'pending_on_create',
			__( 'New members', 'axellcore-atelier' ),
			array( $this, 'render_pending_on_create' ),
			self::PAGE . '-members',
			'members',
			array( 'label_for' => self::OPTION . '-pending_on_create' )
		);

		add_settings_field(
			'members_can_log_in',
			__( 'Dashboard access', 'axellcore-atelier' ),
			array( $this, 'render_members_can_log_in' ),
			self::PAGE . '-members',
			'members',
			array( 'label_for' => self::OPTION . '-members_can_log_in' )
		);

		$this->register_recaptcha_settings();
		$this->register_places_settings();
	}

	/**
	 * Integrations tab: Google Maps Platform (address suggestions), as
	 * Elementor's "Google Maps Embed API": an intro with a link, the key.
	 */
	private function register_places_settings() {
		$page = self::PAGE . '-integrations';

		add_settings_section(
			'places',
			__( 'Google Maps Platform', 'axellcore-atelier' ),
			static function () {
				printf(
					'<p>%s</p>',
					sprintf(
						/* translators: 1: Link opening tag, 2: Link closing tag. */
						esc_html__( 'Google Maps Platform suggests addresses while the street is typed (Places API New) and fills in the address fields. For more details, visit Google Maps\' %1$sUsing API Keys%2$s page.', 'axellcore-atelier' ),
						'<a href="https://developers.google.com/maps/documentation/places/web-service/get-api-key" target="_blank" rel="noopener noreferrer">',
						'</a>'
					)
				);
			},
			$page
		);
		add_settings_field( 'places_enabled', __( 'Address autocomplete', 'axellcore-atelier' ), array( $this, 'render_places_enabled' ), $page, 'places', array( 'label_for' => self::OPTION . '-places_enabled' ) );
		add_settings_field( 'places_api_key', __( 'API key', 'axellcore-atelier' ), array( $this, 'render_key' ), $page, 'places', array( 'label_for' => self::OPTION . '-places_api_key' ) );
		add_settings_field( 'places_cache', __( 'Cache', 'axellcore-atelier' ), array( $this, 'render_places_cache' ), $page, 'places' );
	}

	/**
	 * Integrations tab: reCAPTCHA on the forms (on, version, local
	 * addresses), then each version's keys, as Elementor's Integrations.
	 */
	private function register_recaptcha_settings() {
		$page = self::PAGE . '-integrations';

		add_settings_section( 'recaptcha', __( 'reCAPTCHA on the forms', 'axellcore-atelier' ), '__return_false', $page );
		add_settings_field( 'recaptcha_enabled', __( 'Protection', 'axellcore-atelier' ), array( $this, 'render_recaptcha_enabled' ), $page, 'recaptcha', array( 'label_for' => self::OPTION . '-recaptcha_enabled' ) );
		add_settings_field( 'recaptcha_version', __( 'Version', 'axellcore-atelier' ), array( $this, 'render_recaptcha_version' ), $page, 'recaptcha', array( 'label_for' => self::OPTION . '-recaptcha_version' ) );
		add_settings_field( 'recaptcha_skip_local', __( 'Local sites', 'axellcore-atelier' ), array( $this, 'render_recaptcha_skip_local' ), $page, 'recaptcha', array( 'label_for' => self::OPTION . '-recaptcha_skip_local' ) );

		// Each version's intro, its name linked to Google's page (as Elementor's).
		$intro = static function ( $text, $url ) {
			return static function () use ( $text, $url ) {
				printf(
					'<p>%s</p>',
					sprintf(
						esc_html( $text ),
						'<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">',
						'</a>'
					)
				);
			};
		};

		add_settings_section(
			'recaptcha_v2',
			__( 'reCAPTCHA v2', 'axellcore-atelier' ),
			/* translators: 1: Link opening tag, 2: Link closing tag. */
			$intro( __( '%1$sreCAPTCHA v2%2$s is a free service by Google that protects your website from spam and abuse. It does this while letting your valid users pass through with ease.', 'axellcore-atelier' ), 'https://www.google.com/recaptcha/' ),
			$page
		);
		add_settings_section(
			'recaptcha_v3',
			__( 'reCAPTCHA v3', 'axellcore-atelier' ),
			/* translators: 1: Link opening tag, 2: Link closing tag. */
			$intro( __( '%1$sreCAPTCHA v3%2$s is a free service by Google that protects your website from spam and abuse. It does this while letting your valid users pass through with ease.', 'axellcore-atelier' ), 'https://www.google.com/recaptcha/intro/v3.html' ),
			$page
		);

		$prefixes = array(
			'v2' => 'recaptcha_',
			'v3' => 'recaptcha_v3_',
		);
		foreach ( $prefixes as $version => $prefix ) {
			add_settings_field( $prefix . 'site_key', __( 'Site key', 'axellcore-atelier' ), array( $this, 'render_key' ), $page, 'recaptcha_' . $version, array( 'label_for' => self::OPTION . '-' . $prefix . 'site_key' ) );
			add_settings_field( $prefix . 'secret_key', __( 'Secret key', 'axellcore-atelier' ), array( $this, 'render_key' ), $page, 'recaptcha_' . $version, array( 'label_for' => self::OPTION . '-' . $prefix . 'secret_key' ) );
		}
		add_settings_field( 'recaptcha_v3_threshold', __( 'Score threshold', 'axellcore-atelier' ), array( $this, 'render_recaptcha_threshold' ), $page, 'recaptcha_v3', array( 'label_for' => self::OPTION . '-recaptcha_v3_threshold' ) );
	}

	/**
	 * The fields sent, over the values saved: each tab sends only its own
	 * fields, so saving one never resets another. An e-mail's subject,
	 * heading or text equal to its default in the site's language is not
	 * stored (empty), so it follows the translation.
	 *
	 * @param mixed $input Submitted value.
	 * @return array<string,mixed>
	 */
	public function sanitize( $input ) {
		$input  = is_array( $input ) ? $input : array();
		$values = get_option( self::OPTION, array() );
		$values = is_array( $values ) ? $values : array();
		foreach ( array( 'pending_on_create', 'members_can_log_in', 'recaptcha_enabled', 'recaptcha_skip_local', 'places_enabled' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$values[ $key ] = ! empty( $input[ $key ] );
			}
		}
		if ( array_key_exists( 'recaptcha_version', $input ) ) {
			$values['recaptcha_version'] = 'v2' === $input['recaptcha_version'] ? 'v2' : 'v3';
		}
		foreach ( self::INTEGRATION_KEYS as $key ) {
			if ( array_key_exists( $key, $input ) && is_scalar( $input[ $key ] ) ) {
				$values[ $key ] = sanitize_text_field( (string) $input[ $key ] );
			}
		}
		// The v3 score: 0 to 1, only when filled (empty: Recaptcha::THRESHOLD).
		if ( array_key_exists( 'recaptcha_v3_threshold', $input ) && is_scalar( $input['recaptcha_v3_threshold'] ) ) {
			$score                            = str_replace( ',', '.', trim( (string) $input['recaptcha_v3_threshold'] ) );
			$values['recaptcha_v3_threshold'] = is_numeric( $score ) ? max( 0.0, min( 1.0, round( (float) $score, 2 ) ) ) : '';
		}
		if ( array_key_exists( 'page_id', $input ) ) {
			$page_id           = absint( $input['page_id'] );
			$values['page_id'] = $page_id && 'page' === get_post_type( $page_id ) ? $page_id : 0;
		}
		// Date formats as WordPress sanitizes its own (empty: the site's).
		foreach ( array( 'regulation_date_format', 'regulation_date_long_format' ) as $key ) {
			if ( array_key_exists( $key, $input ) && is_scalar( $input[ $key ] ) ) {
				$values[ $key ] = trim( (string) sanitize_option( 'date_format', (string) $input[ $key ] ) );
			}
		}
		// Not stored here: the regulation page is the page with its meta.
		if ( array_key_exists( 'regulation_page_id', $input ) && is_scalar( $input['regulation_page_id'] ) ) {
			Regulation::set_page( absint( $input['regulation_page_id'] ) );
		}
		foreach ( array_keys( Notifications::EMAILS ) as $email ) {
			$key = Notifications::setting( $email, 'enabled' );
			if ( array_key_exists( $key, $input ) ) {
				$values[ $key ] = ! empty( $input[ $key ] );
			}
			foreach ( Notifications::FIELDS as $field ) {
				$key = Notifications::setting( $email, $field );
				if ( ! array_key_exists( $key, $input ) || ! is_scalar( $input[ $key ] ) ) {
					continue;
				}
				$value          = self::clean_text( (string) $input[ $key ], 'body' === $field );
				$values[ $key ] = self::clean_text( Notifications::site_default( $email, $field ), 'body' === $field ) === $value ? '' : $value;
			}
		}
		$key = Notifications::setting( 'team_new', 'to' );
		if ( array_key_exists( $key, $input ) && is_scalar( $input[ $key ] ) ) {
			$values[ $key ] = self::clean_recipients( (string) $input[ $key ] );
		}
		// The e-mails' header: none (the brand in text), the site's logo or one chosen.
		// The default (the bundled logo, as a custom image) is not stored.
		if ( array_key_exists( 'email_logo', $input ) ) {
			$choice               = in_array( $input['email_logo'], array( 'none', 'site', 'custom' ), true ) ? $input['email_logo'] : 'custom';
			$values['email_logo'] = 'custom' === $choice ? '' : $choice;
		}
		if ( array_key_exists( 'email_logo_id', $input ) ) {
			$id                      = absint( $input['email_logo_id'] );
			$id                      = $id && wp_attachment_is_image( $id ) ? $id : 0;
			$values['email_logo_id'] = Notifications::default_logo_id() === $id ? 0 : $id;
		}
		// The logo's width: only when filled (empty: the default, 140px).
		if ( array_key_exists( 'email_logo_width', $input ) && is_scalar( $input['email_logo_width'] ) ) {
			$width                      = absint( $input['email_logo_width'] );
			$values['email_logo_width'] = $width ? max( Notifications::LOGO_WIDTH_MIN, min( Notifications::LOGO_WIDTH_MAX, $width ) ) : '';
		}
		foreach ( array( 'atelier_name', 'tagline' ) as $field ) {
			$key = 'email_' . $field;
			if ( array_key_exists( $key, $input ) && is_scalar( $input[ $key ] ) ) {
				$value          = self::clean_text( (string) $input[ $key ], false );
				$values[ $key ] = self::clean_text( Notifications::site_brand_default( $field ), false ) === $value ? '' : $value;
			}
		}
		return $values;
	}

	/**
	 * A text field as stored: one line, or several (line breaks as \n), no
	 * spaces at the ends.
	 *
	 * @param string $value     Text.
	 * @param bool   $multiline Several lines (textarea).
	 * @return string
	 */
	private static function clean_text( $value, $multiline ) {
		$value = str_replace( array( "\r\n", "\r" ), "\n", $value );
		return trim( $multiline ? sanitize_textarea_field( $value ) : sanitize_text_field( $value ) );
	}

	/**
	 * The team's recipients: valid e-mails, comma-separated; the invalid ones
	 * are dropped and named in a notice.
	 *
	 * @param string $value Typed list.
	 * @return string
	 */
	private static function clean_recipients( $value ) {
		$valid   = array();
		$invalid = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', $value ) ) ) as $email ) {
			if ( is_email( $email ) ) {
				$valid[] = sanitize_email( $email );
			} else {
				$invalid[] = $email;
			}
		}
		if ( $invalid && function_exists( 'add_settings_error' ) ) {
			/* translators: %s: the invalid e-mail addresses. */
			add_settings_error( self::OPTION, 'invalid-recipients', sprintf( __( 'Left out, not valid e-mail addresses: %s', 'axellcore-atelier' ), implode( ', ', $invalid ) ) );
		}
		return implode( ', ', array_unique( $valid ) );
	}

	/**
	 * Select of pages, with links to edit and view the chosen one.
	 */
	public function render_page_id() {
		$page = self::page();
		wp_dropdown_pages(
			array(
				'name'              => esc_attr( self::OPTION ) . '[page_id]',
				'id'                => esc_attr( self::OPTION ) . '-page_id',
				'selected'          => $page ? (int) $page->ID : 0,
				'show_option_none'  => esc_html__( '— Select —', 'axellcore-atelier' ),
				'option_none_value' => '0',
				'post_status'       => array( 'publish', 'draft', 'private' ),
			)
		);
		if ( $page ) {
			printf(
				' <a href="%1$s">%2$s</a> | <a href="%3$s">%4$s</a>',
				esc_url( (string) get_edit_post_link( $page ) ),
				esc_html__( 'Edit', 'axellcore-atelier' ),
				esc_url( (string) get_permalink( $page ) ),
				esc_html__( 'View', 'axellcore-atelier' )
			);
		}
		printf(
			'<p class="description">%s</p>',
			esc_html__( 'The page of the Atelier landing: its slug can change. With a block theme, use the Atelier Axell template on it. Empty, no page is the Atelier page.', 'axellcore-atelier' )
		);
	}

	/**
	 * The regulation page: the page with the regulation's meta.
	 */
	public function render_regulation_page_id() {
		$page = Regulation::page();
		wp_dropdown_pages(
			array(
				'name'              => esc_attr( self::OPTION ) . '[regulation_page_id]',
				'id'                => esc_attr( self::OPTION ) . '-regulation_page_id',
				'selected'          => $page ? (int) $page->ID : 0,
				'show_option_none'  => esc_html__( '— Select —', 'axellcore-atelier' ),
				'option_none_value' => '0',
				'post_status'       => array( 'publish', 'draft', 'private' ),
			)
		);
		if ( $page ) {
			printf(
				' <a href="%1$s">%2$s</a> | <a href="%3$s">%4$s</a> | <a href="%5$s">%6$s</a>',
				esc_url( (string) get_edit_post_link( $page ) ),
				esc_html__( 'Edit', 'axellcore-atelier' ),
				esc_url( (string) get_permalink( $page ) ),
				esc_html__( 'View', 'axellcore-atelier' ),
				esc_url( Regulation::pdf_url() ),
				esc_html__( 'PDF', 'axellcore-atelier' )
			);
		}
		printf(
			'<p class="description">%s</p>',
			esc_html__( 'The page of the Atelier Axell regulation: its blocks are the text of the page, the dialog, the PDF and the Markdown. Empty, there is no regulation.', 'axellcore-atelier' )
		);
	}

	/**
	 * A date format of the regulation: empty by default, the site's format
	 * (Settings › General) as the placeholder and in use; a preview of the
	 * regulation's date in the format in use.
	 *
	 * @param array<string,string> $args Field arguments: key, slug.
	 */
	public function render_regulation_date_format( $args ) {
		$key = $args['key'];
		// The date of the regulation block on its page, else the default.
		$date = (string) Regulation_Fields::defaults()['date'];
		$page = Regulation::page();
		foreach ( $page ? parse_blocks( $page->post_content ) : array() as $block ) {
			if ( Regulation_Markup::BLOCK === $block['blockName'] && ! empty( $block['attrs']['date'] ) && is_string( $block['attrs']['date'] ) ) {
				$date = $block['attrs']['date'];
			}
		}
		$time = strtotime( $date . ' 12:00:00 UTC' );
		printf(
			'<input type="text" class="regular-text code" id="%1$s-%2$s" name="%1$s[%2$s]" value="%3$s" placeholder="%4$s">',
			esc_attr( self::OPTION ),
			esc_attr( $key ),
			esc_attr( (string) self::get( $key ) ),
			esc_attr( Regulation_Fields::default_date_format( $args['slug'] ) )
		);
		if ( false !== $time ) {
			printf(
				' <span class="description">%s</span>',
				/* translators: %s: the regulation's date in the format in use. */
				esc_html( sprintf( __( 'Preview: %s', 'axellcore-atelier' ), (string) wp_date( Regulation_Fields::date_format( $args['slug'] ), $time, new \DateTimeZone( 'UTC' ) ) ) )
			);
		}
		printf(
			'<p class="description">%1$s <a href="%2$s">%3$s</a></p>',
			'date_long' === $args['slug']
				/* translators: %s: the placeholder, {date_long}. */
				? esc_html( sprintf( __( 'The format of the regulation\'s %s placeholder. Empty, the site\'s date format (Settings › General).', 'axellcore-atelier' ), '{' . Regulation_Fields::slugs()[ $args['slug'] ] . '}' ) )
				/* translators: %s: the placeholder, {date}. */
				: esc_html( sprintf( __( 'The format of the regulation\'s %s placeholder, a short numeric date. Empty, the format shown here.', 'axellcore-atelier' ), '{' . Regulation_Fields::slugs()[ $args['slug'] ] . '}' ) ),
			esc_url( __( 'https://wordpress.org/documentation/article/customize-date-and-time-format/', 'axellcore-atelier' ) ),
			esc_html__( 'Documentation on date and time formatting.', 'axellcore-atelier' )
		);
	}

	/**
	 * Text: the Atelier's name (Notifications::atelier_name()), stored only
	 * when it differs from the default in the site's language.
	 */
	public function render_atelier_name() {
		printf(
			'<input type="text" class="regular-text" id="%1$s-email_atelier_name" name="%1$s[email_atelier_name]" value="%2$s"><p class="description">%3$s</p>',
			esc_attr( self::OPTION ),
			esc_attr( Notifications::atelier_name() ),
			/* translators: %s: the placeholder, {atelier_name}. */
			esc_html( sprintf( __( 'Used by the e-mails\' %s placeholder and as their header\'s brand in text.', 'axellcore-atelier' ), '{atelier_name}' ) )
		);
	}

	/**
	 * Text: the description below the Atelier's name in the e-mails' header.
	 */
	public function render_tagline() {
		$saved = (string) self::get( 'email_tagline' );
		printf(
			'<input type="text" class="regular-text" id="%1$s-email_tagline" name="%1$s[email_tagline]" value="%2$s"><p class="description">%3$s</p>',
			esc_attr( self::OPTION ),
			esc_attr( '' !== $saved ? $saved : Notifications::site_brand_default( 'tagline' ) ),
			esc_html__( 'Below the name in the e-mails\' header, when it has no logo.', 'axellcore-atelier' )
		);
	}

	/**
	 * Checkbox: new members start as pending.
	 */
	public function render_pending_on_create() {
		printf(
			'<input type="hidden" name="%1$s[pending_on_create]" value="0"><label><input type="checkbox" id="%1$s-pending_on_create" name="%1$s[pending_on_create]" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_attr( self::OPTION ),
			checked( (bool) self::get( 'pending_on_create' ), true, false ),
			esc_html__( 'Create new members as pending', 'axellcore-atelier' ),
			esc_html__( 'When on, an application creates a pending member who waits for approval. When off, it creates the member already approved.', 'axellcore-atelier' )
		);
	}

	/**
	 * Checkbox: approved members can log in (Member::can_access()).
	 */
	public function render_members_can_log_in() {
		printf(
			'<input type="hidden" name="%1$s[members_can_log_in]" value="0"><label><input type="checkbox" id="%1$s-members_can_log_in" name="%1$s[members_can_log_in]" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_attr( self::OPTION ),
			checked( (bool) self::get( 'members_can_log_in' ), true, false ),
			esc_html__( 'Allow members to log in', 'axellcore-atelier' ),
			esc_html__( 'Approved members can log in and reset their password. Pending members never can.', 'axellcore-atelier' )
		);
	}

	/**
	 * Checkbox: reCAPTCHA on the forms.
	 */
	public function render_recaptcha_enabled() {
		printf(
			'<input type="hidden" name="%1$s[recaptcha_enabled]" value="0"><label><input type="checkbox" id="%1$s-recaptcha_enabled" name="%1$s[recaptcha_enabled]" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_attr( self::OPTION ),
			checked( (bool) self::get( 'recaptcha_enabled' ), true, false ),
			esc_html__( 'Enable reCAPTCHA on the forms', 'axellcore-atelier' ),
			esc_html__( 'A submission is only accepted after Google confirms it, with the keys of the version chosen below.', 'axellcore-atelier' )
		);
	}

	/**
	 * Select: reCAPTCHA v3 (default) or v2.
	 */
	public function render_recaptcha_version() {
		$current = 'v2' === self::get( 'recaptcha_version' ) ? 'v2' : 'v3';
		$options = array(
			'v3' => __( 'reCAPTCHA v3 (invisible, a score)', 'axellcore-atelier' ),
			'v2' => __( 'reCAPTCHA v2 ("I\'m not a robot" box)', 'axellcore-atelier' ),
		);
		printf( '<select id="%1$s-recaptcha_version" name="%1$s[recaptcha_version]">', esc_attr( self::OPTION ) );
		foreach ( $options as $value => $label ) {
			printf( '<option value="%1$s"%2$s>%3$s</option>', esc_attr( $value ), selected( $current, $value, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	/**
	 * Checkbox: no reCAPTCHA on a local site (Recaptcha::is_local()).
	 */
	public function render_recaptcha_skip_local() {
		printf(
			'<input type="hidden" name="%1$s[recaptcha_skip_local]" value="0"><label><input type="checkbox" id="%1$s-recaptcha_skip_local" name="%1$s[recaptcha_skip_local]" value="1"%2$s> %3$s</label><p class="description">%4$s</p>',
			esc_attr( self::OPTION ),
			checked( (bool) self::get( 'recaptcha_skip_local' ), true, false ),
			esc_html__( 'Disable on local sites', 'axellcore-atelier' ),
			esc_html__( 'Addresses on localhost, 127.0.0.1, .local and .test, and sites with the "local" environment type.', 'axellcore-atelier' )
		);
	}

	/**
	 * Checkbox: Google's address suggestions on the forms and the profile.
	 */
	public function render_places_enabled() {
		printf(
			'<input type="hidden" name="%1$s[places_enabled]" value="0"><label><input type="checkbox" id="%1$s-places_enabled" name="%1$s[places_enabled]" value="1"%2$s> %3$s</label><p class="description">%4$s</p><p class="description">%5$s</p>',
			esc_attr( self::OPTION ),
			checked( (bool) self::get( 'places_enabled' ), true, false ),
			esc_html__( 'Suggest Google addresses while the street is typed', 'axellcore-atelier' ),
			esc_html__( 'On the application form and on the user profile. Choosing an address fills in street, number, neighborhood, state, city and CEP. Needs the API key below, with the Places API (New) enabled.', 'axellcore-atelier' ),
			sprintf(
				/* translators: 1: Link opening tag, 2: Link closing tag. */
				esc_html__( 'Costs: the Google Cloud project needs a billing account with a payment method. Google charges for the suggestions and the addresses looked up beyond the free monthly limit, at the prices on %1$sPlaces API usage and billing%2$s. Set quotas and budget alerts in Google Cloud to cap the cost.', 'axellcore-atelier' ),
				'<a href="https://developers.google.com/maps/documentation/places/web-service/usage-and-billing" target="_blank" rel="noopener noreferrer">',
				'</a>'
			)
		);
	}

	/**
	 * The address cache: how many answers it holds and "Clear address cache"
	 * (a link to admin-post: the settings form cannot hold another form).
	 */
	public function render_places_cache() {
		$cleared = isset( $_GET['aa-places-cleared'] ) ? absint( $_GET['aa-places-cleared'] ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only shows the result.
		if ( null !== $cleared ) {
			printf(
				'<div class="notice notice-success inline"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %d: number of cached answers deleted. */
						_n( '%d cached answer deleted.', '%d cached answers deleted.', $cleared, 'axellcore-atelier' ),
						$cleared
					)
				)
			);
		}
		$count = Places::cache_count();
		printf(
			'<p><a class="button" href="%1$s">%2$s</a></p><p class="description">%3$s</p>',
			esc_url( Places::clear_cache_url() ),
			esc_html__( 'Clear address cache', 'axellcore-atelier' ),
			esc_html(
				sprintf(
					/* translators: %d: number of cached answers. */
					_n( '%d answer cached.', '%d answers cached.', $count, 'axellcore-atelier' ),
					$count
				) . ' ' . __( 'Suggestions and addresses already asked are kept for a day, so the same search is not charged again. They expire on their own.', 'axellcore-atelier' )
			)
		);
	}

	/**
	 * Text field: an integration key (its setting from the field's label_for).
	 *
	 * @param array $args Field arguments.
	 */
	public function render_key( $args ) {
		$key = substr( (string) $args['label_for'], strlen( self::OPTION ) + 1 );
		printf(
			'<input type="text" class="regular-text code" id="%1$s-%2$s" name="%1$s[%2$s]" value="%3$s" autocomplete="off" spellcheck="false">',
			esc_attr( self::OPTION ),
			esc_attr( $key ),
			esc_attr( (string) self::get( $key ) )
		);
	}

	/**
	 * Number field: the v3 score threshold (empty: 0.5).
	 */
	public function render_recaptcha_threshold() {
		$value = self::get( 'recaptcha_v3_threshold' );
		printf(
			'<input type="number" class="small-text" id="%1$s-recaptcha_v3_threshold" name="%1$s[recaptcha_v3_threshold]" value="%2$s" min="0" max="1" step="0.1" placeholder="%3$s"><p class="description">%4$s</p>',
			esc_attr( self::OPTION ),
			esc_attr( is_numeric( $value ) ? (string) $value : '' ),
			esc_attr( (string) Recaptcha::THRESHOLD ),
			esc_html__( 'Score threshold should be a value between 0 and 1, default: 0.5', 'axellcore-atelier' )
		);
	}

	/**
	 * The tab shown (general by default).
	 *
	 * @return string
	 */
	private static function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the tab.
		return in_array( $tab, self::TABS, true ) ? $tab : 'general';
	}

	/**
	 * The e-mail whose section is shown on the E-mails tab, '' for the list.
	 *
	 * @return string
	 */
	private static function current_section() {
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only picks the section.
		return isset( Notifications::EMAILS[ $section ] ) ? $section : '';
	}

	/**
	 * A tab's (and section's) address.
	 *
	 * @param string $tab     Tab.
	 * @param string $section E-mail section.
	 * @return string
	 */
	public static function url( $tab = 'general', $section = '' ) {
		$args = array(
			'page'    => self::PAGE,
			'tab'     => $tab,
			'section' => $section,
		);
		return add_query_arg( array_filter( $args ), admin_url( 'admin.php' ) );
	}

	/**
	 * The preview of an e-mail (Notifications::preview()).
	 *
	 * @param string $key E-mail.
	 * @return string
	 */
	private static function preview_url( $key ) {
		$args = array(
			'action' => Notifications::PREVIEW_ACTION,
			'email'  => $key,
		);
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), Notifications::PREVIEW_ACTION );
	}

	/**
	 * The settings screen: the tabs, then the tab's form (the E-mails tab
	 * lists the e-mails; each one has its own section).
	 */
	public function render_page() {
		$tab     = self::current_tab();
		$section = 'emails' === $tab ? self::current_section() : '';
		$labels  = array(
			'general'      => __( 'General', 'axellcore-atelier' ),
			'members'      => __( 'Members', 'axellcore-atelier' ),
			'emails'       => __( 'E-mails', 'axellcore-atelier' ),
			'integrations' => __( 'Integrations', 'axellcore-atelier' ),
		);

		echo '<div class="wrap"><h1>' . esc_html__( 'Atelier settings', 'axellcore-atelier' ) . '</h1>';
		echo '<nav class="nav-tab-wrapper" aria-label="' . esc_attr__( 'Settings sections', 'axellcore-atelier' ) . '">';
		foreach ( $labels as $slug => $label ) {
			printf(
				'<a href="%1$s" class="nav-tab%2$s"%3$s>%4$s</a>',
				esc_url( self::url( $slug ) ),
				$tab === $slug ? ' nav-tab-active' : '',
				$tab === $slug ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		echo '</nav>';
		settings_errors( self::OPTION );

		if ( 'emails' === $tab && '' === $section ) {
			echo '<form method="post" action="options.php">';
			settings_fields( self::GROUP );
			$this->render_email_header_settings();
			submit_button();
			echo '</form>';
			$this->render_email_list();
			echo '</div>';
			return;
		}

		echo '<form method="post" action="options.php">';
		settings_fields( self::GROUP );
		if ( 'emails' === $tab ) {
			$this->render_email_section( $section );
		} else {
			do_settings_sections( self::PAGE . '-' . $tab );
		}
		submit_button();
		echo '</form>';

		if ( 'general' === $tab ) {
			// Outside the settings form (forms cannot nest): a new page with the
			// bundled landing content.
			printf(
				'<form method="post" action="%1$s"><input type="hidden" name="action" value="%2$s">',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr( self::CREATE_ACTION )
			);
			wp_nonce_field( self::CREATE_ACTION );
			submit_button( __( 'Create Atelier page', 'axellcore-atelier' ), 'secondary', 'submit', false );
			printf( '<p class="description">%s</p></form>', esc_html__( 'Creates a page with the Atelier landing content and makes it the Atelier page.', 'axellcore-atelier' ) );
			printf(
				'<form method="post" action="%1$s"><input type="hidden" name="action" value="%2$s">',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr( self::CREATE_REGULATION_ACTION )
			);
			wp_nonce_field( self::CREATE_REGULATION_ACTION );
			submit_button( __( 'Create regulation page', 'axellcore-atelier' ), 'secondary', 'submit', false );
			printf( '<p class="description">%s</p></form>', esc_html__( 'Creates a page with the Atelier Axell regulation content and makes it the regulation page.', 'axellcore-atelier' ) );
			printf(
				'<form method="post" action="%1$s" onsubmit="return confirm(%3$s);"><input type="hidden" name="action" value="%2$s">',
				esc_url( admin_url( 'admin-post.php' ) ),
				esc_attr( self::RECREATE_PARTS_ACTION ),
				esc_attr( wp_json_encode( __( 'Replace the header and footer template parts with the plugin\'s content?', 'axellcore-atelier' ) ) )
			);
			wp_nonce_field( self::RECREATE_PARTS_ACTION );
			submit_button( __( 'Recreate header and footer', 'axellcore-atelier' ), 'secondary', 'submit', false );
			printf( '<p class="description">%s</p></form>', esc_html__( 'Rewrites the header and footer template parts (the Atelier page\'s and the regulation\'s) with the plugin\'s content. Edits made to them in the Site Editor are replaced; the earlier versions stay in their revisions.', 'axellcore-atelier' ) );
		}
		echo '</div>';
	}

	/**
	 * The e-mails' header (as WooCommerce's "Header image"): no logo (the
	 * brand in text), the theme's logo or an image chosen.
	 */
	private function render_email_header_settings() {
		wp_enqueue_media();
		$choice     = Notifications::logo_choice();
		$site_id    = (int) get_theme_mod( 'custom_logo' );
		$custom_id  = Notifications::logo_id();
		$default_id = Notifications::default_logo_id();
		$name       = static fn( $key ) => esc_attr( self::OPTION . '[' . $key . ']' );
		$thumb      = static function ( $id ) {
			$url = $id ? wp_get_attachment_image_url( $id, 'medium' ) : AXELLCORE_ATELIER_URL . Notifications::LOGO_FILE;
			return $url ? sprintf( '<img src="%s" alt="" style="display:block;max-width:200px;height:auto;margin:8px 0;background:#fff;padding:8px;border:1px solid #dcdcde;">', esc_url( $url ) ) : '';
		};
		$svg_note   = static function ( $id ) {
			return $id && 'image/svg+xml' === get_post_mime_type( $id )
				? '<p class="description">' . esc_html__( 'This image is an SVG: Gmail and other e-mail clients do not show SVG. Prefer a PNG.', 'axellcore-atelier' ) . '</p>'
				: '';
		};

		printf( '<h2>%s</h2>', esc_html__( 'E-mail header', 'axellcore-atelier' ) );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Logo', 'axellcore-atelier' ) . '</th><td><fieldset class="aa-email-logo">';
		printf( '<legend class="screen-reader-text">%s</legend>', esc_html__( 'Logo', 'axellcore-atelier' ) );

		// None: the brand in text.
		printf(
			'<p><label><input type="radio" name="%1$s" value="none"%2$s> %3$s</label></p>',
			$name( 'email_logo' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $name.
			checked( $choice, 'none', false ),
			esc_html__( 'None: the brand in text', 'axellcore-atelier' )
		);

		// The theme's logo, when there is one.
		printf(
			'<p><label><input type="radio" name="%1$s" value="site"%2$s%3$s> %4$s</label></p><div style="margin:0 0 12px 24px">%5$s</div>',
			$name( 'email_logo' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $name.
			checked( $choice, 'site', false ),
			disabled( ! $site_id, true, false ),
			esc_html__( 'Use the site\'s logo', 'axellcore-atelier' ),
			$site_id ? $thumb( $site_id ) . $svg_note( $site_id ) : '<p class="description">' . esc_html__( 'The theme has no logo (Appearance > Customize > Site Identity).', 'axellcore-atelier' ) . '</p>' // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped above.
		);

		// An image chosen in the media library.
		printf(
			'<p><label><input type="radio" name="%1$s" value="custom"%2$s> %3$s</label></p><div class="aa-email-logo-custom" style="margin:0 0 4px 24px"><input type="hidden" name="%4$s" id="aa-email-logo-id" value="%5$d" data-default="%11$d" data-default-url="%12$s"><div id="aa-email-logo-preview">%6$s</div>%7$s<p><button type="button" class="button" id="aa-email-logo-choose">%8$s</button> <button type="button" class="button-link" id="aa-email-logo-remove"%9$s>%10$s</button></p></div>',
			$name( 'email_logo' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $name.
			checked( $choice, 'custom', false ),
			esc_html__( 'Image (by default, the Atelier logo)', 'axellcore-atelier' ),
			$name( 'email_logo_id' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $name.
			absint( $custom_id ),
			$thumb( $custom_id ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped above.
			$svg_note( $custom_id ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built escaped above.
			esc_html__( 'Choose image', 'axellcore-atelier' ),
			$custom_id !== $default_id ? '' : ' hidden',
			esc_html__( 'Use the default', 'axellcore-atelier' ),
			absint( $default_id ),
			esc_url( $default_id ? (string) wp_get_attachment_image_url( $default_id, 'medium' ) : AXELLCORE_ATELIER_URL . Notifications::LOGO_FILE )
		);
		echo '</fieldset></td></tr>';

		// The logo's width: a placeholder with the default, stored only when filled.
		$width = Notifications::logo_width();
		printf(
			'<tr><th scope="row"><label for="aa-email-logo-width">%1$s</label></th><td><input type="number" class="small-text" id="aa-email-logo-width" name="%2$s" value="%3$s" placeholder="%4$d" min="%5$d" max="%6$d" step="1"> px<p class="description">%7$s</p></td></tr></tbody></table>',
			esc_html__( 'Logo width', 'axellcore-atelier' ),
			$name( 'email_logo_width' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $name.
			esc_attr( (string) self::get( 'email_logo_width' ) ),
			absint( Notifications::LOGO_WIDTH ),
			absint( Notifications::LOGO_WIDTH_MIN ),
			absint( Notifications::LOGO_WIDTH_MAX ),
			esc_html(
				sprintf(
					/* translators: 1: the logo's width in px, 2: twice that width. */
					__( 'Shown at the top of every e-mail, %1$dpx wide. Use an image %2$dpx wide (twice the size) so it stays sharp on high-resolution screens. A PNG works in every e-mail client.', 'axellcore-atelier' ),
					$width,
					$width * 2
				)
			)
		);
		?>
		<script>
		( function () {
			var choose = document.getElementById( 'aa-email-logo-choose' );
			var remove = document.getElementById( 'aa-email-logo-remove' );
			var field = document.getElementById( 'aa-email-logo-id' );
			var preview = document.getElementById( 'aa-email-logo-preview' );
			var radio = document.querySelector( 'input[type=radio][value=custom][name$="[email_logo]"]' );
			var frame;
			choose.addEventListener( 'click', function () {
				if ( ! frame ) {
					frame = wp.media( { title: choose.textContent, library: { type: 'image' }, multiple: false } );
					frame.on( 'select', function () {
						var image = frame.state().get( 'selection' ).first().toJSON();
						var size = ( image.sizes && ( image.sizes.medium || image.sizes.full ) ) || image;
						field.value = image.id;
						preview.innerHTML = '';
						var img = document.createElement( 'img' );
						img.src = size.url;
						img.alt = '';
						img.style.cssText = 'display:block;max-width:200px;height:auto;margin:8px 0;background:#fff;padding:8px;border:1px solid #dcdcde;';
						preview.appendChild( img );
						remove.hidden = false;
						radio.checked = true;
					} );
				}
				frame.open();
			} );
			// Back to the bundled logo.
			remove.addEventListener( 'click', function () {
				field.value = field.dataset.default;
				var img = document.createElement( 'img' );
				img.src = field.dataset.defaultUrl;
				img.alt = '';
				img.style.cssText = 'display:block;max-width:200px;height:auto;margin:8px 0;background:#fff;padding:8px;border:1px solid #dcdcde;';
				preview.innerHTML = '';
				preview.appendChild( img );
				remove.hidden = true;
				radio.checked = true;
			} );
		} )();
		</script>
		<?php
	}

	/**
	 * The E-mails tab: the e-mails, as WooCommerce lists its own.
	 */
	private function render_email_list() {
		printf( '<p>%s</p>', esc_html__( 'E-mails sent by the Atelier. Each one is on until turned off; manage one to edit its subject, heading and text.', 'axellcore-atelier' ) );
		echo '<table class="widefat striped aa-emails"><thead><tr>';
		printf(
			'<th scope="col">%1$s</th><th scope="col">%2$s</th><th scope="col">%3$s</th><th scope="col"><span class="screen-reader-text">%4$s</span></th>',
			esc_html__( 'E-mail', 'axellcore-atelier' ),
			esc_html__( 'Recipient', 'axellcore-atelier' ),
			esc_html__( 'Status', 'axellcore-atelier' ),
			esc_html__( 'Actions', 'axellcore-atelier' )
		);
		echo '</tr></thead><tbody>';
		foreach ( Notifications::titles() as $key => list( $title, $description ) ) {
			$url       = self::url( 'emails', $key );
			$recipient = 'team' === Notifications::EMAILS[ $key ] ? implode( ', ', Notifications::team_recipients() ) : __( 'Member', 'axellcore-atelier' );
			$enabled   = Notifications::enabled( $key );
			printf(
				'<tr><td><a href="%1$s"><strong>%2$s</strong></a><p class="description">%3$s</p></td><td>%4$s</td><td>%5$s</td><td><a class="button" href="%1$s">%6$s</a></td></tr>',
				esc_url( $url ),
				esc_html( $title ),
				esc_html( $description ),
				esc_html( $recipient ),
				$enabled ? esc_html__( 'Enabled', 'axellcore-atelier' ) : esc_html__( 'Disabled', 'axellcore-atelier' ),
				esc_html__( 'Manage', 'axellcore-atelier' )
			);
		}
		echo '</tbody></table>';
	}

	/**
	 * One e-mail's settings: on/off, recipients (the team's), subject,
	 * heading and text, prefilled with the default in the site's language.
	 *
	 * @param string $key E-mail.
	 */
	private function render_email_section( $key ) {
		$titles = Notifications::titles();
		$name   = static fn( $field ) => esc_attr( self::OPTION . '[' . Notifications::setting( $key, $field ) . ']' );
		$id     = static fn( $field ) => esc_attr( self::OPTION . '-' . Notifications::setting( $key, $field ) );
		$value  = static function ( $field ) use ( $key ) {
			$saved = (string) self::get( Notifications::setting( $key, $field ) );
			return '' !== $saved ? $saved : Notifications::site_default( $key, $field );
		};

		printf(
			'<p><a href="%1$s">&larr; %2$s</a></p><h2>%3$s</h2><p>%4$s</p>',
			esc_url( self::url( 'emails' ) ),
			esc_html__( 'E-mails', 'axellcore-atelier' ),
			esc_html( $titles[ $key ][0] ),
			esc_html( $titles[ $key ][1] )
		);
		echo '<table class="form-table" role="presentation"><tbody>';
		printf(
			'<tr><th scope="row">%1$s</th><td><input type="hidden" name="%2$s" value="0"><label><input type="checkbox" id="%3$s" name="%2$s" value="1"%4$s> %5$s</label></td></tr>',
			esc_html__( 'Enable/Disable', 'axellcore-atelier' ),
			$name( 'enabled' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $name.
			$id( 'enabled' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $id.
			checked( Notifications::enabled( $key ), true, false ),
			esc_html__( 'Enable this e-mail', 'axellcore-atelier' )
		);
		if ( 'team' === Notifications::EMAILS[ $key ] ) {
			printf(
				'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="text" class="regular-text" id="%1$s" name="%3$s" value="%4$s" placeholder="%5$s"><p class="description">%6$s</p></td></tr>',
				$id( 'to' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $id.
				esc_html__( 'Recipients', 'axellcore-atelier' ),
				$name( 'to' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $name.
				esc_attr( (string) self::get( Notifications::setting( $key, 'to' ) ) ),
				esc_attr( (string) get_option( 'admin_email' ) ),
				esc_html__( 'One or more e-mail addresses, separated by commas. Empty, the site\'s admin e-mail.', 'axellcore-atelier' )
			);
		}
		foreach ( array(
			'subject' => array( __( 'Subject', 'axellcore-atelier' ), __( 'The line shown in the inbox, before the e-mail is opened. Accepts placeholders.', 'axellcore-atelier' ) ),
			'heading' => array( __( 'E-mail heading', 'axellcore-atelier' ), __( 'The large title at the top of the opened e-mail, below the logo. Accepts placeholders.', 'axellcore-atelier' ) ),
		) as $field => list( $label, $help ) ) {
			printf(
				'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><input type="text" class="large-text" id="%1$s" name="%3$s" value="%4$s" aria-describedby="%1$s-help"><p class="description" id="%1$s-help">%5$s</p></td></tr>',
				$id( $field ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $id.
				esc_html( $label ),
				$name( $field ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $name.
				esc_attr( $value( $field ) ),
				esc_html( $help )
			);
		}
		printf(
			'<tr><th scope="row"><label for="%1$s">%2$s</label></th><td><textarea class="large-text" rows="12" id="%1$s" name="%3$s" aria-describedby="%1$s-help">%4$s</textarea><p class="description" id="%1$s-help">%5$s</p></td></tr>',
			$id( 'body' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $id.
			esc_html__( 'Text', 'axellcore-atelier' ),
			$name( 'body' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by $name.
			esc_textarea( $value( 'body' ) ),
			esc_html__( 'Plain text: a blank line starts a paragraph and addresses become links. Sent as an HTML e-mail in the Atelier\'s colors.', 'axellcore-atelier' )
		);
		echo '<tr><th scope="row">' . esc_html__( 'Placeholders', 'axellcore-atelier' ) . '</th><td><ul class="aa-placeholders">';
		foreach ( Notifications::placeholder_help() as $tag => $meaning ) {
			printf( '<li><code>%1$s</code> %2$s</li>', esc_html( $tag ), esc_html( $meaning ) );
		}
		echo '</ul></td></tr>';
		printf(
			'<tr><th scope="row">%1$s</th><td><a href="%2$s" target="_blank" rel="noopener">%3$s</a><p class="description">%4$s</p></td></tr>',
			esc_html__( 'Preview', 'axellcore-atelier' ),
			esc_url( self::preview_url( $key ) ),
			esc_html__( 'Open the preview', 'axellcore-atelier' ),
			esc_html__( 'The saved e-mail, with a sample member.', 'axellcore-atelier' )
		);
		echo '</tbody></table>';
	}

	/**
	 * "Create Atelier page": a new page from the bundled content, chosen as
	 * the Atelier page, then back to the settings with a notice.
	 */
	public function handle_create_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'axellcore-atelier' ), 403 );
		}
		check_admin_referer( self::CREATE_ACTION );
		$page_id = Activator::create_landing();
		if ( $page_id ) {
			self::set_page_id( $page_id );
			add_settings_error( self::OPTION, 'created', __( 'Atelier page created.', 'axellcore-atelier' ), 'success' );
		} else {
			add_settings_error( self::OPTION, 'not-created', __( 'Could not create the Atelier page.', 'axellcore-atelier' ) );
		}
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', self::url( 'general' ) ) );
		exit;
	}

	/**
	 * "Create regulation page": a new page with the regulation's default
	 * content, made the regulation page, then back to the settings.
	 */
	public function handle_create_regulation_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'axellcore-atelier' ), 403 );
		}
		check_admin_referer( self::CREATE_REGULATION_ACTION );
		if ( Regulation::create_page() ) {
			add_settings_error( self::OPTION, 'regulation-created', __( 'Regulation page created.', 'axellcore-atelier' ), 'success' );
		} else {
			add_settings_error( self::OPTION, 'regulation-not-created', __( 'Could not create the regulation page.', 'axellcore-atelier' ) );
		}
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', self::url( 'general' ) ) );
		exit;
	}

	/**
	 * "Recreate header and footer": the template parts rewritten from the
	 * plugin's content, then back to the settings with a notice.
	 */
	public function handle_recreate_parts() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'axellcore-atelier' ), 403 );
		}
		check_admin_referer( self::RECREATE_PARTS_ACTION );
		if ( Activator::recreate_template_parts() ) {
			add_settings_error( self::OPTION, 'parts-recreated', __( 'Header and footer recreated.', 'axellcore-atelier' ), 'success' );
		} else {
			add_settings_error( self::OPTION, 'parts-not-recreated', __( 'Could not recreate the header and footer.', 'axellcore-atelier' ) );
		}
		set_transient( 'settings_errors', get_settings_errors(), 30 );
		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', self::url( 'general' ) ) );
		exit;
	}
}
