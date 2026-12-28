<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the folder a deleted channel or note leaves behind
 * (ws_folder_left_behind(), includes/workspace/files.php): it is private, and
 * the people's rights on it go in the transaction that deletes the record.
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

// What one deletion leaves: the folder rights ("user folder") and types.
function left_folder_deletion_test_run($folder, $author)
{
	$file = tempnam(sys_get_temp_dir(), 'pgld');
	file_put_contents($file, '<?php
		error_reporting(E_ALL);
		define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
		// 70 is the folder left behind, 71 and 72 lie below it, 73 below them
		// belongs to a note that is there, 80 is another folder.
		$folders = array(70 => array(41, "public"), 71 => array(70, "membership"), 72 => array(71, ""), 73 => array(72, "public"), 80 => array(1, "public"));
		$rights = array("4 70" => 1, "7 70" => 1, "8 70" => 2, "7 71" => 2, "4 72" => 1, "7 73" => 1, "7 80" => 1);
		function lang($text) { return $text; }
		function pg_schema_has($table, $column = "") { return true; }
		function pg_cloudflare_note_files($files, $folders) { $GLOBALS["noted"] = $folders; }
		function ws_note_folder_keep_author($folder, $user) { $GLOBALS["rights"][$user . " " . $folder] = "kept"; }
		function db_values($sql) {
			preg_match("/ IN \\(([0-9,]+)\\)/", $sql, $m);
			$asked = array_map("intval", explode(",", $m[1]));
			if (strpos($sql, "FROM ws_notes") !== false) { return array_values(array_intersect(array(73), $asked)); }
			if (strpos($sql, "FROM ws_channels") !== false) { return array(); }
			return array_keys(array_filter($GLOBALS["folders"], function ($folder) use ($asked) { return in_array($folder[0], $asked, true); }));
		}
		function db($sql) {
			preg_match("/ IN \\(([0-9,]+)\\)/", $sql, $m);
			$asked = explode(",", $m[1]);
			if (strpos($sql, "DELETE FROM aclfolder") === 0) {
				preg_match("/NOT \\(aclfolder_folder = .(\\d+). AND aclfolder_user = .(\\d+).\\)/", $sql, $but);
				foreach (array_keys($GLOBALS["rights"]) as $key) {
					if (in_array(explode(" ", $key)[1], $asked, true) && (!$but || ($key !== $but[2] . " " . $but[1]))) { unset($GLOBALS["rights"][$key]); }
				}
			} else {
				foreach ($asked as $id) { $GLOBALS["folders"][$id][1] = "private"; }
			}
			return true;
		}
		$source = file_get_contents(PG_FUNCTIONS_DIR . "/includes/workspace/files.php");
		$start = strpos($source, "function ws_folder_left_behind(");
		if ($start === false) { print json_encode(array("missing")); exit; }
		eval(substr($source, $start, strpos($source, "\\n}\\n", $start) + 2 - $start));
		function ws_folder_place($id) { return isset($GLOBALS["folders"][$id]) ? "live" : "gone"; }
		ws_folder_left_behind(' . (int) $folder . ', ' . (int) $author . ');
		ksort($rights);
		print json_encode(array($rights, array_map(function ($folder) { return $folder[1]; }, $folders)));
	');
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);

	return json_decode(implode("\n", $out), true) ?? implode("\n", $out);
}

function test_left_folder_deletion_channel_leaves_no_right()
{
	$private = array(70 => 'private', 71 => 'private', 72 => 'private', 73 => 'public', 80 => 'public');

	pg_assert_same(array(array('7 73' => 1, '7 80' => 1), $private), left_folder_deletion_test_run(70, 0), 'an edit right given by hand goes too; a record that is there keeps its folder');
	pg_assert_same(array(array('4 70' => 'kept', '7 73' => 1, '7 80' => 1), $private), left_folder_deletion_test_run(70, 4), 'a note\'s author keeps the note\'s folder alone');
}

function test_left_folder_deletion_without_a_folder_writes_nothing()
{
	foreach (array(0, 99) as $folder) {
		$left = left_folder_deletion_test_run($folder, 4);
		pg_assert_same(7, is_array($left[0] ?? null) ? count($left[0]) : $left, 'folder ' . $folder);
	}
}

// The parts of a function's body in this order.
function left_folder_deletion_test_order($file, $function, $parts)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = (int) strpos($source, 'function ' . $function . '(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	$at = 0;

	foreach ($parts as $part) {
		$found = strpos($body, $part, $at);
		pg_assert_true($found !== false, $function . '(): ' . $part);
		$at = (int) $found;
	}
}

function test_left_folder_deletion_is_one_transaction_with_the_record()
{
	left_folder_deletion_test_order('includes/workspace/notes.php', 'ws_note_delete_rows',
		array('db("START TRANSACTION")', 'ws_note_folder_sync($note, true)', 'DELETE FROM ws_notes', 'db("COMMIT")'));
	left_folder_deletion_test_order('includes/workspace/threads.php', 'ws_threads_purge',
		array('ws_note_ids_shared_in($thread_id)', "'ws_note_shares'", 'db("START TRANSACTION")', 'ws_folder_left_behind($folder_id)', 'DELETE FROM ws_channels', 'db("COMMIT")', 'ws_note_folders_follow($shared)'));
	left_folder_deletion_test_order('includes/workspace/assistant_conversation_delete.php', 'ws_conversation_delete_talk',
		array('db("START TRANSACTION")', 'ws_folder_left_behind($folder_id)', 'DELETE FROM ws_channels', 'db("COMMIT")'));
}

// Every statement that deletes a channel's or a note's row: a new one asks
// ws_folder_left_behind() too. The two that end an empty conversation just
// made (it has no line, so no file) leave no folder.
function test_left_folder_deletion_every_deletion_is_known()
{
	$found = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1));
		$count = (substr($path, -4) === '.php') ? preg_match_all('/DELETE\s+(\w+\s+)?FROM\s+`?ws_(channels|notes)\b/i', (string) file_get_contents($file->getPathname())) : 0;

		if ($count > 0) {
			$found[$path] = $count;
		}
	}

	ksort($found);

	pg_assert_same(array('includes/workspace/assistant_conversation_delete.php' => 1, 'includes/workspace/assistant_talk.php' => 1, 'includes/workspace/direct.php' => 1, 'includes/workspace/notes.php' => 1, 'includes/workspace/threads.php' => 1), $found);
}
