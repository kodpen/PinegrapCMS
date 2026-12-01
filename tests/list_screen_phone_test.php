<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel's list screens on a phone: the toolbar's and the
 * list's fields are 16px on a touch screen so iOS does not zoom in on them.
 * Pins assets/css/backend.src.css.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function list_screen_phone_test_css()
{
	return (string) pg_css_bundle_text('assets/css/backend.min.css');
}

// The rules of every block of the sheet opened by $media, joined.
function list_screen_phone_test_blocks($media)
{
	$css = list_screen_phone_test_css();
	$head = '@media ' . $media . ' {';
	$out = '';
	$from = 0;
	$len = strlen($css);

	while (($at = strpos($css, $head, $from)) !== false) {
		$depth = 0;

		for ($i = $at + strlen($head) - 1; $i < $len; $i++) {
			if ($css[$i] === '{') {
				$depth++;
			} elseif ($css[$i] === '}') {
				$depth--;

				if ($depth === 0) {
					break;
				}
			}
		}

		$out .= substr($css, $at, $i - $at + 1) . "\n";
		$from = $i;
	}

	return $out;
}

// The declarations of the first rule whose selector list holds $selector.
function list_screen_phone_test_rule($css, $selector)
{
	$quoted = preg_quote($selector, '/');

	if (!preg_match('/(?:^|[\n,{])\s*' . $quoted . '\s*(?:,[^{}]*)?\{([^}]*)\}/', $css, $m)) {
		return null;
	}

	return $m[1];
}

function test_list_screen_phone_toolbar_fields_take_16px_on_touch()
{
	// The toolbar search and the filter selects were 14px (form-control-sm):
	// iOS zoomed the page in on a tap and left it zoomed.
	$touch = list_screen_phone_test_blocks('(pointer: coarse)');
	$field = ':is(input:not([type="checkbox"], [type="radio"], [type="range"], [type="color"]), select, textarea)';

	foreach (array('.pg-toolbar ', '#button_bar ', '.pg-list-table ') as $scope) {
		$rule = list_screen_phone_test_rule($touch, $scope . $field);
		pg_assert_true($rule !== null, $scope . 'fields have a touch rule');
		pg_assert_true(strpos((string) $rule, 'font-size: var(--pg-text-field-touch)') !== false, $scope . 'fields are 16px on touch');
	}
}
