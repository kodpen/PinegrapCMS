<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the corner of a field taller than one line in the look engine
 * (assets/css/themes/base.css): a text area and an open list, in every size,
 * and what stretches beside them in an input group never take a corner bigger
 * than a surface's, while a one-line field keeps the look's own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The last border-radius base.css gives to exactly this selector; null when
// no rule names it.
function design_theme_field_corner_test_radius($selector)
{
	static $rules = null;
	if ($rules === null) {
		$css = str_replace("\r", '', file_get_contents(dirname(__DIR__) . '/pinegrap/assets/css/themes/base.css'));
		$css = preg_replace('~/\*.*?\*/~s', '', $css);
		preg_match_all('~([^{}]+)\{([^{}]*)\}~', $css, $m, PREG_SET_ORDER);
		$rules = array();
		foreach ($m as $rule) {
			if (!preg_match('~\sborder-radius:\s*([^;]+);~', $rule[2], $r)) continue;
			foreach (explode(",\n", trim($rule[1])) as $one) $rules[trim($one)] = $r[1];
		}
	}
	return isset($rules[$selector]) ? $rules[$selector] : null;
}

function test_design_theme_field_corner_of_a_tall_field_is_at_most_a_surfaces()
{
	$tall = ':where(textarea, select[multiple], select[size]:not([size="1"]))';
	$cap = 'min(var(--pg-radius-input), var(--pg-radius-lg))';
	pg_assert_same($cap, design_theme_field_corner_test_radius('.form-control' . $tall), 'a text area');
	pg_assert_same($cap, design_theme_field_corner_test_radius('.form-select' . $tall), 'an open list');
	foreach (array('sm', 'lg') as $size) {
		$cap = 'min(var(--pg-radius-btn-' . $size . '), var(--pg-radius-lg))';
		foreach (array('.form-control-' . $size, '.form-select-' . $size, '.input-group-' . $size . ' > .form-control', '.input-group-' . $size . ' > .form-select') as $field) {
			pg_assert_same($cap, design_theme_field_corner_test_radius($field . $tall), $field);
		}
	}
}

function test_design_theme_field_corner_beside_a_tall_field_in_a_group()
{
	$has = ':has(> textarea, > select[multiple], > select[size]:not([size="1"]), > .form-floating > textarea)';
	pg_assert_same('min(var(--pg-radius-input), var(--pg-radius-lg))', design_theme_field_corner_test_radius(':where(.input-group' . $has . ') > .input-group-text'), 'the text beside it');
	pg_assert_same('min(var(--pg-radius-btn), var(--pg-radius-lg))', design_theme_field_corner_test_radius(':where(.input-group' . $has . ') > .btn'), 'the button beside it');
	foreach (array('sm', 'lg') as $size) {
		foreach (array('.input-group-text', '.btn') as $part) {
			pg_assert_same('min(var(--pg-radius-btn-' . $size . '), var(--pg-radius-lg))', design_theme_field_corner_test_radius('.input-group-' . $size . ':where(' . $has . ') > ' . $part), $size . ' ' . $part);
		}
	}
}

function test_design_theme_field_corner_of_one_line_is_the_looks_own()
{
	pg_assert_same('var(--pg-radius-input)', design_theme_field_corner_test_radius('.form-control'), 'a field');
	pg_assert_same('var(--pg-radius-input)', design_theme_field_corner_test_radius('.form-select'), 'a closed list');
	pg_assert_same('var(--pg-radius-btn-sm)', design_theme_field_corner_test_radius('.form-control-sm'), 'a small field');
	pg_assert_same('var(--pg-radius-btn-lg)', design_theme_field_corner_test_radius('.form-control-lg'), 'a large field');
}
