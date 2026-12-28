<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the explorer's tree, new folder, new file, rename and move
 * sub-action handlers (includes/explorer/handle_items.php): the handlers live
 * there, behind the gate, pg_explorer_handle() calls them, a bare new file
 * name gets a text extension and a move's status follows what moved and
 * what failed.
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

// Each handler is loaded by the explorer's functions and called from its
// case in pg_explorer_handle(); the tree gets the folders the person may see.
function test_explorer_items_handlers_live_in_their_own_file()
{
	$explorer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');
	$handler = (string) @file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_items.php');

	$calls = array(
		'explorer_tree' => 'pg_explorer_handle_tree($type, $request, $user, $folders_that_user_has_access_to)',
		'explorer_create_folder' => 'pg_explorer_handle_create_folder($type, $request, $user)',
		'explorer_create_file' => 'pg_explorer_handle_create_file($type, $request, $user)',
		'explorer_rename' => 'pg_explorer_handle_rename($type, $request, $user)',
		'explorer_move' => 'pg_explorer_handle_move($type, $request, $user)',
	);

	foreach ($calls as $case => $call) {
		$function = substr($call, 0, strpos($call, '('));

		pg_assert_contains('function ' . $call, $handler, $function);
		pg_assert_true(function_exists($function), $function . ' loaded');
		pg_assert_false(strpos($explorer, 'function ' . $function . '(') !== false, $function . ' not defined twice');
		pg_assert_contains("case '" . $case . "':\n            " . $call . ";\n            break;", $explorer, $case . ' calls it');
	}

	pg_assert_contains("if (!defined('PG_FUNCTIONS_DIR')) {", $handler, 'gate');
	pg_assert_false(strpos($handler, '__FILE__') !== false, 'paths built from PG_FUNCTIONS_DIR');
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/explorer/handle_items.php');", $explorer, 'loaded by the explorer');
	pg_assert_contains('pg_explorer_child_folders($node_id, $user, $folders_that_user_has_access_to)', $handler, 'the tree keeps the folder filter');
}

// "New File" keeps an ending typed for it and adds ".txt" otherwise; an
// ending starts with a letter, so a version number is part of the name.
function test_explorer_new_file_name()
{
	pg_assert_same('notes.txt', pg_explorer_new_kind_file_name('txt', 'notes'), 'bare name');
	pg_assert_same('notes.md', pg_explorer_new_kind_file_name('txt', 'notes.md'), 'own ending');
	pg_assert_same('notes.TXT', pg_explorer_new_kind_file_name('txt', ' notes.TXT '), 'its ending kept as typed');
	pg_assert_same('Plan v1.2.txt', pg_explorer_new_kind_file_name('txt', 'Plan v1.2'), 'a version number is no ending');
	pg_assert_same('notes..txt', pg_explorer_new_kind_file_name('txt', 'notes.'), 'trailing dot');
	pg_assert_same('.htaccess.txt', pg_explorer_new_kind_file_name('txt', '.htaccess'), 'a dotfile is no ending');
	pg_assert_same('Yeni dosya.txt', pg_explorer_new_kind_file_name('txt', 'Yeni dosya'), 'multibyte bare name');
	pg_assert_same('md', pg_explorer_new_typed_ending('notes.md'), 'the typed ending');
	pg_assert_same('', pg_explorer_new_typed_ending('notes'), 'none');
	pg_assert_same('', pg_explorer_new_typed_ending(array('x')), 'not text');
	pg_assert_same(lang('New file') . '.txt', pg_explorer_new_kind_default('txt'), 'the window opens on "New file"');
}

// "New File" makes a text file: an ending the file window does not edit as
// text is refused, naming the New menu row that makes that kind, otherwise
// sending the person to upload it. A text ending, in any case, is made.
function test_explorer_new_text_ending_refusal()
{
	pg_assert_same('', pg_explorer_new_text_ending_refusal('notes.txt'), 'plain text');
	pg_assert_same('', pg_explorer_new_text_ending_refusal('notes.md'), 'a text ending');
	pg_assert_same('', pg_explorer_new_text_ending_refusal('style.CSS'), 'any case');
	pg_assert_same('', pg_explorer_new_text_ending_refusal('data.csv'), 'csv is text');

	$rows = array('docx' => 'New Document', 'xlsx' => 'New Spreadsheet', 'png' => 'New Image', 'pptx' => 'New Presentation');

	foreach ($rows as $ending => $row) {
		pg_assert_same(lang(array('string' => 'Use {var:1} for a .{var:2} file.', 'vars' => array(lang($row), $ending))), pg_explorer_new_text_ending_refusal('Rapor.' . $ending), '.' . $ending . ' names its row');
	}

	pg_assert_same(lang(array('string' => 'New File makes a text file; upload the .{var:1} file instead.', 'vars' => array('pdf'))), pg_explorer_new_text_ending_refusal('Belge.pdf'), '.pdf is uploaded');
	pg_assert_same(lang(array('string' => 'New File makes a text file; upload the .{var:1} file instead.', 'vars' => array('zip'))), pg_explorer_new_text_ending_refusal('Arsiv.ZIP'), 'the ending said in lower case');

	// The upload rule refuses a blocked ending first; the text rule
	// comes before the name lookup, so nothing is written either way.
	$check = explorer_handle_items_test_body('pg_explorer_new_name_check');
	pg_assert_true(strpos($check, 'pg_upload_name_blocked(') < strpos($check, 'pg_explorer_new_text_ending_refusal('), '.php is refused by the upload rule first');
	pg_assert_true(strpos($check, 'pg_explorer_new_text_ending_refusal(') < strpos($check, 'pg_file_name_available('), 'refused before the lookup');
	pg_assert_contains("if (\$kind === 'txt')", $check, 'only New File');
}

// Nothing failed is success, even when nothing moved (already in place);
// some moved and some failed is partial; none moved and some failed is error.
function test_explorer_move_status()
{
	pg_assert_same('success', pg_explorer_move_status(3, array()), 'all moved');
	pg_assert_same('success', pg_explorer_move_status(0, array()), 'already there');
	pg_assert_same('partial', pg_explorer_move_status(2, array('Access denied for a.')), 'some failed');
	pg_assert_same('error', pg_explorer_move_status(0, array('Access denied for a.')), 'all failed');
}

// A draft (in the Drafts folder 9) is not moved out of it, and no page is
// moved into it: both are refused for that page only.
function test_explorer_move_page_refusal()
{
	pg_assert_same('draft', pg_explorer_move_page_refusal(9, 6, 9), 'a draft stays a draft');
	pg_assert_same('draft', pg_explorer_move_page_refusal(9, 9, 9), 'a draft already there is refused too');
	pg_assert_same('into_drafts', pg_explorer_move_page_refusal(3, 9, 9), 'a live page is not made a draft');
	pg_assert_same('', pg_explorer_move_page_refusal(3, 6, 9), 'a live page moves');
	pg_assert_same('', pg_explorer_move_page_refusal(3, 6, 0), 'no Drafts folder');
	pg_assert_same('workspace', pg_explorer_move_page_refusal(3, 6, 9, true), 'no page is moved into the Workspace folder');
	pg_assert_same('workspace', pg_explorer_move_page_refusal(3, 6, 0, true), 'on a site with no Drafts folder too');
	pg_assert_same('', pg_explorer_move_page_refusal(6, 6, 9, true), 'a page already in that folder stays there');
	pg_assert_same('draft', pg_explorer_move_page_refusal(9, 6, 9, true), 'a draft is told it is a draft');

	$body = explorer_handle_items_test_body('pg_explorer_handle_move');
	pg_assert_true(strpos($body, 'pg_explorer_move_page_refusal(') < strpos($body, 'UPDATE page SET'), 'the page is checked before it is written');
}

// A copy asks the move's own check: a draft is not copied out of the Drafts
// folder and no page is copied into it. A copy made beside its original
// stays what the original is, a draft among the drafts included.
function test_explorer_copy_page_refusal()
{
	pg_assert_same('draft', pg_explorer_copy_page_refusal(9, 6, 9), 'a draft is not copied onto the site');
	pg_assert_same('into_drafts', pg_explorer_copy_page_refusal(3, 9, 9), 'a live page is not copied into the drafts');
	pg_assert_same('', pg_explorer_copy_page_refusal(9, 9, 9), 'a draft beside its original stays a draft');
	pg_assert_same('', pg_explorer_copy_page_refusal('9', '9', '9'), 'ids as strings');
	pg_assert_same('', pg_explorer_copy_page_refusal(3, 6, 9), 'a live page is copied');
	pg_assert_same('', pg_explorer_copy_page_refusal(3, 3, 9), 'a live page beside its original');
	pg_assert_same('', pg_explorer_copy_page_refusal(3, 6, 0), 'no Drafts folder');
	pg_assert_same('workspace', pg_explorer_copy_page_refusal(3, 6, 9, true), 'no page is copied into the Workspace folder');
	pg_assert_same('workspace', pg_explorer_copy_page_refusal(6, 6, 9, true), 'nor beside an original already there');
	pg_assert_same('workspace', pg_explorer_copy_page_refusal(3, 6, 0, true), 'on a site with no Drafts folder too');

	pg_assert_contains('pg_explorer_move_page_refusal(', explorer_handle_items_test_body('pg_explorer_copy_page_refusal'), 'the rule is the move\'s');
}

// Move, Paste and Duplicate say it in the same words.
function test_explorer_page_refusal_message()
{
	pg_assert_same(lang(array('string' => '{var:1} is a draft. A draft is published in the Page Design Studio.', 'vars' => array('spring'))), pg_explorer_page_refusal_message('draft', 'spring'), 'a draft');
	pg_assert_same(lang(array('string' => '{var:1} was not moved to the Drafts folder. A page becomes a draft in the Page Design Studio.', 'vars' => array('spring'))), pg_explorer_page_refusal_message('into_drafts', 'spring'), 'into the drafts');
	pg_assert_same(lang('A page cannot be placed in the Workspace folder. Please select another folder.'), pg_explorer_page_refusal_message('workspace', 'spring'), 'the page form\'s own sentence');
	pg_assert_same('', pg_explorer_page_refusal_message('', 'spring'), 'allowed');

	pg_assert_contains('pg_explorer_page_refusal_message(', explorer_handle_items_test_body('pg_explorer_handle_move'), 'the move uses it');
}

function explorer_handle_items_test_body($name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_items.php');
	$start = (int) strpos($source, 'function ' . $name . '(');
	$end = strpos($source, "\nfunction ", $start + 10);

	return substr($source, $start, (($end === false) ? strlen($source) : $end) - $start);
}

// A page renamed in the File Manager is cleaned as the page screens clean
// it (pg_page_form_clean_name()): its name is its address, so a space, a
// leading slash or a ".." part never reaches the page row.
function test_explorer_rename_page_name_cleaned_as_page_screens()
{
	pg_assert_same(array('name' => 'About_us', 'error' => ''), pg_explorer_rename_page_name('About us', 'standard'), 'space');
	pg_assert_same(array('name' => 'evil.example', 'error' => ''), pg_explorer_rename_page_name('//evil.example', 'standard'), 'leading slashes');
	pg_assert_same(array('name' => 'a/__/b', 'error' => ''), pg_explorer_rename_page_name('a/../b', 'standard'), 'dot-dot part');
	pg_assert_same(array('name' => 'Hakkımızda', 'error' => ''), pg_explorer_rename_page_name('Hakkımızda', 'standard'), 'Turkish letters kept, as the page screens keep them');

	$catalog = pg_explorer_rename_page_name('shop/item', 'catalog');
	pg_assert_true($catalog['error'] !== '', 'a catalog page name has no slash');

	$blank = pg_explorer_rename_page_name('///', 'standard');
	pg_assert_true($blank['error'] !== '', 'nothing left');
}

// The Recycle Bin and the root folder stay where they are; any other folder
// may be moved (the rights and the subtree are checked beside it).
function test_explorer_move_folder_refusal()
{
	pg_assert_same('root', pg_explorer_move_folder_refusal(1, 0, 9), 'root');
	pg_assert_same('bin', pg_explorer_move_folder_refusal(9, 1, 9), 'the bin itself');
	pg_assert_same('', pg_explorer_move_folder_refusal(12, 9, 9), 'a binned folder is dragged out of the bin');
	pg_assert_same('', pg_explorer_move_folder_refusal(12, 1, 0), 'no bin yet');
}

// What the rename handler keeps to: a name compared as text ("010" is not
// "10"), a folder name no sibling has, and a new file whose row failed
// leaves nothing on the disk.
function test_explorer_items_rename_and_create_guards()
{
	$handler = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_items.php');

	pg_assert_false(strpos($handler, "\$name != \$page['page_name']") !== false, 'page name compared as text');
	pg_assert_false(strpos($handler, "\$name == \$file['name']") !== false, 'file name compared as text');
	pg_assert_false(strpos($handler, "\$name != \$file['name']") !== false, 'file name compared as text before the upload rule');
	pg_assert_contains("pg_folder_name_in_use(\$folder['folder_parent'], \$name, \$item_id)", $handler, 'a sibling folder holds the name');
	pg_assert_contains("pg_explorer_rename_page_name(\$name, \$page['page_type'])", $handler, 'the page rename cleans the name');

	$create = substr($handler, strpos($handler, 'function pg_explorer_handle_create_file('), 2500);
	pg_assert_contains('pg_file_record_new($file_path, $name, ', $create, 'a failed row removes the written file');
}

// A page or folder dragged out of the Recycle Bin is restored as Restore does
// it: a page built on a design that is in the bin came out without it and
// was drawn by nothing, and a former home page lost its mark with no word.
function test_explorer_move_out_of_bin_brings_design_and_home_note()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/handle_items.php');
	$move = substr($source, strpos($source, 'function pg_explorer_handle_move('));

	pg_assert_same(3, substr_count($move, '$from_bin = pg_recycle_is_inside('), 'asked for a file, a page and a folder before the move');
	pg_assert_contains('pg_recycle_bring_styles($item_kind, $item_id, $user)', $move, 'the design comes too');
	pg_assert_true(strpos($move, 'pg_recycle_home_marks(') < strpos($move, 'DELETE FROM recycle_bin'), 'the home mark is read before the record goes');
	pg_assert_contains('pg_explorer_restore_home_note($home_offer)', $move, 'the home page is named');

	pg_assert_same(array(), pg_recycle_styles_needed('file', 5), 'a file has no design');
}
