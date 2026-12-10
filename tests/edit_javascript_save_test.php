<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for saving on the Edit JS screen (edit_javascript.php): a stale save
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

// Two tabs or two designers on one file: the later Save wrote the copy it
// opened over the newer save without a word.
function test_edit_javascript_refuses_a_stale_save()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_javascript.php');

	pg_assert_contains('<input type="hidden" name="opened_digest" value="\' . h(pg_file_opened_digest(FILE_DIRECTORY_PATH . \'/\' . $file_name)) . \'">', $source, 'the form carries the digest of the file on the disk');

	$check = strpos($source, "pg_file_changed_since_opened(FILE_DIRECTORY_PATH . '/' . \$file_name, \$_POST['opened_digest'] ?? '')");
	$save = strpos($source, "pg_file_write_whole(FILE_DIRECTORY_PATH . '/' . \$file_name, \$_POST['code'])");
	$copy = strpos($source, "pg_file_write_whole(FILE_DIRECTORY_PATH . '/' . \$new_file_name, \$_POST['code'])");

	pg_assert_true(($check !== false) && ($save !== false) && ($check < $save), 'the check runs before the stored file is written');
	pg_assert_true(($copy !== false) && ($copy < $check), 'Duplicate writes a new file and is not checked');
	pg_assert_contains("lang(array('string' => '{var:1} was changed after you opened it. Your text is kept here: save again to write it over that change.', 'vars' => h(\$file_name)))", $source, 'the refusal says what happened and keeps the typed code');
	pg_assert_contains("\$liveform->assign_field_value('code', \$_POST['code']);\n            \$liveform->add_error(lang(array('string' => '{var:1} was changed after you opened it.", $source, 'the typed code is kept for the reopened editor');
}
