<?php
/**
 * The regulation's article (Regulation_Markup::render()).
 *
 * @package Axellcore_Atelier
 *
 * @var array<string,mixed> $attributes Block attributes.
 * @var string              $content    Rendered inner blocks.
 * @var \WP_Block           $block      Block instance.
 */

namespace Axellcore_Atelier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo Regulation_Markup::render( $attributes, $content, $block ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the article of the page's own blocks, fields escaped.
