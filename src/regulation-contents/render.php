<?php
/**
 * The regulation's contents list: an empty list with the block's colors;
 * Regulation_Markup::article() fills it with the chapters and the terms.
 *
 * @package Axellcore_Atelier
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo '<ol ' . get_block_wrapper_attributes( array( 'class' => 'toc__list' ) ) . '></ol>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped by get_block_wrapper_attributes().
