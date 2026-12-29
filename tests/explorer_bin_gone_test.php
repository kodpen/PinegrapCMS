<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The File Manager's Delete over items somebody else deleted meanwhile
 * (pg_explorer_handle_recycle_delete() in includes/explorer/handle_recycle.php):
 * the others go, the missing ones are counted aloud, and nothing moved is no
 * success. The handler runs in a process of its own with a small stand-in
 * for the database. Below it the same for "Delete permanently" inside the bin
 * (pg_explorer_handle_hard_delete()).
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
// "Restore" on the same items with $do restore; none of them holds a bin
// record. File 10 is in folder 2 too. $held: file id => the reason
// pg_files_refusals() answers for it; the answer's "asked" lists the ids of
// each call to it, "moved" the rows put in the bin.
function explorer_bin_gone_run($items, $do = 'delete', $held = array())
{
	$file = tempnam(sys_get_temp_dir(), 'pgbg');
	$asking = '';

	foreach (array('pg_explorer_refused_files', 'pg_files_held_ids', 'pg_files_refused_ids', 'pg_file_held_message') as $function) {
		$asking .= pg_test_function_source($function) . "\n";
	}

	file_put_contents($file, '<?php
		define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
		$_SESSION = array("sessionusername" => "test");
		$held = ' . var_export($held, true) . ';
		$asked = array();
		$moved = array();
		$rows = array(
			"files" => array(5 => 2, 6 => 90, 7 => 91, 10 => 2),
			"page" => array(5 => 2),
			"folder" => array(1 => 0, 2 => 1, 90 => 1, 91 => 90));
		function lang($text) { if (!is_array($text)) { return $text; } foreach ((array) ($text["vars"] ?? array()) as $n => $var) { $text["string"] = str_replace("{var:" . ($n + 1) . "}", $var, $text["string"]); } return $text["string"]; }
		function pg_format_number($number) { return (string) $number; }
		function e($value) { return $value; }
		function db($sql) {
			global $moved;
			if (preg_match("/^UPDATE (files|page) SET\s+(?:page_)?folder = \'90\'.*WHERE (?:page_)?id = \'(\d+)\'/s", $sql, $m)) { $moved[] = $m[1] . " " . $m[2]; }
			return true;
		}
		function db_value($sql) { $row = db_item($sql); return preg_match("/^SELECT (\w+) FROM/", $sql, $m) ? ($row[$m[1]] ?? 0) : 0; }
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
		function pg_page_edit_access($page, $folder) { return check_edit_access($folder); }
		function pg_files_refusals($ids, $person = null) { global $held, $asked; $asked[] = $ids; return array_intersect_key($held, array_flip($ids)); }
		' . $asking . '
		function pg_folders_right_refused_ids() { return array(); }
		function db_items($sql) { return array(); }
		function pg_recycle_item_types() { return array("folder", "page", "file", "short_link", "style"); }
		function pg_recycle_style_ready() { return true; }
		function pg_recycle_style_record($id) { return null; }
		function pg_recycle_style_folders($id) { return array(); }
		function pg_recycle_style_pages($id) { return array(); }
		function pg_explorer_root_folder_id() { return 1; }
		function pg_folders_hidden_ids() { return array(); }
		function pg_recycle_display_name($kind, $id) { return "n" . $id; }
		function pg_recycle_entry_in_bin($kind, $id, $map = null) { return pg_explorer_lies_in_bin($kind, $id); }
		function pg_explorer_folder_map() { return array(); }
		function pg_explorer_own_name($name, $id) { return $name; }
		function pg_audit_fetch($table, $id) { return array(); }
		function pg_recycle_live_theme_refusal($file) { return ""; }
		function pg_recycle_live_theme_folder_refusal($name, $themes) { return ""; }
		function pg_recycle_live_themes_in($ids) { return array(); }
		function pg_recycle_live_theme_url($refused, $user) { return ""; }
		function pg_recycle_workspace_refusal($id) { return ""; }
		function pg_folder_hidden($id, $person = null) { return false; }
		function pg_experiment_variant_hold_message($id, $name) { return ""; }
		function pg_recycle_park_name($kind, $id, $user) {}
		function pg_recycle_keep_home_mark($kind, $id) {}
		function pg_audit_record($what, $table, $id, $before) {}
		function pg_cloudflare_note_files($file_ids, $folder_ids = array()) {}
		function pg_explorer_change_level($id, $level) {}
		function log_activity($text, $user) {}
		function respond($answer) { global $asked, $moved; print json_encode($answer + array("asked" => $asked, "moved" => $moved)); exit; }
		require(PG_FUNCTIONS_DIR . "/includes/explorer/handle_recycle.php");
		pg_explorer_handle_recycle_' . $do . '("explorer_recycle_' . $do . '", array("items" => json_decode(' . var_export(json_encode($items), true) . ', true)), array("id" => 1, "role" => 0));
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

// A page before a file in the selection ended the delete there with an error,
// after the page had gone: nothing was told, and the rest stayed.
function test_explorer_bin_takes_a_file_after_a_page()
{
	$file = array('kind' => 'file', 'id' => 5);
	$page = array('kind' => 'page', 'id' => 5);

	foreach (array(array($page, $file), array($file, $page)) as $items) {
		$answer = explorer_bin_gone_run($items);
		pg_assert_same(array('success', 2), array($answer['status'], $answer['binned']), 'whatever the order');
	}
}

// A file in use is refused in a mixed selection too: every file chosen is
// asked about, in one question, and the rest of the selection goes.
function test_explorer_bin_refuses_a_file_in_use_in_a_mixed_selection()
{
	$page = array('kind' => 'page', 'id' => 5);
	$held = array('kind' => 'file', 'id' => 10);
	$free = array('kind' => 'file', 'id' => 5);

	foreach (array(
		'page, held file' => array(array($page, $held), array($page), array('page 5'), array(10)),
		'held file, page' => array(array($held, $page), array($page), array('page 5'), array(10)),
		'page, held file, free file' => array(array($page, $held, $free), array($page, $free), array('page 5', 'files 5'), array(10, 5)),
	) as $case => $expected) {
		$answer = explorer_bin_gone_run($expected[0], 'delete', array(10 => 'workspace'));

		pg_assert_same($expected[1], $answer['binned_items'], $case . ': what went');
		pg_assert_same($expected[2], $answer['moved'], $case . ': the rows put in the bin');
		pg_assert_same(array('partial', count($expected[1]), 0), array($answer['status'], $answer['binned'], $answer['gone']), $case);
		pg_assert_same(array('You may not open f10, so it stays where it is.'), $answer['errors'], $case . ': the refusal');
		pg_assert_same($answer['errors'][0], $answer['message'], $case . ': what is told');
		pg_assert_same(array($expected[3]), $answer['asked'], $case . ': one question for every file');
	}
}

// Restored in another tab, or deleted for good: "0 item(s) were restored"
// was told as a success, and one missing among others was not told at all.
function test_explorer_bin_restore_tells_the_items_that_are_gone()
{
	$answer = explorer_bin_gone_run(array(array('kind' => 'file', 'id' => 5), array('kind' => 'page', 'id' => 8), array('kind' => 'style', 'id' => 3), array('kind' => 'short_link', 'id' => 4)), 'restore');

	pg_assert_same(array('error', 0, 4), array($answer['status'], $answer['restored'], $answer['gone']));
	pg_assert_same('4 of the selected rows were no longer in this list, so nothing was done to them.', $answer['message']);

	$answer = explorer_bin_gone_run(array(array('kind' => 'file', 'id' => 7)), 'restore');
	pg_assert_same(0, $answer['gone'], 'inside a folder of the bin it is there, and refused by name');
	pg_assert_contains('n7 is inside a folder in the Recycle Bin', $answer['message']);

	pg_assert_contains("pushUndo({ undo: { type: 'bin', items: moved }, redo: { type: 'restore', items: moved } })",
		(string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php'), 'an undo bins only what came back');
}

// The screen takes back only what this delete moved: an item somebody else
// binned stays there. With nothing moved the list is read again.
function test_explorer_bin_undo_holds_what_was_moved()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');

	// One request for the window and for a lone item without it.
	pg_assert_same(1, substr_count($source, "var moved = binnedItems(response, "), 'the Delete path');
	pg_assert_same(1, substr_count($source, "pushUndo({ undo: { type: 'restore', items: moved }, redo: { type: 'bin', items: moved } })"));
	pg_assert_same(1, substr_count($source, "if (response.status === 'error') { refusalToast(response); if (response.gone) { reload(); } return; }"));
}

// "Delete permanently" on these items (or Empty Recycle Bin, $all, over the
// bin records of all of them), with the real pg_recycle_hard_delete_item().
// In the bin (90): file 6, page 6, folder 91, short link 6, style 6. Live, in
// folder 2: file 5 and page 5. Nothing else exists. $bin_id 0: no bin folder
// was made yet; $ready false: the database has no bin.
function explorer_bin_purge_run($items, $all = false, $bin_id = 90, $ready = true)
{
	$file = tempnam(sys_get_temp_dir(), 'pgbp');
	$recycle_bin = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_bin.php');
	$names = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/recycle_names.php');
	$code = '';

	foreach (array(
		array($recycle_bin, 'pg_recycle_hard_delete_item'),
		array($names, 'pg_recycle_place_in_bin'),
		array($names, 'pg_recycle_entry_in_bin'),
	) as $part) {
		$start = strpos($part[0], 'function ' . $part[1] . '(');
		$code .= substr($part[0], $start, strpos($part[0], "\n}", $start) + 3 - $start) . "\n";
	}

	file_put_contents($file, '<?php
		define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
		$_SESSION = array("sessionusername" => "test");
		$items = json_decode(' . var_export(json_encode($items), true) . ', true);
		$rows = array("files" => array(5 => 2, 6 => 90), "page" => array(5 => 2, 6 => 90), "folder" => array(1 => 0, 2 => 1, 90 => 1, 91 => 90));
		$touched = array();
		function lang($text) { if (!is_array($text)) { return $text; } foreach ((array) ($text["vars"] ?? array()) as $n => $var) { $text["string"] = str_replace("{var:" . ($n + 1) . "}", $var, $text["string"]); } return $text["string"]; }
		function pg_format_number($number) { return (string) $number; }
		function e($value) { return $value; }
		function db($sql) { return true; }
		function db_items($sql) { global $items; $rows = array(); foreach ($items as $n => $item) { $rows[] = array("id" => $n + 1, "item_type" => $item["kind"], "item_id" => $item["id"]); } return $rows; }
		function db_value($sql) {
			global $rows;
			if (!preg_match("/FROM (files|page|folder) WHERE \w+ = \'(\d+)\'/", $sql, $m)) { return 0; }
			return $rows[$m[1]][$m[2]] ?? null;
		}
		function db_item($sql) {
			global $rows;
			if (!preg_match("/FROM (files|folder) WHERE \w+ = \'(\d+)\'/", $sql, $m) || !isset($rows[$m[1]][$m[2]])) { return null; }
			$at = $rows[$m[1]][$m[2]];
			return array("id" => $m[2], "name" => "f" . $m[2], "folder" => $at, "design" => 0, "folder_id" => $m[2], "folder_name" => "d" . $m[2], "folder_parent" => $at);
		}
		function pg_recycle_ready() { return ' . var_export($ready, true) . '; }
		function pg_recycle_folder_id($make) { return ' . (int) $bin_id . '; }
		function pg_recycle_is_inside($id) { $bin = pg_recycle_folder_id(false); return ($bin > 0) && pg_folder_in_bin_chain(pg_explorer_folder_map(), (int) $id, $bin); }
		function pg_recycle_item_types() { return array("folder", "page", "file", "short_link", "style"); }
		function pg_recycle_item_types_sql($user) { return ""; }
		function pg_explorer_folder_map() { global $rows; $map = array(); foreach ($rows["folder"] as $id => $parent) { $map[$id] = array("folder_id" => $id, "folder_parent" => $parent); } return $map; }
		function pg_folder_in_bin_chain($map, $id, $bin) { while ($id > 0) { if ($id === $bin) { return true; } $id = (int) $map[$id]["folder_parent"]; } return false; }
		function pg_folder_edit_access($id, $user, $role) { return true; }
		function pg_explorer_own_name($name, $id) { return $name; }
		function pg_recycle_live_theme_refusal($file) { return ""; }
		function pg_recycle_live_theme_url($refused, $user) { return ""; }
		function pg_recycle_workspace_refusal($id) { return ""; }
		function pg_folder_hidden($id, $person = null) { return false; }
		function pg_short_link_visible($user) { return true; }
		function pg_short_link_by_id($user, $id, $binned) { return ((int) $id === 6) ? array("id" => 6, "name" => "s6") : null; }
		function pg_recycle_style_record($id) { return ((int) $id === 6) ? array("style" => array("style_name" => "y6")) : null; }
		function pg_delete_file_record($file) { global $touched; $touched[] = "file " . $file["id"]; }
		function pg_delete_page_record($id, $user) {
			global $rows, $touched;
			if (!isset($rows["page"][$id])) { return array("status" => "success", "message" => "", "gone" => true); }
			$touched[] = "page " . $id;
			return array("status" => "success", "message" => "");
		}
		function pg_delete_folder_recursive($id, $user, &$errors, &$removed, &$forms, &$theme) { global $touched; $touched[] = "folder " . $id; }
		function log_activity($text, $user) {}
		function pg_audit_fetch($table, $id = 0) { return array(); }
		function pg_audit_record($action, $table, $id, $before = array()) { return true; }
		function respond($answer) { global $touched; $answer["touched"] = $touched; print json_encode($answer); exit; }
		' . $code . '
		require(PG_FUNCTIONS_DIR . "/includes/explorer/handle_recycle.php");
		pg_explorer_handle_hard_delete("explorer_hard_delete", ' . ($all ? 'array("all" => true)' : 'array("items" => $items)') . ', array("id" => 1, "role" => 0));
	');

	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);
	$answer = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($answer), implode("\n", $out));

	return $answer;
}

function explorer_bin_purge_items($id)
{
	$items = array();

	foreach (array('file', 'page', 'folder', 'short_link', 'style') as $kind) {
		$items[] = array('kind' => $kind, 'id' => $id);
	}

	return $items;
}

function test_permanent_delete_counts_only_what_it_deleted()
{
	$answer = explorer_bin_purge_run(array_merge(array(array('kind' => 'file', 'id' => 6)), explorer_bin_purge_items(8)));

	pg_assert_same(array('partial', 1, 5), array($answer['status'], $answer['deleted'], $answer['gone'] ?? null));
	pg_assert_same('1 item(s) were permanently deleted. 5 of the selected rows were no longer in this list, so nothing was done to them.', $answer['message']);

	$answer = explorer_bin_purge_run(explorer_bin_purge_items(8));

	pg_assert_same(array('error', 0), array($answer['status'], $answer['deleted']), 'nothing deleted is no success');
	pg_assert_same('5 of the selected rows were no longer in this list, so nothing was done to them.', $answer['message']);
}

// Restored in another tab, an item is live again and gone from the bin the
// first tab still shows.
function test_permanent_delete_leaves_what_was_restored_meanwhile()
{
	$answer = explorer_bin_purge_run(array(array('kind' => 'file', 'id' => 5), array('kind' => 'page', 'id' => 5), array('kind' => 'page', 'id' => 6)));

	pg_assert_same(array('page 6'), $answer['touched']);
	pg_assert_same(array(1, 2), array($answer['deleted'], $answer['gone'] ?? null));
}

// A folder restored in another tab, or a live one sent by a tab opened before
// the folder tree moved it to the bin. The bin's own folder does not lie in the
// bin, and nothing does while there is no bin folder.
function test_permanent_delete_leaves_a_folder_outside_the_bin()
{
	$live = array(array('kind' => 'folder', 'id' => 2));
	$told = '1 of the selected rows were no longer in this list, so nothing was done to them.';

	foreach (array(
		'live' => explorer_bin_purge_run($live),
		'the bin itself' => explorer_bin_purge_run(array(array('kind' => 'folder', 'id' => 90))),
		'no bin folder yet' => explorer_bin_purge_run($live, false, 0),
	) as $case => $answer) {
		pg_assert_same(array(array(), 'error', 0, 1, $told), array($answer['touched'], $answer['status'], $answer['deleted'], $answer['gone'], $answer['message']), $case);
	}

	$answer = explorer_bin_purge_run(array(array('kind' => 'folder', 'id' => 91), $live[0]));
	pg_assert_same(array(array('folder 91'), 'partial', 1, 1), array($answer['touched'], $answer['status'], $answer['deleted'], $answer['gone']), 'the binned one goes');
}

function test_without_the_bin_a_folder_is_deleted_for_good()
{
	$answer = explorer_bin_purge_run(array(array('kind' => 'folder', 'id' => 2)), false, 0, false);

	pg_assert_same(array(array('folder 2'), 'success', 1), array($answer['touched'], $answer['status'], $answer['deleted']));
}

function test_permanent_delete_with_nothing_missing_answers_as_before()
{
	$items = explorer_bin_purge_items(6);
	$items[2]['id'] = 91;
	$answer = explorer_bin_purge_run($items);

	pg_assert_same(array('success', 5, 0, '5 item(s) were permanently deleted'), array($answer['status'], $answer['deleted'], $answer['gone'] ?? 0, $answer['message']));
}

// Emptying the bin picks no rows: a record whose item is gone is cleared
// without a word and not counted.
function test_empty_recycle_bin_does_not_count_a_stale_record()
{
	$answer = explorer_bin_purge_run(array(array('kind' => 'file', 'id' => 6), array('kind' => 'file', 'id' => 8)), true);

	pg_assert_same(array('success', 1, '1 item(s) were permanently deleted'), array($answer['status'], $answer['deleted'], $answer['message']));
}
