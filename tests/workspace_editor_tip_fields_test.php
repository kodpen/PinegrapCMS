<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fields of the writing box's tips on a phone
 * (assets/js/workspace_editor.js). iOS Safari zooms the page in when a field
 * under 16px takes the focus and leaves it zoomed; pg-input is 14px, so the
 * touch field adds ws-tip-touch (16px).
 * Run under Node: tipFieldClass() answers the full-size field on a touch
 * screen and the small one elsewhere. The rest holds the wiring: the link
 * tip's Text and address fields, the find tip's two fields and the fields of
 * the insert menu's windows ask it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_editor_link_keys_test.php');

// A touch screen gets the 16px field, a mouse the small one.
function test_workspace_editor_tip_field_class()
{
	$answer = workspace_editor_link_keys_test_run(array('tipFieldClass'), 'cases.map(function (touch) { return tipFieldClass(touch); })', array(true, false));

	if ($answer === null) {
		return;
	}

	pg_assert_same('pg-input ws-tip-touch', $answer[0], 'A touch screen gets the full-size field');
	pg_assert_same('pg-input pg-input-sm', $answer[1], 'A mouse gets the small field');
}

// The windows of the insert menu: the block's title, the table's formula
// line, the code block's language, the calculation's decimals and unit.
function test_workspace_editor_window_fields_ask_the_class()
{
	$checks = array(
		'titled'     => "field = el('input', tipFieldClass(touchScreen()));",
		'openTable'  => "el('input', tipFieldClass(touchScreen()) + ' ws-sheet-formula')",
		'openCode'   => "el('input', tipFieldClass(touchScreen()) + ' ws-code-language')",
		'openCalc'   => "el('select', tipFieldClass(touchScreen()))",
	);

	foreach ($checks as $name => $needle) {
		$part = workspace_editor_lists_test_function($name);
		pg_assert_true(strpos($part, $needle) !== false, $name . ' builds its field from tipFieldClass()');
		pg_assert_same(false, strpos($part, "'pg-input pg-input-sm"), 'No small field is left in ' . $name);
	}
}

// The link tip and the find tip build their fields from it.
function test_workspace_editor_tip_fields_ask_the_class()
{
	$link = workspace_editor_lists_test_function('openLink');
	$find = workspace_editor_lists_test_function('openFind');

	pg_assert_same(2, substr_count($link, "el('input', tipFieldClass(touchScreen()))"), 'The link tip\'s Text and address fields');
	pg_assert_same(false, strpos($link, "el('input', 'pg-input pg-input-sm')"), 'No small field is left in the link tip');
	pg_assert_same(2, substr_count($find, "el('input', tipFieldClass(touchScreen()))"), 'The find tip\'s find and replace fields');
	pg_assert_same(false, strpos($find, "el('input', 'pg-input pg-input-sm')"), 'No small field is left in the find tip');
}

// A tablet turned, or its keyboard opening, resizes the window: the tip and
// what is typed in it stay, and it is placed again at its text.
function test_workspace_editor_tips_stay_through_a_resize()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_editor.js');
	$start = strpos($source, "window.addEventListener('resize', function () {\n        hideBar();");

	pg_assert_true($start !== false, 'The resize listener is found');
	$listener = substr($source, (int) $start, (int) strpos($source, "\n    });", (int) $start) - (int) $start);

	pg_assert_same(false, strpos($listener, 'hideTip('), 'A resize closes no tip');
	pg_assert_contains('tip.wsPlace();', $listener, 'The open tip is placed again');

	foreach (array('openLink', 'openKeys') as $name) {
		pg_assert_contains('mine.wsPlace = function () {', workspace_editor_lists_test_function($name), $name . ' says where its tip belongs');
	}
}
