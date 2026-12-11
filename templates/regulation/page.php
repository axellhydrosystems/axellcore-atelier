<?php
/**
 * The regulation page (/atelier/regulamento/): a standalone document (no
 * theme, no wp_head) whose body is the block template
 * templates/atelier-regulation.html: the regulation header template part
 * (logo, PDF and close), the article in the single-document layout of
 * regulation.css (html.doc) as a web document (linear.css, html.linear) in
 * the landing's container (page.css), and the footer part (the colophon).
 *
 * Variables (Regulation::render()): $view with page, body, landing,
 * pdf_url, md_url, styles.
 *
 * @package Axellcore_Atelier
 */

namespace Axellcore_Atelier;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$axellcore_atelier_reg_title       = get_the_title( $view['page'] );
$axellcore_atelier_reg_description = has_excerpt( $view['page'] ) ? get_the_excerpt( $view['page'] ) : '';
?><!DOCTYPE html>
<html <?php language_attributes(); ?> class="doc linear hicontrast">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $axellcore_atelier_reg_title ); ?></title>
<?php if ( '' !== $axellcore_atelier_reg_description ) : ?>
<meta name="description" content="<?php echo esc_attr( $axellcore_atelier_reg_description ); ?>">
<?php endif; ?>
<link rel="canonical" href="<?php echo esc_url( get_permalink( $view['page'] ) ); ?>">
<?php if ( '' !== $view['md_url'] ) : ?>
<link rel="alternate" type="text/markdown" href="<?php echo esc_url( $view['md_url'] ); ?>">
<?php endif; ?>
<link rel="icon" href="<?php echo esc_url( get_site_icon_url( 32 ) ? get_site_icon_url( 32 ) : 'data:,' ); ?>">
<?php foreach ( array( 'cormorant-garamond-normal-300-latin.woff2', 'cormorant-garamond-italic-300-latin.woff2', 'inter-normal-300-latin.woff2' ) as $axellcore_atelier_reg_font ) : ?>
<link rel="preload" href="<?php echo esc_url( AXELLCORE_ATELIER_URL . 'assets/fonts/' . $axellcore_atelier_reg_font ); ?>" as="font" type="font/woff2" crossorigin>
<?php endforeach; ?>
<style><?php echo $view['styles']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the plugin's own stylesheets. ?></style>
</head>
<body>
<?php echo $view['body']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the block template, its template parts and the page's own article. ?>
<?php Regulation::print_modules(); ?>
</body>
</html>
