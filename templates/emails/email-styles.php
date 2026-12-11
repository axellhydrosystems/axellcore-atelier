<?php
/**
 * E-mail styles, as WooCommerce's email-styles.php but returned inline (the
 * plugin has no CSS inliner): the Atelier's colors (Design_Tokens::PALETTE),
 * light here; the header's <style> gives the dark ones for a device in dark
 * mode (the e-mail does not force either). System serif and sans fonts.
 *
 * A theme can override this file in axellcore-atelier/emails/.
 *
 * @package Axellcore_Atelier
 */

defined( 'ABSPATH' ) || exit;

$axellcore_atelier_ink       = '#0B0E12';
$axellcore_atelier_ivory     = '#EFECE4';
$axellcore_atelier_line      = '#DED6C2';
$axellcore_atelier_stone_dk  = '#5F584C';
$axellcore_atelier_bronze    = '#B4996A';
$axellcore_atelier_bronze_dk = '#7D6138';
$axellcore_atelier_serif     = 'Georgia, "Times New Roman", Times, serif';
$axellcore_atelier_sans      = '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif';

return array(
	'body'          => "margin:0;padding:0;background-color:$axellcore_atelier_ivory;-webkit-text-size-adjust:100%;",
	'outer_wrapper' => "background-color:$axellcore_atelier_ivory;",
	'wrapper'       => 'margin:0 auto;padding:40px 0;max-width:600px;',
	'logo_cell'     => 'padding:0 0 28px;text-align:center;',
	'logo'          => "margin:0;font-family:$axellcore_atelier_serif;font-size:30px;line-height:1.1;letter-spacing:0.02em;color:$axellcore_atelier_ink;",
	'logo_link'     => "color:$axellcore_atelier_ink;text-decoration:none;",
	'logo_img'      => 'display:inline-block;max-width:100%;height:auto;border:0;outline:none;text-decoration:none;',
	'tagline'       => "margin:6px 0 0;font-family:$axellcore_atelier_sans;font-size:11px;line-height:1.4;letter-spacing:0.28em;text-transform:uppercase;color:$axellcore_atelier_stone_dk;",
	'container'     => "background-color:#ffffff;border:1px solid $axellcore_atelier_line;border-radius:4px;",
	'header'        => 'padding:40px 48px 0;text-align:left;',
	'h1'            => "margin:0;font-family:$axellcore_atelier_serif;font-size:30px;font-weight:400;line-height:1.2;color:$axellcore_atelier_ink;",
	'rule'          => "margin:20px 0 0;width:48px;height:2px;line-height:2px;font-size:0;background-color:$axellcore_atelier_bronze;",
	'body_inner'    => "padding:24px 48px 40px;font-family:$axellcore_atelier_sans;font-size:16px;line-height:1.6;color:$axellcore_atelier_ink;text-align:left;",
	'p'             => "margin:0 0 16px;font-family:$axellcore_atelier_sans;font-size:16px;line-height:1.6;color:$axellcore_atelier_ink;",
	'link'          => "color:$axellcore_atelier_bronze_dk;text-decoration:underline;",
	'footer'        => 'padding:24px 48px 0;text-align:center;',
	'credit'        => "margin:0;font-family:$axellcore_atelier_sans;font-size:13px;line-height:1.6;color:$axellcore_atelier_stone_dk;",
	'credit_link'   => "color:$axellcore_atelier_bronze_dk;text-decoration:none;",
);
