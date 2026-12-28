<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a file whose note, channel or other record was deleted
 * (includes/fn/file_open.php): deleting never widens who may open it. The
 * database is a small one held in arrays.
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

// Folder 1 is the top, 9 the bin, 5 public, 6 private, 40 the Workspace's
// folder, 41 the notes' one.
function file_open_left_test_rows()
{
	$rows = array();

	foreach (array(1 => 0, 9 => 1, 5 => 1, 6 => 1, 40 => 1, 41 => 40, 60 => 40, 61 => 60, 62 => 40, 63 => 40, 64 => 40, 65 => 40, 70 => 41, 71 => 70, 72 => 41, 73 => 41, 74 => 9, 75 => 41) as $id => $parent) {
		$rows[$id] = array('folder_id' => $id, 'folder_parent' => $parent, 'folder_access_control_type' => in_array($id, array(5, 65, 73), true) ? 'public' : 'private');
	}

	return $rows;
}

// Who opens what: 1 an administrator, 2 a manager, 4 a manager who wrote the
// notes, 5 a user who wrote one and is out of the team now, 8 a user the
// records were shared with, 0 nobody.
function file_open_left_test_answers()
{
	static $answers = null;

	if ($answers !== null) {
		return $answers;
	}

	// What => folder. Folders 60 (a live channel) and 72 (a live note) have
	// their record; the others lost theirs.
	$folders = array('note' => 70, 'note_below' => 71, 'note_opened' => 73, 'note_binned' => 9, 'note_folder_binned' => 74, 'note_two_marks' => 75,
		'channel' => 62, 'direct' => 63, 'assistant' => 64, 'site_folder' => 65, 'live_channel' => 60, 'live_note' => 72,
		'ordinary' => 6, 'public' => 5, 'chat_in_left' => 70);
	$files = array();

	foreach ($folders as $what => $folder) {
		$files[$what] = array('id' => 100 + count($files), 'name' => 'a.pdf', 'folder' => $folder, 'attachment' => 0);
	}

	$file = tempnam(sys_get_temp_dir(), 'pgfl');
	file_put_contents($file, '<?php
		error_reporting(E_ALL);
		define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
		$_SESSION = array();
		function lang($text) { return $text; }
		function escape($value) { return $value; }
		class db { public static $con = null; }
		function waf_config_row() { return array("recycle_folder_id" => 9, "ws_folder_id" => 40, "ws_notes_folder_id" => 41); }
		function db_items($sql) { return (strpos($sql, "FROM folder") !== false) ? ' . var_export(array_values(file_open_left_test_rows()), true) . ' : array(); }
		function db_item($sql) { return null; }
		function db_value($sql) { return null; }
		function db_values($sql) { return array(); }
		require(PG_FUNCTIONS_DIR . "/includes/authentication.php");
		$source = file_get_contents(PG_FUNCTIONS_DIR . "/includes/fn/file_open.php");
		// Its queries are answered here.
		$source = str_replace("function pg_file_open_rows(", "function pg_file_open_rows_of_the_database(", $source);
		function pg_file_open_rows($sql) {
			$in = function ($rows, $key) use ($sql) {
				preg_match("/" . $key . " IN \\(([0-9,]+)\\)/", $sql, $found);
				return array_values(array_filter($rows, function ($row) use ($found, $key) { return in_array((string) $row[$key], explode(",", $found[1] ?? ""), true); }));
			};
			if (strpos($sql, "SELECT folder_id FROM ws_channels") === 0) { return $in(array(array("folder_id" => 60)), "folder_id"); }
			if (strpos($sql, "SELECT folder_id FROM ws_notes") === 0) { return $in(array(array("folder_id" => 72)), "folder_id"); }
			if (strpos($sql, "FROM recycle_bin") !== false) { return array(
				array("item_type" => "file", "item_id" => ' . $files['note_binned']['id'] . ', "original_parent_id" => 70),
				array("item_type" => "folder", "item_id" => 74, "original_parent_id" => 41)); }
			if (strpos($sql, "SELECT aclfolder_folder, aclfolder_user") === 0) {
				return (strpos($sql, "expiration_date = \'9999-12-31\'") === false) ? array(array("aclfolder_folder" => 70, "aclfolder_user" => 8)) : $in(array(
					array("aclfolder_folder" => 70, "aclfolder_user" => 4), array("aclfolder_folder" => 74, "aclfolder_user" => 4), array("aclfolder_folder" => 73, "aclfolder_user" => 5),
					// The same end date on a conversation\'s folder, and two people\'s on a note\'s.
					array("aclfolder_folder" => 62, "aclfolder_user" => 4), array("aclfolder_folder" => 63, "aclfolder_user" => 8), array("aclfolder_folder" => 64, "aclfolder_user" => 4),
					array("aclfolder_folder" => 75, "aclfolder_user" => 4), array("aclfolder_folder" => 75, "aclfolder_user" => 8)), "aclfolder_folder");
			}
			return array();
		}
		eval("?>" . $source);
		$files = ' . var_export($files, true) . ';
		$out = array();
		foreach (array("nobody" => array(0, 3), "administrator" => array(1, 0), "manager" => array(2, 2), "author" => array(4, 2), "left_the_team" => array(5, 3), "shared_with" => array(8, 3)) as $who => $p) {
			$ask = pg_file_open_ask(array_values($files), null);
			$ask->viewer = array("signed_in" => (bool) $p[0], "id" => $p[0], "role" => $p[1], "row" => array("manage_erp" => 0), "session" => false, "member" => false, "person" => array());
			$ask->memo = array("team" => ($p[0] > 0) && ($p[0] !== 5), "channel 3" => ($p[0] === 8), "note 1" => ($p[0] === 4));
			$ask->facts += array("channels" => array(60 => array("kind" => "private", "channel_id" => 3)), "notes" => array(72 => array("id" => 1, "user_id" => 4, "owner_channel_id" => 0)),
				"note_locks" => array(), "sources" => array(), "chat" => array($files["chat_in_left"]["id"] => array(array("initiator_user_id" => "8", "target_user_id" => "50"))));
			foreach ($files as $what => $file) {
				$answer = pg_file_open_answer($file, $ask);
				$out[$who][$what] = $answer["open"] ? "open" : $answer["reason"];
				if ($answer["open"] && ($what === "note")) { $out["access"][$who] = $answer["access"]; }
			}
		}
		$out["beyond"] = array_keys(pg_files_beyond_folder(array_values($files)));
		$out["left_folders"] = pg_folders_left_ids(array(5, 6, 41, 60, 65, 70, 72, 73));
		print json_encode($out);
	');
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);
	$answers = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($answers), implode("\n", $out));
	$answers = is_array($answers) ? $answers + array('ids' => array_map(function ($file) { return $file['id']; }, $files)) : array();

	return $answers;
}

function test_file_open_left_note_keeps_to_its_author_and_an_administrator()
{
	$answers = file_open_left_test_answers();

	foreach (array('note', 'note_below', 'note_binned', 'note_folder_binned') as $what) {
		pg_assert_same(array('open', 'open'), array($answers['administrator'][$what], $answers['author'][$what]), $what);

		foreach (array('nobody', 'manager', 'shared_with', 'left_the_team') as $who) {
			pg_assert_same((strpos($what, 'binned') === false) ? 'left' : 'bin', $answers[$who][$what], $who . ' ' . $what);
		}
	}

	pg_assert_same('private', $answers['access']['author'], 'no shared cache keeps it');
}

function test_file_open_left_note_opened_since_stays_closed()
{
	$answers = file_open_left_test_answers();

	pg_assert_same(array('open', 'left', 'left', 'left'), array($answers['administrator']['note_opened'], $answers['manager']['note_opened'], $answers['nobody']['note_opened'], $answers['left_the_team']['note_opened']),
		'an access given to the folder since opens nothing, nor does the author out of the team');
}

// No author is told for these: an administrator alone, whatever end date a
// right on the folder has.
function test_file_open_left_channel_direct_message_and_assistant_talk()
{
	$answers = file_open_left_test_answers();

	foreach (array('channel', 'direct', 'assistant') as $what) {
		pg_assert_same('open', $answers['administrator'][$what], $what);

		foreach (array('nobody', 'manager', 'author', 'shared_with') as $who) {
			pg_assert_same('left', $answers[$who][$what], $who . ' ' . $what);
		}
	}
}

function test_file_open_left_note_with_two_marks_tells_no_author()
{
	$answers = file_open_left_test_answers();

	pg_assert_same(array('open', 'left', 'left'), array($answers['administrator']['note_two_marks'], $answers['author']['note_two_marks'], $answers['shared_with']['note_two_marks']));
}

function test_file_open_left_team_chat_still_asks_its_sides()
{
	$answers = file_open_left_test_answers();

	pg_assert_same('chat', $answers['author']['chat_in_left']);
}

function test_file_open_left_ordinary_folder_keeps_its_rule()
{
	$answers = file_open_left_test_answers();

	foreach (array('administrator', 'manager', 'author') as $who) {
		pg_assert_same('open', $answers[$who]['ordinary'], 'a file that never lay in the note\'s folder: ' . $who);
	}

	foreach (array('public', 'site_folder') as $what) {
		pg_assert_same('open', $answers['nobody'][$what], $what);
	}

	pg_assert_same(array('workspace', 'open', 'note', 'open'),
		array($answers['manager']['live_channel'], $answers['shared_with']['live_channel'], $answers['manager']['live_note'], $answers['author']['live_note']), 'a record that is there decides as before');
}

function test_file_open_left_is_in_no_search_and_no_public_list()
{
	$answers = file_open_left_test_answers();

	foreach (array('note', 'note_below', 'note_opened', 'channel', 'direct', 'assistant') as $what) {
		pg_assert_true(in_array($answers['ids'][$what], $answers['beyond'], true), $what);
	}

	pg_assert_false(in_array($answers['ids']['ordinary'], $answers['beyond'], true));
	pg_assert_same(array(70, 73), $answers['left_folders']);
}

// These records take their uploads with them, so no file is left behind.
function test_file_open_left_records_that_delete_their_files()
{
	foreach (array(
		array('chat.php', 'pg_chat_delete_conversation', "DELETE FROM files WHERE id", 'DELETE FROM chat_messages'),
		array('delete_order.php', '', 'pg_pfu_remove_order_files(', 'DELETE FROM form_data'),
		array('includes/fn/submitted_form_writes.php', '', 'pg_record_files_owned($file_ids', 'DELETE FROM forms WHERE id'),
	) as $door) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $door[0]);
		$files = strpos($source, $door[2]);
		$record = strpos($source, $door[3]);

		pg_assert_true(($files !== false) && ($record !== false) && ($files < $record), $door[0]);
	}
}

function test_file_open_left_doors_ask()
{
	foreach (array(
		array('get_file.php', "'note_lock', 'left', 'bin'"),
		array('includes/fn/files.php', 'array_diff($public, pg_folders_left_ids($public))'),
		array('includes/fn/seo.php', '&& !pg_folders_left_ids(array((int) db_value('),
		array('includes/explorer/handle_items.php', 'pg_folder_left_refused($item_id, $user)'),
		array('includes/api/resources/folders.php', 'pg_folder_left_refused($id, array('),
		array('includes/explorer/handle_list.php', 'pg_explorer_left_files_closed($files, $user)'),
		array('includes/workspace/notes.php', 'ws_folder_left_behind($folder_id, in_array((int) $note[\'user_id\'], $wanted, true)'),
		array('includes/forms/user_form.php', "expiration_date <> '\" . PG_FILE_AUTHOR_KEPT"),
	) as $door) {
		pg_assert_contains($door[1], (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $door[0]), $door[0]);
	}
}
