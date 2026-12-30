<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one answer to "may this person open this file"
 * (includes/fn/file_open.php) and for the doors that ask it: the File
 * Manager's copy and archive, and the site search. A file is copied, packed
 * and found only by who may open it.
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

// Runs a script in a PHP of its own; answers what it printed as JSON.
function file_open_test_run($script)
{
	$file = tempnam(sys_get_temp_dir(), 'pgfo');
	file_put_contents($file, '<?php
		error_reporting(E_ALL);
		define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
		$_SESSION = array("sessionusername" => "test");
		function lang($text) { if (!is_array($text)) { return $text; } foreach ((array) ($text["vars"] ?? array()) as $n => $var) { $text["string"] = str_replace("{var:" . ($n + 1) . "}", $var, $text["string"]); } return $text["string"]; }
		function e($value) { return $value; }
		function escape($value) { return $value; }
		' . $script);
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);
	$answer = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($answer), implode("\n", $out));

	return is_array($answer) ? $answer : array();
}

// Folder 5 is public and 6 private. User 7 may edit both and has no right to
// orders, 8 the same with it, 9 may view 6 alone, 2 is a manager, 0 nobody.
function file_open_test_answers()
{
	static $answers = null;

	return $answers = $answers ?? file_open_test_run('
		class db { public static $con = null; }
		function db_items($sql) {
			return (strpos($sql, "FROM folder") !== false) ? array(
				array("folder_id" => 5, "folder_parent" => 0, "folder_access_control_type" => "public"),
				array("folder_id" => 6, "folder_parent" => 0, "folder_access_control_type" => "private")) : array();
		}
		function db_item($sql) { return null; }
		function db_value($sql) { return null; }
		require(PG_FUNCTIONS_DIR . "/includes/authentication.php");
		require(PG_FUNCTIONS_DIR . "/includes/fn/file_open.php");
		require(PG_FUNCTIONS_DIR . "/includes/fn/product_form_uploads.php");
		require(PG_FUNCTIONS_DIR . "/includes/fn/order_proofs_buyer.php");
		$files = array(
			"plain" => array("id" => 10, "name" => "a.pdf", "folder" => 5, "attachment" => 0),
			"closed" => array("id" => 11, "name" => "b.pdf", "folder_id" => 6, "attachment" => 0),
			"product_form" => array("id" => 12, "name" => "c.pdf", "folder" => 5, "attachment" => 1),
			"form" => array("id" => 13, "name" => "d.pdf", "folder" => 5, "attachment" => "1"),
			"volunteer" => array("id" => 14, "name" => "volunteer-doc-1.pdf", "folder" => 5, "attachment" => 1),
			"chat" => array("id" => 15, "name" => "e.pdf", "folder" => 5, "attachment" => 0),
			"channel" => array("id" => 16, "name" => "f.pdf", "folder" => 60, "attachment" => 0),
			"erp" => array("id" => 17, "name" => "erp-1.pdf", "folder" => 0, "attachment" => 0),
			"key" => array("id" => 18, "name" => "DKIM.key", "folder" => 5, "attachment" => 0),
			"proof" => array("id" => 19, "name" => "g.pdf", "folder" => 5, "attachment" => 1));
		$people = array(
			"nobody" => array(0, 3, array(), false), "editor" => array(7, 3, array(5, 6), false), "orders" => array(8, 3, array(5, 6), true),
			"viewer" => array(9, 3, array(), false), "manager" => array(2, 2, array(5, 6, 60), false), "administrator" => array(1, 0, array(5, 6, 60), false));
		$out = array();
		foreach ($people as $who => $p) {
			$ask = pg_file_open_ask(array_values($files), null);
			$row = $p[0] ? array("id" => $p[0], "role" => $p[1], "username" => $who, "email_address" => "", "member_id" => "", "contact_id" => 0, "manage_forms" => "no", "manage_erp" => 0, "manage_ecommerce" => $p[3] ? "yes" : "no") : null;
			$ask->viewer = array("signed_in" => (bool) $p[0], "id" => $p[0], "role" => $p[1], "row" => $row, "session" => false, "member" => false,
				"person" => array("signed_in" => (bool) $p[0], "id" => $p[0], "role" => $p[1], "member" => false, "guest" => false));
			foreach (array(5, 6, 60, 0) as $folder) {
				$ask->memo["edit " . $folder] = in_array($folder, $p[2], true);
				$ask->memo["private " . $folder] = array("access" => in_array($folder, $p[2], true) || (($p[0] === 9) && ($folder === 6)), "expired" => false);
			}
			$ask->memo["team"] = ($p[0] > 0) && ($p[1] < 3);
			$ask->memo["channel 3"] = ($p[0] === 1);
			$ask->facts = array(
				"comments" => array(), "submitted" => array(), "sources" => array(), "erp" => array(17 => true), "channels" => array(60 => array("channel_id" => 3, "kind" => "private")), "channel_names" => array(), "notes" => array(), "note_locks" => array(),
				"chat" => array(15 => array(array("initiator_user_id" => "9", "target_user_id" => "8"))),
				"product_form" => array(12 => array(array("order_id" => 4, "order_user_id" => 9))),
				"order_proof" => array(19 => array(array("id" => 31, "order_id" => 4, "order_user_id" => 9, "order_status" => "complete", "reference_code" => "R"))),
				"volunteer" => array(14 => array(array("volunteer_id" => 1, "contact_id" => 33, "link_issued_at" => 0, "link_hash" => "", "state" => "active", "coordinators" => "[\"8\"]"))));
			foreach ($files as $what => $file) {
				$answer = pg_file_open_answer($file, $ask);
				$out[$who][$what] = $answer["open"] ? "open" : $answer["reason"];
			}
		}
		print json_encode($out);
	');
}

function test_file_open_folder_right_without_the_other_right()
{
	$editor = file_open_test_answers()['editor'];

	pg_assert_same('open', $editor['plain']);
	pg_assert_same('open', $editor['closed']);
	pg_assert_same('open', $editor['form'], 'a submitted form\'s upload opens to who may edit its folder');
	pg_assert_same('product_form', $editor['product_form'], 'a product form\'s asks for the right to orders');
	pg_assert_same('order_proof', $editor['proof'], 'a proof\'s as well, though its folder is public');
	pg_assert_same('volunteer', $editor['volunteer']);
	pg_assert_same('chat', $editor['chat']);
	pg_assert_same('erp', $editor['erp']);
}

function test_file_open_who_may_keeps_everything()
{
	$answers = file_open_test_answers();

	foreach (array('plain', 'closed', 'product_form', 'proof', 'form', 'volunteer', 'chat') as $what) {
		pg_assert_same('open', $answers['orders'][$what], 'the right to orders, a coordinator, a side of the talk: ' . $what);
	}

	pg_assert_same('open', $answers['viewer']['product_form'], 'the buyer of the order');
	pg_assert_same('open', $answers['viewer']['proof'], 'the buyer of the order');
	pg_assert_same('open', $answers['viewer']['closed'], 'a view right on a private folder');
	pg_assert_same('attachment', $answers['viewer']['form'], 'a form\'s upload no page shows');

	foreach (array('plain', 'closed', 'product_form', 'form', 'volunteer', 'chat', 'channel', 'erp') as $what) {
		pg_assert_same('open', $answers['administrator'][$what], 'an administrator in the channel: ' . $what);
	}
}

// get_file.php loads the file rules without functions.php: whoever came by the
// link of the mail opens the file with what those modules load themselves.
function test_file_open_proof_by_the_link_of_the_mail()
{
	$run = file_open_test_run('
		class db { public static $con = null; }
		require(PG_FUNCTIONS_DIR . "/includes/authentication.php");
		require(PG_FUNCTIONS_DIR . "/includes/fn/order_proofs_buyer.php");
		$row = array("id" => 31, "order_id" => 4, "order_user_id" => 9, "order_status" => "complete", "reference_code" => "R", "billing_email_address" => "ada@example.test", "billing_first_name" => "Ada");
		$mark = pg_order_proof_link_token($row, "a key");
		$nobody = array("user_id" => 0, "role" => 3);
		print json_encode(array(
			pg_order_proof_file_verdict(array($row), $nobody, array(31 => $mark), "a key"),
			pg_order_proof_file_verdict(array($row), $nobody, array(32 => $mark), "a key"),
			pg_order_proof_file_verdict(array($row), $nobody, array(), "a key")));
	');

	pg_assert_same(array(true, false, false), $run, 'the line\'s link, another line\'s, none');
}

function test_file_open_rank_is_no_key_to_conversations()
{
	$answers = file_open_test_answers();

	pg_assert_same('chat', $answers['manager']['chat']);
	pg_assert_same('workspace', $answers['manager']['channel']);
	pg_assert_same('open', $answers['manager']['product_form'], 'a manager manages orders');

	foreach ($answers as $who => $of) {
		pg_assert_same('withheld', $of['key'], 'the signing key opens to nobody: ' . $who);
	}
}

function test_file_open_nobody_signed_in()
{
	pg_assert_same(array('plain' => 'open', 'closed' => 'private', 'product_form' => 'product_form', 'form' => 'attachment', 'volunteer' => 'volunteer',
		'chat' => 'chat', 'channel' => '', 'erp' => 'erp', 'key' => 'withheld', 'proof' => 'order_proof'),
		array_merge(file_open_test_answers()['nobody'], array('channel' => '')), 'a visitor');
}

// A picture's copy in a language of the site asks its source: 30 is of a
// form's upload a page shows now and then, 31 of a file in a closed folder,
// 32 of a file that is gone, 33 of a file of a public folder. The copies lie
// where their sources do, but 31, which lies in a public folder.
function file_open_test_copies()
{
	static $out = null;

	return $out = $out ?? file_open_test_run('
		class db { public static $con = null; }
		$shown = true; $own = false; $asked = 0;
		function db_items($sql) {
			return (strpos($sql, "FROM folder") !== false) ? array(
				array("folder_id" => 5, "folder_parent" => 0, "folder_access_control_type" => "public"),
				array("folder_id" => 6, "folder_parent" => 0, "folder_access_control_type" => "private")) : array();
		}
		function db_item($sql) { return null; }
		function db_value($sql) { return null; }
		require(PG_FUNCTIONS_DIR . "/includes/authentication.php");
		$code = file_get_contents(PG_FUNCTIONS_DIR . "/includes/fn/file_open.php");
		$code = str_replace(array("function pg_file_open_rows(", "function pg_file_open_attachment_shown(", "function pg_file_open_own_record("), array("function real_rows(", "function real_shown(", "function real_own("), $code);
		eval("?>" . $code);
		function pg_file_open_rows($query) {
			global $asked;
			if (strpos($query, "file_translation") === false) { return array(); }
			$asked++;
			return array(
				array("copy_id" => "30", "id" => "20", "name" => "up.png", "folder_id" => "5", "attachment" => "1"),
				array("copy_id" => "31", "id" => "21", "name" => "closed.png", "folder_id" => "6", "attachment" => "0"),
				array("copy_id" => "32", "id" => null, "name" => null, "folder_id" => null, "attachment" => null),
				array("copy_id" => "33", "id" => "23", "name" => "open.png", "folder_id" => "5", "attachment" => "0"));
		}
		function pg_file_open_attachment_shown($ask, $id, &$designed) { global $shown; return $shown && ($id === 20); }
		function pg_file_open_own_record($ask, $id) { global $own; return $own && ($id === 20); }
		$ask = function ($names, $signed) {
			$files = array();
			foreach (array(30 => 5, 31 => 5, 32 => 5, 33 => 5, 40 => 5) as $id => $folder) { $files[] = array("id" => $id, "name" => "f" . $id . "-de.png", "folder_id" => $folder, "attachment" => 0); }
			$ask = pg_file_open_ask($files, null);
			$ask->viewer = array("signed_in" => $signed > 0, "id" => $signed, "role" => 3, "row" => $signed ? array("id" => $signed, "role" => 3, "manage_erp" => 0) : null, "session" => false, "member" => false,
				"person" => array("signed_in" => $signed > 0, "id" => $signed, "role" => 3, "member" => false, "guest" => false));
			foreach (array(5, 6) as $folder) { $ask->memo["edit " . $folder] = ($signed === 7); $ask->memo["private " . $folder] = array("access" => $signed === 7, "expired" => false); }
			$out = array();
			foreach ($files as $file) { $a = pg_file_open_answer($file, $ask); $out[$file["id"]] = array($a["open"] ? "open" : $a["reason"], $a["upload"] ?? null); }
			return $out;
		};
		$out = array("shown" => $ask(1, 0)); $out["queries"] = $asked;
		$shown = false; $out["hidden"] = $ask(1, 0); $out["editor"] = $ask(1, 7);
		$own = true; $out["sender"] = $ask(1, 8);
		print json_encode($out);');
}

function test_file_open_a_languages_picture_asks_its_source()
{
	$out = file_open_test_copies();

	pg_assert_same(array('open', true), $out['shown'][30], 'the upload is shown');
	pg_assert_same(array('attachment', true), $out['hidden'][30], 'the upload is not shown');
	pg_assert_same(array('open', true), $out['sender'][30], 'who sent the upload');
	pg_assert_same('private', $out['shown'][31][0], 'the source\'s folder, wherever the copy lies');
	pg_assert_same('open', $out['editor'][31][0], 'who may open the source');
}

function test_file_open_a_languages_picture_of_a_public_file()
{
	foreach (file_open_test_copies() as $who => $of) {
		if ($who !== 'queries') {
			pg_assert_same(array('open', false), $of[33], $who . ': as its source');
			pg_assert_same(array('open', false), $of[40], $who . ': a file that is no copy');
		}
	}

	pg_assert_same(1, file_open_test_copies()['queries'], 'one query for all of them');
}

function test_file_open_a_languages_picture_without_its_source()
{
	foreach (file_open_test_copies() as $who => $of) {
		if ($who !== 'queries') {
			pg_assert_same('source', $of[32][0], $who);
		}
	}

	pg_assert_contains("'bin', 'source')", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_file.php'), 'told as a file that does not exist');
}

// The paste of file 5 and folder 3, or an archive of both, where files 5 and
// 21 are ones the person may not open.
function file_open_test_door($door, $items)
{
	return file_open_test_run('
		define("FILE_DIRECTORY_PATH", sys_get_temp_dir());
		define("USER_ID", 7);
		$made = array(); $packed = array(); $asked = 0;
		if (!class_exists("ZipArchive")) { class ZipArchive { const CREATE = 1; const OVERWRITE = 8; } }
		class pg_test_zip { public function addFile($path, $name) { global $packed; $packed[] = $name; } }
		function db($sql) { return true; }
		function db_value($sql) { return 0; }
		function db_items($sql) {
			if (strpos($sql, "FROM files") === false) { return array(); }
			return array(array("id" => 21, "name" => "f21.pdf", "design" => 0, "attachment" => 1), array("id" => 22, "name" => "f22.pdf", "design" => 0, "attachment" => 0));
		}
		function db_item($sql) {
			if (preg_match("/FROM files\s+WHERE id = \'(\d+)\'/", $sql, $m)) { return array("id" => $m[1], "name" => "f" . $m[1] . ".pdf", "folder" => 3, "description" => "", "design" => 0, "attachment" => 1, "optimized" => 0, "image_width" => null, "image_height" => null, "optimization_percent" => null); }
			return array("id" => 4, "name" => "x", "folder_id" => 3, "folder_name" => "d3");
		}
		function check_edit_access($id) { return true; }
		function pg_recycle_is_inside($id) { return false; }
		function pg_folders_hidden_ids() { return array(); }
		function pg_folder_hidden() { return false; }
		function pg_file_withheld($name) { return false; }
		function pg_files_refused_ids($ids, $user) { global $asked; $asked++; return array_values(array_intersect(array_map("intval", $ids), array(5, 6, 21))); }
		function pg_explorer_refused_files($items, $user) { return pg_files_refused_ids(array_column($items, "id"), $user); }
		function pg_file_reader_path($name) { return __FILE__; }
		function prepare_file_name($name) { return $name; }
		function pg_ascii_file_name($name) { return $name; }
		function get_unique_name($what) { return $what["name"]; }
		function pg_file_copy_new($from, $to) { global $made; $made[] = basename($to); return copy($from, $to); }
		function pg_file_record_new($path, $name, $type, $row) { unlink($path); return 0; }
		function pg_explorer_paste_message($copied, $renamed, $duplicate, $errors) { return implode(" ", $errors); }
		function respond($answer) { global $made, $asked; print json_encode(array("made" => $made, "asked" => $asked, "errors" => $answer["errors"] ?? array())); exit; }
		require(PG_FUNCTIONS_DIR . "/includes/fn/file_copy_gate.php");
		$user = array("id" => 7, "role" => 3);
		$items = json_decode(' . var_export(json_encode($items), true) . ', true);
		' . (($door === 'paste')
			? 'require(PG_FUNCTIONS_DIR . "/includes/explorer/handle_files.php"); pg_explorer_handle_paste("x", array("target_folder_id" => 4, "items" => $items), $user);'
			: 'require(PG_FUNCTIONS_DIR . "/includes/explorer/archives.php");
				$zip = new pg_test_zip(); $pages = 0; $holds = false; $errors = array(); $left = 0;
				$added = pg_explorer_zip_add_folder($zip, 3, "d/", $user, $pages, 0, $holds, $errors, $left);
				print json_encode(array("packed" => $packed, "added" => $added, "left" => $left, "holds" => $holds, "errors" => $errors, "asked" => $asked));'));
}

function test_file_open_paste_makes_no_copy_of_a_refused_file()
{
	$answer = file_open_test_door('paste', array(array('kind' => 'file', 'id' => 5)));

	pg_assert_same(array(), $answer['made'], 'the copy is never made');
	pg_assert_same(array('You may not open f5.pdf, so it was left out.'), $answer['errors'], 'one plain sentence');

	$answer = file_open_test_door('paste', array(array('kind' => 'file', 'id' => 5), array('kind' => 'file', 'id' => 6), array('kind' => 'file', 'id' => 8)));

	pg_assert_same(array('f8.pdf'), $answer['made'], 'the others still go');
	pg_assert_same('2 files were left out because you may not open them.', end($answer['errors']), 'counted');
	pg_assert_same(1, $answer['asked'], 'asked once for the whole selection');
}

function test_file_open_folder_archive_counts_what_it_leaves_out()
{
	$answer = file_open_test_door('zip', array());

	pg_assert_same(array('d/f22.pdf'), $answer['packed']);
	pg_assert_same(array(1, 1, false, array()), array($answer['added'], $answer['left'], $answer['holds'], $answer['errors']));
	pg_assert_same(1, $answer['asked'], 'asked once for the folder');
}

function test_file_open_left_out_sentence()
{
	pg_assert_same('', pg_files_left_out_message(0, 'a.pdf'));
	pg_assert_same(lang(array('string' => 'You may not open {var:1}, so it was left out.', 'vars' => array('a.pdf'))), pg_files_left_out_message(1, 'a.pdf'));
	pg_assert_same(lang('1 file was left out because you may not open it.'), pg_files_left_out_message(1));
	pg_assert_contains('3', pg_files_left_out_message(3, 'a.pdf'));
}

// Every door that hands a file on asks before it reads or writes a byte.
function test_file_open_every_door_asks()
{
	$doors = array(
		array('includes/explorer/handle_files.php', 'pg_explorer_handle_paste', 'pg_explorer_refused_files(', 'pg_file_copy_new('),
		array('view_folder_and_files_f.php', 'pg_explorer_copy_folder', 'pg_files_refused_ids(', 'pg_file_copy_new('),
		array('includes/explorer/handle_zip.php', 'pg_explorer_handle_zip_create', 'pg_explorer_refused_files(', '->addFile('),
		array('includes/explorer/handle_zip.php', 'pg_explorer_handle_zip_extract', 'pg_file_refused(', '->open('),
		array('includes/explorer/archives.php', 'pg_explorer_zip_add_folder', 'pg_files_refused_ids(', '->addFile('),
		array('includes/explorer/handle_items.php', 'pg_explorer_handle_move', 'pg_explorer_refused_files($items, $user, true)', 'UPDATE files SET'),
		array('includes/explorer/handle_items.php', 'pg_explorer_handle_rename', 'pg_files_held_ids(', '@rename('),
		array('includes/explorer/handle_recycle.php', 'pg_explorer_handle_recycle_delete', 'pg_explorer_refused_files($items, $user, true)', 'UPDATE files SET'),
		array('includes/explorer/handle_bulk_edit.php', 'pg_explorer_handle_files_bulk_edit', 'pg_explorer_refused_files($items, $user, true)', 'UPDATE files'),
		array('includes/explorer/handle_file_window.php', 'pg_explorer_handle_file_save', 'pg_files_held_ids(', 'pg_audit_fetch('),
		array('includes/explorer/handle_file_window.php', 'pg_explorer_handle_file_get', 'pg_file_refused(', 'file_get_contents('),
		array('includes/explorer/handle_files_media.php', 'pg_explorer_handle_office_preview', 'pg_file_refused(', 'pg_office_read('),
		array('includes/explorer/handle_files_media.php', 'pg_explorer_handle_office_copy', 'pg_file_refused(', 'pg_office_xls_copy('),
		array('includes/explorer/handle_files_media.php', 'pg_explorer_handle_webp', 'pg_explorer_refused_files(', 'pg_image_derivative('),
		array('includes/workspace/library.php', 'ws_library_file', 'pg_file_refused(', "'ok' => true"),
		array('includes/workspace/assistant_talk_pieces.php', 'ws_talk_video_make', 'pg_file_refused(', 'ws_canvas_open_doc('),
		array('includes/fn/designer_ai_attach.php', 'pg_design_ai_attach_allowed_items', 'pg_files_refused_ids(', 'array_filter('),
		array('includes/fn/picker.php', 'pg_picker_file_details', 'pg_files_refused_ids(', 'return $items;'),
	);

	foreach ($doors as $door) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $door[0]);
		$start = strpos($source, 'function ' . $door[1] . '(');
		$body = ($start === false) ? '' : substr($source, $start, ((int) strpos($source, "\n}\n", $start)) - $start);
		$asks = strpos($body, $door[2]);
		$does = strpos($body, $door[3]);

		pg_assert_true(($asks !== false) && ($does !== false) && ($asks < $does), $door[1] . '() asks first');
	}
}

// The index holds no file whose folder does not say who may open it: none is
// read, a row from before goes with the next run, and none is found meanwhile.
function test_file_open_search_holds_no_attachment()
{
	pg_assert_contains("files.attachment = '0'", pg_search_items_live_sql(array(), 0), 'a result');
	pg_assert_contains("files.attachment = '0'", pg_search_index_changed_files_sql(), 'the hourly run');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/update_search_index.php');
	$drop = strpos($source, 'pg_search_index_drop_beyond();');
	$loop = strpos($source, 'foreach ($files as $file) {');

	pg_assert_true(($drop !== false) && ($drop < $loop), 'every run takes them out first');
	pg_assert_contains("AND (files.attachment = '0')", $source, 'the full pass');
	pg_assert_true(strpos($source, 'isset($beyond_folder[') > $loop, 'nor a conversation\'s file');
}

function test_file_open_get_file_asks_it_alone()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_file.php');

	pg_assert_same(1, substr_count($source, 'pg_file_open('), 'one question');

	foreach (array('check_private_access(', 'check_edit_access(', 'pg_chat_attachment_access_verdict(', 'pg_pfu_access_verdict(', 'pg_volunteer_document_access_verdict(', 'pg_ws_channel_file_verdict(') as $other) {
		pg_assert_false(strpos($source, $other) !== false, 'nothing decides beside it: ' . $other);
	}

	$own = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/file_open.php');
	pg_assert_same(0, preg_match('/^\s*(require|include)(_once)?\b[^;\n]*\/functions\.php/m', $own), 'it does not need functions.php');
	pg_assert_false(strpos($own, 'pg_schema_has(') !== false, 'nor a function only functions.php has');
}
