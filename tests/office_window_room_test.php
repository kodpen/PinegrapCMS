<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source test for the room the sheet editor and the document editor keep in
 * the File Manager's file window (assets/css/backend.src.css,
 * view_folders.php): on a phone the bars once filled the whole box and the
 * grid was drawn 0 px high, a workbook of many sheets stacked one tab a line
 * over it, a table of many columns broke its words into single letters, and
 * the first key typed after opening went to the bar's Size select.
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

// The declarations of the first rule whose selector is exactly $selector.
function office_window_room_rule($css, $selector)
{
	$at = strpos($css, "\n" . $selector . " {\n");
	if ($at === false) {
		return '';
	}
	$open = strpos($css, '{', $at);
	return substr($css, $open + 1, strpos($css, '}', $open) - $open - 1);
}

function test_office_window_room_grid_and_page_keep_height()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_contains('min-height: 6.5rem;', office_window_room_rule($css, '.office-pane'), 'the grid keeps rows under the bars');
	pg_assert_contains('min-height: 6.5rem;', office_window_room_rule($css, '.office-doc'), 'the page keeps lines under the bars');
	pg_assert_contains('flex: 0 0 auto;', office_window_room_rule($css, '.office-tabs'), 'the sheet tabs, a scroll box, are not squeezed');
	pg_assert_contains('flex-wrap: nowrap;', office_window_room_rule($css, '  .office-tabs'), 'on a phone the tabs are one strip');
	pg_assert_contains('overflow-wrap: break-word;', office_window_room_rule($css, '.office-doc-edit .office-table .office-typing'), 'a word in a table cell stays whole');
}

function test_office_window_room_file_window()
{
	$php = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/view_folders.php');
	pg_assert_contains('#file_edit_preview:has(> .office-view) { max-height: none; }', $php, 'the preview box does not cut the editor');
	pg_assert_contains('@media (max-width: 575.98px) { #file_edit_preview .office-view { height: 72vh; } }', $php, 'a phone gives the editor most of the window');
	pg_assert_contains("document.getElementById('file_edit_office') : null;", $php, 'the editor takes focus when the window opens');
	// #12593: at 1440 x 900 the fields under the grid left it seven rows.
	pg_assert_contains('@media (min-width: 576px) { #file_edit_preview .office-view { height: max(46vh, calc(100dvh - 15rem)); } }', $php, 'on a wide screen the editor takes the window');
	pg_assert_contains("pg_sub_fold(lang('File details'), '', ob_get_clean(), 'file_edit_details', true)", $php, 'the file fields sit in a fold');
	pg_assert_contains("document.getElementById('file_edit_details').open = !document.getElementById('file_edit_office');", $php, 'folded while a workbook or a document is open');
}

// A formula refused on a phone wrote the allowed functions under the hint,
// the status line grew past the box, and its end was cut where nobody
// could scroll to it: the line now shrinks and scrolls inside the editor.
function test_office_window_room_status_line_scrolls()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	$rule = office_window_room_rule($css, '.office-status');
	pg_assert_contains('flex: 0 .001 auto;', $rule, 'the status line gives up room after the grid, before it is cut');
	pg_assert_contains('min-height: 0;', $rule, 'the status line may shrink below its text');
	pg_assert_contains('overflow-y: auto;', $rule, 'a long status line scrolls');
	pg_assert_contains('max-height: 8em;', $rule, 'the help stops at about four lines');
}

// The sheet editor's menus (a row's or column's head, a sheet tab, sort and
// filter) drew each item's glyph against its words ("↓A to Z"): the kit's
// menu item has no gap of its own, the panel's menus give it one.
function test_office_window_room_menu_glyph_has_room()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_contains('gap: .625rem;', office_window_room_rule($css, '.office-head-menu .menu-item'), 'a menu item keeps its glyph apart from its words');
	pg_assert_contains('width: 1rem;', office_window_room_rule($css, '.office-head-menu .menu-item > .bi'), 'the glyphs stand in one column');
}

// The row numbers took their share of the grid's width with the data
// columns: half the grid on a sheet of one column, about 130 px beside ten.
function test_office_window_room_row_numbers_stay_narrow()
{
	$css = (string) pg_test_css_bundle_text('assets/css/backend.min.css');
	pg_assert_contains('width: 1%;', office_window_room_rule($css, '.office-sheet tbody th'), 'the row number column is as wide as its numbers');
}

// A channel's preview window leaves focus to the dialog helper, which takes
// an [autofocus] element, else the first field: the workbook's find box, or
// the document bar's Size select, where the first key typed chose a size.
// The editor names its grid's first cell and its typed page instead.
function test_office_window_room_editor_named_for_first_focus()
{
	$js = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/js/pg_office_view.js');
	pg_assert_contains("first.setAttribute('autofocus', '');", $js, 'the grid\'s first cell takes focus when a window opens on it');
	pg_assert_contains("paper.setAttribute('autofocus', '');", $js, 'the typed page takes focus when a window opens on it');
}
