<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the File Manager's name window before "New document", "New
 * spreadsheet" and "New image" make a file: the name a typed name gives
 * (the extension fixed by the kind), the default the window opens with,
 * the server door that checks a name, the named create that refuses a
 * taken name instead of numbering it, and the window on the screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// The kind gives the extension: a typed name gets it, a typed copy of it at
// the end is not doubled, anything else typed stays part of the name.
function test_explorer_new_kind_file_name()
{
	pg_assert_same('Report.docx', pg_explorer_new_kind_file_name('docx', 'Report'), 'document');
	pg_assert_same('Q4 plan.xlsx', pg_explorer_new_kind_file_name('xlsx', '  Q4 plan  '), 'spreadsheet, trimmed');
	pg_assert_same('Banner.png', pg_explorer_new_kind_file_name('png', 'Banner'), 'image');
	pg_assert_same('Report.docx', pg_explorer_new_kind_file_name('docx', 'Report.docx'), 'typed extension not doubled');
	pg_assert_same('Report.docx', pg_explorer_new_kind_file_name('docx', 'Report.DOCX '), 'typed extension in capitals');
	pg_assert_same('notes.txt.docx', pg_explorer_new_kind_file_name('docx', 'notes.txt'), 'another extension is part of the name');
	pg_assert_same('Yeni belge.docx', pg_explorer_new_kind_file_name('docx', 'Yeni belge'), 'multibyte name');
	pg_assert_same('', pg_explorer_new_kind_file_name('docx', '   '), 'blank');
	pg_assert_same('', pg_explorer_new_kind_file_name('png', '.png'), 'only the extension');
	pg_assert_same('', pg_explorer_new_kind_file_name('pdf', 'Report'), 'a kind not made here');
	pg_assert_same('', pg_explorer_new_kind_file_name('docx', array('x')), 'not text');
}

// The window opens on the name each entry used to make at once.
function test_explorer_new_kind_default()
{
	pg_assert_same(pg_office_new_name('xlsx'), pg_explorer_new_kind_default('xlsx'), 'spreadsheet');
	pg_assert_same(pg_office_new_name('docx'), pg_explorer_new_kind_default('docx'), 'document');
	pg_assert_same(lang('New image') . '.png', pg_explorer_new_kind_default('png'), 'image');
	pg_assert_same('', pg_explorer_new_kind_default('txt'), 'other kinds');
}

// The check door reads only; the named create refuses a taken name with the
// rename's sentence instead of numbering it.
function test_explorer_new_name_doors()
{
	$explorer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
	$handler = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_items.php');
	$panel = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/panel/explorer.php');

	pg_assert_contains("case 'explorer_new_name':\n            pg_explorer_handle_new_name(\$type, \$request, \$user);\n            break;", $explorer, 'the File Manager checks a name');
	pg_assert_contains("case 'explorer_new_name':", $panel, 'through the panel\'s explorer door');
	pg_assert_true(in_array('explorer_new_name', pg_page_cache_panel_sub_actions()['file_explorer']['clean'], true), 'a check changes no page');

	$check = substr($handler, (int) strpos($handler, 'function pg_explorer_new_name_check('), 2500);

	pg_assert_contains('check_name_availability(', $check, 'a taken name is found');
	pg_assert_contains("lang('That name is already in use. Please choose a different name.')", $check, 'and said');

	$create = substr($handler, (int) strpos($handler, 'function pg_explorer_handle_create_office('), 2500);

	pg_assert_contains('pg_explorer_new_name_check($kind, $request[\'name\']', $create, 'a named create checks the name');
	pg_assert_contains('check_edit_access($parent_id) == false) || pg_recycle_is_inside($parent_id)', substr($handler, (int) strpos($handler, 'function pg_explorer_handle_new_name('), 1500), 'the check asks the create\'s folder rule');
}

// Each New entry opens the window; Cancel makes nothing; the extension is
// shown, not typed; a refusal is said under the field.
function test_explorer_new_name_window()
{
	$folders = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_contains('id="new_file_modal"', $folders, 'the window');
	pg_assert_contains('id="new_file_ext" class="pg-input-end"', $folders, 'the extension beside the field');
	pg_assert_contains('id="new_file_error" class="pg-field-help pg-field-error"', $folders, 'a refusal under the field');
	pg_assert_contains('class="pg-button pg-button-quiet" data-bs-dismiss="dialog"', $folders, 'Cancel closes it');

	$office = substr($folders, (int) strpos($folders, 'function createOfficeFile('), 1500);
	$image = substr($folders, (int) strpos($folders, 'function createBlankImage('), 1500);

	pg_assert_contains("askNewFileName(kind, folderId, function (name)", $office, 'a document or spreadsheet asks first');
	pg_assert_contains("type: 'explorer_create_office', folder_id: folderId, kind: kind, name: name", $office, 'and is made under that name');
	pg_assert_contains("askNewFileName('png', folderId, function (name)", $image, 'an image asks first');
	pg_assert_contains('save: { mode: \'new\', folderId: folderId, name: name }', $image, 'and is saved under that name');
	pg_assert_contains("type: 'explorer_new_name'", $folders, 'the window checks the name');
}
