<?php
/**
 * The regulation page's buttons (header template part): the PDF, made on
 * demand from the page's blocks (secondary), and close, back to the Atelier
 * page (primary; the view module goes back in history when it can).
 *
 * @package Axellcore_Atelier
 */

use Axellcore_Atelier\Regulation;
use Axellcore_Atelier\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$axellcore_atelier_actions_landing = Settings::page();
printf(
	'<nav class="aa-regulation-bar__actions" aria-label="%1$s" data-wp-interactive="axell/regulation-page">
		<a class="aa-icon-btn aa-icon-btn--secondary aa-regulation-bar__pdf" href="%2$s" target="_blank" rel="noopener">%3$s<span class="aa-icon-btn__tip">%4$s</span></a>
		<a class="aa-icon-btn aa-icon-btn--primary aa-regulation-bar__close" href="%5$s" data-wp-on--click="actions.close">%6$s<span class="aa-icon-btn__tip">%7$s</span></a>
	</nav>',
	esc_attr__( 'Regulation', 'axellcore-atelier' ),
	esc_url( Regulation::pdf_url() ),
	Regulation::icon( 'file' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the plugin's own SVG.
	esc_html__( 'Open PDF', 'axellcore-atelier' ),
	esc_url( $axellcore_atelier_actions_landing ? get_permalink( $axellcore_atelier_actions_landing ) : home_url( '/' ) ),
	Regulation::icon( 'close' ), // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the plugin's own SVG.
	esc_html__( 'Close', 'axellcore-atelier' )
);
