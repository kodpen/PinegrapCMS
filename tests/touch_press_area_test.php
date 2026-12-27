<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the room a finger has around a small control of the panel: an
 * unseen layer, 44 px high, under a coarse pointer only, that is no wider
 * than the control and moves nothing (backend.src.css).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The coarse pointer block that holds the layer, up to its closing brace.
function touch_press_area_block()
{
	$css = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css'));
	$at = strpos($css, "@media (pointer: coarse) {\n  :where(.pg-icon-button,");
	pg_assert_true($at !== false, 'the block is there');

	return ($at === false) ? '' : substr($css, $at, (int) strpos($css, "\n}\n", $at) - $at);
}

// Each of the small controls is given the layer. The list stands in :where(),
// so a place a screen gives a control of its own (absolute, sticky) wins.
function test_touch_press_area_layer()
{
	$block = touch_press_area_block();
	pg_assert_same(1, preg_match('/:where\(([^{]*)\)::before \{\n([^}]*)\}/', $block, $match), 'one rule draws the layer');
	$list = isset($match[1]) ? $match[1] : '';
	$rule = isset($match[2]) ? $match[2] : '';

	foreach (array('.pg-icon-button', '.pg-list-table-sort', '.pg-gather-toggle', '.ws-side-toggle', '.ws-side-find', '.pg-switch',
		'.pg-dash-btn', '.pg-dash-btn-sm', '.pg-dash-card-edit', '.pg-dash-card-period', '.pg-dash-personal-add',
		'.ws-channels-toggle', '.ws-direct-who', '.ws-head-faces') as $control) {
		pg_assert_true(preg_match('/' . preg_quote($control, '/') . '(?![\w-])/', $list) === 1, $control . ' has the layer');
	}

	pg_assert_contains('height: max(100%, var(--pg-press, 44px));', $rule);
	pg_assert_contains('width: 100%;', $rule, 'never over the control beside it');
	pg_assert_contains('position: absolute;', $rule, 'out of the flow, so nothing moves');
	pg_assert_contains(".ws-head-row > .ws-direct-heading {\n  overflow: visible;\n}", str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css')), 'the heading around a person\'s button does not cut its layer');
}

// The cross is drawn with a mask, which takes a layer out of reach: its room
// is padding, and the margins take the same back.
function test_touch_press_area_close_cross()
{
	$block = touch_press_area_block();

	pg_assert_contains("    margin-block: -10px;\n    padding-block: calc(0.25em + 10px);\n", $block);
	pg_assert_false(strpos((string) preg_replace('/::before \{.*/s', '', $block), '.btn-close'), 'no layer for the cross');
}

// Where the next control stands closer than 44 px, or a scrolling row would
// be made higher, the layer is lower.
function test_touch_press_area_lower_where_controls_stand_close()
{
	$block = touch_press_area_block();

	foreach (array('.pg-toolbar-tools' => 40, '.wsf-palette-rail' => 36, '.wsf-palette-top' => 38, '.pg-assistant-box-row' => 40,
		'.pg-pic-fail' => 36, '.ws-agset-edit' => 32, '.ws-file-tile' => 0) as $place => $height) {
		pg_assert_contains('  ' . $place . " {\n    --pg-press: " . $height . "px;\n  }", $block);
	}

	pg_assert_contains("  .wsf-strip-row {\n    align-self: stretch;\n  }", $block);
}
