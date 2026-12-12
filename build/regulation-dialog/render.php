<?php
/**
 * The regulation dialog: empty until opened, then filled from the REST
 * route (axellcore-atelier/v1/regulation) into a shadow root that holds
 * the regulation's own stylesheets (the web document: linear.css, without
 * the cover), so neither page's CSS leaks into the other.
 *
 * @package Axellcore_Atelier
 */

namespace Axellcore_Atelier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$axellcore_atelier_reg_url = Regulation::url();
if ( '' === $axellcore_atelier_reg_url ) {
	return;
}

wp_interactivity_state(
	'axell/regulation',
	array(
		// Versioned: the response is cached for an hour, and a new plugin
		// version or an edit of the page must reach open browsers.
		// The page's slug: #regulamento and #adesao/regulamento open the dialog.
		'hash'    => Regulation::page() ? Regulation::page()->post_name : '',
		// Links to the page open the dialog too (their address stays the page's).
		'pageUrl' => $axellcore_atelier_reg_url,
		'restUrl' => add_query_arg( 'v', Regulation::version(), rest_url( 'axellcore-atelier/v1/regulation' ) ),
		'cssUrls' => array_map(
			static function ( $file ) {
				return AXELLCORE_ATELIER_URL . 'assets/regulation/' . $file . '?ver=' . rawurlencode( AXELLCORE_ATELIER_VERSION . '.' . filemtime( AXELLCORE_ATELIER_PATH . 'assets/regulation/' . $file ) );
			},
			array( 'regulation.css', 'linear.css' )
		),
		'loading' => false,
		'error'   => false,
	)
);
?>
<div <?php echo get_block_wrapper_attributes( array( 'class' => 'aa-regulation' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> data-wp-interactive="axell/regulation" data-wp-on-document--click="actions.maybeOpen" data-wp-on-document--pointerover="actions.preload" data-wp-on-document--focusin="actions.preload">
	<dialog class="aa-regulation__dialog" tabindex="-1" aria-label="<?php esc_attr_e( 'Atelier Axell regulation', 'axellcore-atelier' ); ?>" data-wp-init="callbacks.register" data-wp-on--click="actions.backdrop">
		<header class="aa-regulation__bar">
			<?php echo Regulation::dialog_actions(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered blocks. ?>
		</header>
		<div class="aa-regulation__body" tabindex="0" role="document" aria-label="<?php esc_attr_e( 'Atelier Axell regulation', 'axellcore-atelier' ); ?>" data-wp-bind--aria-busy="state.loading"></div>
		<?php // Core's Spinner (@wordpress/ui), beside the body: its shadow root hides light children. ?>
		<div class="aa-regulation__loading" role="status">
			<span hidden data-wp-bind--hidden="!state.loading">
				<svg class="aa-regulation__spinner" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m 12 0 a 12 12 0 0 1 0 24" /></svg>
				<span class="screen-reader-text"><?php esc_html_e( 'Loading the regulation…', 'axellcore-atelier' ); ?></span>
			</span>
		</div>
		<p class="aa-regulation__error" role="alert" hidden data-wp-bind--hidden="!state.error">
			<?php esc_html_e( 'The regulation could not be loaded.', 'axellcore-atelier' ); ?>
			<a href="<?php echo esc_url( $axellcore_atelier_reg_url ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the regulation', 'axellcore-atelier' ); ?></a>
		</p>
	</dialog>
</div>
