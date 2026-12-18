<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source tests for the Workspace windows in which something is made: the
 * writing box's block windows (assets/js/workspace_editor.js), the
 * channel's "Add a table" window (workspace_table_window.js) and its
 * "Write a note" window (workspace_channel_notes.js). With a change, a
 * close, Escape, Cancel or a press outside asks in the look's confirm
 * dialog before the window drops it; the window's own main button never
 * asks; a window nobody changed closes at once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function workspace_windows_unsaved_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/' . $file);
}

// The text from "function <name>(" up to the next function of the same
// indentation, so an assertion reads one function only.
function workspace_windows_unsaved_test_function($source, $name)
{
	if (!preg_match('/^( *)function ' . preg_quote($name, '/') . '\(/m', $source, $match, PREG_OFFSET_CAPTURE)) {
		return '';
	}

	$start = $match[0][1];
	$indent = $match[1][0];
	$rest = substr($source, $start + strlen($match[0][0]));

	if (preg_match('/^' . $indent . '(?:function |window\.)/m', $rest, $next, PREG_OFFSET_CAPTURE)) {
		$rest = substr($rest, 0, $next[0][1]);
	}

	return $match[0][0] . $rest;
}

function test_workspace_windows_unsaved_sentence_is_shared()
{
	require_once PG_FUNCTIONS_DIR . '/includes/workspace/screen.php';

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php');

	pg_assert_contains("'window_close_unsaved'", $source, 'the editor strings carry the shared question');
	pg_assert_contains("lang('Close without saving? What you changed in this window is lost.')", $source, 'in English, translated with lang()');
	pg_assert_contains("'window_close_discard'      => lang('Discard the changes')", $source, 'its yes button is the note\'s own words');
}

function test_workspace_editor_block_windows_ask_before_dropping()
{
	$editor = workspace_windows_unsaved_test_source('workspace_editor.js');
	$modal = workspace_windows_unsaved_test_function($editor, 'modal');

	pg_assert_contains("pgUI.dialog.on(node, 'hide', function (event) {", $modal, 'modal() listens to the dialog\'s hide');
	pg_assert_contains('event.preventDefault();', $modal, 'a change keeps the window open');
	pg_assert_contains("kit.ask(t('window_close_unsaved'), t('window_close_discard'), true)", $modal, 'and asks in the look\'s confirm dialog');
	pg_assert_true((bool) preg_match('/if \(yes\) \{\s*leaving = true;\s*pgUI\.dialog\.hide\(node\);/', $modal), 'a yes closes the window');
	pg_assert_true((bool) preg_match('/finish: function \(callback\) \{\s*leaving = true;/', $modal), 'the main button closes without a question');
	pg_assert_contains('state() === start', $modal, 'a window nobody changed closes at once');

	foreach (array('openTable', 'openChecklist', 'openCode', 'openCalc') as $name) {
		$body = workspace_windows_unsaved_test_function($editor, $name);

		pg_assert_true($body !== '', $name . '() is found');
		pg_assert_contains('win.guard(', $body, $name . '() hands its state to the guard');
	}

	pg_assert_contains('win.titleField = field;', workspace_windows_unsaved_test_function($editor, 'titled'), 'the block title counts as a change');
}

function test_workspace_table_window_asks_before_dropping()
{
	$open = workspace_windows_unsaved_test_function(workspace_windows_unsaved_test_source('workspace_table_window.js'), 'open');

	pg_assert_contains("pgUI[win.kind].on(win.node, 'hide', function (event) {", $open, 'the window listens to its hide');
	pg_assert_contains("kit.ask(kit.t('window_close_unsaved'), kit.t('window_close_discard'), true)", $open, 'and asks before dropping a change');
	pg_assert_contains('[choice, name.value, starter.value, samples.checked]', $open, 'a choice or a field counts as a change');
	pg_assert_true((bool) preg_match('/var closeThen = firstOnly\(function \(next\) \{\s*leaving = true;/', $open), 'the main button and a size closes without a question');
}

function test_workspace_write_note_window_asks_before_dropping()
{
	$write = workspace_windows_unsaved_test_function(workspace_windows_unsaved_test_source('workspace_channel_notes.js'), 'write');

	pg_assert_contains("pgUI.dialog.on(win.node, 'hide', function (event) {", $write, 'the window listens to its hide');
	pg_assert_contains("kit.ask(kit.t(headed ? 'cn_close_unsaved' : 'window_close_unsaved'), kit.t(headed ? 'cn_close_discard' : 'window_close_discard'), true)", $write, 'and asks before dropping a change');
	pg_assert_contains("return headed ? dirty : (box.title.value !== '' || box.field.value() !== '');", $write, 'a change in the head\'s window, the title or the text in the framed one');
	pg_assert_true((bool) preg_match('/\.then\(function \(\) \{\s*leaving = true;\s*pgUI\.dialog\.hide\(win\.node\)/', $write), 'a saved or sent note closes without a question');
}
