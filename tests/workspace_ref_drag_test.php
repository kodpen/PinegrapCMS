<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Workspace record dragged into a writing box
 * (assets/js/workspace_ref_drag.js). Under Node: the tag a dragged row
 * carries, how it is read back from the drag, where it goes in a plain
 * box's text and which drop effect the drag allows. The rest holds the
 * wiring: the rows that carry a tag, the menus' "Ask the assistant", the
 * bundle and the texts.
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

function workspace_ref_drag_test_file($path)
{
	return (string) @pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

// Runs the module's pure functions on each call under Node and answers
// what they gave; null when Node is not installed.
function workspace_ref_drag_test_run($calls)
{
	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$source = workspace_ref_drag_test_file('assets/js/workspace_ref_drag.js');
	pg_assert_true($source !== '', 'workspace_ref_drag.js is found');

	if ($source === '') {
		return array();
	}

	$script = "'use strict';\nvar window = {};\n" . $source
		. "\nvar pure = window.PGWsRefDrag.pure;\nvar calls = " . json_encode($calls) . ";\n"
		. "console.log(JSON.stringify(calls.map(function (one) { var got = pure[one[0]].apply(null, one[1]); return got === undefined ? null : got; })));\n";

	$file = tempnam(sys_get_temp_dir(), 'pgwsref');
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

// The tag a row carries: the token the # list writes, for the kinds of the
// Workspace's own things; anything else carries none.
function test_workspace_ref_drag_token()
{
	$answer = workspace_ref_drag_test_run(array(
		array('token', array('task', 12)),
		array('token', array('plan', '7')),
		array('token', array('message', 9816)),
		array('token', array('task', 0)),
		array('token', array('task', -3)),
		array('token', array('Task', 12)),
		array('token', array('task"><b', 12)),
		array('token', array('task', '12abc')),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('<#task:12>', '<#plan:7>', '<#message:9816>', '', '', '', '', ''), $answer);
}

// What a drop reads back: the record's tag, its shown words and icon, or
// nothing for a drag that is not a well-formed record.
function test_workspace_ref_drag_parse()
{
	$answer = workspace_ref_drag_test_run(array(
		array('parse', array('{"token":"<#task:12>","label":"Fix the cart","icon":"bi-check2-square"}')),
		array('parse', array('{"token":"<#task:12>"}')),
		array('parse', array('{"token":"<@user:3>","label":"Ayşe"}')),
		array('parse', array('{"token":"<#task:12> and more","label":"x"}')),
		array('parse', array('not json')),
		array('parse', array('')),
		array('parse', array('{"token":"<#task:12>","label":"x","icon":"bi-x\\" onclick=\\"y"}')),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('token' => '<#task:12>', 'label' => 'Fix the cart', 'icon' => 'bi-check2-square'), $answer[0], 'a full drag');
	pg_assert_same(array('token' => '<#task:12>', 'label' => '<#task:12>', 'icon' => ''), $answer[1], 'no label: the tag stands for itself');
	pg_assert_same(null, $answer[2], 'a person is not a record');
	pg_assert_same(null, $answer[3], 'one tag and nothing else');
	pg_assert_same(null, $answer[4], 'not JSON');
	pg_assert_same(null, $answer[5], 'empty');
	pg_assert_same('', $answer[6]['icon'], 'an icon that is not one class is dropped');
}

// A drag of several: each is read as one is, ten at most, one tag once; the
// number that stayed behind is a whole number.
function test_workspace_ref_drag_parse_several()
{
	$many = array();

	for ($i = 1; $i <= 12; $i++) {
		$many[] = array('token' => '<#file:' . $i . '>', 'label' => 'F' . $i);
	}

	$answer = workspace_ref_drag_test_run(array(
		array('parse', array(json_encode(array('token' => '<#file:2>', 'refs' => array(array('token' => '<#file:1>'), array('token' => 'x'), array('token' => '<#file:1>'), null), 'left' => 3)))),
		array('parse', array(json_encode(array('token' => '<#file:2>', 'refs' => $many, 'left' => '<b>')))),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(array('token' => '<#file:1>', 'label' => '<#file:1>', 'icon' => '')), $answer[0]['refs'] ?? null, 'what is a tag, once');
	pg_assert_same(3, $answer[0]['left'] ?? null);
	pg_assert_same(10, count($answer[1]['refs'] ?? array()), 'ten at most');
	pg_assert_same(0, $answer[1]['left'] ?? null, 'not a number');
}

// A plain box (the Assistant column's): the tag goes in at the caret, with a
// space between it and the words on either side, and the caret after it.
function test_workspace_ref_drag_text_insert()
{
	$answer = workspace_ref_drag_test_run(array(
		array('textInsert', array('', 0, 0, '<#task:12>')),
		array('textInsert', array('Look at', 7, 7, '<#task:12>')),
		array('textInsert', array('Look at ', 8, 8, '<#task:12>')),
		array('textInsert', array('Look at  please', 8, 8, '<#task:12>')),
		array('textInsert', array('Look atplease', 7, 7, '<#task:12>')),
		array('textInsert', array('Look at THIS please', 8, 12, '<#task:12>')),
		array('textInsert', array('abc', 9, 2, '<#task:12>')),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('value' => '<#task:12> ', 'caret' => 11), $answer[0], 'an empty box');
	pg_assert_same(array('value' => 'Look at <#task:12> ', 'caret' => 19), $answer[1], 'after a word');
	pg_assert_same(array('value' => 'Look at <#task:12> ', 'caret' => 19), $answer[2], 'after a space');
	pg_assert_same(array('value' => 'Look at <#task:12> please', 'caret' => 18), $answer[3], 'before a space');
	pg_assert_same(array('value' => 'Look at <#task:12> please', 'caret' => 19), $answer[4], 'between two words');
	pg_assert_same(array('value' => 'Look at <#task:12> please', 'caret' => 18), $answer[5], 'over a selection');
	pg_assert_same(array('value' => 'abc <#task:12> ', 'caret' => 15), $answer[6], 'a caret past the end is the end');
}

// The drop effect a writing box asks for is one the drag allows: a Board
// card's drag is a move, the rest a copy.
function test_workspace_ref_drag_effect()
{
	$answer = workspace_ref_drag_test_run(array(
		array('dropEffect', array('copy')),
		array('dropEffect', array('move')),
		array('dropEffect', array('copyMove')),
		array('dropEffect', array('all')),
		array('dropEffect', array('uninitialized')),
		array('dropEffect', array('linkMove')),
		array('dropEffect', array('link')),
		array('dropEffect', array('none')),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array('copy', 'move', 'copy', 'copy', 'copy', 'move', 'link', 'none'), $answer);
}

// The wiring: the module is in the panel's bundle, on every panel screen
// (the Workspace's and a record's drawer included);
// the rows mark themselves; the menus offer "Ask the assistant"; the texts
// come from the server; no drag is offered on a touch screen.
// Whether a press on a tagged row starts the record's drag: only with a
// mouse, only while a box on the page takes a record (a closed Assistant
// column or a channel's Board tab has none), never on a message's words,
// which a press selects.
function test_workspace_ref_drag_row_drags()
{
	$answer = workspace_ref_drag_test_run(array(
		array('rowDrags', array(true, 1, false)),
		array('rowDrags', array(true, 0, false)),
		array('rowDrags', array(true, 2, true)),
		array('rowDrags', array(false, 1, false)),
	));

	if ($answer === null) {
		return;
	}

	pg_assert_same(array(true, false, false, false), $answer);

	$module = workspace_ref_drag_test_file('assets/js/workspace_ref_drag.js');
	pg_assert_true(strpos($module, "document.addEventListener('mousedown'") !== false, 'each press decides');
	pg_assert_true(strpos($module, "'.ws-msg-body'") !== false, 'a message\'s words select');
}

function test_workspace_ref_drag_wiring()
{
	$bundle = workspace_ref_drag_test_file('includes/asset_lists/js/backend.txt');
	$workspace_bundle = workspace_ref_drag_test_file('includes/asset_lists/js/workspace.txt');
	$module = workspace_ref_drag_test_file('assets/js/workspace_ref_drag.js');
	$workspace = workspace_ref_drag_test_file('assets/js/workspace.js');
	$board = workspace_ref_drag_test_file('assets/js/workspace_board_channel.js');
	$strings = workspace_ref_drag_test_file('includes/workspace/assistant_talk_side.php');
	$column = workspace_ref_drag_test_file('assets/js/pg_assistant_panel.js');

	pg_assert_true(strpos($bundle, "assets/js/workspace_ref_drag.js\n") !== false, 'in the panel\'s bundle');
	pg_assert_true(strpos($workspace_bundle, 'workspace_ref_drag.js') === false, 'in one bundle only');
	pg_assert_true(strpos($module, "getAttribute('data-pg-ref-words')") !== false, 'the column\'s words where no Workspace screen is drawn');
	pg_assert_true(strpos($module, "'application/x-pg-ref'") !== false, 'a drag type of its own');
	pg_assert_true(strpos($module, '(hover: hover) and (pointer: fine)') !== false, 'no drag on a touch screen');
	pg_assert_true(strpos($module, 'data-pg-ref') !== false, 'rows carry data-pg-ref');
	pg_assert_true(strpos($module, 'ws_assistant_field') === false, 'the Workspace has no talk field of its own');
	pg_assert_true(strpos($module, '#assistant_panel #pg_assistant_field') !== false, 'the panel\'s Assistant column takes a drop');
	pg_assert_true(strpos($module, '.wsEditor') !== false, 'a channel box takes the chip');

	// The rows.
	pg_assert_true(strpos($board, 'PGWsRefDrag.mark(card') !== false, 'a Board task card');
	pg_assert_true(strpos($workspace, "refMark(node, 'message'") !== false, 'a message marks itself');
	pg_assert_true(strpos($workspace, "refMark(item, 'plan'") !== false, 'a plan item too');
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_my_tasks.js'), "h.refMark(node, 'task'") !== false, 'every task row, through the set of its parts');
	pg_assert_true(strpos($workspace, 'parts.menu(row, task, helpers, onChange);') !== false, 'a row of taskRows() takes it from there');

	// The menus.
	pg_assert_true(strpos($workspace, 'function refAskItem(') !== false, 'one maker of the menu entry');
	pg_assert_true(substr_count($workspace, 'refAskItem(') >= 3, 'task menu, message menu, plan item menu');
	pg_assert_true(strpos($workspace, 'window.pgAssistantPanel.ask(ref)') !== false, 'the column opens with the chip, on the Workspace as on every screen');
	pg_assert_true(strpos($workspace, 'talkHere') === false, 'one road on every screen');
	pg_assert_true(strpos($workspace, "pgUI.drawer.hide(node)") !== false, 'once the drawer the menu stood in has closed');

	// The column: ask() puts the tag in once its talk is drawn, through
	// the same insert as a drop.
	pg_assert_true(strpos($column, 'ask: function (ref, from)') !== false, 'pgAssistantPanel.ask()');
	pg_assert_true(strpos($column, 'PGWsRefDrag.intoTalk(field, ref)') !== false, 'the tag goes in as a drop puts it');

	// The texts.
	pg_assert_true(strpos($strings, "'as_ask'") !== false && strpos($strings, "lang('Ask the assistant')") !== false, 'Ask the assistant');
	pg_assert_true(strpos($strings, "'as_drop'") !== false && strpos($strings, "lang('Drop to talk about it')") !== false, 'Drop to talk about it');
}
