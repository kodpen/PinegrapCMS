<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A picture in no folder (folder 0, a form without an upload folder):
 * get_file.php asks for the parent of a folder that has no row. The answer is
 * null without a warning, which where errors are shown would go out ahead of
 * the picture's bytes, and who may edit the folder stays the same.
 *
 * The functions are taken from their files into a namespace of their own,
 * where the database calls are stand-ins.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function get_file_no_folder_function($file, $name)
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $file);

	return preg_match('/^function ' . $name . '\(.*?^\}/ms', $source, $found) ? $found[0] : '';
}

function get_file_no_folder_load()
{
	if (function_exists('PgGetFileNoFolder\\db_value')) {
		return;
	}

	eval('namespace PgGetFileNoFolder;
		const USER_LOGGED_IN = false;
		const USER_ID = "";
		const USER_ROLE = "";
		class db { public static $con = null; public static $rows = array(); }
		function mysqli_query($con, $query) { return (object) array("row" => array_shift(db::$rows)); }
		function mysqli_fetch_row($result) { return $result->row; }
		function mysqli_fetch_assoc($result) { $row = $result->row; $result->row = null; return $row; }
		function escape($text) { return addslashes((string) $text); }
		' . get_file_no_folder_function('get_file.php', 'db_value') . '
		' . get_file_no_folder_function('get_file.php', 'db_item') . '
		' . get_file_no_folder_function('get_file.php', 'db_items') . '
		const PG_FOLDER_RIGHTS_SECONDS = 2;
		const PG_FOLDER_RIGHTS_USERS = 100;
		' . get_file_no_folder_function('includes/authentication.php', '&pg_folder_rights_kept') . '
		' . get_file_no_folder_function('includes/authentication.php', 'pg_folder_rights_drop') . '
		' . get_file_no_folder_function('includes/authentication.php', 'pg_folder_rights_id') . '
		' . get_file_no_folder_function('includes/authentication.php', 'pg_folder_rights_of') . '
		' . get_file_no_folder_function('includes/authentication.php', 'pg_folder_rights_parent') . '
		' . get_file_no_folder_function('includes/authentication.php', 'pg_folder_rights_way_up') . '
		' . get_file_no_folder_function('includes/authentication.php', 'pg_folder_edit_right') . '
		' . get_file_no_folder_function('includes/authentication.php', 'check_edit_access'));
}

// A warning ends a test of this runner as an error.
function test_get_file_no_folder_db_value_answers_null_for_no_row()
{
	get_file_no_folder_load();

	\PgGetFileNoFolder\db::$rows = array(null, array(null), array('0'), array('7'));

	pg_assert_same(null, \PgGetFileNoFolder\db_value('no row'));
	pg_assert_same(null, \PgGetFileNoFolder\db_value('a row that holds null'));
	pg_assert_same('0', \PgGetFileNoFolder\db_value('a zero stays one'));
	pg_assert_same('7', \PgGetFileNoFolder\db_value('a value'));
}

// Folder 0 has no row, neither an access record nor a parent.
function test_get_file_no_folder_who_may_edit_is_unchanged()
{
	get_file_no_folder_load();

	\PgGetFileNoFolder\db::$rows = array();
	pg_assert_same(false, \PgGetFileNoFolder\check_edit_access('0'), 'a visitor who is not signed in');

	\PgGetFileNoFolder\db::$rows = array(null, null);
	pg_assert_same(false, \PgGetFileNoFolder\pg_folder_edit_right('0', 12, 3), 'a member, the one who sent the picture included: the record opens it, not the folder');

	foreach (array(0, 1, 2) as $role) {
		pg_assert_same(true, \PgGetFileNoFolder\pg_folder_edit_right('0', 1, $role), 'staff');
	}

	// A folder there is: asked up to the root, or a right on the way. The rows:
	// the member's rights, then the folders one by one, as after a write.
	\PgGetFileNoFolder\pg_folder_rights_drop('UPDATE folder');
	\PgGetFileNoFolder\db::$rows = array(array('aclfolder_folder' => '9', 'rights' => '2', 'expiration_date' => '0000-00-00'), array('0'));
	pg_assert_same(false, \PgGetFileNoFolder\pg_folder_edit_right('5', 12, 3), 'no right up to the root');

	\PgGetFileNoFolder\pg_folder_rights_drop('UPDATE folder');
	\PgGetFileNoFolder\db::$rows = array(array('aclfolder_folder' => '4', 'rights' => '2', 'expiration_date' => '0000-00-00'), array('4'));
	pg_assert_same(true, \PgGetFileNoFolder\pg_folder_edit_right('5', 12, 3), 'the parent folder\'s right');
}

// A comment's file: its page's settings row or the record it stood on may be
// gone; neither is read as an array then.
function test_get_file_no_folder_comment_without_its_record()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/file_open.php');

	pg_assert_contains("if (!is_array(\$form_item_view)) {", $source, 'a page without its row');
	pg_assert_contains("if (\$classic && (\$form_item_view['submitter_security'] != 1)) {\n        return !is_array(\$submitted_form) || empty(\$submitted_form['id'])", $source, 'and without submitter security a comment whose record is gone');

	$read = strpos($source, "\$submitted_form = pg_file_open_comment_record(\$ask, \$comment['item_id']);");
	$guard = strpos($source, 'if (!is_array($submitted_form) ||', (int) $read);
	$use = strpos($source, "pg_file_open_can_edit(\$ask, \$submitted_form['custom_form_folder_id'])", (int) $read);

	pg_assert_true(($read !== false) && ($guard !== false) && ($guard < $use), 'guarded between the read and the first use');
}
