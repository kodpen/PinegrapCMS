<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The File Manager's file window (view_folders.php #file_edit_modal) under
 * the document head: no dialog head or foot, the name in the head, Save,
 * the menu and Close asking in the confirm dialog; the Office view handing
 * Undo and Redo to the window (pg_office_view.js, option `history`).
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

// The window's markup, from its opening tag to its closing one.
function explorer_file_window_head_test_markup()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	$start = strpos($source, '<dialog class="dialog pg-dialog-centered dialog-xl" id="file_edit_modal"');

	pg_assert_true($start !== false, 'the file window is in view_folders.php');

	return substr($source, $start, strpos($source, '</dialog>', $start) - $start);
}

function test_explorer_file_window_has_the_head_and_no_foot()
{
	$markup = explorer_file_window_head_test_markup();

	pg_assert_contains('id="file_edit_head"', $markup, 'the head has its place at the top');
	pg_assert_false(strpos($markup, 'dialog-header') !== false, 'no dialog head');
	pg_assert_false(strpos($markup, 'dialog-footer') !== false, 'no foot: Save stands in the head');
	pg_assert_contains('<input type="hidden" id="file_edit_name" />', $markup, 'the Name field moved up into the head');
	pg_assert_false(strpos($markup, 'id="file_edit_save"') !== false, 'no Save button of its own');
}

function test_explorer_file_window_builds_the_head()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_contains('pg_code_editor_includes() . pg_doc_head_includes()', $source, 'the page prints the head\'s words and script');
	pg_assert_contains('fileEditHead = window.pgDocHead.build({', $source, 'the window builds the shared head');
	pg_assert_contains("main: { icon: 'bi-check2', gate: true,", $source, 'Save is the main button, dim until a change');
	pg_assert_contains("open: { label: L.open_in_new_tab,", $source, 'Open in new tab is in the menu, with its words of today');
	pg_assert_contains("download: { label: L.download,", $source, 'Download is in the menu');
	pg_assert_contains("fileEditHead.setState(dirty ? 'unsaved' : null);", $source, 'the state says Unsaved changes');
	pg_assert_contains("head.setState('failed', { reason: message });", $source, 'a refused save says Could not save with the reason');
	pg_assert_contains("id=\"file_close_discard\"><?php echo lang('Close without saving'); ?>", $source, 'Close asks in the close question');
	pg_assert_contains("'close_without_saving' => lang('Close without saving'),", $source, 'the confirm keeps the words of today');
	pg_assert_contains("history: function (canUndo, canRedo) {", $source, 'Undo and Redo of an Office file stand in the head');
	pg_assert_false(strpos($source, 'showFileEditUnsaved') !== false, 'the foot\'s unsaved line is gone');
}

function test_explorer_file_window_office_view_hands_over_undo()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_office_view.js');

	pg_assert_same(2, substr_count($source, "var headHistory = (editable && options && typeof options.history === 'function') ? options.history : null;"), 'a workbook and a document both take the option');
	pg_assert_same(2, substr_count($source, 'headHistory(stepHistory.canUndo(), stepHistory.canRedo());') + substr_count($source, 'headHistory(steps.canUndo(), steps.canRedo());'), 'both tell the window when the pair would be drawn');
	pg_assert_same(2, substr_count($source, "                if (headHistory) {\n                    return;\n                }"), 'neither bar draws the pair then');
	pg_assert_contains("var asked = bar ? historyKey(event) : '';", $source, 'a document\'s keys work without the bar\'s pair');
	pg_assert_contains("/^history(Undo|Redo)$/.test(type) && bar && ", $source, 'the browser\'s own undo goes to the list without the pair');
	pg_assert_same(2, substr_count($source, "            undo: function () {\n"), 'both views can be undone from outside');
}

// Close with unsaved changes asks in pgConfirm() with the question as its
// title and no message: the dialog then draws no empty body between the
// title and the buttons.
function test_file_window_close_question_has_no_empty_body()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	$start = strpos($js, 'window.pgConfirm = function');
	$confirm = substr($js, $start, strpos($js, 'document.body.appendChild(modalEl);', $start) - $start);

	pg_assert_contains("((message !== '' || linkHtml !== '') ? '<div class=\"dialog-body pg-confirm-body\">'", $confirm);
}
