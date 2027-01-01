<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A file posted into a channel over the API: a name held on the disk by a
 * file with no record is passed over (pg_file_name_free()), a send that
 * breaks off leaves no file (ws_store_file_in(), ws_message_send_kept()), and
 * a file named into a group without parent_id stands where the group's first
 * file stands (ws_file_group_parent()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ws_file_groups.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/files.php');

// What the stand-ins below answer and what they were asked.
class PgTestKeptFile
{
	public static $taken = array();
	public static $record = 7;
	public static $carried = 0;
	public static $gone = array();
	public static $throws = true;
}

// The product's functions in a namespace whose stand-ins take the place of
// the database, read in one eval; gives the folder they write into.
function file_kept_test_load()
{
	static $dir = '';

	if ($dir !== '') {
		return $dir;
	}

	$dir = sys_get_temp_dir() . '/pg_file_kept_' . getmypid() . '_' . mt_rand();
	mkdir($dir);
	define('PgTestKeptFileRun\FILE_DIRECTORY_PATH', $dir);

	$code = 'namespace PgTestKeptFileRun; use \PgTestKeptFile as S; use \Throwable;
		function get_unique_name($asked) { $name = $asked["name"]; while (in_array($name, S::$taken, true)) { $name = \pg_file_unique_suffix_name($name); } return $name; }
		function prepare_file_name($name) { return $name; }
		function pg_photo_write_new($path, $bytes) { return file_put_contents($path, $bytes) !== false; }
		function pg_file_record_new($path, $name, $type, $values) { if (S::$record === 0) { unlink($path); } return S::$record; }
		function lang($text) { return $text; }
		function ws_message_send() { if (S::$throws) { throw new \RuntimeException("query"); } return array("ok" => true); }
		function db_q($sql, $values) { return $values; }
		function mysqli_num_rows($values) { return S::$carried; }
		function ws_upload_discard($id) { S::$gone[] = $id; }
		';

	foreach (array('pg_file_name_free', 'ws_store_file_in', 'ws_message_send_kept') as $function) {
		$code .= pg_test_function_source($function) . "\n";
	}

	eval($code);

	return $dir;
}

function test_file_kept_name_passes_over_a_file_with_no_record()
{
	$dir = file_kept_test_load();
	PgTestKeptFile::$taken = array('plan.png', 'plan[2].png');
	PgTestKeptFile::$record = 7;
	file_put_contents($dir . '/plan[1].png', 'left');

	pg_assert_same('plan[3].png', call_user_func('PgTestKeptFileRun\pg_file_name_free', 'plan.png'), 'the records and the disk are both asked');
	pg_assert_same('new.png', call_user_func('PgTestKeptFileRun\pg_file_name_free', 'new.png'), 'a free name is kept');
	pg_assert_same('', call_user_func('PgTestKeptFileRun\pg_file_name_free', 'plan.png', 1), 'it ends');

	$stored = call_user_func('PgTestKeptFileRun\ws_store_file_in', 5, 3, 'plan.png', 'png', 'bytes', 7);

	pg_assert_same(true, $stored['ok'], 'the file is stored');
	pg_assert_same('plan.png', $stored['name'], 'readers see the name it was sent with');
	pg_assert_same('bytes', (string) @file_get_contents($dir . '/plan[3].png'));
	pg_assert_same('left', (string) file_get_contents($dir . '/plan[1].png'), 'the file on the disk is not written over');

	PgTestKeptFile::$record = 0;
	$stored = call_user_func('PgTestKeptFileRun\ws_store_file_in', 5, 3, 'other.png', 'png', 'bytes', 7);

	pg_assert_same(false, $stored['ok'], 'no record');
	pg_assert_false(file_exists($dir . '/other.png'), 'no record, no file');

	foreach (array('plan[1].png', 'plan[3].png') as $name) {
		@unlink($dir . '/' . $name);
	}

	@rmdir($dir);
}

function test_file_kept_goes_with_a_send_that_breaks_off()
{
	file_kept_test_load();

	foreach (array(array(0, array(9), 'no message carries it'), array(1, array(), 'the message was written')) as $case) {
		PgTestKeptFile::$throws = true;
		PgTestKeptFile::$carried = $case[0];
		PgTestKeptFile::$gone = array();
		$thrown = false;

		try {
			call_user_func('PgTestKeptFileRun\ws_message_send_kept', array(), array(), '', array('file_id' => 9));
		} catch (RuntimeException $error) {
			$thrown = true;
		}

		pg_assert_same(true, $thrown, $case[2] . ': the fault goes on');
		pg_assert_same($case[1], PgTestKeptFile::$gone, $case[2]);
	}

	PgTestKeptFile::$throws = false;
	pg_assert_same(array('ok' => true), call_user_func('PgTestKeptFileRun\ws_message_send_kept', array(), array(), '', array('file_id' => 9)));
}

function test_file_kept_doors_ask_the_disk()
{
	foreach (array('ws_note_file_store_bytes' => 'includes/workspace/notes.php', 'pg_pfu_place' => 'includes/fn/product_form_uploads.php', 'api_files_create' => 'includes/api/resources/files.php') as $function => $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$start = (int) strpos($source, 'function ' . $function . '(');

		pg_assert_contains('pg_file_name_free(', substr($source, $start, (int) strpos($source, "\n}", $start) - $start), $function);
	}
}

function test_file_kept_group_parent()
{
	$head = array('channel_id' => 3, 'sender_kind' => 'app', 'sender_id' => 2, 'file_id' => 8, 'deleted_at' => 0, 'parent_id' => 41);
	$sender = array('channel_id' => 3, 'sender_kind' => 'app', 'sender_id' => 2);

	pg_assert_same(41, ws_file_group_parent($head, $sender), 'the message the head answers');
	pg_assert_same(0, ws_file_group_parent(array('parent_id' => 0) + $head, $sender), 'a head of the main stream');
	pg_assert_same(0, ws_file_group_parent(null, $sender), 'no head');

	foreach (array('channel_id' => 4, 'sender_kind' => 'user', 'sender_id' => 5, 'file_id' => 0, 'deleted_at' => 99) as $field => $value) {
		pg_assert_same(0, ws_file_group_parent(array($field => $value) + $head, $sender), $field);
	}
}

function test_file_kept_api_takes_the_heads_place_before_the_dry_run_ends()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');
	$start = (int) strpos($source, 'function ws_api_files_create(');
	$create = substr($source, $start, (int) strpos($source, "\n}", $start) - $start);
	$last = 0;

	foreach (array('ws_message_parent_check($channel, $parent_id)', 'ws_file_group_parent(', 'ws_file_group_head($sender', 'api_dry_run_stop(', 'ws_store_upload_bytes(', 'ws_message_send_kept(') as $step) {
		$at = strpos($create, $step);
		pg_assert_true(($at !== false) && ($at > $last), $step . ' in its order');
		$last = (int) $at;
	}
}
