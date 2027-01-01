<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A visitor's page in a Windows contrast theme (forced-colors: active): the
 * browser drops fills and shadows, so a ticked box, a chosen tab, the chosen
 * day of a booking calendar, the cookie switches and a closed product option
 * need rules of their own (pg_design_contrast_style(), pg_datetime_site.css,
 * pg_consent.css, pg_product_attribute_option_styles()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function site_contrast_theme_styles()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/design_themes.php';
	return pg_design_contrast_style();
}

function test_site_contrast_ticks_are_the_browsers_own()
{
	$css = site_contrast_theme_styles();

	pg_assert_true(strpos($css, '<style id="pg-contrast">@media (forced-colors: active) {') === 0, 'nothing outside a contrast theme');
	pg_assert_same(substr_count($css, '{'), substr_count($css, '}'), 'every rule is closed');
	pg_assert_same(1, preg_match('/\.form-check-input:is\(\[type="checkbox"\], \[type="radio"\]\) \{ appearance: auto;/', $css), 'box and radio');
}

function test_site_contrast_chosen_parts_take_the_highlight()
{
	$css = site_contrast_theme_styles();

	pg_assert_same(1, preg_match('/:root :is\(([^{]*)\) \{ forced-color-adjust: none; color: HighlightText; background: Highlight;/', $css, $match), 'the rule');
	foreach (array('.btn-check:checked + .btn', '.nav-link.active', '.list-group-item.active', '.page-link.active') as $selector) {
		pg_assert_true(strpos($match[1], $selector) !== false, $selector);
	}
}

function test_site_contrast_is_printed_on_every_page_but_an_email()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');

	pg_assert_same(1, preg_match('/if \(!\$email && function_exists\(\'pg_design_print_link\'\)\) \{[^}]*pg_design_contrast_style\(\)/', $code), 'beside the print sheet');
}

function test_site_contrast_booking_calendar_days()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_datetime_site.css');
	$at = strpos($css, '@media (forced-colors: active)');

	pg_assert_true($at !== false, 'the block');
	$block = substr($css, (int) $at);
	pg_assert_same(1, preg_match('/\[data-vc-date-selected\] \[data-vc-date-btn\][^{]*\{[^}]*background-color: Highlight/', $block), 'chosen day');
	pg_assert_same(1, preg_match('/\[data-vc-date-disabled\] \[data-vc-date-btn\] \{[^}]*text-decoration: line-through/', $block), 'closed day');
}

function test_site_contrast_closed_option_keeps_its_line()
{
	require_once PG_FUNCTIONS_DIR . '/includes/fn/product_attribute_choice.php';
	$css = pg_product_attribute_option_styles();

	pg_assert_same(1, preg_match('/@media \(forced-colors:active\)\{\.pg-attr-option\.pg-attr-closed::after\{forced-color-adjust:none;background:linear-gradient\([^}]*CanvasText/', $css), 'the line');
}

function test_site_contrast_cookie_notice_draws_its_switches()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/pg_consent.css');

	pg_assert_same(1, preg_match('/@media \(forced-colors: active\) \{\s*\.pg-cc \.pg-cc-switch \{\s*outline: 1px solid CanvasText;/', $css), 'the edge');
	pg_assert_same(1, preg_match('/\.pg-cc \.pg-cc-switch::after \{\s*forced-color-adjust: none;\s*background: CanvasText;/', $css), 'the knob');
	pg_assert_same(1, preg_match('/\.pg-cc \.pg-cc-switch:checked \{\s*forced-color-adjust: none;\s*background: Highlight;/', $css), 'switched on');
}

function test_site_contrast_accordion_keeps_its_chevron()
{
	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/themes/bridge.css');

	pg_assert_same(1, preg_match('/@media \(forced-colors: active\) \{\s*\.accordion-button::after,[^{]*\{\s*forced-color-adjust: none;\s*background-color: ButtonText;/', $css));
}
