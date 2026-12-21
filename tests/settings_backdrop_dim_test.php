<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for the Settings window's backdrop: like a drawer's, it only
 * dims the page with the look's scrim and builds no blur layer, and the
 * acrylic look no longer frosts the window's side column or the dialogs a
 * category opens over it. Pins assets/css/backend.src.css.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function settings_backdrop_dim_css()
{
	$css = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/assets/css/backend.src.css');

	return preg_replace('~/\*.*?\*/~s', '', $css);
}

// Every rule whose selector list contains $needle, as [selector, body].
function settings_backdrop_dim_rules($css, $needle)
{
	preg_match_all('/([^{};]*)\{([^{}]*)\}/', $css, $m, PREG_SET_ORDER);
	$rules = array();
	foreach ($m as $rule) {
		if (strpos($rule[1], $needle) !== false) {
			$rules[] = array(trim($rule[1]), $rule[2]);
		}
	}

	return $rules;
}

function test_settings_backdrop_dim_scrim_has_no_blur()
{
	$css = settings_backdrop_dim_css();
	pg_assert_true(preg_match('/\.pg-settings-modal\.dialog \{[^}]*--bs-dialog-backdrop-bg: var\(--pg-scrim\);[^}]*--bs-dialog-backdrop-blur: 0px;/', $css) === 1, 'the Settings window dims with the scrim and zeroes v6\'s blur variable');

	$rules = settings_backdrop_dim_rules($css, 'pg-settings-modal.dialog');
	$none = false;
	$transitions = 0;
	foreach ($rules as $rule) {
		pg_assert_true(stripos($rule[1], 'blur(') === false, 'no Settings window rule blurs: ' . $rule[0]);
		if (strpos($rule[0], '::backdrop') === false) {
			continue;
		}
		if (preg_match('/(^|[\s;])backdrop-filter:\s*none\s*;/', $rule[1])) {
			$none = true;
		}
		if (strpos($rule[1], 'transition') !== false) {
			$transitions++;
			pg_assert_true(strpos($rule[1], 'backdrop-filter') === false, 'the backdrop transition does not animate backdrop-filter: ' . $rule[0]);
			pg_assert_contains('background-color var(--bs-dialog-transition-duration)', $rule[1], 'the backdrop still fades its colour');
		}
	}
	pg_assert_true($none, 'the Settings window\'s backdrop sets backdrop-filter: none, so no filter layer is built');
	pg_assert_true($transitions >= 1, 'the sheet replaces v6\'s backdrop transition for the Settings window');
}

function test_settings_backdrop_dim_acrylic_does_not_frost_the_window()
{
	$css = settings_backdrop_dim_css();
	foreach (array('.pg-sm-side', '#pg_settings_modal_extras', '.pg-settings-modal') as $needle) {
		foreach (settings_backdrop_dim_rules($css, $needle) as $rule) {
			pg_assert_true(stripos($rule[1], 'backdrop-filter: brightness') === false && !preg_match('/backdrop-filter:[^;]*blur\(/', $rule[1]), 'no rule frosts ' . $needle . ': ' . $rule[0]);
		}
	}
	pg_assert_true(strpos($css, 'pg-settings-open') === false, 'the acrylic look no longer swaps the Settings window\'s scrim');
}
