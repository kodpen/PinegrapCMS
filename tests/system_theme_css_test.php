<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Building a system theme's CSS (generate_system_theme_css.php): a number
 * typed with its unit in a px field, the ad regions' menu item hover and
 * focus rules, and the hover rules of the small and tiny buttons.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _system_theme_css_build($properties)
{
	require_once PG_FUNCTIONS_DIR . '/generate_system_theme_css.php';
	return generate_system_theme_css($properties);
}

function test_system_theme_css_px_value()
{
	pg_assert_same('5px', pg_theme_css_px('5'), 'a bare number gets px');
	pg_assert_same('0px', pg_theme_css_px(0), 'zero as a number');
	pg_assert_same('-2px', pg_theme_css_px('-2'), 'a negative number');
	pg_assert_same('1.5px', pg_theme_css_px(' 1.5 '), 'a decimal, spaces trimmed');
	pg_assert_same('.5px', pg_theme_css_px('.5'), 'a decimal without a leading zero');
	pg_assert_same('5px', pg_theme_css_px('5px'), 'a typed px is not doubled');
	pg_assert_same('0.2em', pg_theme_css_px('0.2em'), 'another unit is kept');
}

// output_css_properties() reads keys it has already used; the builder runs
// it under generate_system_theme_css()'s handler for those reads.
function test_system_theme_css_px_fields_not_doubled()
{
	set_error_handler(function ($no, $message) {
		return preg_match('/^Undefined (array key|index)/', (string) $message) === 1;
	});
	$css = output_css_properties(array(
		'borders_toggle' => '1',
		'border_size' => '3px',
		'border_color' => '000000',
		'border_style' => 'solid',
		'border_position' => 'all',
		'rounded_corners_toggle' => '1',
		'rounded_corner_top_left' => '4px',
		'rounded_corner_top_right' => '4',
		'rounded_corner_bottom_left' => '',
		'rounded_corner_bottom_right' => '',
		'shadows_toggle' => '1',
		'shadow_horizontal_offset' => '2px',
		'shadow_vertical_offset' => '2',
		'shadow_blur_radius' => '6px',
		'shadow_color' => '333333',
	));
	restore_error_handler();
	pg_assert_false(strpos($css, 'pxpx') !== false, 'no doubled px');
	pg_assert_contains('border: 3px #000000 solid;', $css, 'border size');
	pg_assert_contains('border-top-left-radius: 4px;', $css, 'typed corner');
	pg_assert_contains('border-top-right-radius: 4px;', $css, 'bare corner');
	pg_assert_contains('box-shadow: 2px 2px 6px #333333;', $css, 'shadow');
}

function test_system_theme_css_ad_region_rules_kept_apart()
{
	$css = _system_theme_css_build(array(
		'ad_region' => array(
			'first' => array(
				'layout' => array('width' => '300px'),
				'menu_item_hover' => array('font_color' => 'FF0000'),
				'previous_and_next_buttons' => array('previous_and_next_buttons_toggle' => '1', 'previous_and_next_buttons_horizontal_offset' => '10px'),
			),
			'second' => array(
				'layout' => array('width' => '400px'),
			),
		),
	));

	$start = strpos($css, '#software_ad_region_second.software_ad_region_dynamic ul.menu li a:hover');
	pg_assert_true($start !== false, 'second region hover rule');
	$rule = ($start !== false) ? substr($css, $start, strpos($css, '}', $start) - $start) : '';
	pg_assert_false(strpos($rule, 'FF0000') !== false, 'the second region does not take the first one\'s hover colour');

	pg_assert_contains('#software_ad_region_first.software_ad_region_dynamic ul.menu li a:focus', $css, 'focus selector names the region element itself');
	pg_assert_false(strpos($css, '#software_ad_region_first .software_ad_region_dynamic') !== false, 'no descendant selector that never matches');
	pg_assert_contains('left: 10px;', $css, 'typed offset unit not doubled');
}

function test_system_theme_css_button_hover_selectors()
{
	$css = _system_theme_css_build(array());
	foreach (array(
		'.software_input_submit_tiny_secondary:hover',
		'.software_input_submit_tiny_secondary:focus',
		'.software_button_tiny_secondary:hover',
		'.software_button_small_primary:hover',
		'.software_button_small_secondary:hover',
	) as $selector) {
		pg_assert_true(preg_match('/(^|[\s,])' . preg_quote($selector, '/') . '[,\r\n]/', $css) === 1, $selector . ' has a hover rule');
	}
}
