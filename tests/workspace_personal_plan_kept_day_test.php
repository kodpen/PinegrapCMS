<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the day of the month a repeating personal plan keeps
 * (ws_personal_plans.repeat_day, includes/workspace/personal_plan_repeat.php):
 * a plan on the 31st cut on 28 February goes on with 31 March, one given
 * another day or rule starts fresh, and a plan without a kept day answers as
 * it always did.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/php_run.php');

function workspace_plan_kept_day_row($start, $fields = array())
{
	return array_merge(array(
		'id' => 5, 'user_id' => 3, 'all_day' => 0,
		'starts_at' => strtotime($start . ' 10:00:00'), 'ends_at' => strtotime($start . ' 11:00:00'),
		'repeat_frequency' => 'monthly', 'repeat_interval' => 1, 'repeat_until' => 0, 'repeat_count' => 0, 'repeat_day' => 0, 'remind_minutes' => 0,
	), $fields);
}

function workspace_plan_kept_day_days($plan, $count = 4)
{
	return array_column(ws_personal_plan_times($plan, 0, PHP_INT_MAX, array(), $count), 'day');
}

function test_workspace_plan_kept_day_times_go_back_to_it()
{
	$cut = workspace_plan_kept_day_row('2027-02-28', array('repeat_day' => 31));

	pg_assert_same(array('2027-02-28', '2027-03-31', '2027-04-30', '2027-05-31'), workspace_plan_kept_day_days($cut), 'every month on the 31st');
	pg_assert_same(array('2027-02-28', '2027-03-28', '2027-04-28', '2027-05-28'), workspace_plan_kept_day_days(array_merge($cut, array('repeat_day' => 0))), 'without a kept day as before');
	unset($cut['repeat_day']);
	pg_assert_same(array('2027-02-28', '2027-03-28', '2027-04-28', '2027-05-28'), workspace_plan_kept_day_days($cut), 'and before the column is there');

	$year = workspace_plan_kept_day_row('2027-02-28', array('repeat_frequency' => 'yearly', 'repeat_day' => 29));
	pg_assert_same(array('2027-02-28', '2028-02-29', '2029-02-28', '2030-02-28', '2031-02-28', '2032-02-29'), workspace_plan_kept_day_days($year, 6), 'every year on 29 February');

	// Asked for a span far on, and for one day.
	$far = ws_personal_plan_times(workspace_plan_kept_day_row('2027-02-28', array('repeat_day' => 31)), strtotime('2035-08-31 00:00:00'), strtotime('2035-09-01 00:00:00'));
	pg_assert_same(array('2035-08-31'), array_column($far, 'day'));
	pg_assert_same(strtotime('2027-03-31 10:00:00'), ws_personal_plan_next_remind(workspace_plan_kept_day_row('2027-02-28', array('repeat_day' => 31)), strtotime('2027-03-01 00:00:00')), 'reminded on the 31st');
	pg_assert_same(1, ws_personal_plan_time_on(workspace_plan_kept_day_row('2027-02-28', array('repeat_day' => 31)), '2027-03-31')['k']);
}

function test_workspace_plan_kept_day_is_read_only_where_it_means_something()
{
	$kept = function ($start, $fields) {
		return ws_personal_plan_kept_day(workspace_plan_kept_day_row($start, $fields));
	};

	pg_assert_same(31, $kept('2027-02-28', array('repeat_day' => '31')), 'as the database gives it');
	pg_assert_same(30, $kept('2028-02-29', array('repeat_day' => 30)), 'a leap year');
	pg_assert_same(0, $kept('2028-02-28', array('repeat_day' => 31)), '28 February of a leap year is no month\'s end');
	pg_assert_same(0, $kept('2027-02-27', array('repeat_day' => 31)));
	pg_assert_same(0, $kept('2027-03-31', array('repeat_day' => 31)), 'the first day says it itself');
	pg_assert_same(0, $kept('2027-02-28', array('repeat_day' => 40)));
	pg_assert_same(0, $kept('2027-02-28', array('repeat_day' => 31, 'repeat_frequency' => 'weekly')));
	pg_assert_same(0, $kept('2027-02-28', array('repeat_day' => 31, 'repeat_frequency' => '')));
}

function test_workspace_plan_kept_day_after_a_change()
{
	$from = workspace_plan_kept_day_row('2027-02-28', array('repeat_day' => 31));
	$after = function ($start, $fields = array()) use ($from) {
		return ws_personal_plan_kept_day_after($from, workspace_plan_kept_day_row($start, $fields));
	};

	pg_assert_same(31, $after('2027-02-28'), 'the day and the rule as they were');
	pg_assert_same(31, $after('2027-02-28', array('starts_at' => strtotime('2027-02-28 15:00:00'), 'repeat_count' => 3)), 'another hour, another end');
	pg_assert_same(0, $after('2027-02-27'), 'another day');
	pg_assert_same(0, $after('2027-04-30'), 'another month\'s end');
	pg_assert_same(0, $after('2027-02-28', array('repeat_interval' => 2)), 'another step');
	pg_assert_same(0, $after('2027-02-28', array('repeat_frequency' => 'yearly')), 'another frequency');
	pg_assert_same(0, $after('2027-02-28', array('repeat_frequency' => '')), 'no repeat');
}

function test_workspace_plan_kept_day_ends_at_the_same_time()
{
	$plan = workspace_plan_kept_day_row('2027-01-31', array('repeat_count' => 5));
	$plan['repeat_until'] = ws_personal_plan_repeat_until($plan, 'count', '', 5);
	$cut = ws_personal_plan_from_time($plan, ws_personal_plan_time_on($plan, '2027-02-28'));

	pg_assert_same(31, $cut['repeat_day']);
	pg_assert_same(4, $cut['repeat_count'], 'the times left');

	$clean = array('starts_at' => $cut['starts_at'], 'ends_at' => $cut['ends_at']);
	$rule = ws_personal_plan_repeat_clean($clean, array('repeat' => 'monthly', 'repeat_every' => 1, 'repeat_end' => 'count', 'repeat_count' => '4', 'repeat_day' => 7), $cut);
	pg_assert_same(31, $rule['repeat_day'], 'the series says it, never the request');
	pg_assert_same($plan['repeat_until'], $rule['repeat_until'], 'after a number of times');

	$rule = ws_personal_plan_repeat_clean($clean, array('repeat' => 'monthly', 'repeat_every' => 1, 'repeat_end' => 'until', 'repeat_until' => '2027-05-31'), $cut);
	pg_assert_same($plan['repeat_until'], $rule['repeat_until'], 'on a day');
	pg_assert_same('2027-05-31', ws_personal_plan_repeat_present(array_merge($cut, $rule))['repeat_until'], 'the drawer reads the same last day');

	$rule = ws_personal_plan_repeat_clean($clean, array('repeat' => 'monthly', 'repeat_every' => 1, 'repeat_end' => 'count', 'repeat_count' => '4', 'repeat_day' => 31));
	pg_assert_same(0, $rule['repeat_day'], 'a plan of its own has none');
	pg_assert_same(strtotime('2027-05-28 11:00:00'), $rule['repeat_until']);
	pg_assert_same(0, ws_personal_plan_repeat_clean($clean, array('repeat' => ''), $cut)['repeat_day']);
}

function test_workspace_plan_kept_day_moved_by_the_hour_keeps_every_time()
{
	$plan = array('start' => '2027-02-28', 'repeat' => 'monthly', 'repeat_every' => 1, 'repeat_until' => '2027-05-31', 'repeat_day' => 31);

	pg_assert_same('2027-05-31', ws_personal_plan_moved_until($plan, 0), 'another hour of the same day');
	pg_assert_same('2027-06-01', ws_personal_plan_moved_until($plan, 1), 'a day on: four times still');
	pg_assert_same('2027-05-31', ws_personal_plan_moved_until(array('start' => '2027-03-01', 'repeat' => 'monthly', 'repeat_every' => 1, 'repeat_until' => '2027-06-01'), -1, 31), 'and back by Undo');
}

// Runs $code over the real modules with the plans held in $rows in place of
// the database (id => row); $columns false: before the update has run.
function workspace_plan_kept_day_run($rows, $code, $column = true)
{
	return pg_test_php_run('
date_default_timezone_set("UTC");
define("PG_FUNCTIONS_DIR", $pg_dir);
$rows = ' . var_export($rows, true) . ';
$column = ' . var_export($column, true) . ';
$skips = array();
class db { public static $con = null; }
function plan_insert_id() { global $rows; return max(array_keys($rows)); }
function e($text) { return addslashes((string) $text); }
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function pg_schema_has($table, $name = "") { global $column; return ($name !== "repeat_day") || $column; }
function ws_row_ahead($kind, $id) { return false; }
function ws_rows_ahead_keep($kind, $ids, $rows, $none) { }
function db_item($sql) { global $rows; return preg_match("/\bid = \'([0-9]+)\'/", $sql, $m) && isset($rows[(int) $m[1]]) ? $rows[(int) $m[1]] : null; }
function db_items($sql)
{
	global $skips;
	return (strpos($sql, "FROM ws_personal_plan_skips") !== false) ? $skips : array();
}
function db_values($sql) { return array(); }
function db_value($sql) { return (strpos($sql, "timezone") !== false) ? "UTC" : ((strpos($sql, "GET_LOCK") !== false) ? 1 : 0); }
function db_q($sql, $params = array()) { return true; }
function db($sql)
{
	global $rows, $column;
	$id = preg_match("/WHERE id = \'([0-9]+)\'/", $sql, $m) ? (int) $m[1] : 0;
	if (strpos($sql, "INSERT INTO ws_personal_plans SET") === 0) {
		$id = max(array_keys($rows)) + 1;
		$rows[$id] = array("id" => $id, "contact_id" => 0, "mail_conversation_id" => 0, "reminded_at" => 0, "repeat_of" => 0) + ($column ? array("repeat_day" => 0) : array());
	} elseif (strpos($sql, "UPDATE ws_personal_plans") !== 0) {
		return true;
	}
	if (isset($rows[$id])) {
		preg_match_all("/\b([a-z_]+) = \'([^\']*)\'/", explode(" WHERE ", preg_replace("/\s+/", " ", $sql))[0], $m, PREG_SET_ORDER);
		foreach ($m as $set) { $rows[$id][$set[1]] = $set[2]; }
	}
	return true;
}
function ws_team_ids() { return array(1, 2, 3); }
function ws_is_team_member($id) { return true; }
function ws_people($ids) { return array(); }
function ws_inbox_delete($where) { }
function pg_contact_since_holds($contact_id, $at) { return true; }
require $pg_dir . "/includes/workspace/plan_night.php";
eval(substr(str_replace(array("mysqli_insert_id(db::\$con)", "__DIR__"), array("plan_insert_id()", "PG_FUNCTIONS_DIR . \"/includes/workspace\""), file_get_contents($pg_dir . "/includes/workspace/personal_plans.php")), 5));
$me = array("id" => 3, "member" => true);
$out = array();
$days = function ($id) { global $rows; return array_column(ws_personal_plan_times($rows[$id], 0, PHP_INT_MAX, array(), 4), "day"); };
' . $code . '
echo json_encode($out);');
}

// The issue's plan: every month on the 31st from January 2027, five times.
function workspace_plan_kept_day_stored($fields = array())
{
	$start = gmmktime(10, 0, 0, 1, 31, 2027);

	return array(5 => array_merge(array(
		'id' => 5, 'user_id' => 3, 'title' => 'Report', 'note' => '', 'all_day' => 0, 'starts_at' => $start, 'ends_at' => $start + 3600,
		'remind_at' => $start, 'reminded_at' => 0, 'remind_minutes' => 0, 'visibility' => 'me', 'contact_id' => 0, 'mail_conversation_id' => 0,
		'repeat_frequency' => 'monthly', 'repeat_interval' => 1, 'repeat_until' => gmmktime(11, 0, 0, 5, 31, 2027), 'repeat_count' => 5, 'repeat_of' => 0, 'repeat_day' => 0,
	), $fields));
}

// "This and the following" from the drawer: the plan read on a time, $change
// over it, saved.
const WORKSPACE_PLAN_KEPT_DAY_CUT = '
$cut = function ($id, $day, $change = array()) use ($me) {
	$plan = ws_personal_plan_for_reader(3, ws_personal_plan_at_time(ws_personal_plan(3, $id), $day), $me);
	$saved = ws_personal_plan_save($me, array_merge($plan, array("all_day" => 0, "mode" => "following"), $change), $id);
	return isset($saved["error"]) ? $saved["error"] : $saved["plan"]["id"];
};';

function test_workspace_plan_kept_day_cut_and_cut_again()
{
	$run = workspace_plan_kept_day_run(workspace_plan_kept_day_stored(), WORKSPACE_PLAN_KEPT_DAY_CUT . '
$new = $cut(5, "2027-02-28", array("title" => "New report"));
$out = array("new" => $days($new), "row" => array_intersect_key($rows[$new], array_flip(array("title", "repeat_day", "repeat_count", "repeat_until"))), "old" => $days(5));
$again = $cut($new, "2027-04-30", array("title" => "Third"));
$out["again"] = $days($again); $out["again_day"] = $rows[$again]["repeat_day"]; $out["between"] = $days($new);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('2027-02-28', '2027-03-31', '2027-04-30', '2027-05-31'), $run['new'] ?? $run, 'the later times stay on the 31st, the fourth is the last');
	pg_assert_same(array('title' => 'New report', 'repeat_until' => (string) gmmktime(11, 0, 0, 5, 31, 2027), 'repeat_count' => '4', 'repeat_day' => '31'), array_replace(array('title' => '', 'repeat_until' => '', 'repeat_count' => '', 'repeat_day' => ''), $run['row'] ?? array()));
	pg_assert_same(array('2027-01-31'), $run['old'] ?? null);
	pg_assert_same(array('2027-04-30', '2027-05-31'), $run['again'] ?? null, 'cut a second time');
	pg_assert_same('31', $run['again_day'] ?? null);
	pg_assert_same(array('2027-02-28', '2027-03-31'), $run['between'] ?? null);
}

function test_workspace_plan_kept_day_goes_with_another_day_or_rule()
{
	$run = workspace_plan_kept_day_run(workspace_plan_kept_day_stored(), WORKSPACE_PLAN_KEPT_DAY_CUT . '
$before = $rows;
$out["day"] = $rows[$cut(5, "2027-02-28", array("start" => "2027-02-26", "end" => "2027-02-26", "repeat_day" => 31))]["repeat_day"];
$rows = $before;
$out["rule"] = $rows[$cut(5, "2027-02-28", array("repeat_every" => 2, "repeat_day" => 31))]["repeat_day"];
$rows = $before;
$new = $cut(5, "2027-02-28");
$plan = ws_personal_plan_for_reader(3, ws_personal_plan(3, $new), $me);
ws_personal_plan_save($me, array_merge($plan, array("all_day" => 0, "title" => "Again", "start_time" => "12:00", "end_time" => "13:00")), $new);
$out["title"] = $rows[$new]["repeat_day"]; $out["until"] = (int) $rows[$new]["repeat_until"];
ws_personal_plan_save($me, array_merge($plan, array("all_day" => 0, "start" => "2027-03-28", "end" => "2027-03-28")), $new);
$out["moved"] = $rows[$new]["repeat_day"];
ws_personal_plan_save($me, array("title" => "x", "start" => "2027-02-28", "start_time" => "10:00", "end_time" => "11:00", "repeat" => "monthly", "repeat_day" => 31), $new);
$out["back"] = $rows[$new]["repeat_day"];');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('day' => '0', 'rule' => '0', 'title' => '31', 'until' => gmmktime(13, 0, 0, 5, 31, 2027), 'moved' => '0', 'back' => '0'), $run);
}

function test_workspace_plan_kept_day_move_and_undo()
{
	$run = workspace_plan_kept_day_run(workspace_plan_kept_day_stored(), '
$moved = ws_personal_plan_move($me, 5, "2027-02-28", 1, -1, "following");
$id = $moved["plan"]["id"]; $undo = $moved["undo"];
$out = array("undo" => $undo["repeat_day"] ?? null, "moved" => $days($id));
ws_personal_plan_move($me, $undo["plan_id"], "", $undo["days"], $undo["hour"], "", $undo["repeat_day"] ?? 0);
$out["back"] = $days($id);
$hour = ws_personal_plan_move($me, $id, "", 0, 15, "");
$out["hour"] = $days($id); $out["hour_undo"] = isset($hour["undo"]["repeat_day"]);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(
		'undo' => 31,
		'moved' => array('2027-03-01', '2027-04-01', '2027-05-01', '2027-06-01'),
		'back' => array('2027-02-28', '2027-03-31', '2027-04-30', '2027-05-31'),
		'hour' => array('2027-02-28', '2027-03-31', '2027-04-30', '2027-05-31'),
		'hour_undo' => false,
	), $run);
}

function test_workspace_plan_kept_day_before_the_update_has_run()
{
	$rows = workspace_plan_kept_day_stored();
	unset($rows[5]['repeat_day']);
	$run = workspace_plan_kept_day_run($rows, WORKSPACE_PLAN_KEPT_DAY_CUT . '
$new = $cut(5, "2027-02-28", array("title" => "New report"));
$out = array("new" => $days($new), "written" => isset($rows[$new]["repeat_day"]));', false);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('new' => array('2027-02-28', '2027-03-28', '2027-04-28', '2027-05-28'), 'written' => false), $run, 'as it was, and no column named');
}
