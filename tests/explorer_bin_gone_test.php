<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The File Manager's Delete over items somebody else deleted meanwhile
 * (pg_explorer_handle_recycle_delete() in includes/explorer/handle_recycle.php):
 * the others go, the missing ones are counted aloud, and nothing moved is no
 * success. The handler runs in a process of its own with a small stand-in
 * for the database.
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

// Folder 1 is the root, 2 a folder, 90 the bin with folder 91 in it. File 5
// and page 5 are in folder 2, file 6 is in the bin, file 7 in folder 91.
function explorer_bin_gone_run($items)
{
	$file = tempnam(sys_get_temp_dir(), 'pgbg');

	file_put_contents($file, '<?php
		define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
		$_SESSION = array("sessionusername" => "test");
		$rows = array(
			"files" => array(5 => 2, 6 => 90, 7 => 91),
			"page" => array(5 => 2),
			"folder" => array(1 => 0, 2 => 1, 90 => 1, 91 => 90));
		function lang($text) { if (!is_array($text)) { return $text; } foreach ((array) ($text["vars"] ?? array()) as $n => $var) { $text["string"] = str_replace("{var:" . ($n + 1) . "}", $var, $text["string"]); } return $text["string"]; }
		function pg_format_number($number) { return (string) $number; }
		function e($value) { return $value; }
		function db($sql) { return true; }
		function db_value($sql) { return 0; }
		function db_item($sql) {
			global $rows;
			if (!preg_match("/FROM (files|page|folder) WHERE \w+ = \'(\d+)\'/", $sql, $m) || !isset($rows[$m[1]][$m[2]])) { return null; }
			$at = $rows[$m[1]][$m[2]];
			return array("id" => $m[2], "name" => "f" . $m[2], "folder" => $at, "design" => 0, "page_id" => $m[2], "page_name" => "p" . $m[2], "page_folder" => $at, "folder_id" => $m[2], "folder_name" => "d" . $m[2], "folder_parent" => $at);
		}
		function pg_recycle_ready() { return true; }
		function pg_recycle_folder_id($make) { return 90; }
		function pg_recycle_is_inside($id) { return in_array((int) $id, array(90, 91), true); }
		function check_edit_access($id) { return true; }
		function pg_explorer_folder_map() { return array(); }
		function pg_explorer_own_name($name, $id) { return $name; }
		function pg_audit_fetch($table, $id) { return array(); }
		function pg_recycle_live_theme_refusal($file) { return ""; }
		function pg_recycle_live_theme_folder_refusal($name, $themes) { return ""; }
		function pg_recycle_live_themes_in($ids) { return array(); }
		function pg_recycle_live_theme_url($refused, $user) { return ""; }
		function pg_recycle_workspace_refusal($id) { return ""; }
		function pg_experiment_variant_hold_message($id, $name) { return ""; }
		function pg_recycle_park_name($kind, $id, $user) {}
		function pg_recycle_keep_home_mark($kind, $id) {}
		function pg_audit_record($what, $table, $id, $before) {}
		function pg_explorer_change_level($id, $level) {}
		function log_activity($text, $user) {}
		function respond($answer) { print json_encode($answer); exit; }
		require(PG_FUNCTIONS_DIR . "/includes/explorer/handle_recycle.php");
		pg_explorer_handle_recycle_delete("explorer_recycle_delete", array("items" => json_decode(' . var_export(json_encode($items), true) . ', true)), array("id" => 1, "role" => 0));
	');

	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);
	$answer = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($answer), implode("\n", $out));

	return $answer;
}

function test_explorer_bin_counts_the_items_that_are_gone()
{
	$left = array('kind' => 'file', 'id' => 5);
	$answer = explorer_bin_gone_run(array($left, array('kind' => 'page', 'id' => 8), array('kind' => 'folder', 'id' => 9)));

	pg_assert_same('partial', $answer['status']);
	pg_assert_same(1, $answer['binned']);
	pg_assert_same('2 of the selected rows were no longer in this list, so nothing was done to them.', $answer['message']);
	pg_assert_same(array($left), $answer['binned_items'], 'what an undo takes back');
}

function test_explorer_bin_with_nothing_left_is_no_success()
{
	$answer = explorer_bin_gone_run(array(array('kind' => 'file', 'id' => 8)));

	pg_assert_same('error', $answer['status']);
	pg_assert_same(1, $answer['gone']);
	pg_assert_false(strpos($answer['message'], 'moved to the Recycle Bin'));
	pg_assert_contains('no longer in this list', $answer['message']);
}

// Deleted in another tab, an item lies in the bin: it is gone from the
// list, not refused.
function test_explorer_bin_counts_the_items_already_in_the_bin()
{
	$answer = explorer_bin_gone_run(array(array('kind' => 'page', 'id' => 5), array('kind' => 'file', 'id' => 6), array('kind' => 'file', 'id' => 7), array('kind' => 'folder', 'id' => 91)));

	pg_assert_same('3 of the selected rows were no longer in this list, so nothing was done to them.', $answer['message']);
	pg_assert_same(array(array('kind' => 'page', 'id' => 5)), $answer['binned_items']);

	$answer = explorer_bin_gone_run(array(array('kind' => 'folder', 'id' => 90), array('kind' => 'folder', 'id' => 1)));
	pg_assert_same('Access denied for d90. Access denied for d1.', $answer['message'], 'the bin itself and the root stay refused');
}

function test_explorer_bin_without_a_missing_item_answers_as_before()
{
	$answer = explorer_bin_gone_run(array(array('kind' => 'file', 'id' => 5), array('kind' => 'page', 'id' => 5)));

	pg_assert_same(array('success', 2, 0, '2 item(s) moved to the Recycle Bin'), array($answer['status'], $answer['binned'], $answer['gone'], $answer['message']));
}

// The screen takes back only what this delete moved: an item somebody else
// binned stays there. With nothing moved the list is read again.
function test_explorer_bin_undo_holds_what_was_moved()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');

	pg_assert_same(2, substr_count($source, "var moved = binnedItems(response, "), 'both Delete paths');
	pg_assert_same(2, substr_count($source, "pushUndo({ undo: { type: 'restore', items: moved }, redo: { type: 'bin', items: moved } })"));
	pg_assert_same(2, substr_count($source, "if (response.status === 'error') { refusalToast(response); if (response.gone) { reload(); } return; }"));
}
