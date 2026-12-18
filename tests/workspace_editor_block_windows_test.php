<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the frame of the writing box's block windows
 * (assets/js/workspace_editor.js): the Checklist and Code block windows take
 * the document head (pgDocHead.build()) in place of a title bar and a foot.
 * Run under Node: windowMain() names the head's main button ("Add to the
 * note" from My Notes, "Add to the message" from a writing box, "Update"
 * for a block opened again) and gates it, so it stays dim until something
 * changed. The rest holds the wiring: the head is the dialog's first child,
 * the body its second, no header and no foot; a page without the head's
 * script keeps the old frame.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/workspace_editor_lists_test.php');

// Runs the named functions of the editor under Node with the words given
// and prints what `tail` returns; null without Node.
function workspace_editor_block_windows_test_run($names, $words, $tail)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$script = "'use strict';\nvar S = " . json_encode($words) . ";\n";

	foreach ($names as $name) {
		$part = workspace_editor_lists_test_function($name);
		pg_assert_true($part !== '', $name . ' is found');
		$script .= $part;
	}

	$script .= "\nconsole.log(JSON.stringify(" . $tail . "));\n";

	$file = tempnam(sys_get_temp_dir(), 'pgwsbw');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);

	$printed = implode("\n", $out);
	pg_assert_same(0, $code, $printed);
	$answer = json_decode($printed, true);
	pg_assert_true(is_array($answer), 'Node printed JSON: ' . $printed);

	return is_array($answer) ? $answer : array();
}

// The main button's word: the caller's for a new block (My Notes passes
// "Add to the note"), "Add to the message" when it passes none, "Update"
// for a block opened again. Always gated.
function test_workspace_editor_block_window_main_word_and_gate()
{
	$words = array('insert_to_message' => 'Add to the message', 'insert_to_note' => 'Add to the note', 'update_block' => 'Update');
	$answer = workspace_editor_block_windows_test_run(
		array('t', 'windowMain'),
		$words,
		"[windowMain(true, 'Add to the note'), windowMain(true, ''), windowMain(true), windowMain(false, 'Add to the note'), windowMain(false, '')]"
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same('Add to the note', $answer[0]['label'], 'A new block from My Notes is added to the note');
	pg_assert_same('Add to the message', $answer[1]['label'], 'A new block from a writing box is added to the message');
	pg_assert_same('Add to the message', $answer[2]['label'], 'No word given: the message');
	pg_assert_same('Update', $answer[3]['label'], 'A block opened again is updated, whoever opened it');
	pg_assert_same('Update', $answer[4]['label'], 'A block opened again from a writing box is updated');

	foreach ($answer as $index => $main) {
		pg_assert_same(true, $main['gate'], 'The main button is dim until something changed (' . $index . ')');
		pg_assert_same('bi-check2', $main['icon'], 'The main button keeps its tick (' . $index . ')');
	}
}

// The checklist's meta counts its items: one, or many.
function test_workspace_editor_checklist_meta()
{
	$words = array('checklist_count_one' => '{1} item', 'checklist_count' => '{1} items');
	$answer = workspace_editor_block_windows_test_run(array('t', 'checklistMeta'), $words, '[checklistMeta(1), checklistMeta(3), checklistMeta(0)]');

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('1 item', '3 items', '0 items'), $answer, 'The item count as the head\'s meta');
}

// The frame: the head first, the body second, no header and no foot; the
// close goes through the dialog's hide, which asks while changed; a change
// lights the state and the main button.
function test_workspace_editor_block_window_frame_wiring()
{
	$modal = workspace_editor_lists_test_function('modal');

	pg_assert_contains('window.pgDocHead.build(', $modal, 'The frame builds the document head');
	pg_assert_contains('node.appendChild(head.root);', $modal, 'The head is the dialog\'s first child');
	pg_assert_contains("node.appendChild(el('div', 'dialog-body'));", $modal, 'The body is its second');
	pg_assert_contains('if (!headed) {', $modal, 'Without the head\'s script the old frame stays');
	pg_assert_contains('onClick: function () { pgUI.dialog.hide(node); }', $modal, 'Close goes through the dialog\'s hide, which asks first');
	pg_assert_contains("head.setState(changed ? 'unsaved' : null);", $modal, 'The state shows "Unsaved changes" from the first change');
	pg_assert_contains('head.setMain({ dirty: changed });', $modal, 'The main button lights up on a change');

	foreach (array('openChecklist' => 'bi-ui-checks', 'openCode' => 'bi-code-slash') as $name => $icon) {
		$part = workspace_editor_lists_test_function($name);
		pg_assert_contains("icon: '" . $icon . "'", $part, $name . ' draws its tile');
		pg_assert_contains('main: windowMain(!markup, (options || {}).insertLabel)', $part, $name . ' asks windowMain() for its main button');
		pg_assert_same(false, strpos($part, 'footerButtons('), $name . ' has no foot');
		pg_assert_same(false, strpos($part, 'undo:'), $name . ' has no Undo in the head');
	}
}

// The calculation's meta counts its written lines; blank ones do not count.
function test_workspace_editor_calc_meta()
{
	$words = array('calc_lines_one' => '{1} line', 'calc_lines' => '{1} lines');
	$answer = workspace_editor_block_windows_test_run(
		array('t', 'calcMeta'),
		$words,
		"[calcMeta('Rent = 1'), calcMeta('Rent = 1\\n\\n  \\nDues = 2\\nTotal = Rent + Dues\\n'), calcMeta('')]"
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('1 line', '3 lines', '0 lines'), $answer, 'The line count as the head\'s meta');
}

// A window whose head carries the title keeps it without a field: the
// title read from the block, renamed with set(), put back above the block;
// an emptied title leaves the block bare.
function test_workspace_editor_titled_without_field()
{
	$answer = workspace_editor_block_windows_test_run(
		array('titleSplit', 'titled'),
		array(),
		"(function () { globalThis.TITLE = /^\\s*:::\\s+(\\S.*)$/; var out = []; var one = titled('::: Costs\\n```hesap\\na = 1\\n```', function (r) { out.push(r); });"
		. " out.push(one.title, one.markup, one.value()); one.set('  Monthly   costs '); out.push(one.value()); one.done('B');"
		. " one.set(''); one.done('B'); one.set('Kept'); one.done(''); return out; })()"
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same('Costs', $answer[0], 'The title is read from the block');
	pg_assert_same("```hesap\na = 1\n```", $answer[1], 'The block without its title line');
	pg_assert_same('Costs', $answer[2], 'The title before a rename');
	pg_assert_same('  Monthly   costs ', $answer[3], 'set() keeps the name as given');
	pg_assert_same("::: Monthly costs\nB", $answer[4], 'The renamed title goes back above the block, its spaces made one');
	pg_assert_same('B', $answer[5], 'An emptied title leaves the block bare');
	pg_assert_same('', $answer[6], 'An empty block stays empty, title or not');
}

// The Calculation window on the frame: its tile, the title as the head's
// name, Undo and Redo of the writing area, the main button in the head and
// no foot; Group, Hide, Blank line and Remark as icon buttons; the hint as
// the status line at the foot; the dialog opens on the writing area.
function test_workspace_editor_calc_window_wiring()
{
	$part = workspace_editor_lists_test_function('openCalc');

	pg_assert_contains("kind: { icon: 'bi-calculator', tone: 'violet'", $part, 'The calculation\'s tile');
	pg_assert_contains('name: titling.title || untitled,', $part, 'The title is the head\'s name, "Untitled calculation" without one');
	pg_assert_contains("titling.set(name === untitled ? '' : name);", $part, 'A rename in the head is the block\'s title');
	pg_assert_contains('undo: {', $part, 'Undo and Redo in the head');
	pg_assert_contains('command(which);', $part, 'They walk the writing area\'s own history');
	pg_assert_contains('main: windowMain(!markup, options.insertLabel)', $part, 'The main button from windowMain()');
	pg_assert_contains('win.onMain(function () {', $part, 'The main button in the head');
	pg_assert_same(false, strpos($part, 'footerButtons('), 'No foot');
	pg_assert_contains('titling.attach(win);', $part, 'Without the head\'s script the title field stays');

	foreach (array('calc_group', 'calc_hide', 'calc_gap', 'calc_remark') as $key) {
		pg_assert_contains("iconTool('", $part, 'Icon buttons are drawn');
		pg_assert_true((bool) preg_match("/iconTool\\('bi-[a-z-]+', t\\('" . $key . "'\\), t\\('" . $key . "_help'\\)/", $part), $key . ' is an icon button named by its word');
	}

	pg_assert_contains("el('div', 'office-note office-status ws-calc-hint', t('calc_hint'))", $part, 'The hint is the status line');
	pg_assert_same(false, strpos($part, "'form-text mt-0 mb-3', t('calc_hint')"), 'The hint is no longer above the area');
	pg_assert_contains('area.autofocus = true;', $part, 'The dialog opens on the writing area, not on the head\'s name');
}

// The table window's head meta: its columns and rows, the header row
// counted, "column" for a table of one column.
function test_workspace_editor_table_meta()
{
	$words = array('table_size' => '{1} columns × {2} rows', 'table_size_one_column' => '{1} column × {2} rows');
	$answer = workspace_editor_block_windows_test_run(array('t', 'tableMeta'), $words, '[tableMeta(4, 5), tableMeta(1, 2), tableMeta(12, 201)]');

	if ($answer === null) {
		return;
	}

	pg_assert_same('4 columns × 5 rows', $answer[0]);
	pg_assert_same('1 column × 2 rows', $answer[1]);
	pg_assert_same('12 columns × 201 rows', $answer[2]);
}

// The table window in the Excel editor's parts: the head (tile, title as
// the name, size, main button), the bar with the alignment as one
// segmented control and no delete buttons, the formula line, the grid,
// the status line with the limits; the letters and numbers open their
// menus; a cell is chosen, then written in.
function test_workspace_editor_table_window_wiring()
{
	$part = workspace_editor_lists_test_function('openTable');

	pg_assert_contains("kind: { icon: 'bi-table', tone: 'teal'", $part, 'The table\'s tile');
	pg_assert_contains('name: titling.title || untitled,', $part, 'The title is the head\'s name, "Untitled table" without one');
	pg_assert_contains("titling.set(name === untitled ? '' : name);", $part, 'A rename in the head is the block\'s title');
	pg_assert_contains("name.title = t('block_title_help');", $part, 'The name\'s tooltip is the title field\'s old help');
	pg_assert_contains('main: windowMain(fresh, options.insertLabel)', $part, 'The main button from windowMain()');
	pg_assert_contains('win.onMain(function () {', $part, 'The main button in the head');
	pg_assert_same(false, strpos($part, 'footerButtons('), 'No foot of its own');
	pg_assert_contains('titling.attach(win);', $part, 'Without the head\'s script the title field stays');
	pg_assert_contains("el('div', 'office-format')", $part, 'The bar is the Excel editor\'s');
	pg_assert_contains("tools.setAttribute('role', 'toolbar');", $part);
	pg_assert_contains("el('span', 'pg-seg')", $part, 'The alignments are one segmented control');
	pg_assert_contains("'pg-button pg-button-quiet pg-button-sm office-functions'", $part, '"Functions" opens the ready formulas');
	pg_assert_same(false, strpos($part, 'ws-tool-danger'), 'The delete buttons left the bar');
	pg_assert_same(false, strpos($part, 'ws-table-tools-gap'), 'No dividers in the bar');
	pg_assert_contains("el('table', 'office-sheet')", $part, 'The grid is the Excel editor\'s');
	pg_assert_contains("table.setAttribute('role', 'grid');", $part);
	pg_assert_contains("el('div', 'office-note office-status', t('table_status', MAX_COLUMNS, MAX_ROWS))", $part, 'One status line with the limits');
	pg_assert_contains("el('button', 'office-head', text)", $part, 'Letters and numbers are buttons');
	pg_assert_contains("el('div', 'menu show office-head-menu')", $part, 'They open the Excel editor\'s menu');
	pg_assert_contains("t('table_delete_column_named', sheetLetter(column))", $part, 'The column menu deletes that column by its letter');
	pg_assert_contains("cell.classList.add('office-selected');", $part, 'The chosen cell is framed');
	pg_assert_contains("cell.classList.add('office-editing');", $part, 'Written in, it is the editor');
	pg_assert_contains('stopEdit(false);', $part, 'Escape puts the old text back');
}
