<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for somebody on leave in the Workspace: their stand-in is told when
 * they are named, when the days move and when they are released, the "Away"
 * plan on My calendar and the automatic answer keep the same days, and a
 * check-in does not wait for them (includes/workspace/mail_away.php,
 * personal_plans.php, status.php, open_items.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/mail_parse.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/clock_turn.php');

// A day some days from $now, as the site writes it; without it from the first
// moment asked for, so that the days of one test stay one count.
function workspace_leave_told_day($days, $now = null)
{
	static $first = null;

	$first = ($first === null) ? time() : $first;

	return gmdate('Y-m-d', (($now === null) ? $first : $now) + $days * 86400);
}

// Runs $code over the two real modules with one plan (id 9, of person 1) and
// one kept range in place of the database; person 2 stands in, 3 is on the
// team, 4 is a disabled account.
function workspace_leave_told_run($start, $end, $code)
{
	$away = array('start' => $start, 'end' => $end, 'text' => 'Back soon.', 'stand_in' => 2, 'plan_id' => 9);
	$plan = array('id' => 9, 'user_id' => 1, 'title' => 'Away', 'note' => 'mine', 'all_day' => 1, 'remind_at' => 0, 'reminded_at' => 0,
		'visibility' => 'team', 'contact_id' => 0, 'mail_conversation_id' => 0);

	return pg_test_php_run('
date_default_timezone_set("UTC");
define("PG_FUNCTIONS_DIR", $pg_dir);
define("WS_MAIL_AUTO_REPLY_MAX", 5000);
$json = ' . var_export(json_encode($away), true) . ';
$plan = ' . var_export($plan, true) . ';
$plan["starts_at"] = strtotime("' . $start . ' 00:00:00"); $plan["ends_at"] = strtotime("' . $end . ' 00:00:00 +1 day");
$told = array(); $dropped = array();
class db { public static $con = null; }
function e($text) { return addslashes((string) $text); }
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function pg_schema_has($table, $column = "") { return ($column !== "repeat_frequency") && ($table !== "ws_personal_plan_skips"); }
function ws_row_ahead($kind, $id) { return false; }
function db_item($sql) { global $plan; return $plan; }
function db_items($sql) { return array(); }
function db_values($sql) { return array(); }
function db_value($sql)
{
	global $json;
	if (strpos($sql, "SELECT mail_away") !== false) { return $json; }
	if (strpos($sql, "GET_LOCK") !== false) { return 1; }
	return (strpos($sql, "timezone") !== false) ? "UTC" : 0;
}
function db_q($sql, $params = array()) { global $json; $json = (strpos($sql, "NULL, ?") !== false) ? null : $params[1]; return true; }
function db($sql)
{
	global $plan;
	if (strpos($sql, "DELETE FROM ws_personal_plans ") !== false) { $plan = null; }
	if (strpos($sql, "UPDATE ws_personal_plans") !== false) {
		foreach (array("starts_at", "ends_at", "all_day", "title", "note") as $column) {
			if (preg_match("/\b" . $column . " = \'([^\']*)\'/", $sql, $m)) { $plan[$column] = $m[1]; }
		}
	}
	return true;
}
function ws_team_ids() { return array(1, 2, 3); }
function ws_is_team_member($id) { return in_array((int) $id, ws_team_ids(), true); }
function ws_people($ids) { return array(); }
function ws_inbox_delete($where) { global $dropped; $dropped[] = $where; }
function ws_notify($user_id, $kind, $data) { global $told; $told[] = array((int) $user_id, $kind, (int) $data["actor_id"]); return 1; }
require $pg_dir . "/includes/workspace/personal_plans.php";
require $pg_dir . "/includes/workspace/mail_away.php";
$me = array("id" => 1, "member" => true);
$data = array("away_start" => ' . var_export($start, true) . ', "away_end" => ' . var_export($end, true) . ', "away_text" => "Back soon.", "away_stand_in" => "2");
$result = null;
' . $code . '
$now = json_decode((string) $json, true);
$days = $plan ? ws_personal_plan_present($plan) : null;
echo json_encode(array("range" => $now ? array($now["start"], $now["end"]) : null, "plan" => $days ? array($days["start"], $days["end"], $days["note"]) : null,
	"told" => $told, "dropped" => $dropped, "result" => $result));');
}

function test_workspace_leave_told_plan_moved_moves_the_answer()
{
	$run = workspace_leave_told_run(workspace_leave_told_day(2), workspace_leave_told_day(9), 'ws_personal_plan_move($me, 9, "", 1, -1, "");');

	if ($run === null) {
		return;
	}

	$days = array(workspace_leave_told_day(3), workspace_leave_told_day(10));
	pg_assert_same($days, $run['range'], 'the answer goes by the plan\'s new days');
	pg_assert_same($days, array_slice($run['plan'], 0, 2), 'which the team sees');
	pg_assert_same(array(array(2, 'stand_in_moved', 1)), $run['told'], 'and the stand-in hears of once');
}

function test_workspace_leave_told_plan_deleted_clears_the_answer()
{
	$run = workspace_leave_told_run(workspace_leave_told_day(-2), workspace_leave_told_day(9), 'ws_personal_plan_delete($me, 9);');

	if ($run === null) {
		return;
	}

	pg_assert_same(null, $run['range'], 'no answer goes on without the plan');
	pg_assert_same(array(array(2, 'stand_in_released', 1)), $run['told']);
}

function test_workspace_leave_told_plan_of_other_days_changes_nothing()
{
	$run = workspace_leave_told_run(workspace_leave_told_day(2), workspace_leave_told_day(9), '
$plan["id"] = 8; ws_personal_plan_move($me, 8, "", 1, -1, "");
$plan["id"] = 9; $plan["user_id"] = 3; ws_personal_plan_move($me, 9, "", 1, -1, "");');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(workspace_leave_told_day(2), workspace_leave_told_day(9)), $run['range'], 'another plan, and somebody else\'s, leave the range alone');
	pg_assert_same(array(), $run['told']);
}

function test_workspace_leave_told_plan_keeps_the_limit_of_the_range()
{
	$run = workspace_leave_told_run(workspace_leave_told_day(2), workspace_leave_told_day(9), '
$result = ws_personal_plan_save($me, array("title" => "Away", "start" => "' . workspace_leave_told_day(2) . '", "end" => "' . workspace_leave_told_day(402) . '", "all_day" => 1, "visibility" => "team"), 9);');

	if ($run === null) {
		return;
	}

	pg_assert_same('At most {var:1} days.', $run['result']['error'] ?? '', 'the range\'s own limit');
	pg_assert_same(array(workspace_leave_told_day(2), workspace_leave_told_day(9)), $run['range']);
}

function test_workspace_leave_told_clear_keeps_the_days_been_away()
{
	list($now, $run, $began_today) = pg_test_in_one(PG_TEST_ONE_DAY, function () {
		$now = time();
		$clear = 'ws_mail_away_save($me, array("away_start" => ""));';

		return array(
			$now,
			workspace_leave_told_run(workspace_leave_told_day(-5, $now), workspace_leave_told_day(9, $now), $clear),
			workspace_leave_told_run(workspace_leave_told_day(0, $now), workspace_leave_told_day(9, $now), $clear),
		);
	});

	if ($run === null) {
		return;
	}

	pg_assert_same(null, $run['range'], 'the answer stops today');
	pg_assert_same(array(workspace_leave_told_day(-5, $now), workspace_leave_told_day(-1, $now), 'mine'), $run['plan'], 'the plan ends yesterday, its note kept');
	pg_assert_same(array(array(2, 'stand_in_released', 1)), $run['told']);

	pg_assert_same(null, $began_today['plan'], 'a range that began today leaves no day behind');
}

function test_workspace_leave_told_save_tells_only_what_changed()
{
	$start = workspace_leave_told_day(2);
	$end = workspace_leave_told_day(9);
	$run = workspace_leave_told_run($start, $end, 'ws_mail_away_save($me, $data); ws_mail_away_save($me, array("away_text" => "Another text.") + $data);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(), $run['told'], 'the same days and stand-in: no news, whatever the text says');

	$run = workspace_leave_told_run($start, $end, 'ws_mail_away_save($me, array("away_stand_in" => "3") + $data);');
	pg_assert_same(array(array(2, 'stand_in_released', 1), array(3, 'stand_in_named', 1)), $run['told'], 'one released, one named');
	pg_assert_contains("actor_id = '1' AND read_at = 0", $run['dropped'][0] ?? '', 'an unread line about the same person goes');

	$run = workspace_leave_told_run($start, $end, 'ws_mail_away_save($me, array("away_end" => "' . workspace_leave_told_day(12) . '") + $data);');
	pg_assert_same(array(array(2, 'stand_in_moved', 1)), $run['told'], 'longer days: told once');
	pg_assert_same(array($start, workspace_leave_told_day(12), 'mine'), $run['plan'], 'the plan goes along and keeps its note');
}

function test_workspace_leave_told_news()
{
	$old = array('start' => '2026-12-23', 'end' => '2027-01-12', 'stand_in' => 2);
	pg_assert_same(array(), ws_mail_away_news(1, null, array_merge($old, array('stand_in' => 0)), '2026-12-20'), 'no stand-in');
	pg_assert_same(array(), ws_mail_away_news(1, null, array_merge($old, array('stand_in' => 1)), '2026-12-20'), 'never the person themselves');
	pg_assert_same(array(), ws_mail_away_news(1, $old, null, '2027-01-13'), 'a range that is over releases nobody');
	pg_assert_same(array(2 => 'stand_in_named'), ws_mail_away_news(1, $old, array('start' => '2027-02-01', 'end' => '2027-02-03', 'stand_in' => 2), '2027-01-20'), 'new days after a range that is over');
	pg_assert_same(array(2 => 'stand_in_released'), ws_mail_away_news(1, $old, array('start' => '2026-12-01', 'end' => '2026-12-05', 'stand_in' => 2), '2026-12-23'), 'moved into the past');
	pg_assert_same('2026-12-31', ws_mail_away_been($old, '2027-01-01'), 'the last day left, over a new year');
	pg_assert_same('', ws_mail_away_been($old, '2026-12-23'), 'on its first day none');
	pg_assert_same('', ws_mail_away_been($old, '2026-12-20'), 'before it none');
}

function test_workspace_leave_told_given_line()
{
	pg_assert_same('Given to Bora, as Ayla is away: Order @user:5', ws_mail_away_given_text('Bora', 'Ayla', "Order  <@user:5>\n"), 'no tag of the sender stays live');
	pg_assert_contains('(no subject)', ws_mail_away_given_text('Bora', 'Ayla', ' '));

	foreach (array('ws_mail_conversation_set', 'ws_mail_rules_run') as $function) {
		pg_assert_contains('ws_mail_away_given_line(', pg_test_function_source($function), $function . ' writes the line');
	}
}

function test_workspace_leave_told_checkin_does_not_wait()
{
	$people = array(3 => array('name' => 'Ayla'), 4 => array('name' => 'Bora'), 5 => array('name' => 'Can'));
	pg_assert_same(array(5), ws_open_items_checkin_waiting(array(3, 4, 5), array(3), $people, array(4)), 'the one at work is waited for');
	pg_assert_same(array(), ws_open_items_checkin_waiting(array(3, 4), array(3), $people, array(4)), 'only somebody on leave is left: over');

	pg_assert_same(array('waiting' => array('Can'), 'on_leave' => array('Bora')), ws_checkin_still(array(4 => 'Bora', 5 => 'Can'), array(4)), 'named apart');

	$today = date('Y-m-d');
	$leave = array('kind' => 'leave', 'all_day' => 1, 'scope' => 'people', 'people' => array(4), 'departments' => array(),
		'starts_at' => strtotime($today . ' 00:00:00') - 86400, 'ends_at' => strtotime($today . ' 23:59:59'));
	$none = function ($id) { return array(); };
	pg_assert_same(array(4, 5), ws_on_leave_of(array(3, 4, 5), array($leave), $today, $none, array(5)), 'a leave on the plan and an "I am away" range');
	pg_assert_same(array(), ws_on_leave_of(array(4), array(array_merge($leave, array('all_day' => 0))), $today, $none, array()), 'an hour off is no leave');
	pg_assert_same(array(), ws_on_leave_of(array(4), array(array_merge($leave, array('kind' => 'holiday'))), $today, $none, array()), 'nor is a holiday');
	pg_assert_same(array(), ws_on_leave_ids(array(4), array('id' => 0, 'guest_id' => 7)), 'a guest is told of nobody\'s leave');
}

// GET /workspace/inbox names the kinds of a leave and of a forgotten timer.
function test_workspace_inbox_route_names_the_leave_and_timer_kinds()
{
	foreach (ws_api_routes() as $route) {
		if ($route['id'] === 'workspace.inbox.list') {
			foreach (array_merge(ws_leave_kinds(), array('timer_kept')) as $kind) {
				pg_assert_contains($kind, $route['details'], $kind);
			}

			return;
		}
	}

	pg_assert_true(false, 'the inbox route is there');
}
