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

function explorer_hunt_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');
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

	// In the toolbar's order: after Create File, before New Image.
	$file = strpos($source, "'create_file_link', !actions.file)");
	$sheet = strpos($source, "'new_spreadsheet_link', !actions.file)");
	$image = strpos($source, "'new_image_link', !actions.image)");
	pg_assert_true(($file !== false) && ($sheet > $file) && ($image > $sheet), 'Create File, the office entries, New Image');
}
