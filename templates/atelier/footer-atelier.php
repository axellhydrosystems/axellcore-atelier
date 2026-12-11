<?php
/**
 * Atelier footer partial (plugin default; themes can override via footer-atelier.php).
 *
 * @package Axellcore_Atelier
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo \Axellcore_Atelier\Template_Parts::instance()->render( 'axellcore-footer' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
