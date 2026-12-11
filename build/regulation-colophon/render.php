<?php
/**
 * The regulation's colophon (footer template part): the colophon group of
 * the regulation page's content, rendered with its fields. The page view
 * leaves it out of the document (Regulation::render()); the dialog and the
 * PDF keep it at the end.
 *
 * @package Axellcore_Atelier
 */

use Axellcore_Atelier\Regulation;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo Regulation::colophon(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the page's own rendered content.
