<?php
/**
 * The regulation page under a classic theme (Regulation::classic_template()):
 * the block template templates/atelier-regulation.html, rendered before
 * wp_head() as a block theme does, with its header and footer template
 * parts (Template_Parts) and the article as its Post Content
 * (Regulation::post_content()). Styles and scripts: Regulation::enqueue_view().
 *
 * @package Axellcore_Atelier
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Axellcore_Atelier\Regulation;

the_post();
$axellcore_atelier_regulation_body = Regulation::template_body();

?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<?php echo $axellcore_atelier_regulation_body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rendered blocks. ?>
<?php wp_footer(); ?>
</body>
</html>
