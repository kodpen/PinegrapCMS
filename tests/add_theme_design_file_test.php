<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source scans of Create Theme (add_theme_file.php) and Upload Design Files
 * (add_design_file.php): what a refused upload brings back to the form, how
 * a file that cannot be written is answered, and what each screen writes to
 * the File Manager.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The folder select is plain markup, not a liveform field, and the redirect
// after a refused upload carries no id: the form came back with the first
// folder chosen while the description was kept.
function test_add_theme_file_refused_upload_keeps_the_folder()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/add_theme_file.php');
	$form = substr($source, 0, strpos($source, 'pg_page_shell('));

	pg_assert_contains("\$liveform->get_field_value('folder')", $form, 'the folder chosen before the refusal is read back');
	pg_assert_contains('pg_design_file_form_access_card(select_folder($folder_id, 0))', $source, 'and preselected in the folder card');
}

// A custom theme that cannot be copied to the disk is the file box's error,
// as the system theme's write is: it was a bare "Copy did not work." page.
// A copy cut short and a refused record take the file back out, so the name
// is not held by a file with no record (the next upload would overwrite it).
function test_add_theme_file_custom_copy_failure_answered_on_the_form()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/add_theme_file.php');
	$custom = substr($source, strpos($source, '// else upload and create a custom theme file'));

	pg_assert_false(strpos($source, 'Copy did not work') !== false, 'no bare copy error page');
	pg_assert_contains("if (!@copy(\$file_temp_name, FILE_DIRECTORY_PATH . '/' . \$file_name)) {", $custom, 'the copy is checked');
	pg_assert_contains("\$liveform->mark_error('custom_css_file', lang(array('string' => '{var:1} could not be written to disk.'", $custom, 'the file box says why');

	$copy = strpos($custom, 'if (!@copy(');
	$insert = strpos($custom, 'INSERT INTO files');
	$unlink_copy = strpos($custom, "@unlink(FILE_DIRECTORY_PATH . '/' . \$file_name);", $copy);
	$unlink_insert = strpos($custom, "@unlink(FILE_DIRECTORY_PATH . '/' . \$file_name);", $insert);

	pg_assert_true(($unlink_copy !== false) && ($unlink_copy < $insert), 'a copy cut short is removed');
	pg_assert_true($unlink_insert !== false, 'a refused record removes the copied file');
}

// The folder a form posts was offered when the form was drawn; deleted or
// sent to the Recycle Bin since (in another tab), the upload landed in no
// folder (unseen in the File Manager) or in the bin with no restore record.
// Both screens refuse it before any file is written.
function test_add_theme_design_file_folder_checked_before_the_write()
{
	foreach (array('add_design_file.php' => 'pg_photo_copy_new($_FILES', 'add_theme_file.php' => 'if (!@copy($file_temp_name') as $screen => $write) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen);

		$check = strpos($source, 'SELECT COUNT(*) FROM folder WHERE folder_id = \'" . $upload_folder_id . "\'');
		$bin = strpos($source, 'pg_recycle_is_inside($upload_folder_id)');

		pg_assert_true($check !== false, $screen . ': the folder is looked up');
		pg_assert_true($bin !== false, $screen . ': a folder in the bin is refused');
		pg_assert_true($check < strpos($source, $write) && $bin < strpos($source, $write), $screen . ': before the file is written');
		pg_assert_contains("lang('The folder you selected no longer exists. Please select another folder.')", $source, $screen . ': the missing folder sentence');
		pg_assert_contains("lang('A folder in the recycle bin cannot be used here.')", $source, $screen . ': the bin sentence');
	}

	$design = file_get_contents(PG_FUNCTIONS_DIR . '/add_design_file.php');
	pg_assert_contains('$upload_refusal_answer(400, $upload_folder_refusal);', $design, 'the drop area reads the refusal');
	pg_assert_contains("'" . '" . $upload_folder_id . "' . "'", $design, 'the checked id is the one written');
}
