<?php
/**
 * The regulation's buttons: a row of axell/regulation-action blocks. On the
 * page the row is its own Interactivity region (the view module's close);
 * in the dialog (Regulation::$in_dialog) it takes the dialog's.
 *
 * @package Axellcore_Atelier
 *
 * @var string $content Already-rendered inner blocks.
 */

use Axellcore_Atelier\Regulation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

printf(
	'<nav class="aa-regulation-actions" aria-label="%1$s"%2$s>%3$s</nav>',
	esc_attr__( 'Regulation', 'axellcore-atelier' ),
	Regulation::$in_dialog ? '' : ' data-wp-interactive="axell/regulation-page"',
	$content // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered block HTML.
);
