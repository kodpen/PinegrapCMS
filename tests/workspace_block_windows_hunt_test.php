<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the writing box's block windows
 * (assets/js/workspace_editor.js), run under Node: the main button's word a
 * writing box hands to the windows it opens (a code block started by typing
 * ``` in a note's box is added to the note), the Checklist window's markup
 * (an item of spaces only is left out) and the Calculation window's
 * decimals (read and offered up to the server's 6, so an Update keeps
 * them).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_editor_block_windows_test.php');

// The word a writing box gives its block windows: its slash inserts' word,
// '' for a box without one; every way a box opens a window passes it.
function test_workspace_block_windows_box_insert_label()
{
	$answer = workspace_editor_block_windows_test_run(
		array('boxInsertLabel'),
		array(),
		"[boxInsertLabel({ slashInserts: { insertLabel: 'Add to the note' } }), boxInsertLabel({ slashInserts: true }), boxInsertLabel({}), boxInsertLabel(null)]"
	);

	if ($answer !== null) {
		pg_assert_same(array('Add to the note', '', '', ''), $answer, 'A note\'s box names its word; any other box none');
	}

	$fence = workspace_editor_lists_test_method('fenceCheck');

	pg_assert_contains("{ insertLabel: boxInsertLabel(self.options) }", $fence, '``` typed in a note\'s box opens the code window with the note\'s word');

	$open = workspace_editor_lists_test_function('open');

	pg_assert_contains('openChecklist(markup, done, options);', $open, 'open() hands its options to the Checklist window');
	pg_assert_contains('openCode(markup, done, options);', $open, 'open() hands its options to the Code block window');
}

// The Checklist window's markup: an item a line, ticked ones with x; an
// empty item and one of spaces only are left out.
function test_workspace_block_windows_checklist_markup()
{
	$answer = workspace_editor_block_windows_test_run(
		array('checklistMarkup'),
		array(),
		"[checklistMarkup([{ checked: false, text: 'Milk' }, { checked: true, text: '**Eggs**' }]),"
		. " checklistMarkup([{ checked: false, text: 'Milk' }, { checked: false, text: '   ' }, { checked: true, text: '' }]),"
		. " checklistMarkup([{ checked: false, text: ' ' }]),"
		. " checklistMarkup([{ checked: false, text: 'Bread ' }])]"
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same("- [ ] Milk\n- [x] **Eggs**", $answer[0], 'Each item a line, a ticked one with x');
	pg_assert_same('- [ ] Milk', $answer[1], 'An item of spaces only is left out like an empty one');
	pg_assert_same('', $answer[2], 'A list of one space is no list');
	pg_assert_same('- [ ] Bread', $answer[3], 'Spaces at an item\'s end are not written');
}

// The Calculation window reads a block's decimals as the server does (any
// figure, at most 6) and its list offers 0 to 6, so a block written with 5
// or 6 decimals keeps them when it is updated.
function test_workspace_block_windows_calc_decimals()
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return;
	}

	$var = workspace_editor_lists_test_var('CALC_MAX_DECIMALS');

	pg_assert_contains('CALC_MAX_DECIMALS = 6;', $var, 'The most decimals is the server\'s 6');

	$answer = workspace_editor_block_windows_test_run(
		array('calcOptions', 'calcDecimalChoices'),
		array(),
		"(function () { (0, eval)(" . json_encode($var) . "); return [calcOptions('ondalık=5').decimals, calcOptions('decimals=6 unit=TL'), calcOptions('ondalik=8').decimals,"
		. " calcOptions('decimals=12').decimals, calcOptions('ondalik=x').decimals, calcDecimalChoices('Auto').map(function (c) { return c[0]; })]; })()"
	);

	pg_assert_same('5', $answer[0], '5 decimals are read');
	pg_assert_same(array('decimals' => '6', 'unit' => 'TL'), $answer[1], '6 decimals and the unit are read');
	pg_assert_same('6', $answer[2], 'More than 6 is 6, as the server shows it');
	pg_assert_same('6', $answer[3], 'Two figures are read too');
	pg_assert_same('', $answer[4], 'No figure: automatic');
	pg_assert_same(array('', '0', '1', '2', '3', '4', '5', '6'), $answer[5], 'The list offers automatic and 0 to 6');
	pg_assert_contains("calcDecimalChoices(t('calc_decimals_auto'))", workspace_editor_lists_test_function('openCalc'), 'The window draws its list from it');
}
