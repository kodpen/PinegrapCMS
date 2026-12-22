<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for a drawer's backdrop: it only dims the page behind with
 * the look's scrim. Bootstrap 6 also blurs it 8 px and animates the blur,
 * which builds a filter layer over the whole page on every open and makes
 * the drawer stutter. Pins assets/css/backend.src.css.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function drawer_backdrop_dim_css()
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/css/backend.src.css');
}

// Every rule of the sheet whose selector list names a drawer's ::backdrop,
// as selector => body.
function drawer_backdrop_dim_rules($css)
{
	$css = preg_replace('~/\*.*?\*/~s', '', $css);
	preg_match_all('/([^{};]*drawer::backdrop[^{};]*)\{([^{}]*)\}/', $css, $m, PREG_SET_ORDER);
	$rules = array();
	foreach ($m as $rule) {
		$rules[] = array(trim($rule[1]), $rule[2]);
	}

	return $rules;
}

function test_drawer_backdrop_dim_has_no_blur()
{
	$rules = drawer_backdrop_dim_rules(drawer_backdrop_dim_css());
	pg_assert_true(count($rules) >= 2, 'the sheet has its own drawer backdrop rules');

	$none = false;
	foreach ($rules as $rule) {
		pg_assert_true(stripos($rule[1], 'blur(') === false, 'no drawer backdrop rule blurs: ' . $rule[0]);
		if (preg_match('/(^|[\s;])backdrop-filter:\s*none\s*;/', $rule[1]) && strpos($rule[0], '.drawer::backdrop') !== false) {
			$none = true;
		}
	}
	pg_assert_true($none, 'the drawer backdrop sets backdrop-filter: none, so no filter layer is built');
}

function test_drawer_backdrop_dim_transition_leaves_out_the_filter()
{
	$transitions = 0;
	foreach (drawer_backdrop_dim_rules(drawer_backdrop_dim_css()) as $rule) {
		if (strpos($rule[1], 'transition') === false) {
			continue;
		}
		$transitions++;
		pg_assert_true(strpos($rule[1], 'backdrop-filter') === false, 'the backdrop transition does not animate backdrop-filter: ' . $rule[0]);
		pg_assert_contains('background-color var(--bs-drawer-transition-duration)', $rule[1], 'the backdrop still fades its colour');
	}
	pg_assert_true($transitions >= 1, 'the sheet replaces v6\'s backdrop transition');
}

function test_drawer_backdrop_dim_uses_the_scrim()
{
	$css = drawer_backdrop_dim_css();
	pg_assert_contains("  --bs-drawer-backdrop-bg: var(--pg-scrim);\n", $css, 'the drawer backdrop dims with the look\'s scrim');
	pg_assert_contains("  --bs-drawer-backdrop-blur: 0px;\n", $css, 'v6\'s blur variable is zeroed for anything else reading it');
	pg_assert_true(preg_match('/--pg-scrim:\s*light-dark\(rgba\(22, 27, 38, 0\.3\), rgba\(3, 4, 7, 0\.6\)\);/', $css) === 1, 'the scrim is 30% in the light theme, 60% in the dark');
	pg_assert_true(preg_match('/\.software-menu-backdrop \{[^}]*background: var\(--pg-scrim\);/', $css) === 1, 'the main menu\'s phone drawer dims with the same scrim');
}
