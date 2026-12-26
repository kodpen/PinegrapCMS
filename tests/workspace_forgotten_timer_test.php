<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a task timer somebody forgot (includes/workspace/task_time.php,
 * issue #19143): which timer counts as forgotten, the question Stop asks, the
 * entry kept as not billable where nobody can be asked, who is told, and the
 * correction that makes it billable again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_time.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/people.php');

// One stored row, the writes made to it and the notices sent: the script run
// in its own process around the real functions.
function workspace_forgotten_timer_run($script)
{
	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);
class db { public static $con = null; }
$row = array("id" => 5, "task_id" => 12, "user_id" => 7, "started_at" => time() - 20 * 86400, "minutes" => 0, "worked_on" => "2026-12-04", "note" => "", "billable" => 1, "invoice_id" => 0);
$day = 480; $written = 0; $seen = 0; $told = array(); $settled = array(); $announced = array(); $inserted = 0; $via = true; $notes_read = "";
function ws_task_note_via_ready() { global $via; return $via; }
function e($text) { return addslashes((string) $text); }
function lang($text) { return is_array($text) ? str_replace(array("{var:1}", "{var:2}"), array_pad((array) $text["vars"], 2, ""), $text["string"]) : $text; }
function waf_table_has_column($table, $column) { return true; }
function ws_capacity($user_id) { global $day; return array("day_minutes" => $day, "workdays" => 31); }
function ws_minutes_label($minutes) { return $minutes . " min"; }
function ws_mail_invitation_day($day, $year) { return $day; }
function ws_task($id) { return array("id" => (int) $id, "channel_id" => 3, "creator_id" => 7, "title" => "Layout"); }
function ws_task_number($id) { return "T-" . (int) $id; }
function ws_task_assignee_ids($id) { return array(7); }
function ws_can_see_task($viewer, $task) { return true; }
function ws_task_reader_today() { return "2026-12-24"; }
function ws_notify($user_id, $kind, $data) { global $told; $told[] = array($user_id, $kind, $data["task_id"]); return 1; }
function ws_inbox_settled($kinds, $column, $id, $people) { global $settled; $settled[] = array($kinds[0], $id, $people[0]); }
function pg_announce($event, $data) { global $announced; $announced[] = array($event, $data["minutes"], $data["billable"]); }
function test_affected() { return 1; }
function test_insert_id() { return 99; }
function db_items($sql) { return array(); }
function db_values($sql) { return array(7); }
function db_value($sql) { global $row, $written, $seen, $notes_read;
	if (strpos($sql, "FROM ws_task_notes") !== false) { $notes_read = $sql; }
	if (strpos($sql, "user_username") !== false) { return "ayla"; }
	if (strpos($sql, "MAX(") !== false) { return (strpos($sql, "FROM log") !== false) ? $seen : ""; }
	 return (strpos($sql, "SUM(minutes)") !== false) ? $written : (((int) $row["billable"] === 2) ? $row["id"] : ""); }
function db_item($sql) { global $row; return (strpos($sql, "minutes = 0") !== false && (int) $row["minutes"] !== 0) ? null : $row; }
function db($sql) {
	global $row, $inserted;
	if (strpos($sql, "UPDATE ws_task_time SET") === 0) {
		if (preg_match("/minutes = \'(\d+)\'/", $sql, $m)) { $row["minutes"] = (int) $m[1]; }
		if (preg_match("/billable = \'?(\d)/", $sql, $m)) { $row["billable"] = (int) $m[1]; }
	} elseif (strpos($sql, "INSERT") === 0) { $inserted++; }
	return true;
}
eval("?>" . str_replace(array("mysqli_affected_rows(db::\$con)", "mysqli_insert_id(db::\$con)"), array("test_affected()", "test_insert_id()"), file_get_contents($pg_dir . "/includes/workspace/task_time.php")));
$me = array("id" => 7, "role" => 3, "member" => true);
' . $script);
}

function test_forgotten_timer_the_limit_follows_the_person_s_day()
{
	pg_assert_same(480, ws_task_time_day(7, array('day_minutes' => 480)));
	pg_assert_same(240, ws_task_time_day(7, array('day_minutes' => 240)), 'half a day');
	pg_assert_same(720, ws_task_time_limit(ws_task_time_day(7, array('day_minutes' => 0))), 'no schedule: twelve hours');

	pg_assert_same(720, ws_task_time_limit(480));
	pg_assert_same(360, ws_task_time_limit(240));
	pg_assert_true(ws_task_time_limit(1440) < 23 * 60, 'a whole day off is always past it, also the short one when the clocks change');
}

// A day with its lunch break, an evening at work, a night shift: as before.
function test_forgotten_timer_a_normal_day_is_not_forgotten()
{
	$start = 1782810000;

	pg_assert_false(ws_task_time_forgotten($start, $start + 9 * 3600, 480), 'nine to six');
	pg_assert_false(ws_task_time_forgotten($start, $start + 12 * 3600, 480), 'exactly the limit');
	pg_assert_true(ws_task_time_forgotten($start, $start + 12 * 3600 + 60, 480));
	pg_assert_true(ws_task_time_forgotten($start, $start + 20 * 86400, 480), 'three weeks of leave');
}

// Eight hours over a midnight, and over a night with a clock change, in
// places on both sides of the equator: only the time gone by counts.
function test_forgotten_timer_midnight_and_a_clock_change_do_not_matter()
{
	$zone = date_default_timezone_get();

	foreach (array(array('Europe/Berlin', '2026-03-28 22:00'), array('Europe/Berlin', '2026-10-24 22:00'), array('Australia/Sydney', '2026-10-03 22:00'), array('America/New_York', '2026-11-01 00:00')) as $case) {
		date_default_timezone_set($case[0]);
		$start = strtotime($case[1]);

		pg_assert_false(ws_task_time_forgotten($start, $start + 8 * 3600, 480), implode(' ', $case));
		pg_assert_same(480, ws_task_time_elapsed($start, $start + 8 * 3600), implode(' ', $case));
	}

	date_default_timezone_set($zone);
}

function test_forgotten_timer_the_suggestion_is_what_the_day_has_left()
{
	pg_assert_same('8:00', ws_task_time_suggestion(480, 0));
	pg_assert_same('5:15', ws_task_time_suggestion(480, 165), 'beside time already written that day');
	pg_assert_same('', ws_task_time_suggestion(480, 480), 'the day is full');
	pg_assert_same('3:20', ws_task_time_suggestion(480, 0, 200), 'until last seen at work');
	pg_assert_same('3:20', ws_task_time_suggestion(480, 480, 200));
	pg_assert_same(315, ws_task_time_parse('5:15'), 'read back as it is offered');
}

function test_forgotten_timer_the_answer_is_read_and_checked()
{
	pg_assert_same(90, ws_task_time_answer('1:30', 28800)['minutes']);
	pg_assert_true(ws_task_time_answer('1.5h', 28800)['ok']);
	pg_assert_false(ws_task_time_answer('', 28800)['ok']);
	pg_assert_false(ws_task_time_answer('abc', 28800)['ok']);
	pg_assert_false(ws_task_time_answer('13:00', 740)['ok'], 'longer than it ran');
}

function test_forgotten_timer_stop_asks_then_writes_the_answer()
{
	$run = workspace_forgotten_timer_run('
$out = array("ask" => ws_task_time_stop($me, 12, ""), "running" => $row["minutes"]);
$out["wrong"] = ws_task_time_stop($me, 12, "abc"); $out["still"] = $row["minutes"];
$out["done"] = ws_task_time_stop($me, 12, "6:30"); $out["row"] = $row; $out["told"] = $told; $out["announced"] = $announced;
echo json_encode($out);');

	if ($run === null) {
		return;
	}

	pg_assert_same('It ran for 20 days. How long did you work?', $run['ask']['ask']['text'] ?? $run);
	pg_assert_same('8:00', $run['ask']['ask']['suggest']);
	pg_assert_same(0, $run['running'], 'the question stops nothing');
	pg_assert_same('minutes', $run['wrong']['field']);
	pg_assert_same(0, $run['still']);
	pg_assert_same(390, $run['done']['minutes']);
	pg_assert_false($run['done']['kept']);
	pg_assert_same(array(390, 1), array($run['row']['minutes'], $run['row']['billable']), 'billable as the timer was');
	pg_assert_same(array(), $run['told'], 'the person answered');
	pg_assert_same(array(array('workspace.task.time_logged', 390, true)), $run['announced']);
}

// The API, a command and a page drawn before the question existed.
// Last seen three hours and twenty minutes after the start: that moment is
// offered, and the form says so.
function test_forgotten_timer_the_question_offers_when_the_person_was_last_seen()
{
	$run = workspace_forgotten_timer_run('
$seen = $row["started_at"] + 200 * 60;
echo json_encode(array("ask" => ws_task_time_stop($me, 12, "")["ask"], "seen" => $seen));');

	if ($run === null) {
		return;
	}

	pg_assert_same('3:20', $run['ask']['suggest'] ?? $run);
	pg_assert_same($run['seen'], $run['ask']['seen_at']);
}

// A note the person's connection wrote does not show them at work; before the
// upgrade no note says through what it was written.
function test_forgotten_timer_a_connection_s_note_is_not_the_person_at_work()
{
	foreach (array('true' => true, 'false' => false) as $ready => $told) {
		$run = workspace_forgotten_timer_run('
$via = ' . $ready . '; ws_task_time_stop($me, 12, "");
echo json_encode(array("sql" => $notes_read));');

		if ($run === null) {
			return;
		}

		pg_assert_contains("sender_kind = 'user'", $run['sql'] ?? '');
		pg_assert_same($told, strpos($run['sql'] ?? '', 'via_client_id = 0') !== false, 'the column is there: ' . $ready);
	}
}

function test_forgotten_timer_with_nobody_to_ask_is_kept_not_billable()
{
	$run = workspace_forgotten_timer_run('
$out = array("done" => ws_task_time_stop($me, 12)); $out["row"] = $row; $out["told"] = $told; $out["announced"] = $announced;
$out["shown"] = ws_task_time_present($me, $row, array(7 => array("id" => 7)));
$row["billable"] = 2;
$out["corrected"] = ws_task_time_update($me, $row, array("minutes" => 360)); $out["after"] = $row;
echo json_encode($out);');

	if ($run === null) {
		return;
	}

	pg_assert_true($run['done']['kept'] ?? $run);
	pg_assert_same(array(28800, 2), array($run['row']['minutes'], $run['row']['billable']));
	pg_assert_same(array(array(7, 'timer_kept', 12)), $run['told']);
	pg_assert_same(array(array('workspace.task.time_logged', 28800, false)), $run['announced'], 'announced as not billable');
	pg_assert_same(array(false, true, '8:00'), array($run['shown']['billable'], $run['shown']['kept'], $run['shown']['suggest']));
	pg_assert_same(array(360, 1), array($run['after']['minutes'], $run['after']['billable']), 'corrected, billable again');
}

function test_forgotten_timer_a_start_elsewhere_keeps_it_not_billable()
{
	$run = workspace_forgotten_timer_run('
$out = array("start" => ws_task_time_start($me, array("id" => 13, "creator_id" => 7))); $out["row"] = $row; $out["told"] = $told; $out["inserted"] = $inserted;
echo json_encode($out);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, 'T-12', true), array($run['start']['ok'] ?? $run, $run['start']['stopped'], $run['start']['kept']));
	pg_assert_same(2, $run['row']['billable']);
	pg_assert_same(array(array(7, 'timer_kept', 12)), $run['told']);
	pg_assert_same(1, $run['inserted'], 'the new timer runs');
}

function test_forgotten_timer_a_normal_day_stops_as_before()
{
	$run = workspace_forgotten_timer_run('
$row["started_at"] = time() - 9 * 3600;
$out = array("done" => ws_task_time_stop($me, 12, "")); $out["row"] = $row; $out["told"] = $told;
echo json_encode($out);');

	if ($run === null) {
		return;
	}

	pg_assert_same(null, $run['done']['ask'] ?? null);
	pg_assert_same(array(540, 1), array($run['row']['minutes'] ?? $run, $run['row']['billable']));
	pg_assert_same(array(), $run['told']);
}

// A task deleted while the timer runs: told when the task comes back, as
// the line opens the task.
function test_forgotten_timer_of_a_deleted_task_is_told_after_a_restore()
{
	$run = workspace_forgotten_timer_run('
$out = array("close" => ws_task_time_close($row, null, false)); $out["told"] = $told;
ws_task_time_tell_restored(12); $out["back"] = $told;
echo json_encode($out);');

	if ($run !== null) {
		pg_assert_true($run['close']['kept'] ?? $run);
		pg_assert_same(array(), $run['told']);
		pg_assert_same(array(array(7, 'timer_kept', 12)), $run['back']);
	}

	$bin = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ws_task_bin.php');
	pg_assert_contains('ws_task_time_close($row, null, false)', $bin);
	pg_assert_contains('ws_task_time_tell_restored($task[\'id\'])', $bin);
}

function test_forgotten_timer_only_a_corrected_time_is_billable_again()
{
	$viewer = array('id' => 7, 'role' => 3, 'member' => true);
	$entry = array('id' => 5, 'task_id' => 12, 'user_id' => 7, 'minutes' => 28800, 'started_at' => 1782810000, 'worked_on' => '2026-12-04', 'note' => '', 'billable' => WS_TASK_TIME_KEPT, 'invoice_id' => 0);
	$billable = function ($changes, $row = array()) use ($viewer, $entry) {
		return ws_task_time_update_check($viewer, $row + $entry, $changes, '2026-12-24')['data']['billable'];
	};

	pg_assert_same(1, $billable(array('minutes' => 360)));
	pg_assert_same(0, $billable(array('minutes' => 360, 'billable' => false)), 'as the change says');
	pg_assert_same(WS_TASK_TIME_KEPT, $billable(array('note' => 'Layout')), 'a note alone corrects nothing');
	pg_assert_same(0, $billable(array('minutes' => 360), array('billable' => 0)), 'somebody chose not billable');
	pg_assert_same(1, $billable(array('note' => 'x'), array('billable' => 1)));
}

// Every reader that bills asks for billable = 1, which the kept row is not.
function test_forgotten_timer_no_reader_bills_a_kept_row()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/task_time.php');

	pg_assert_same(3, substr_count($source, 'tt.billable = 1 AND tt.invoice_id = 0'), 'the unbilled sum, its first day and the draft');
	pg_assert_same(0, preg_match('/billable\s*(>|<>|!=)\s*0/', $source));
}

function test_forgotten_timer_the_screens_and_the_inbox_are_wired()
{
	$read = function ($file) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	};

	pg_assert_contains("!empty(\$request['ask']) ? (string) (\$request['text'] ?? '') : null", $read('includes/workspace/actions.php'));
	pg_assert_contains("case 'timer_kept':", $read('includes/workspace/notify.php'));
	pg_assert_contains("'timer_kept'         => 'tasks'", $read('includes/workspace/notice_places.php'));
	pg_assert_contains('ws_command_timer_kept($viewer', $read('includes/workspace/commands.php'));
	pg_assert_contains("h.api('ws_task_time_stop', { task_id: task.id, ask: 1 })", $read('assets/js/workspace_task_time.js'));
}
