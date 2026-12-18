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
