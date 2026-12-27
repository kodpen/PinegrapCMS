<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the refused rows of a card of work
 * (includes/workspace/bulk_work.php): named by their number where the record
 * is out of the asker's reach, and drawn for the asker alone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Runs $script beside the real functions, for a manager (role 2) in no private
 * channel. Tasks 1 to 3 and items 1 and 2 are theirs, 3 one its check holds;
 * task 8 stands in a private channel, item 8 is another person's, 9 is of
 * nobody.
 *
 * @return mixed as pg_test_php_run() answers
 */
function pg_test_bulk_refused_run($script)
{
	return pg_test_php_run('define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . '); define("WS_BULK_SAMPLE", 5); define("WS_BULK_CREATE_MAX", 200);
		require ' . var_export(__DIR__ . '/helpers/function_text.php', true) . ';
		$away = false;
		function lang($text) { return is_array($text) ? str_replace(array("{var:1}", "{var:2}"), array_pad((array) $text["vars"], 2, ""), $text["string"]) : $text; }
		function ws_task_number($id) { return "T-" . (int) $id; }
		function ws_task($id) {
			$tasks = array(1 => "First", 2 => "Second", 3 => "Held", 8 => "Eighth");
			$channel = (($id === 8) || ($GLOBALS["away"] && ($id === 3))) ? 5 : 4;
			return isset($tasks[$id]) ? array("id" => $id, "title" => $tasks[$id], "creator_id" => 50, "channel_id" => $channel, "department_id" => 0) : null;
		}
		function ws_task_assignee_ids($id) { return ($id === 8) ? array(60) : array(61); }
		function ws_channel($id) { return array("id" => $id, "name" => "c" . $id, "kind" => ((int) $id === 5) ? "private" : "public"); }
		function ws_channel_membership($channel, $user) { return null; }
		function ws_audit_open($channel, $rights) { return false; }
		function pg_user_id_is_keeper($id) { return false; }
		function ws_change_types() { return array("task" => array("label" => "Task", "right" => ""), "plan_item" => array("label" => "Plan item", "right" => "")); }
		function ws_change_enum_label($type, $value) { return "Kind " . $value; }
		function ws_change_record($type, $id) {
			$items = array(1 => array("Standup", 7), 2 => array("Review", 7), 8 => array("", 50));
			return isset($items[$id]) ? array("id" => $id, "title" => $items[$id][0], "kind" => "leave", "created_by" => $items[$id][1]) : null;
		}
		function ws_can_edit_event($viewer, $item) { return $item["created_by"] === $viewer["id"]; }
		function ws_change_allowed($viewer, $type, $id) { return true; }
		function ws_changes_input($changes) {
			$held = ($changes[0]["id"] === 3);
			return array("ok" => !$held, "held" => $held, "error" => $held ? "changes[0]: It is held." : "", "rows" => array(array("fields" => array(array("name" => "title", "from" => "a", "to" => "b")))));
		}
		function ws_change_field($kind, $name) { return null; }
		function ws_change_show($type, $name, $value) { return is_scalar($value) ? (string) $value : json_encode($value); }
		function ws_change_sees($viewer, $type, $right, $row) {
			return ($type === "plan_item") ? ws_bulk_work_reach($viewer, $type, $row["record_id"]) === "" : (bool) (($row["record_id"] > 0) ? ws_can_see_task($viewer, ws_task($row["record_id"])) : true);
		}
		pg_test_functions_define(array("includes/workspace/access.php" => array("ws_can_read_channel")));
		if (!function_exists("ws_can_see_task")) { foreach (glob(PG_FUNCTIONS_DIR . "/includes/workspace/*.php") as $file) { if (preg_match("/^function ws_can_see_task\\(.*?^}/ms", str_replace("\r\n", "\n", file_get_contents($file)), $found)) { eval($found[0]); } } }
		function ws_bulk_work_shown() { return array("from" => "a", "to" => "b"); }
		$code = str_replace("\r\n", "\n", file_get_contents(PG_FUNCTIONS_DIR . "/includes/workspace/bulk_work.php"));
		eval(preg_replace("/^function ws_bulk_work_shown\\(.*?^}/ms", "", substr($code, 5)));
		$me = array("id" => 7, "role" => 2, "member" => true, "board" => false, "settings" => false);
		$other = array("id" => 70) + $me;
		$send = function ($type, $ids, $more = array()) use ($me) {
			return ws_bulk_work_input($me, $more + array("type" => $type, "action" => "update", "ids" => $ids, "field" => "title", "value" => "b"));
		};
		$card = function ($checked, $viewer) use ($me) {
			$state = array("matched" => $checked["matched"], "sample" => $checked["sample"]);
			$bulk = ws_bulk_work_present($checked["spec"], $state);
			$row = array("requested_by" => 7, "channel_id" => 4, "record_type" => $checked["spec"]["type"], "action" => "bulk");
			return array_map(function ($one) { return array($one["label"], $one["mark"], $one["why"]); }, ws_bulk_work_rows_for($viewer, $row, $checked["spec"], $bulk, $viewer["id"] === 7));
		};
		$out = array();
		' . $script . '
		echo json_encode($out);');
}

function test_ws_bulk_work_refused_task_is_named_by_its_number()
{
	$got = pg_test_bulk_refused_run('
		$out["mixed"] = array_column($send("task", "1,8,9,3")["sample"], "to", "label");
		$out["alone"] = array($send("task", "8")["error"], $send("task", "9")["error"]);
		foreach (array("60", "61") as $from) {
			$out["handed" . $from] = array_column($send("task", "1,8,9", array("operation" => "hand_over", "from" => $from, "value" => "62"))["sample"], "to", "label");
			$out["handed_alone" . $from] = $send("task", "8", array("operation" => "hand_over", "from" => $from, "value" => "62"))["error"];
		}');

	if ($got === null) {
		return;
	}

	$gone = 'That task could not be found.';
	pg_assert_same(array('T-1 First' => 'b', 'T-8' => $gone, 'T-9' => $gone, 'T-3 Held' => 'It is held.'), $got['mixed'], 'one out of reach and one not there read alike');
	pg_assert_same(array('None of these rows may be proposed. The first: T-8: ' . $gone, 'None of these rows may be proposed. The first: T-9: ' . $gone), $got['alone']);
	pg_assert_same(array('T-1 First' => 'b', 'T-8' => $gone, 'T-9' => $gone), $got['handed61']);
	pg_assert_same($got['handed_alone60'], $got['handed_alone61']);
}

function test_ws_bulk_work_refused_plan_item_is_named_by_its_kind_of_record()
{
	$got = pg_test_bulk_refused_run('
		$out["mixed"] = array_column($send("plan_item", "1,8,9")["sample"], "label");
		$out["alone"] = array($send("plan_item", "8")["error"], $send("plan_item", "9")["error"]);');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('Standup', 'Plan item', 'Plan item'), $got['mixed']);
	pg_assert_same($got['alone'][0], $got['alone'][1]);
	pg_assert_same('None of these rows may be proposed. The first: Plan item: You cannot change this item.', $got['alone'][0]);
}

function test_ws_bulk_work_refused_rows_are_drawn_for_the_asker()
{
	$got = pg_test_bulk_refused_run('
		$checked = $send("task", "1,8,3");
		$out["asker"] = $card($checked, $me);
		$out["other"] = $card($checked, $other);
		$away = true;
		$out["away"] = $card($checked, $me);
		$away = false;
		foreach ($checked["sample"] as &$one) { unset($one["about"]); }
		unset($one);
		$out["old"] = array_column($card($checked, $me), 0);
		$items = $send("plan_item", "1,8");
		unset($items["sample"][1]["about"]);
		$items["sample"][1]["label"] = "Old";
		$out["old_item"] = array_column($card($items, $me), 0);
		$checked["spec"]["rows"] = array(1 => array("id" => 8) + $checked["spec"]["rows"][1]);
		$out["none_seen"] = $card($checked, $me);
		$new = array("matched" => 1, "spec" => array("type" => "task", "action" => "create", "rows" => array(1 => array("id" => 0, "fields" => array()))),
			"sample" => array(array("label" => "New", "from" => "", "to" => "", "row" => 1), array("label" => "A-4 paper", "from" => "", "to" => "No.", "row" => 0, "state" => "refused")));
		$out["new"] = array(array_column($card($new, $me), 0), array_column($card($new, $other), 0));');

	if ($got === null) {
		return;
	}

	$gone = 'That task could not be found.';
	pg_assert_same(array(array('T-1 First', '', ''), array('T-8', 'Not proposed', $gone), array('T-3 Held', 'Not proposed', 'It is held.')), $got['asker']);
	pg_assert_same(array(array('T-1 First', '', '')), $got['other'], 'another reader');
	pg_assert_same(array('T-3', 'Not proposed', $gone), $got['away'][2], 'out of reach since');
	pg_assert_same(array('T-1 First', 'T-8', 'T-3'), $got['old'], 'a row kept without its record');
	pg_assert_same(array('Standup', 'Plan item'), $got['old_item']);
	pg_assert_same(array(), $got['none_seen'], 'never without a row of the change');
	pg_assert_same(array(array('New', 'A-4 paper'), array('New')), $got['new'], 'a new record\'s row is the asker\'s own words');
}
