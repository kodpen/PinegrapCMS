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
	pg_assert_contains('name: titling.title,', $part, 'The title is the head\'s name');
	pg_assert_contains('placeholder: untitled,', $part, 'Emptied, it stores no title and shows "Untitled calculation"');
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
	pg_assert_contains('name: titling.title,', $part, 'The title is the head\'s name');
	pg_assert_contains('placeholder: untitled,', $part, 'Emptied, it stores no title and shows "Untitled table"');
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

// The table window's history: a change keeps the state before it, Undo
// gives it back and keeps the state it left for Redo, a new change drops
// what could be redone, at most 100 steps stay.
function test_workspace_editor_table_history()
{
	$answer = workspace_editor_block_windows_test_run(
		array('tableHistory'),
		array(),
		"(function () { var h = tableHistory(3); var out = [h.canUndo(), h.canRedo()];"
		. " h.record('a'); h.record('b'); out.push(h.canUndo(), h.canRedo());"
		. " out.push(h.undo('c'), h.undo('b'), h.undo('a'), h.canUndo(), h.canRedo());"
		. " out.push(h.redo('a'), h.redo('b'), h.redo('c'), h.canRedo());"
		. " h.undo('c'); h.record('d'); out.push(h.canRedo(), h.undo('e'));"
		. " var l = tableHistory(3); ['1', '2', '3', '4', '5'].forEach(function (s) { l.record(s); });"
		. " out.push(l.undo('6'), l.undo('5'), l.undo('4'), l.undo('3'));"
		. " return out; })()"
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(false, false), array_slice($answer, 0, 2), 'Nothing to undo or redo at the start: both buttons dim');
	pg_assert_same(array(true, false), array_slice($answer, 2, 2), 'A change can be undone');
	pg_assert_same(array('b', 'a', null, false, true), array_slice($answer, 4, 5), 'Undo walks back one step a press and stops at the start');
	pg_assert_same(array('b', 'c', null, false), array_slice($answer, 9, 4), 'Redo walks ahead again and stops at the end');
	pg_assert_same(array(false, 'd'), array_slice($answer, 13, 2), 'A new change drops what could be redone and is the next undo');
	pg_assert_same(array('5', '4', '3', null), array_slice($answer, 15, 4), 'Only the last steps up to the limit stay');
}

// The keys of the history: Ctrl+Z (Cmd on a Mac) undoes, Ctrl+Y and
// Ctrl+Shift+Z redo; any other key is none of them.
function test_workspace_editor_table_history_key()
{
	$answer = workspace_editor_block_windows_test_run(
		array('tableHistoryKey'),
		array(),
		"[tableHistoryKey({ key: 'z', ctrlKey: true }), tableHistoryKey({ key: 'Z', metaKey: true, shiftKey: true }), tableHistoryKey({ key: 'y', ctrlKey: true }),"
		. " tableHistoryKey({ key: 'z' }), tableHistoryKey({ key: 'z', ctrlKey: true, altKey: true }), tableHistoryKey({ key: 'c', ctrlKey: true })]"
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('undo', 'redo', 'redo', '', '', ''), $answer);
}

// Moving a column carries its header, its cells and its alignment; moving
// a row carries its cells. The header row does not move; a move past an
// end is refused; a formula's text stays as it was written.
function test_workspace_editor_table_move()
{
	$answer = workspace_editor_block_windows_test_run(
		array('tableMove'),
		array(),
		"(function () { var m = function () { return { head: ['A', 'B', 'C'], align: ['', 'right', 'center'], rows: [['1', '2', '=A2+B2'], ['4', '5', '6']] }; };"
		. " var out = []; var a = m(); out.push(tableMove(a, 'column', 2, -1), a);"
		. " var b = m(); out.push(tableMove(b, 'row', 0, 1), b);"
		. " var c = m(); out.push(tableMove(c, 'column', 0, -1), tableMove(c, 'column', 2, 1), tableMove(c, 'row', 1, 1), tableMove(c, 'row', 0, -1), tableMove(c, 'row', -1, 1), c);"
		. " return out; })()"
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(true, $answer[0], 'Column C moves left');
	pg_assert_same(array('head' => array('A', 'C', 'B'), 'align' => array('', 'center', 'right'), 'rows' => array(array('1', '=A2+B2', '2'), array('4', '6', '5'))), $answer[1], 'The header, the cells and the alignment go with it; the formula is not rewritten');
	pg_assert_same(true, $answer[2], 'Row 2 moves down');
	pg_assert_same(array(array('4', '5', '6'), array('1', '2', '=A2+B2')), $answer[3]['rows'], 'The row\'s cells go with it');
	pg_assert_same(array('A', 'B', 'C'), $answer[3]['head'], 'The header row stays');
	pg_assert_same(array(false, false, false, false, false), array_slice($answer, 4, 5), 'Shut at the ends, and the header row does not move');
	pg_assert_same(array('head' => array('A', 'B', 'C'), 'align' => array('', 'right', 'center'), 'rows' => array(array('1', '2', '=A2+B2'), array('4', '5', '6'))), $answer[9], 'A refused move changes nothing');
}

// Cells copied in a sheet (rows of tab-separated cells) fill the grid from
// the chosen cell, right and down; the table grows up to its limits and
// what does not fit is left out and told.
function test_workspace_editor_table_paste()
{
	$answer = workspace_editor_block_windows_test_run(
		array('tableClipboardRows', 'tablePaste'),
		array(),
		"(function () { var label = function (n) { return 'Column ' + n; }; var m = function () { return { head: ['A', 'B'], align: ['', 'right'], rows: [['1', '2'], ['3', '4']] }; };"
		. " var out = []; var a = m(); out.push(tablePaste(a, 'x\\ty\\r\\nz\\tw\\n', 1, 0, 12, 200, label), a);"
		. " var b = m(); out.push(tablePaste(b, 'p\\tq\\tr\\ns\\tt\\tu\\nv', 1, 1, 3, 3, label), b);"
		. " var c = m(); out.push(tablePaste(c, 'Name\\tCost', -1, 0, 12, 200, label), c);"
		. " var d = m(); out.push(tablePaste(d, 'one', 0, 1, 12, 200, label), d);"
		. " var e = m(); out.push(tablePaste(e, '', 0, 0, 12, 200, label), e);"
		. " return out; })()"
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('changed' => true, 'cut' => false), $answer[0], 'A range that fits');
	pg_assert_same(array(array('1', '2'), array('x', 'y'), array('z', 'w')), $answer[1]['rows'], 'Filled from the chosen cell right and down, a row added for it');
	pg_assert_same(array('changed' => true, 'cut' => true), $answer[2], 'What does not fit is told');
	pg_assert_same(array('A', 'B', 'Column 3'), $answer[3]['head'], 'A column added up to the limit, named as a new one');
	pg_assert_same(array('', 'right', ''), $answer[3]['align'], 'The new column has no alignment');
	pg_assert_same(array(array('1', '2', ''), array('3', 'p', 'q'), array('', 's', 't')), $answer[3]['rows'], 'Rows up to the limit; the rest is left out');
	pg_assert_same(array('Name', 'Cost'), $answer[5]['head'], 'Pasted on the header row, the first line is the header');
	pg_assert_same(array(array('1', 'one'), array('3', '4')), $answer[7]['rows'], 'One value fills the chosen cell');
	pg_assert_same(array('changed' => false, 'cut' => false), $answer[8], 'An empty paste changes nothing');
}

// A sheet puts a cell holding a line break or a quote on the clipboard as a
// quoted field ("" for a quote inside); it is read as one cell, its line
// break a space, and plain tab-separated text pastes as before.
function test_workspace_editor_table_paste_quoted_cells()
{
	$answer = workspace_editor_block_windows_test_run(
		array('tableClipboardRows', 'tablePaste'),
		array(),
		"(function () { var label = function (n) { return 'Column ' + n; }; var m = function () { return { head: ['A', 'B'], align: ['', ''], rows: [['1', '2'], ['3', '4']] }; };"
		. " var out = [];"
		. " var a = m(); out.push(tablePaste(a, '\"Kira\\nOcak\"\\t100\\r\\nAidat\\t50\\r\\n', 0, 0, 12, 200, label), a);"
		. " var b = m(); out.push(tablePaste(b, '\"Kira\\r\\nOcak\"\\t100\\r\\nAidat\\t50\\r\\n', 0, 0, 12, 200, label), b);"
		. " var c = m(); out.push(tablePaste(c, '\"5\"\" pipe\\nlong\"\\t\"say \"\"hi\"\"\"\\r\\n', 0, 0, 12, 200, label), c);"
		. " var d = m(); out.push(tablePaste(d, 'x\\ty\\r\\nz\\tw\\r\\n', 0, 0, 12, 200, label), d);"
		. " var e = m(); out.push(tablePaste(e, 'one\\r\\n', 1, 1, 12, 200, label), e);"
		. " var f = m(); out.push(tablePaste(f, '5\" pipe\\t\"open', 0, 0, 12, 200, label), f);"
		. " return out; })()"
	);

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('changed' => true, 'cut' => false), $answer[0], 'A quoted cell with a line break pastes');
	pg_assert_same(array(array('Kira Ocak', '100'), array('Aidat', '50')), $answer[1]['rows'], 'Two rows, the quoted cell one cell without its quotes');
	pg_assert_same(array(array('Kira Ocak', '100'), array('Aidat', '50')), $answer[3]['rows'], 'A CRLF inside the quotes is one line break too');
	pg_assert_same(array(array('5" pipe long', 'say "hi"'), array('3', '4')), $answer[5]['rows'], 'Doubled quotes inside a quoted cell are one quote');
	pg_assert_same(array(array('x', 'y'), array('z', 'w')), $answer[7]['rows'], 'A plain tab-separated block pastes as before');
	pg_assert_same(array(array('1', '2'), array('3', 'one')), $answer[9]['rows'], 'A single cell fills the chosen cell');
	pg_assert_same(array(array('5" pipe', '"open'), array('3', '4')), $answer[11]['rows'], 'A quote that does not open a quoted cell stays as written');
}

// The table window keeps a history: Undo and Redo in the head, dim at the
// ends; Ctrl+Z and Ctrl+Y; the moves in a letter's and a number's menu; a
// paste on a chosen cell fills the grid, one written in takes it as text.
function test_workspace_editor_table_window_history_wiring()
{
	$part = workspace_editor_lists_test_function('openTable');

	pg_assert_contains('undo: {', $part, 'Undo and Redo in the head');
	pg_assert_contains('history = tableHistory(100)', $part, 'At most 100 steps');
	pg_assert_contains('win.head.setUndo(history.canUndo(), history.canRedo());', $part, 'The buttons are dim at the ends');
	pg_assert_contains('tableHistoryKey(event)', $part, 'Ctrl+Z and Ctrl+Y');
	pg_assert_contains("t('move_left')", $part, 'Move left in a column\'s menu');
	pg_assert_contains("t('move_right')", $part, 'Move right in a column\'s menu');
	pg_assert_contains("t('move_up')", $part, 'Move up in a row\'s menu');
	pg_assert_contains("t('move_down')", $part, 'Move down in a row\'s menu');
	pg_assert_contains("addEventListener('paste'", $part, 'A paste on the grid');
	pg_assert_contains('tablePaste(model, ', $part, 'fills it from the chosen cell');
	pg_assert_contains("t('table_paste_cut', MAX_COLUMNS, MAX_ROWS)", $part, 'The status line tells what was left out');
}
