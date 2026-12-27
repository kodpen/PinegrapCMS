<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a file in the Recycle Bin (includes/fn/file_open.php): it keeps
 * the rule of the place it came from, whatever that place was, and deleting
 * it gives nobody a right. And for what a restore and a move out of the bin
 * leave there (includes/explorer/handle_recycle.php).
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
// folder, 41 the notes' one. 7 was thrown away out of 5, 8 lies in 7; 12 was
// thrown away and its place is gone.
function file_open_bin_test_rows()
{
	$rows = array();

	foreach (array(1 => 0, 9 => 1, 5 => 1, 6 => 1, 40 => 1, 41 => 40, 7 => 9, 8 => 7, 12 => 9, 13 => 9,
		60 => 40, 61 => 40, 62 => 40, 70 => 41, 71 => 41, 79 => 41) as $id => $parent) {
		$rows[$id] = array('folder_id' => $id, 'folder_parent' => $parent, 'folder_access_control_type' => ($id === 5) ? 'public' : (($id === 6) ? 'private' : ''));
	}

	return $rows;
}

function file_open_bin_test_place($folder, $origin = null, $deleted_by = 4)
{
	return pg_file_open_bin_place(file_open_bin_test_rows(), 9, $folder,
		($origin === null) ? null : array('original_parent_id' => (string) $origin, 'deleted_by' => (string) $deleted_by),
		array(7 => array('original_parent_id' => '5', 'deleted_by' => '3'), 12 => array('original_parent_id' => '99', 'deleted_by' => '3')),
		array(40, 41));
}

function test_file_open_bin_place()
{
	pg_assert_same(array('place' => 5, 'known' => true, 'chain' => array(5, 1), 'owned' => 0, 'owned_in' => 0), file_open_bin_test_place(9, 5), 'thrown away on its own');
	pg_assert_same(array('place' => 8, 'known' => true, 'chain' => array(8, 7, 5, 1), 'owned' => 0, 'owned_in' => 0), file_open_bin_test_place(8), 'inside a thrown away folder: the folder\'s record speaks for it');
	pg_assert_same(array('place' => 7, 'known' => true, 'chain' => array(7, 5, 1), 'owned' => 0, 'owned_in' => 0), file_open_bin_test_place(9, 7), 'its folder was thrown away after it: its own record still says who deleted it');
	pg_assert_same(array(60, 40), array_values(array_intersect_key(file_open_bin_test_place(9, 60), array('owned' => 1, 'owned_in' => 1))), 'a conversation\'s folder');
	pg_assert_same(array(70, 41), array_values(array_intersect_key(file_open_bin_test_place(9, 70), array('owned' => 1, 'owned_in' => 1))), 'a note\'s');
	pg_assert_same(0, file_open_bin_test_place(9, 41)['owned'], 'the notes\' own folder belongs to no one note');

	foreach (array('no record' => array(9, null), 'an empty place' => array(9, 0), 'a folder that is gone' => array(9, 99), 'the bin itself' => array(9, 9),
		'a folder whose own place is gone' => array(12, null), 'a folder with no record' => array(13, null), 'a place in such a folder' => array(9, 12)) as $what => $case) {
		pg_assert_false(file_open_bin_test_place($case[0], $case[1])['known'], $what);
	}

	$loop = array(9 => array('folder_parent' => 1), 1 => array('folder_parent' => 0), 20 => array('folder_parent' => 21), 21 => array('folder_parent' => 20));
	pg_assert_false(pg_file_open_bin_place($loop, 9, 9, array('original_parent_id' => 20, 'deleted_by' => 1), array())['known'], 'a loop ends');
}

// Who opens a binned file of each place. 1 is an administrator, 2 a manager,
// both in no conversation; 4 deleted every file; 7 may edit folder 5; 8 is in
// channel 3, in direct message 5 and reads note 1; 0 is nobody.
function file_open_bin_test_answers()
{
	static $answers = null;

	if ($answers !== null) {
		return $answers;
	}

	$places = array();
	$files = array();
	$id = 100;

	foreach (array('public' => 5, 'private' => 6, 'channel' => 60, 'public_channel' => 61, 'direct' => 62, 'note' => 70, 'channel_note' => 71, 'erp' => 5, 'chat' => 5, 'product_form' => 5, 'volunteer' => 5, 'form' => 5, 'key' => 5, 'gone' => 99) as $what => $origin) {
		$id++;
		$places[$id] = file_open_bin_test_place(9, $origin);
		$files[$what] = array('id' => $id, 'name' => 'pgbin_' . $id . '_' . (array('erp' => 'erp-1.pdf', 'key' => 'dkim.key')[$what] ?? 'a.pdf'), 'folder' => 9,
			'attachment' => in_array($what, array('product_form', 'volunteer', 'form'), true) ? 1 : 0);
	}

	$files['in_folder'] = array('id' => 98, 'name' => 'b.pdf', 'folder' => 8, 'attachment' => 0);
	$places[98] = file_open_bin_test_place(8);
	$files['deleted_note'] = array('id' => 99, 'name' => 'pgbin_99_c.pdf', 'folder' => 9, 'attachment' => 0);
	$places[99] = array('known' => false) + file_open_bin_test_place(9, 79);

	$file = tempnam(sys_get_temp_dir(), 'pgfb');
	file_put_contents($file, '<?php
		error_reporting(E_ALL);
		define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
		$_SESSION = array();
		function lang($text) { return $text; }
		function e($value) { return $value; }
		function escape($value) { return $value; }
		class db { public static $con = null; }
		function db_items($sql) { return array(); }
		function db_item($sql) { return null; }
		function db_value($sql) { return null; }
		require(PG_FUNCTIONS_DIR . "/includes/authentication.php");
		require(PG_FUNCTIONS_DIR . "/includes/fn/file_open.php");
		require(PG_FUNCTIONS_DIR . "/includes/fn/product_form_uploads.php");
		$files = ' . var_export($files, true) . ';
		$ids = array_map(function ($file) { return $file["id"]; }, $files);
		$out = array();
		foreach (array("nobody" => array(0, 3), "administrator" => array(1, 0), "manager" => array(2, 2), "deleter" => array(4, 3), "editor" => array(7, 3), "reader" => array(8, 3)) as $who => $p) {
			$ask = pg_file_open_ask(array_values($files), null);
			$ask->binned = ' . var_export($places, true) . ';
			$row = $p[0] ? array("id" => $p[0], "role" => $p[1], "username" => $who, "email_address" => "", "member_id" => "", "contact_id" => 0, "manage_forms" => "no", "manage_erp" => 0, "manage_ecommerce" => "no") : null;
			$ask->viewer = array("signed_in" => (bool) $p[0], "id" => $p[0], "role" => $p[1], "row" => $row, "session" => false, "member" => false, "person" => array());
			$ask->memo = array("team" => ($p[0] > 0) && ($p[0] !== 7), "channel 3" => ($p[0] === 8), "channel 5" => ($p[0] === 8), "note 1" => ($p[0] === 8), "note 2" => ($p[0] === 8),
				"edits" => ($p[0] === 7) ? array(5) : array());
			$channel = array("kind" => "private", "channel_id" => 3);
			$ask->facts = array(
				"sources" => array(), "erp" => array($ids["erp"] => true), "channel_names" => array(), "note_locks" => array(),
				"channels" => array(60 => $channel, 61 => array("kind" => "public", "channel_id" => 4), 62 => array("kind" => "direct", "channel_id" => 5)),
				"notes" => array(70 => array("id" => 1, "user_id" => 8, "owner_channel_id" => 0), 71 => array("id" => 2, "user_id" => 8, "owner_channel_id" => 3)),
				"chat" => array($ids["chat"] => array(array("initiator_user_id" => "8", "target_user_id" => "50"))),
				"product_form" => array($ids["product_form"] => array(array("order_id" => 4, "order_user_id" => 8))),
				"order_proof" => array(),
				"volunteer" => array($ids["volunteer"] => array(array("volunteer_id" => 1, "contact_id" => 33, "link_issued_at" => 0, "link_hash" => "", "state" => "active", "coordinators" => "[\"8\"]"))));
			foreach ($files as $what => $file) {
				$answer = pg_file_open_answer($file, $ask);
				$out[$who][$what] = $answer["open"] ? "open" : $answer["reason"];
			}
		}
		print json_encode($out);
	');
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);
	$answers = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($answers), implode("\n", $out));

	return $answers = is_array($answers) ? $answers : array();
}

function test_file_open_bin_who_could_open_it_there()
{
	$answers = file_open_bin_test_answers();

	foreach (array('channel', 'public_channel', 'direct', 'note', 'channel_note') as $what) {
		pg_assert_same('open', $answers['reader'][$what], 'who reads the conversation or the note: ' . $what);
	}

	pg_assert_same('open', $answers['editor']['public'], 'who edits the folder it lay in');
	pg_assert_same('open', $answers['editor']['in_folder'], 'and the folder above a thrown away one');
	pg_assert_same('private', $answers['editor']['private'], 'not of another folder');
	pg_assert_same('open', $answers['manager']['private'], 'staff read every ordinary folder');
	pg_assert_same('open', $answers['manager']['in_folder']);
	pg_assert_same('open', $answers['administrator']['chat'], 'as at its own place');
}

function test_file_open_bin_rank_gains_nothing()
{
	$answers = file_open_bin_test_answers();

	foreach (array('administrator', 'manager') as $who) {
		pg_assert_same(array('workspace', 'workspace', 'note', 'note'),
			array($answers[$who]['channel'], $answers[$who]['direct'], $answers[$who]['note'], $answers[$who]['channel_note']), $who);
	}

	pg_assert_same('chat', $answers['manager']['chat']);
}

function test_file_open_bin_deleting_gives_no_right()
{
	$deleter = file_open_bin_test_answers()['deleter'];
	pg_assert_same('open', $deleter['public_channel'], 'what the whole team reads, who is in the team opens');
	unset($deleter['public_channel']);

	foreach ($deleter as $what => $answer) {
		pg_assert_true($answer !== 'open', 'who deleted it, with no right at its place: ' . $what);
	}
}

function test_file_open_bin_place_gone_is_the_strictest()
{
	$answers = file_open_bin_test_answers();

	foreach (array('gone', 'deleted_note') as $what) {
		pg_assert_same('open', $answers['administrator'][$what]);

		foreach (array('nobody', 'manager', 'editor', 'reader', 'deleter') as $who) {
			pg_assert_same('bin', $answers[$who][$what], $who . ' ' . $what);
		}
	}
}

function test_file_open_bin_is_offline_for_visitors()
{
	foreach (file_open_bin_test_answers()['nobody'] as $what => $answer) {
		pg_assert_true($answer !== 'open', $what);
	}

	foreach (file_open_bin_test_answers() as $who => $of) {
		pg_assert_same('withheld', $of['key'], 'the signing key opens to nobody under its parked name either: ' . $who);
	}
}

function test_file_open_bin_refusal_to_leave()
{
	foreach (array('file', 'folder') as $kind) {
		pg_assert_same('', pg_explorer_bin_unread_refusal($kind, 'a.pdf', '', false), 'who may open it takes it anywhere');
		pg_assert_same('', pg_explorer_bin_unread_refusal($kind, 'a.pdf', 'workspace', true), 'others put it back where it came from');
		$elsewhere = pg_explorer_bin_unread_refusal($kind, 'a.pdf', 'workspace', false);
		$gone = pg_explorer_bin_unread_refusal($kind, 'a.pdf', 'bin', true);
		pg_assert_contains('a.pdf', $elsewhere, 'nowhere else');
		pg_assert_contains('a.pdf', $gone, 'nor when the place is gone');
		pg_assert_true($elsewhere !== $gone, 'each says why');
	}
}

function test_file_open_bin_closed_row_holds_its_name_alone()
{
	$row = pg_explorer_bin_closed_file(array('id' => 5, 'name' => 'a.png', 'size' => 10, 'is_image' => true, 'video_frame' => true, 'description' => 'x', 'image_width' => 4));

	pg_assert_same(array(5, 'a.png', 10, true, false, false, '', 0), array($row['id'], $row['name'], $row['size'], $row['closed'], $row['is_image'], $row['video_frame'], $row['description'], $row['image_width']));
}

// Every way a file leaves the bin asks before it writes, and who deletes a
// file is somebody who may open it, wherever it is deleted from.
function test_file_open_bin_doors_ask()
{
	foreach (array(
		array('includes/explorer/handle_recycle.php', 'pg_explorer_handle_recycle_restore', 'pg_explorer_bin_unread_refusal(', 'UPDATE files SET'),
		array('includes/explorer/handle_items.php', 'pg_explorer_handle_move', 'pg_explorer_bin_unread_refusal(', 'UPDATE files SET'),
		array('includes/api/resources/files.php', 'api_files_delete', 'pg_files_held_ids(', 'UPDATE files SET'),
		array('includes/workspace/changes.php', 'ws_change_write_file', 'pg_files_held_ids(', 'UPDATE files SET'),
		array('includes/explorer/handle_file_window.php', 'pg_explorer_handle_file_get', "!pg_file_refused(\$file['id'], \$user)) ? pg_image_editor_canvas_slides_doc(", 'respond(array(\'status\' => \'success\''),
	) as $door) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $door[0]);
		$start = strpos($source, 'function ' . $door[1] . '(');
		$body = ($start === false) ? '' : substr($source, $start, ((int) strpos($source, "\n}\n", $start)) - $start);
		$asks = strpos($body, $door[2]);
		$does = strpos($body, $door[3]);

		pg_assert_true(($asks !== false) && ($does !== false) && ($asks < $does), $door[1] . '() asks first');
	}
}
