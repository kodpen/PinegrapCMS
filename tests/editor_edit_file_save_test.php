<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for saving on the design file text editor (editor_edit_file.php): a stale save
 * is refused instead of writing an older copy over a newer one.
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

// Two tabs or two designers on one file: the later Save wrote the copy it
// opened over the newer save without a word.
function test_editor_edit_file_refuses_a_stale_save()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/editor_edit_file.php');

	pg_assert_contains('<input type="hidden" name="opened_digest" value="\' . h(pg_file_opened_digest(FILE_DIRECTORY_PATH . \'/\' . $file_name)) . \'">', $source, 'the form carries the digest of the file on the disk');

	$check = strpos($source, "pg_file_changed_since_opened(FILE_DIRECTORY_PATH . '/' . \$file_name, \$_POST['opened_digest'] ?? '')");
	$save = strpos($source, "pg_file_write_whole(FILE_DIRECTORY_PATH . '/' . \$file_name, \$_POST['code'])");
	$copy = strpos($source, "pg_file_write_whole(FILE_DIRECTORY_PATH . '/' . \$new_file_name, \$_POST['code'])");

	pg_assert_true(($check !== false) && ($save !== false) && ($check < $save), 'the check runs before the stored file is written');
	pg_assert_true(($copy !== false) && ($copy < $check), 'Duplicate writes a new file and is not checked');
	pg_assert_contains("lang(array('string' => '{var:1} was changed after you opened it. Your text is kept here: save again to write it over that change.', 'vars' => h(\$file_name)))", $source, 'the refusal says what happened and keeps the typed code');
	pg_assert_contains("\$liveform->assign_field_value('code', \$_POST['code']);\n            \$liveform->add_error(lang(array('string' => '{var:1} was changed after you opened it.", $source, 'the typed code is kept for the reopened editor');
}

// A design file in the Recycle Bin opened from an old link: Save wrote
// over the binned file and Duplicate put a copy into the bin with no restore
// record.
function test_editor_edit_file_leaves_the_recycle_bin_out()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/editor_edit_file.php');

	pg_assert_contains("db_item(\"SELECT id, name, folder, description FROM files WHERE (id = '\" . \$id . \"') AND (design = '1')\" . pg_design_files_bin_where())", $source, 'the record gate leaves the bin and its sub-folders out');
	pg_assert_true(strpos($source, 'pg_design_files_bin_where()') < strpos($source, 'if (!$_POST)'), 'both opening and saving are gated');
	pg_assert_same('', pg_design_files_bin_where(array()), 'no bin, no condition');
	pg_assert_same(' AND (files.folder NOT IN (7, 9))', pg_design_files_bin_where(array('7', 9, 7)), 'the bin and its sub-folders');
}

// A file on the disk PHP may not read was shown with the note that its text
// is not UTF-8, sending the designer to convert a file that is fine.
function test_editor_edit_file_names_an_unreadable_file()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/editor_edit_file.php');

	$stop = strpos($source, "output_error(lang(array('string' => '{var:1} could not be read.', 'vars' => h(\$file_name))) . ' <a href=\"javascript:history.go(-1)\">' . lang('Go back') . '</a>.');");
	$note = strpos($source, "lang('The text of this file is not saved as UTF-8, so it is not shown here and cannot be saved from this screen.')");

	pg_assert_true(($stop !== false) && ($note !== false) && ($stop < $note), 'an unreadable file stops the screen before the UTF-8 note');
	pg_assert_contains("is_file(FILE_DIRECTORY_PATH . '/' . \$file_name) && !is_string(@file_get_contents(FILE_DIRECTORY_PATH . '/' . \$file_name))", $source, 'read only a file on the disk');
}
