<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the File Manager's name window before "New document", "New
 * spreadsheet", "New image" and "New presentation" make a file: the name a
 * typed name gives (the extension fixed by the kind), the default the window
 * opens with, a presentation's title, the server door that checks a name, the named create that refuses a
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

require_once(__DIR__ . '/helpers/source_reader.php');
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
	pg_assert_same('Talk.pptx', pg_explorer_new_kind_file_name('presentation', 'Talk'), 'a presentation is a .pptx');
	pg_assert_same('Talk.pptx', pg_explorer_new_kind_file_name('presentation', 'Talk.pptx'), 'its typed extension not doubled');
}

// A presentation's window asks its title: blank is "Untitled presentation",
// a typed ".png" is not part of it, a taken name is not refused (the canvas
// save numbers the file name it derives).
function test_explorer_new_presentation_title()
{
	pg_assert_same('Q4 review', pg_explorer_new_presentation_title('  Q4 review '), 'typed, trimmed');
	pg_assert_same('Q4 review', pg_explorer_new_presentation_title('Q4 review.PNG'), 'a typed .png dropped');
	pg_assert_same('Q4 review', pg_explorer_new_presentation_title('Q4 review.pptx'), 'a typed .pptx dropped');
	pg_assert_same('Yıl sonu', pg_explorer_new_presentation_title('Yıl sonu'), 'multibyte title');
	pg_assert_same(lang('Untitled presentation'), pg_explorer_new_presentation_title(''), 'blank');
	pg_assert_same(lang('Untitled presentation'), pg_explorer_new_presentation_title('   '), 'spaces');
	pg_assert_same(lang('Untitled presentation'), pg_explorer_new_presentation_title(array('x')), 'not text');
	pg_assert_same(lang('Untitled presentation') . '.pptx', pg_explorer_new_kind_default('presentation'), 'the default');
	pg_assert_same('pptx', pg_explorer_new_kind_extension('presentation'), 'saved as a .pptx');
	pg_assert_contains("var NEW_NAME_EXTENSIONS = { presentation: 'pptx' };", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php'), 'the window shows .pptx');
	pg_assert_same('', pg_explorer_new_kind_extension('pdf'), 'a kind not made here');

	$handler = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_items.php');
	$door = substr($handler, (int) strpos($handler, "if (\$kind === 'presentation') {\n        \$title"), 900);

	pg_assert_contains('pg_explorer_new_presentation_title(', $door, 'the door answers the title');
	pg_assert_true((strpos($door, 'check_name_availability(') === false) && (strpos($door, 'pg_file_name_available(') === false), 'a taken name is not refused');

	$folders = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	$image = substr($folders, (int) strpos($folders, 'function createBlankImage('), 1500);

	pg_assert_contains("fileName: presentation ? name : name + '.png',", $image, 'the title heads the canvas');
	pg_assert_contains("'presentation' => lang('New Presentation')", $folders, 'the window\'s title');
	pg_assert_contains("presentation: 'bi-file-earmark-slides'", $folders, 'and its glyph');
}

// The window opens on the name each entry used to make at once.
function test_explorer_new_kind_default()
{
	pg_assert_same(pg_office_new_name('xlsx'), pg_explorer_new_kind_default('xlsx'), 'spreadsheet');
	pg_assert_same(pg_office_new_name('docx'), pg_explorer_new_kind_default('docx'), 'document');
	pg_assert_same(lang('New image') . '.png', pg_explorer_new_kind_default('png'), 'image');
	pg_assert_same(lang('New file') . '.txt', pg_explorer_new_kind_default('txt'), 'a text file');
	pg_assert_same('', pg_explorer_new_kind_default('pdf'), 'other kinds');
}

// The check door reads only; the named create refuses a taken name with the
// rename's sentence instead of numbering it.
function test_explorer_new_name_doors()
{
	$explorer = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
	$handler = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_items.php');
	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/explorer.php');

	pg_assert_contains("case 'explorer_new_name':\n            pg_explorer_handle_new_name(\$type, \$request, \$user);\n            break;", $explorer, 'the File Manager checks a name');
	pg_assert_contains("case 'explorer_new_name':", $panel, 'through the panel\'s explorer door');
	pg_assert_true(in_array('explorer_new_name', pg_page_cache_panel_sub_actions()['file_explorer']['clean'], true), 'a check changes no page');

	$check = substr($handler, (int) strpos($handler, 'function pg_explorer_new_name_check('), 2500);

	pg_assert_contains('pg_file_name_available(', $check, 'a taken name is found');
	pg_assert_contains("lang('That name is already in use. Please choose a different name.')", $check, 'and said');

	$create = substr($handler, (int) strpos($handler, 'function pg_explorer_handle_create_office('), 2500);

	pg_assert_contains('pg_explorer_new_name_check($kind, $request[\'name\']', $create, 'a named create checks the name');
	pg_assert_contains('check_edit_access($parent_id) == false) || pg_recycle_is_inside($parent_id)', substr($handler, (int) strpos($handler, 'function pg_explorer_handle_new_name('), 1500), 'the check asks the create\'s folder rule');
}

// Each New entry opens the window; Cancel makes nothing; the extension is
// shown, not typed; a refusal is said under the field.
function test_explorer_new_name_window()
{
	$folders = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_contains('id="new_file_modal"', $folders, 'the window');
	pg_assert_contains('id="new_file_ext" class="pg-input-end"', $folders, 'the extension beside the field');
	pg_assert_contains('id="new_file_error" class="pg-field-help pg-field-error"', $folders, 'a refusal under the field');
	pg_assert_contains('class="pg-button pg-button-quiet" data-bs-dismiss="dialog"', $folders, 'Cancel closes it');

	$office = substr($folders, (int) strpos($folders, 'function createOfficeFile('), 1500);
	$image = substr($folders, (int) strpos($folders, 'function createBlankImage('), 1500);

	pg_assert_contains("askNewFileName(kind, folderId, function (name, notice)", $office, 'a document or spreadsheet asks first');
	pg_assert_contains("type: 'explorer_create_office', folder_id: folderId, kind: kind, name: name", $office, 'and is made under that name');
	pg_assert_contains("askNewFileName(presentation ? 'presentation' : 'png', folderId, function (name, notice)", $image, 'an image or a presentation asks first');
	pg_assert_contains('save: { mode: \'new\', folderId: folderId, name: name }', $image, 'and is saved under that name');
	pg_assert_contains("type: 'explorer_new_name'", $folders, 'the window checks the name');
}

// "Created as {name}." only when the stored name is not the typed one.
function test_explorer_new_created_notice()
{
	pg_assert_same('', pg_explorer_new_created_notice('Report.docx', 'Report.docx'), 'stored as typed');
	pg_assert_same('', pg_explorer_new_created_notice(' Report.docx ', 'Report.docx'), 'spaces around are no change');
	pg_assert_same(lang(array('string' => 'Created as {var:1}.', 'vars' => array('Toplanti_notlari.txt'))), pg_explorer_new_created_notice(pg_explorer_new_kind_file_name('txt', 'Toplantı notları'), prepare_file_name('Toplantı notları.txt')), 'letters an address cannot carry');
	pg_assert_contains('Toplanti_notlari.txt', pg_explorer_new_created_notice('Toplantı notları.txt', 'Toplanti_notlari.txt'), 'names the stored file');
	pg_assert_same('', pg_explorer_new_created_notice('Report.docx', ''), 'nothing stored');
	pg_assert_same('', pg_explorer_new_created_notice(null, 'Report.docx'), 'not text');

	$handler = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_items.php');
	$door = substr($handler, (int) strpos($handler, 'function pg_explorer_handle_new_name('), 3000);

	pg_assert_contains("'notice' => isset(\$request['name']) ? pg_explorer_new_created_notice(pg_explorer_new_kind_file_name(\$kind, \$request['name']), \$name) : '',", $door, 'the window\'s check answers the notice');
}

// The New menu: one way of naming its rows; "New File" asks the name like
// the rows beside it and is made under it, refused when taken.
function test_explorer_new_menu_rows()
{
	$folders = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	$menu = substr($folders, (int) strpos($folders, 'id="new_folder_item"'), 2500);

	foreach (array('New Folder', 'Upload Files or Folders', 'New File', 'New Spreadsheet', 'New Document', 'New Image', 'New Presentation', 'New Page') as $label) {
		pg_assert_contains("lang('" . $label . "')", $menu, $label . ' is a row');
	}

	foreach (array('Create File', 'Add Page') as $label) {
		pg_assert_false(strpos($menu, "lang('" . $label) !== false, $label . ' is renamed');
	}

	pg_assert_contains("'create_file' => lang('New File'),", $folders, 'the right-click menu names it so');
	pg_assert_contains("'new_visual_page' => lang('New Page'),", $folders, 'the designed page');
	pg_assert_contains("'new_page_legacy' => lang('New Page (Legacy)'),", $folders, 'the old page screen');
	pg_assert_contains("insideCatalog() ? L.new_product : (canVisualPages ? L.new_page_legacy : L.new_page)", $folders, 'in the catalog the row keeps what it opens');

	$file = substr($folders, (int) strpos($folders, 'function createFile('), 1200);

	pg_assert_contains("askNewFileName('txt', folderId, function (name, notice)", $file, 'New File asks the name first');
	pg_assert_contains("type: 'explorer_create_file', folder_id: folderId, name: name", $file, 'and is made under it');
	pg_assert_contains('openMadeFile(response.file, notice);', $file, 'and opened in the file window, the notice said there');
	pg_assert_false(strpos($file, 'pendingRename') !== false, 'no longer named in place');
	pg_assert_contains("var name = (ask.kind === 'txt') ? response.file_name : response.name;", $folders, 'a typed ending is kept');
	pg_assert_contains("ending.hidden = !!typed;", $folders, '".txt" is shown until an ending is typed');

	$handler = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_items.php');
	$create = substr($handler, (int) strpos($handler, 'function pg_explorer_handle_create_file('), 1500);

	pg_assert_contains("pg_explorer_new_name_check('txt', isset(\$request['name']) ? \$request['name'] : '')", $create, 'a taken or blocked name is refused');
	pg_assert_false(strpos($create, 'get_unique_name(') !== false, 'not numbered');
}

// The file window's close question: the file named, three buttons, the
// save closing only once it answered.
function test_explorer_file_close_question()
{
	$folders = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	$dialog = substr($folders, (int) strpos($folders, '<dialog class="dialog pg-dialog-centered" id="file_close_modal"'), 1800);

	pg_assert_contains("'changes_not_saved' => lang('Your changes to {var:1} are not saved.'),", $folders, 'the question names the file');
	pg_assert_contains('class="pg-button pg-button-quiet" data-bs-dismiss="dialog"><?php echo lang(\'Cancel\'); ?>', $dialog, 'Cancel');
	pg_assert_contains('class="pg-button" id="file_close_discard"><?php echo lang(\'Close without saving\'); ?>', $dialog, 'Close without saving');
	pg_assert_contains('class="pg-button pg-button-fill" id="file_close_save"><?php echo lang(\'Save and close\'); ?>', $dialog, 'Save and close, the primary');
	pg_assert_same(1, substr_count($dialog, 'pg-button-fill'), 'one filled button');

	$ask = substr($folders, (int) strpos($folders, 'function requestCloseFileEditor('), 2600);

	pg_assert_contains("saveFileEditor(function () { hideModal(fileEditModal, 'file_edit_modal'); });", $ask, 'Save and close closes after the save');
	pg_assert_false(strpos($ask, 'pgConfirm') !== false, 'not the two-button confirm');

	$save = substr($folders, (int) strpos($folders, 'function saveFileEditor('), 6700);
	$refused = strpos($save, "failed(response.message || L.request_failed);");
	$closes = strpos($save, 'closed();');

	pg_assert_true(($refused !== false) && ($closes !== false) && ($refused < $closes), 'a refused save keeps the window and says why');
}
