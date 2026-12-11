<?php
/**
 * One regulation button. Close is a link back to the Atelier page (the view
 * module tries to close the tab first) on the page, and a button that closes
 * the dialog in the dialog; the PDF and the page open in a new tab.
 *
 * @package Axellcore_Atelier
 *
 * @var array  $attributes Block attributes.
 * @var string $content    Already-rendered inner blocks (the icon).
 */

use Axellcore_Atelier\Regulation;
use Axellcore_Atelier\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$axellcore_atelier_action = in_array( $attributes['action'] ?? '', array( 'pdf', 'close', 'page' ), true ) ? $attributes['action'] : 'pdf';
$axellcore_atelier_text   = (string) ( $attributes['label'] ?? '' );
// The inner icon block (the icon library's), its wrapper a span: it sits in a link or a button.
$axellcore_atelier_icon = (string) preg_replace( array( '/^\s*<div\b/', '/<\/div>\s*$/' ), array( '<span', '</span>' ), trim( $content ) );

/**
 * A color as CSS: a slug or a `var:preset|color|slug` reference is its preset's custom property.
 *
 * @param string $value Color value.
 * @param string $slug  Preset slug.
 * @return string
 */
$axellcore_atelier_color = static function ( $value, $slug = '' ) {
	if ( '' !== (string) $slug ) {
		return 'var(--wp--preset--color--' . sanitize_key( $slug ) . ')';
	}
	if ( 0 === strpos( (string) $value, 'var:preset|color|' ) ) {
		return 'var(--wp--preset--color--' . sanitize_key( substr( (string) $value, 17 ) ) . ')';
	}
	return (string) $value;
};
// The color and border supports skip their serialization: the button's look is custom
// properties (the hover ones too), read by the block's stylesheet.
//
// WORKAROUND: the hover look is `style[':hover']`, the native shape, but Gutenberg only
// renders and offers pseudo-states for core/button and core/navigation-link. When blocks can
// opt in (GUTENBERG-CONTRIBUICOES.md, item 3), opt this block in and drop the `--aa-h*`
// properties here, the "Hover" panel in index.tsx and the hover rule in the stylesheet.
$axellcore_atelier_style = $attributes['style'] ?? array();
$axellcore_atelier_vars  = array(
	'--aa-fg'  => $axellcore_atelier_color( $axellcore_atelier_style['color']['text'] ?? '', $attributes['textColor'] ?? '' ),
	'--aa-bg'  => $axellcore_atelier_color( $axellcore_atelier_style['color']['background'] ?? '', $attributes['backgroundColor'] ?? '' ),
	'--aa-bc'  => $axellcore_atelier_color( $axellcore_atelier_style['border']['color'] ?? '', $attributes['borderColor'] ?? '' ),
	'--aa-bw'  => is_string( $axellcore_atelier_style['border']['width'] ?? null ) ? $axellcore_atelier_style['border']['width'] : '',
	'--aa-br'  => is_string( $axellcore_atelier_style['border']['radius'] ?? null ) ? $axellcore_atelier_style['border']['radius'] : '',
	'--aa-hfg' => $axellcore_atelier_color( $axellcore_atelier_style[':hover']['color']['text'] ?? '' ),
	'--aa-hbg' => $axellcore_atelier_color( $axellcore_atelier_style[':hover']['color']['background'] ?? '' ),
	'--aa-hbc' => $axellcore_atelier_color( $axellcore_atelier_style[':hover']['border']['color'] ?? '' ),
);
$axellcore_atelier_css   = '';
foreach ( $axellcore_atelier_vars as $axellcore_atelier_prop => $axellcore_atelier_val ) {
	if ( '' !== $axellcore_atelier_val ) {
		$axellcore_atelier_css .= $axellcore_atelier_prop . ':' . $axellcore_atelier_val . ';';
	}
}
$axellcore_atelier_wrapper = get_block_wrapper_attributes(
	array(
		'class' => 'aa-icon-btn',
		'style' => safecss_filter_attr( $axellcore_atelier_css ),
	)
);
$axellcore_atelier_inner   = $axellcore_atelier_icon . '<span class="aa-icon-btn__tip">' . esc_html( $axellcore_atelier_text ) . '</span>';

if ( 'close' === $axellcore_atelier_action && Regulation::$in_dialog ) {
	printf( '<button type="button" %1$s data-wp-on--click="actions.close">%2$s</button>', $axellcore_atelier_wrapper, $axellcore_atelier_inner ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core-escaped attributes, the plugin\'s own SVG and escaped text.
	return;
}

if ( 'close' === $axellcore_atelier_action ) {
	$axellcore_atelier_landing = Settings::page();
	$axellcore_atelier_href    = $axellcore_atelier_landing ? get_permalink( $axellcore_atelier_landing ) : home_url( '/' );
	$axellcore_atelier_extra   = ' data-wp-on--click="actions.close"';
} else {
	$axellcore_atelier_href  = 'pdf' === $axellcore_atelier_action ? Regulation::pdf_url() : Regulation::url();
	$axellcore_atelier_extra = ' target="_blank" rel="noopener"';
}

printf( '<a %1$s href="%2$s"%3$s>%4$s</a>', $axellcore_atelier_wrapper, esc_url( $axellcore_atelier_href ), $axellcore_atelier_extra, $axellcore_atelier_inner ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core-escaped attributes, the plugin\'s own SVG and escaped text.
