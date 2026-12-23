<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the panel under a finger and in a narrow frame: the fields of the
 * record screens, the dialogs and the settings window are 16px on a touch
 * screen so iOS does not zoom in on them, the controls only a mouse uncovers
 * are drawn at rest without one, the Planning Board's bar wraps instead of
 * running off the edge, and a Board card's last line wraps when its parts are
 * wider than the card. Pins assets/css/backend.src.css.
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

// The blocks opened by $head (an at-rule with its condition), joined.
function panel_touch_fields_test_blocks($head)
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	$head .= ' {';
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

// The declarations of every rule whose selector list holds $selector.
function panel_touch_fields_test_rule($css, $selector)
{
	$quoted = preg_quote($selector, '/');

	preg_match_all('/(?:^|[\n,{}])\s*' . $quoted . '\s*(?:,[^{}]*)?\{([^{}]*)\}/', $css, $m);

	return implode("\n", $m[1]);
}

function test_panel_touch_fields_of_records_dialogs_and_settings_take_16px()
{
	$touch = panel_touch_fields_test_blocks('@media (pointer: coarse)');
	$native = ':is(input:not([type="checkbox"], [type="radio"], [type="range"], [type="color"]), select, textarea)';

	foreach (array(
		':is(.pg-input, .pg-input > *, .form-control, .form-ghost, .pg-pfield-input)',
		':is(.pg-settings-body, #pg_settings_sections) ',
	) as $scope) {
		pg_assert_true(
			strpos(panel_touch_fields_test_rule($touch, $scope . $native), 'font-size: var(--pg-text-field-touch)') !== false,
			$scope . ' is 16px on touch'
		);
		pg_assert_true(
			strpos(panel_touch_fields_test_rule($touch, $scope . str_replace(', textarea)', ')', $native)), 'line-height: 1.25') !== false,
			$scope . ' keeps its box in its row'
		);
	}

	// The 32px row fields of a settings pane, whose own rule weighs more.
	pg_assert_true(
		strpos(panel_touch_fields_test_rule($touch, ':is(.pg-settings-body, #pg_settings_sections) .pg-input' . str_replace(', textarea)', ')', $native)), 'font-size: var(--pg-text-field-touch)') !== false,
		'a settings pane row field is 16px on touch'
	);
}

function test_panel_touch_controls_of_a_hover_are_drawn_without_a_mouse()
{
	$touch = panel_touch_fields_test_blocks('@media (hover: none)');

	foreach (array(
		'.ws-board-add' => 'opacity: 1',
		'.ws-board-cell > .ws-board-item:first-child' => 'width: calc(100% - 1.3rem)',
		'.ws-group-more' => 'opacity: .85',
		'.dz-remove' => 'opacity: 1',
		'.ws-nb-item .pg-list-row-quick' => 'display: flex',
	) as $selector => $declaration) {
		pg_assert_true(strpos(panel_touch_fields_test_rule($touch, $selector), $declaration) !== false, $selector . ' shows without a hover');
	}
}

function test_panel_planning_board_bar_wraps_between_a_phone_and_a_wide_frame()
{
	$narrow = panel_touch_fields_test_blocks('@container ws-bar (min-width: 576px) and (max-width: 1000px)');

	pg_assert_true(strpos(panel_touch_fields_test_rule($narrow, '.pg-toolbar.ws-bar-board'), 'flex-wrap: wrap') !== false, 'the bar takes a second row');
}

function test_panel_board_card_last_line_wraps_when_its_parts_do_not_fit()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	$due = panel_touch_fields_test_rule($css, '.ws-pane-board .ws-cb-meta > .ws-cb-due');

	pg_assert_true(strpos(panel_touch_fields_test_rule($css, '.ws-pane-board .ws-cb-meta'), 'flex-wrap: wrap') !== false, 'the line may wrap');
	pg_assert_true(strpos($due, 'flex: 1 1 2.6rem') !== false, 'the date is counted at its shortest, so a line that fits stays one');
	pg_assert_true(strpos($due, 'max-width: max-content') !== false, 'the date never grows past its words');
}
