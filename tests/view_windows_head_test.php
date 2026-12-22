<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The view windows under the document head: the File Manager's Quick Look
 * (view_folders.php drawQuickLookHead()) and a channel's Preview
 * (assets/js/workspace.js drawPreviewHead()): no bar or dialog head of
 * their own, Download and the edit door or Save in the head, the menu,
 * Close asking while unsaved, Undo and Redo of an Office file in the head.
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

function view_windows_head_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// A function's text, from its declaration to the next function at the same
// indentation.
function view_windows_head_test_function($source, $name)
{
	$start = strpos($source, '    function ' . $name . '(');

	pg_assert_true($start !== false, $name . '() is found');

	$end = strpos($source, "\n    function ", $start + 10);

	return substr($source, $start, ($end === false ? strlen($source) : $end) - $start);
}

function test_quick_look_bar_holds_the_head()
{
	$source = view_windows_head_test_source('view_folders.php');
	$start = strpos($source, '<div id="explorer_quicklook"');
	$markup = substr($source, $start, strpos($source, 'id="quicklook_stage"', $start) - $start);

	pg_assert_contains('<div class="ql-bar" id="quicklook_head">', $markup, 'the head has its place in the bar');
	pg_assert_contains('<span class="visually-hidden" id="quicklook_name"></span>', $markup, 'the overlay is still named by the item');
	pg_assert_false(strpos($markup, 'quicklook_tools') !== false, 'no row of tools of its own');
	pg_assert_false(strpos($markup, 'quicklook_close') !== false, 'Close is the head\'s');
	pg_assert_false(strpos($source, 'data-ql=') !== false, 'the old tool buttons are gone');
}

function test_quick_look_builds_the_head()
{
	$source = view_windows_head_test_source('view_folders.php');
	$head = view_windows_head_test_function($source, 'drawQuickLookHead');

	pg_assert_contains('quickLookHead = window.pgDocHead.build({', $head, 'Quick Look builds the shared head');
	pg_assert_contains('meta: quickLookMeta(item),', $head, 'the meta of today');
	pg_assert_contains("style: 'quiet'", $head, 'the edit door is quiet, not filled');
	pg_assert_contains('openFileEditor(editing);', $head, 'Edit opens the one file window');
	pg_assert_contains('download = { onClick:', $head, 'Download stands in the head');
	pg_assert_contains('menu.open = { label: L.open_in_new_tab,', $head, 'Open in new tab is in the menu');
	pg_assert_contains('menu.copyLink = { label: L.copy_address,', $head, 'Copy address is in the menu');
	pg_assert_false(strpos($head, 'state:') !== false, 'a view-only window shows no state');
	pg_assert_contains('drawQuickLookHead(item);', view_windows_head_test_function($source, 'renderQuickLook'), 'each item draws its head');
	pg_assert_contains('quickLookHead.destroy()', view_windows_head_test_function($source, 'closeQuickLook'), 'closing takes the head away');
	pg_assert_contains("#explorer_quicklook .pg-doc-head-menu:not([hidden])", $source, 'Escape closes the open menu before Quick Look');
}

function test_preview_window_has_the_head_and_no_dialog_head()
{
	$source = view_windows_head_test_source('assets/js/workspace.js');
	$preview = view_windows_head_test_function($source, 'previewFile');

	pg_assert_contains("previewModal.innerHTML = '<div class=\"ws-preview-head\"></div>'", $preview, 'the head has its place at the top');
	pg_assert_false(strpos($preview, 'data-ws-open') !== false, 'Open in new tab left the dialog head');
	pg_assert_false(strpos($preview, 'data-ws-download') !== false, 'Download left the dialog head');
	pg_assert_false(strpos($preview, 'window.confirm(') !== false, 'Close asks in the Workspace\'s confirm dialog');
	pg_assert_contains("ask(t((state.view.kind === 'docx') ? 'file_paragraphs_unsaved' : 'file_cells_unsaved'), t('close'), true)", $preview, 'Close asks while unsaved');
	pg_assert_false(strpos($preview, "footer.appendChild(save)") !== false, 'Save left the foot');
	pg_assert_contains('history: function (canUndo, canRedo) {', $preview, 'Undo and Redo of an Office file stand in the head');
	pg_assert_contains('now.slot = previewTableButton(', $preview, '"Save as data" stands in the slot');
}

function test_preview_window_builds_the_head()
{
	$source = view_windows_head_test_source('assets/js/workspace.js');
	$head = view_windows_head_test_function($source, 'drawPreviewHead');

	pg_assert_contains('previewHead = window.pgDocHead.build({', $head, 'the Preview builds the shared head');
	pg_assert_contains("meta: file.size ? sizeLabel(file.size) : '',", $head, 'the size is the meta');
	pg_assert_contains('gate: true', $head, 'Save is dim until a change');
	pg_assert_contains("open: { label: t('open_in_new_tab'),", $head, 'Open in new tab keeps its words, in the menu');
	pg_assert_contains("previewModal.classList.toggle('dialog-fullscreen', now.grown);", $head, 'grow fills the screen');
	pg_assert_contains("previewHead.setState('failed', { reason: now.failed });", $head, 'a refused save says Could not save with the reason');
	pg_assert_contains("if (!window.pgDocHead) {", $head, 'a screen without the head\'s script keeps a plain head');
}

function test_preview_kind_tiles()
{
	$kind = view_windows_head_test_function(view_windows_head_test_source('assets/js/workspace.js'), 'previewKind');

	pg_assert_contains("return { icon: 'bi-file-earmark-word', tone: 'blue' };", $kind, 'a Word file is blue');
	pg_assert_contains("return { icon: 'bi-file-earmark-excel', tone: 'teal' };", $kind, 'a workbook is teal');
	pg_assert_contains("return { icon: 'bi-file-earmark-ppt', tone: 'amber' };", $kind, 'a presentation is amber');
	pg_assert_contains("return { icon: 'bi-file-earmark-pdf', tone: 'rose' };", $kind, 'a PDF is rose');
}

// The arrows step Quick Look to the next file, but not while the head's
// menu is open: the menu is closed by Escape, an outside press or a row.
function test_quick_look_arrows_do_not_step_under_the_open_menu()
{
	$source = view_windows_head_test_source('view_folders.php');
	$start = strpos($source, "if (key === 'ArrowRight') { event.preventDefault(); stepQuickLook(1); return; }");

	pg_assert_true($start !== false, 'the arrows step Quick Look');

	$before = substr($source, $start - 600, 600);

	pg_assert_contains("#explorer_quicklook .pg-doc-head-menu:not([hidden])", $before, 'the open menu keeps the arrows');
}

// The grow button says what it does: "Exit full screen" while the Preview
// fills the screen, "Full screen" otherwise.
function test_preview_grow_names_its_way_back()
{
	$source = view_windows_head_test_source('assets/js/workspace.js');
	$head = view_windows_head_test_function($source, 'drawPreviewHead');

	pg_assert_contains("label: now.grown ? window.pgDocHead.word('Exit full screen') : null,", $head);

	$words = view_windows_head_test_source('includes/fn/doc_head.php');

	pg_assert_contains("'Exit full screen'  => lang('Exit full screen'),", $words, 'the page prints the word');
}

// A Preview that fills the screen (grown, or under 1,024 px) has its sheet,
// document or page fill the window under the head, with no black band of the
// body's background beneath it.
function test_preview_fills_a_full_screen_window()
{
	$css = pg_test_css_bundle_text('assets/css/backend.min.css');

	pg_assert_contains('.ws-preview-modal.dialog-fullscreen > .dialog-body', $css);
	pg_assert_contains('.ws-preview-modal.lg-down\:dialog-fullscreen > .dialog-body', $css);
}

// Under 640 px the head hides Close and draws Back in its place: Quick Look
// gave the focus to the hidden Close, so it stayed on the listing behind.
function test_quick_look_focus_goes_to_the_drawn_close_or_back()
{
	$focus = view_windows_head_test_function(view_windows_head_test_source('view_folders.php'), 'focusQuickLookClose');

	pg_assert_contains('.pg-doc-head-back', $focus, 'on a phone the head\'s Back takes the focus');
	pg_assert_contains('getClientRects().length', $focus, 'only a drawn button is focused');
}
