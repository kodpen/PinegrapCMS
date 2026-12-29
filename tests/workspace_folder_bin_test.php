<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the folders the Workspace keeps its files in and the Recycle Bin:
 * such a folder, or one that holds it, is neither binned nor deleted
 * (pg_recycle_workspace_folder_refusal(), includes/explorer/recycle_bin.php),
 * and one that lies in the bin is never answered by the Workspace's folder
 * finders; writing a file takes it out under its own number
 * (includes/workspace/files.php, notes.php).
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
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// Top 1; Workspace 2 below it with the channel folders 3 and 4 and the notes
// folder 5, a note's folder 6 in that; an ordinary folder 7 with 8 in it,
// and a channel folder 9 moved into 8.
function workspace_folder_bin_rows()
{
	$rows = array();

	foreach (array(
		array(1, 0, 'Home'), array(2, 1, 'Workspace'), array(3, 2, 'General'), array(4, 2, 'Direct message 4'),
		array(5, 2, 'Notes'), array(6, 5, 'Note 6'), array(7, 1, 'Old things'), array(8, 7, 'Inner'), array(9, 8, 'Sales'),
		array(10, 1, 'Pictures')) as $row) {
		$rows[$row[0]] = array('folder_id' => (string) $row[0], 'folder_parent' => (string) $row[1], 'folder_name' => $row[2]);
	}

	return $rows;
}

function test_workspace_folder_bin_refuses_a_kept_folder()
{
	$message = pg_recycle_workspace_folder_refusal(3, workspace_folder_bin_rows(), array(2, 3, 4, 5, 6, 9));

	pg_assert_contains('General', $message, 'named');
	pg_assert_contains('files in it can be deleted', $message, 'says what can be deleted');
	pg_assert_contains('Note 6', pg_recycle_workspace_folder_refusal(6, workspace_folder_bin_rows(), array('6')), 'a number as text');
}

// The folder that holds one is refused as a whole and the one inside named.
function test_workspace_folder_bin_refuses_a_parent()
{
	$rows = workspace_folder_bin_rows();
	$message = pg_recycle_workspace_folder_refusal(7, $rows, array(2, 3, 9));

	pg_assert_contains('Old things', $message, 'the folder asked about');
	pg_assert_contains('Sales', $message, 'the folder that holds it back, two levels down');
	pg_assert_false(strpos($message, 'General') !== false, 'not one that lies elsewhere');

	// Only the topmost of nested ones is named.
	$message = pg_recycle_workspace_folder_refusal(1, $rows, array(2, 3, 5, 6, 9));
	pg_assert_contains('Workspace, Sales', $message, 'the topmost ones');
	pg_assert_false(strpos($message, 'Note 6') !== false, 'not those inside them');

	// A long list is cut.
	$message = pg_recycle_workspace_folder_refusal(2, $rows, array(3, 4, 5));
	pg_assert_contains('General, Direct message 4, Notes', $message, 'three are named');
	pg_assert_same(false, strpos(pg_recycle_workspace_folder_refusal(1, $rows, array(2, 3, 5, 6, 9), array(9)), $rows[9]['folder_name']), 'one the File Manager keeps from the person is not named');
	pg_assert_contains('Notes, …', pg_recycle_workspace_folder_refusal(1, $rows, array(3, 4, 5, 9)), 'more are not');
}

function test_workspace_folder_bin_ordinary_folders_pass()
{
	$rows = workspace_folder_bin_rows();

	pg_assert_same('', pg_recycle_workspace_folder_refusal(10, $rows, array(2, 3, 9)), 'nothing of the Workspace in it');
	pg_assert_same('', pg_recycle_workspace_folder_refusal(3, $rows, array(2)), 'a deleted channel\'s folder inside the Workspace folder');
	pg_assert_same('', pg_recycle_workspace_folder_refusal(7, $rows, array()), 'no Workspace');
	pg_assert_same('', pg_recycle_workspace_folder_refusal(10, $rows, array(99, 0)), 'a stored number whose folder is gone');

	// A loop in the parents ends.
	$rows[7]['folder_parent'] = '8';
	pg_assert_same('', pg_recycle_workspace_folder_refusal(10, $rows, array(9)), 'a loop');
}

// A folder in the bin is named by its own name.
function test_workspace_folder_bin_own_name()
{
	$rows = workspace_folder_bin_rows();
	$rows[3]['folder_name'] = 'pgbin_3_General';
	$message = pg_recycle_workspace_folder_refusal(3, $rows, array(3));

	pg_assert_contains('General', $message, 'own name');
	pg_assert_false(strpos($message, 'pgbin_') !== false, 'no parked name');
}

// Where a folder goes when it is taken out.
function test_workspace_folder_bin_way_out()
{
	$rows = workspace_folder_bin_rows();
	$rows[20] = array('folder_id' => '20', 'folder_parent' => '1', 'folder_name' => 'Recycle Bin');
	$rows[3]['folder_parent'] = '20';
	$rows[7]['folder_parent'] = '20';

	pg_assert_same(10, pg_recycle_take_out_target($rows, 3, 10, 2, 20), 'where it came from');
	pg_assert_same(2, pg_recycle_take_out_target($rows, 3, 8, 2, 20), 'its home when that lies in the bin');
	pg_assert_same(2, pg_recycle_take_out_target($rows, 9, 0, 2, 20), 'its home when it has no record');
	pg_assert_same(1, pg_recycle_take_out_target($rows, 3, 99, 98, 20), 'the top folder when both are gone');
	pg_assert_same(0, pg_recycle_take_out_target($rows, 20, 1, 2, 20), 'never the bin itself');
}

// Every gate asks before it deletes.
function test_workspace_folder_bin_gates_ask()
{
	$gates = array(
		array('pg_recycle_hard_delete_item', '/includes/explorer/recycle_bin.php', 'pg_delete_folder_recursive('),
		array('pg_explorer_handle_recycle_delete', '/includes/explorer/handle_recycle.php', 'UPDATE folder SET'),
		array('pg_explorer_handle_delete_check', '/includes/explorer/handle_recycle.php', '$page_ids = array();'),
		array('api_folders_delete', '/includes/api/resources/folders.php', 'DELETE FROM aclfolder'),
		array('ws_ai_content_check', '/includes/workspace/ai_content_kinds.php', 'ws_ai_content_folder_refusal('),
		array('ws_change_write_folder', '/includes/workspace/ai_content_kinds.php', 'DELETE FROM aclfolder'));

	foreach ($gates as $gate) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $gate[1]);
		$from = strpos($source, 'function ' . $gate[0] . '(');
		$body = substr($source, $from, strpos($source, "\n}\n", $from) - $from);
		$asked = strpos($body, (strpos($gate[1], 'ai_content') !== false) ? 'ws_ai_content_folder_workspace_refusal(' : 'pg_recycle_workspace_refusal(');

		pg_assert_true($asked !== false, $gate[0] . ' asks');
		pg_assert_true(($asked !== false) && ($asked < strpos($body, $gate[2])), $gate[0] . ' asks first');
	}
}

// Runs $body over an in-memory copy of the tables, in a process of its own.
// Folders as in workspace_folder_bin_rows(), with the bin 20 (private) below
// the top folder; channels 1 (folder 3), 2 (a direct message, folder 4) and
// 3 (folder 9), note 1 (folder 6). bin(id) sends a folder there as the File
// Manager does. $body fills $out.
function workspace_folder_bin_run($body)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_API_PANEL', true);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$GLOBALS['pdo'] = $pdo;
$GLOBALS['log'] = array();
$GLOBALS['stuck'] = false;

function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) {
	if (is_array($text)) {
		foreach (array_values((array) $text['vars']) as $i => $value) { $text['string'] = str_replace('{var:' . ($i + 1) . '}', (string) $value, $text['string']); }
		return $text['string'];
	}
	return $text;
}
function pg_log_lang($text) { return lang($text); }
function db($sql) {
	// A move the database does not make.
	if ($GLOBALS['stuck'] && preg_match('/UPDATE folder\s+SET\s+folder_parent/', $sql)) { return false; }
	// SQLite has no UNIX_TIMESTAMP(), and PDO::sqliteCreateFunction() is deprecated from PHP 8.5.
	$GLOBALS['pdo']->exec(str_replace('UNIX_TIMESTAMP()', (string) time(), $sql));
	return true;
}
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : null; }
function pg_schema_has($table, $column = '') { return true; }
function pg_cloudflare_note_files($file_ids, $folder_ids = array()) {}
function get_unique_name($wanted) { return $wanted['name']; }
function log_activity($text, $user = '') { $GLOBALS['log'][] = $text; }
function pg_audit_fetch($table, $id = 0) { return array(); }
function pg_audit_record($action, $table, $id, $before = array()) { return true; }
function pg_recycle_bin_folder_id($recheck = false) { return 20; }
function pg_explorer_root_folder_id() { return 1; }
function pg_explorer_own_name($name, $id) { $own = pg_recycle_parked_original($name, $id); return ($own !== '') ? $own : $name; }
function pg_explorer_change_level($id, $level) {
	foreach (db_values("SELECT folder_id FROM folder WHERE folder_parent = '" . (int) $id . "'") as $child) {
		db("UPDATE folder SET folder_level = '" . ($level + 1) . "' WHERE folder_id = '" . (int) $child . "'");
		pg_explorer_change_level($child, $level + 1);
	}
}

foreach (array(
	"CREATE TABLE folder (folder_id INTEGER PRIMARY KEY, folder_parent INT, folder_level INT, folder_name TEXT, folder_access_control_type TEXT, folder_timestamp INT, folder_user INT)",
	"CREATE TABLE config (ws_folder_id INT, ws_notes_folder_id INT)",
	"CREATE TABLE ws_channels (id INT, folder_id INT, name TEXT, kind TEXT)",
	"CREATE TABLE ws_notes (id INT, folder_id INT, user_id INT)",
	"CREATE TABLE ws_note_shares (note_id INT, user_id INT, channel_id INT)",
	"CREATE TABLE recycle_bin (id INTEGER PRIMARY KEY, item_type TEXT, item_id INT, original_parent_id INT)",
	"CREATE TABLE aclfolder (aclfolder_user INT, aclfolder_folder INT, aclfolder_rights INT, expiration_date TEXT)",
	"CREATE TABLE user (user_id INT, user_role INT, user_username TEXT)",
	"CREATE TABLE files (id INTEGER PRIMARY KEY, name TEXT, folder INT)",
	"INSERT INTO config VALUES (2, 5)",
	"INSERT INTO ws_channels VALUES (1, 3, 'General', 'public'), (2, 4, '', 'direct'), (3, 9, 'Sales', 'public')",
	"INSERT INTO ws_notes VALUES (1, 6, 7)",
	"INSERT INTO user VALUES (7, 3, 'ayla')") as $sql) { $pdo->exec($sql); }

foreach (array(array(1, 0, 0, 'Home'), array(2, 1, 1, 'Workspace'), array(3, 2, 2, 'General'), array(4, 2, 2, 'Direct message 2'),
	array(5, 2, 2, 'Notes'), array(6, 5, 3, 'Note 1'), array(7, 1, 1, 'Old things'), array(8, 7, 2, 'Inner'), array(9, 8, 3, 'Sales'),
	array(20, 1, 1, 'Recycle Bin')) as $row) {
	$pdo->exec("INSERT INTO folder VALUES ($row[0], $row[1], $row[2], '$row[3]', 'private', 0, 0)");
}

function bin($id) {
	$parent = (int) db_value("SELECT folder_parent FROM folder WHERE folder_id = $id");
	db("UPDATE folder SET folder_parent = 20, folder_level = 2, folder_name = 'pgbin_" . $id . "_' || folder_name WHERE folder_id = $id");
	db("INSERT INTO recycle_bin (item_type, item_id, original_parent_id) VALUES ('folder', $id, $parent)");
}
function parent_of($id) { return (int) db_value("SELECT folder_parent FROM folder WHERE folder_id = $id"); }
function name_of($id) { return db_value("SELECT folder_name FROM folder WHERE folder_id = $id"); }

require PG_FUNCTIONS_DIR . '/includes/authentication.php';
require PG_FUNCTIONS_DIR . '/includes/explorer/recycle_bin.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/files.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/notes.php';
$general = array('id' => 1, 'kind' => 'public', 'name' => 'General');
$direct = array('id' => 2, 'kind' => 'direct', 'name' => '');
$sales = array('id' => 3, 'kind' => 'public', 'name' => 'Sales');
$note = array('id' => 1, 'user_id' => 7);
$out = array();
PHP
	. "\n" . $body . "\necho json_encode(\$out);");
}

function workspace_folder_bin_assert($expected, $body, $label)
{
	$out = workspace_folder_bin_run($body);

	if ($out === null) {
		pg_assert_true(true, 'no SQLite or no second process here');
		return;
	}

	pg_assert_same($expected, $out, $label);
}

function test_workspace_folder_bin_reading_restores_nothing()
{
	workspace_folder_bin_assert(array(3, 0, 0, 0, 20, 0), <<<'PHP'
$out[] = ws_channel_folder_id($general, 7, false);
bin(3);
bin(5);
$out[] = ws_channel_folder_id($general, 7, false);
$out[] = ws_note_folder_id($note, 7, false);
bin(7);
$out[] = ws_channel_folder_id($sales, 7, false);
$out[] = parent_of(3);
$out[] = count($GLOBALS['log']);
PHP
	, 'a folder in the bin, itself or by one above it, is not answered');
}

function test_workspace_folder_bin_writing_takes_it_out()
{
	workspace_folder_bin_assert(array(4, 2, 'Direct message 2', 0, 1, true, 4), <<<'PHP'
bin(4);
$out[] = ws_channel_folder_id($direct, 7);
$out[] = parent_of(4);
$out[] = name_of(4);
$out[] = (int) db_value("SELECT COUNT(*) FROM recycle_bin");
$out[] = count($GLOBALS['log']);
$out[] = strpos($GLOBALS['log'][0], 'Direct message 2') !== false;
$out[] = ws_channel_folder_id($direct, 7);
PHP
	, 'back where it was, under its number and name, with one log line');
}

// The Workspace folder brings all of them back; the notes folder below it.
function test_workspace_folder_bin_root_and_notes()
{
	workspace_folder_bin_assert(array(6, 1, 2, 5, 'Workspace', 3, 2), <<<'PHP'
bin(5);
bin(2);
$out[] = ws_note_folder_id($note, 7);
$out[] = parent_of(2);
$out[] = parent_of(5);
$out[] = parent_of(6);
$out[] = name_of(2);
$out[] = ws_channel_folder_id($general, 7);
$out[] = count($GLOBALS['log']);
PHP
	, 'the Workspace folder, then the notes folder; the rest came with them');
}

// A folder of the site that holds a channel's stays in the bin.
function test_workspace_folder_bin_leaves_the_ordinary_parent()
{
	workspace_folder_bin_assert(array(9, 2, 2, 20, 1), <<<'PHP'
bin(7);
$out[] = ws_channel_folder_id($sales, 7);
$out[] = parent_of(9);
$out[] = (int) db_value("SELECT folder_level FROM folder WHERE folder_id = 9");
$out[] = parent_of(7);
$out[] = (int) db_value("SELECT COUNT(*) FROM recycle_bin");
PHP
	, 'only the channel\'s folder goes to the Workspace folder');
}

// One that cannot be taken out refuses the file with the reason.
function test_workspace_folder_bin_failed_restore_refuses_the_file()
{
	workspace_folder_bin_assert(array(0, true, false, true, 0, 20, 0), <<<'PHP'
define('FILE_DIRECTORY_PATH', sys_get_temp_dir());
bin(3);
$GLOBALS['stuck'] = true;
$out[] = ws_channel_folder_id($general, 7);
$out[] = strpos(ws_folder_fault(), 'General') !== false;
$kept = ws_store_file_bytes($general, 'plan.txt', 'txt', 'words', 7);
$out[] = $kept['ok'];
$out[] = strpos($kept['error'], 'Recycle Bin') !== false;
$out[] = (int) db_value("SELECT COUNT(*) FROM files");
$out[] = parent_of(3);
$out[] = count($GLOBALS['log']);
PHP
	, 'no file, no row, no log line');
}

// Who joins or leaves meanwhile finds the rights right when it comes back.
function test_workspace_folder_bin_rights_follow_in_the_bin()
{
	workspace_folder_bin_assert(array(1, 0, 20), <<<'PHP'
bin(3);
ws_channel_folder_access($general, array(7), true);
$out[] = (int) db_value("SELECT COUNT(*) FROM aclfolder WHERE aclfolder_folder = 3");
ws_channel_folder_access($general, array(7), false);
$out[] = (int) db_value("SELECT COUNT(*) FROM aclfolder WHERE aclfolder_folder = 3");
$out[] = parent_of(3);
PHP
	, 'given and taken while the folder waits');
}
