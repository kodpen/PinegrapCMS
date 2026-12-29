<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for All Design Files (view_design_files.php) and Upload Design File
 * (add_design_file.php): the type read from the name, the image editor
 * configuration printed once outside the table, the Recycle Bin left out,
 * the blocked-name refusal, the optimize way back, the dimensions label and
 * the empty upload queue.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function design_files_screens_source($file)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
}

function test_file_name_extension_reads_the_name()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/files.php');

	pg_assert_same('woff2', pg_file_name_extension('glyphicons-halflings-regular.woff2'), 'not cut to four letters');
	pg_assert_same('png', pg_file_name_extension('Logo.PNG'), 'lower-cased');
	pg_assert_same('gz', pg_file_name_extension('backup.tar.gz'), 'the last part');
	pg_assert_same('', pg_file_name_extension('pg-test-x_php'), 'no dot, no extension');
	pg_assert_same('', pg_file_name_extension('name.'), 'a trailing dot is no extension');
	pg_assert_same('', pg_file_name_extension(''), 'nothing');
}

function test_design_files_list_prints_the_editor_once_outside_the_table()
{
	$source = design_files_screens_source('view_design_files.php');
	$rows_start = strpos($source, 'foreach ($files as $file) {');
	$rows_end = strpos($source, 'print', $rows_start);
	$rows = substr($source, $rows_start, $rows_end - $rows_start);

	pg_assert_true(strpos($rows, 'pg_image_editor_includes()') === false, 'no editor script in a row');
	// Any row may become an image by a rename in quick edit, whose answer
	// draws the Edit in Artifact Canvas button: the editor is on the page
	// whenever the list has a row, not only when an image was listed.
	pg_assert_contains("\$list_rows ? pg_image_editor_includes() : ''", $source, 'printed once when the list has a row');
	pg_assert_true(strpos($source, "\$list_rows ? pg_image_editor_includes() : ''") > strpos($source, 'pg_list_table_html('), 'after the table');
}

function test_design_files_list_leaves_the_recycle_bin_out()
{
	$source = design_files_screens_source('includes/fn/design_file_list_edit.php');

	pg_assert_contains('pg_design_files_bin_where()', $source, 'the list query skips the bin');
	pg_assert_contains("pg_file_name_extension(\$file['name'])", $source, 'the type comes from the name');
	pg_assert_contains('pg_image_dimensions_label(', $source, 'one dimensions format');
	pg_assert_contains("&send_to=' . urlencode(PATH . SOFTWARE_DIRECTORY . '/view_design_files.php')", $source, 'optimize comes back here');
}

// The quick edit's rename (the shared design file code): a blocked new name
// is refused with the upload message, a name without a dot has no type.
function test_design_file_form_refuses_a_blocked_name_and_reads_the_type()
{
	$form = design_files_screens_source('includes/forms/design_file_form.php');

	pg_assert_contains('pg_upload_name_blocked($name_posted)', $form, 'a blocked new name is refused');
	pg_assert_contains('pg_upload_blocked_message($name_posted)', $form, 'with the upload message');
	pg_assert_contains('$file_extension = pg_file_name_extension($name);', $form, 'no dot, no type');
}

function test_add_design_file_refuses_an_empty_queue()
{
	$source = design_files_screens_source('add_design_file.php');

	pg_assert_contains('myDropzone.getQueuedFiles().length === 0', $source, 'the queue is looked at');
	pg_assert_contains("lang('Please select a file.')", $source, 'and an empty one says so');
}

function test_design_files_bin_where_lists_the_bin_folders()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/files.php');

	pg_assert_same(' AND (files.folder NOT IN (300, 358))', pg_design_files_bin_where(array('300', 358, 300)), 'the bin and its sub-folders, once each');
	pg_assert_same('', pg_design_files_bin_where(array()), 'no bin, no condition');
}

// A file deleted since the list was drawn is neither changed nor deleted, so
// it is counted apart and named as gone, not among the deleted ones.
function test_design_files_bulk_skips_a_file_already_deleted()
{
	$source = design_files_screens_source('edit_files.php');

	pg_assert_true((bool) preg_match('/if \(!\$file\) \{\s+\$number_of_missing_files\+\+;\s+continue;/', $source), 'Modify Selected');
	pg_assert_true((bool) preg_match('/if \(!\$row\) \{\s+\$number_of_missing_files\+\+;\s+continue;/', $source), 'Delete Selected');
	pg_assert_contains("{var:1} of the selected files no longer exist, so they were skipped.", $source);
}

function test_design_files_are_not_moved_to_a_folder_gone_or_in_the_bin()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/edit_files.php');
	$asked = strpos($source, "!pg_upload_folder_open(\$_POST['move_to_folder'])");

	pg_assert_true($asked !== false, 'the folder chosen for the move is looked up');
	pg_assert_true($asked < strpos($source, "foreach (\$_POST['files'] as \$file_id)"), 'before any file is moved');
}
