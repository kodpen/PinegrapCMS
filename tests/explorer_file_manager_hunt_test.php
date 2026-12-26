<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for File Manager faults found on the screen: the right-click New
 * submenu offers New Spreadsheet and New Document as the toolbar's New menu
 * does, picking a row in the list view does not scroll the table sideways,
 * and every list heading is drawn in the same capitals.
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

function explorer_hunt_source()
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
}

// The right-click New submenu holds the two office entries, greyed as
// Create File is, and each opens the same name window as the toolbar's.
function test_explorer_context_new_menu_offers_office_files()
{
	$source = explorer_hunt_source();

	pg_assert_contains("menuItem('bi-file-earmark-excel', L.new_name_titles.xlsx, 'new_spreadsheet_link', !actions.file)", $source);
	pg_assert_contains("menuItem('bi-file-earmark-word', L.new_name_titles.docx, 'new_document_link', !actions.file)", $source);
	pg_assert_contains("case 'new_spreadsheet_link': createOfficeFile('xlsx'); break;", $source);
	pg_assert_contains("case 'new_document_link': createOfficeFile('docx'); break;", $source);

	// In the toolbar's order: after Create File, before New Image (first in the
	// Artifacts view).
	$file = strpos($source, "'create_file_link', !actions.file)");
	$sheet = strpos($source, "'new_spreadsheet_link', !actions.file)");
	$image = strpos($source, "(insideArtifacts() ? '' : canvasMenu) +");
	pg_assert_true(($file !== false) && ($sheet > $file) && ($image > $sheet), 'Create File, the office entries, New Image');
}

// A list row is wider than the pane when the columns overflow it, and
// scrollIntoView() with inline 'nearest' lined the row's left edge up with
// the pane's, eating its padding and cutting the icons: the cursor's reveal
// keeps the pane's sideways scroll.
function test_explorer_reveal_keeps_the_sideways_scroll()
{
	$source = explorer_hunt_source();

	pg_assert_contains('function revealVertically(element) {', $source);
	pg_assert_contains('var left = pane ? pane.scrollLeft : 0;', $source);
	pg_assert_contains('if (pane) { pane.scrollLeft = left; }', $source);
	pg_assert_true(strpos($source, "element.scrollIntoView({ block: 'nearest', inline: 'nearest' }); }") === false, 'no reveal scrolls the row sideways');
	pg_assert_contains('function revealCursor() {' . "\n\n" . '        revealVertically(cursorElement());', $source);
}

// A sortable heading's label sits in a button, and the reboot gives a
// button text-transform: none, so "Name" stood beside "DESKTOP STYLE".
function test_explorer_list_headings_share_their_capitals()
{
	$source = explorer_hunt_source();

	pg_assert_contains("#explorer_list_table th .th-sort {\n    display: block;\n    width: 100%;\n    padding: 0;\n    border: 0;\n    background: none;\n    color: inherit;\n    font: inherit;\n    text-transform: inherit;\n    letter-spacing: inherit;", $source);
}
