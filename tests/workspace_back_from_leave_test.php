<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a person finds on their first morning back after weeks
 * away: banners held for a leave that was shortened, requests settled
 * meanwhile, meetings that are over, tasks a colleague finished or moved,
 * and a second notice about a task whose first one was never read
 * (includes/workspace/notify.php, approvals.php, tasks.php, reminders.php).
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

// The start of a run in a process of its own: the database's answers are
// functions the run sets, and what it writes is kept in $writes.
function workspace_back_from_leave_stubs()
{
	return <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_API_ENTRY', true);
define('OUTPUT_PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
$writes = array(); $settled = array(); $deleted = array(); $notified = array(); $affected = 1;
class db { public static $con = null; }
function e($text) { return addslashes((string) $text); }
function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), (array) $text['vars'] + array('', ''), $text['string']) : $text; }
function db($sql) { global $writes; $writes[] = preg_replace('/\s+/', ' ', trim($sql)); return true; }
PHP;
}

// The body of a function in a file of the software, with its spaces folded.
function workspace_back_from_leave_source($file, $function)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$start = strpos($source, "\nfunction " . $function . '(');

	return ($start === false) ? '' : (string) preg_replace('/\s+/', ' ', substr($source, $start, strpos($source, "\n}\n", $start) - $start));
}

// A leave entered for three weeks and shortened to one: the banners held for
// its old end are asked again now and then, each person once, and a send
// that waits for its retry keeps its wait.
function test_workspace_back_from_leave_held_banners_follow_a_shortened_leave()
{
	$run = pg_test_php_run(workspace_back_from_leave_stubs() . '
$mark = 0; $asked = array();
function pg_schema_has($table, $column = "") { return true; }
function db_value($sql) { global $mark; return (strpos($sql, "cron_runs") !== false) ? $mark : 0; }
function db_values($sql) { global $asked; $asked[] = preg_replace("/\s+/", " ", $sql); return array(75, 80); }
require $pg_dir . "/includes/fn/quiet_hours.php";
require $pg_dir . "/includes/workspace/notify.php";
$out = array();
$requeued = array();
$requeue = function ($user_id) use (&$requeued) { $requeued[] = $user_id; };
$now = 1800000000;
$out["first"] = ws_push_held_look($now, $requeue);
$out["people"] = $requeued;
$out["asked"] = $asked[0] ?? "";
$out["written"] = $writes[0] ?? "";
$mark = $now - 60; $requeued = array();
$out["soon"] = ws_push_held_look($now, $requeue);
$out["soon_people"] = $requeued;
$mark = $now - WS_PUSH_HELD_LOOK - 1;
$out["later"] = ws_push_held_look($now, $requeue);
echo json_encode($out);');

	if ($run === null) {
		return;
	}

	pg_assert_same(2, $run['first'] ?? $run, 'both people with held banners');
	pg_assert_same(array(75, 80), $run['people']);
	pg_assert_contains("source = 'ws'", $run['asked']);
	pg_assert_contains('attempts = 0', $run['asked'], 'a retry keeps its wait');
	pg_assert_contains('cron_runs', $run['written'], 'the look is marked');
	pg_assert_same(0, $run['soon'], 'not at every run of the queue');
	pg_assert_same(array(), $run['soon_people']);
	pg_assert_same(2, $run['later']);
	pg_assert_contains('ws_push_held_look($now)', workspace_back_from_leave_source('includes/push.php', 'pg_push_queue_run'), 'the queue asks');
}

// The lines that ask for something nobody waits for any more are read for
// the people named, in the bell as well; other lines and other people stay.
function test_workspace_back_from_leave_settled_lines_are_read()
{
	$run = pg_test_php_run(workspace_back_from_leave_stubs() . '
$found = array(75, 80); $asked = array();
function pg_schema_has($table, $column = "") { return false; }
function db_value($sql) { return 0; }
function db_values($sql) { global $asked, $found; $asked[] = preg_replace("/\s+/", " ", $sql); return $found; }
require $pg_dir . "/includes/workspace/notify.php";
$out = array("people" => ws_inbox_settled(array("approval_requested", "approval_reminder"), "message_id", 9, array(75, 80, 0)));
$out["asked"] = $asked; $out["writes"] = $writes;
$writes = array(); $asked = array();
$out["nobody"] = array(ws_inbox_settled(array("task_overdue"), "task_id", 9, array()), ws_inbox_settled(array("task_overdue"), "task_id", 0, array(75)), ws_inbox_settled(array("task_overdue"), "title", 9, array(75)));
$found = array();
$out["none"] = ws_inbox_settled(array("task_overdue"), "task_id", 9, array(75));
$out["none_writes"] = $writes;
echo json_encode($out);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(75, 80), $run['people'] ?? $run);
	pg_assert_contains("user_id IN (75,80) AND read_at = 0 AND kind IN ('approval_requested','approval_reminder') AND message_id = '9'", $run['asked'][0]);
	pg_assert_contains("UPDATE ws_inbox SET read_at = '", $run['writes'][0]);
	pg_assert_contains("user_id IN (75,80) AND read_at = 0 AND kind IN ('approval_requested','approval_reminder') AND message_id = '9'", $run['writes'][0]);
	pg_assert_same(array(array(), array(), array()), $run['nobody'], 'nobody named, no record, a column it does not know');
	pg_assert_same(array(), $run['none']);
	pg_assert_same(array(), $run['none_writes'], 'no unread line, nothing written');
}

// An approval settled while somebody asked was away: "asks you to approve"
// is read when it settles, before the line that says how it ended; an answer
// reads the answerer's own line while the others are still asked.
function test_workspace_back_from_leave_a_settled_approval_asks_nobody()
{
	$settle = workspace_back_from_leave_source('includes/workspace/approvals.php', 'ws_approval_settle');
	$call = "ws_inbox_settled(array('approval_requested', 'approval_reminder'), 'message_id', (int) \$approval['message_id'], \$told)";

	pg_assert_contains($call, $settle);
	pg_assert_true(strpos($settle, $call) < strpos($settle, "'approval_decided'"), 'before they are told how it ended');
	pg_assert_contains("ws_inbox_settled(array('approval_requested', 'approval_reminder'), 'message_id', (int) \$approval['message_id'], array((int) \$viewer['id']))",
		workspace_back_from_leave_source('includes/workspace/approvals.php', 'ws_approval_decide'));
}

// A meeting of last week: its unread line says it is over and when it was,
// offers no Join, and its held banner is not sent.
function test_workspace_back_from_leave_a_meeting_that_is_over_is_not_starting_soon()
{
	$run = pg_test_php_run(workspace_back_from_leave_stubs() . '
date_default_timezone_set("UTC");
$event = array();
function pg_schema_has($table, $column = "") { return false; }
function db_item($sql) { global $event; return (strpos($sql, "ws_events") !== false) ? $event : null; }
function db_items($sql) { return array(); }
function db_value($sql) { global $event; return (strpos($sql, "ends_at") !== false) ? $event["ends_at"] : 0; }
function db_values($sql) { return array(); }
function ws_person_name($id) { return ""; }
function ws_day_label_told($day) { return $day; }
function pg_short_time_text($at, $parts) { return date("H:i", $at); }
require $pg_dir . "/includes/workspace/notify.php";
$row = array("id" => 5, "kind" => "meeting_soon", "actor_id" => 0, "channel_id" => 0, "message_id" => 0, "task_id" => 0, "event_id" => 9, "created_at" => 1);
$look = function ($starts, $ends) use (&$event, $row) {
	$event = array("id" => 9, "title" => "Stand-up", "starts_at" => $starts, "ends_at" => $ends, "meeting_url" => "https://meet.example.test/a");
	return ws_inbox_describe(array("id" => 75, "member" => true), $row) + array("over" => ws_push_outdated($row, time()));
};
echo json_encode(array("past" => $look(1767607200, 1767609000), "soon" => $look(time() + 300, time() + 2100), "now" => $look(time() - 60, time() + 600),
	"other" => ws_push_outdated(array("kind" => "mention") + $row, time())));');

	if ($run === null) {
		return;
	}

	pg_assert_same('This meeting is over: Stand-up', $run['past']['title'] ?? $run);
	pg_assert_same('2026-01-05 10:00', $run['past']['body'], 'when it was, nothing to join');
	pg_assert_same('', $run['past']['join']);
	pg_assert_same(true, $run['past']['over'], 'its banner is not sent');
	pg_assert_same('Starting soon: Stand-up', $run['soon']['title']);
	pg_assert_same('https://meet.example.test/a', $run['soon']['join']);
	pg_assert_same(array(false, false), array($run['soon']['over'], $run['now']['over']));
	pg_assert_same('https://meet.example.test/a', $run['now']['join'], 'one going on can still be joined');
	pg_assert_same(false, $run['other']);
	pg_assert_contains('ws_push_outdated($row, time())', workspace_back_from_leave_source('includes/workspace/notify.php', 'ws_push_still_relevant'));
}

// A task a colleague finished, or gave a later date, meanwhile: its held
// banner is not sent, and the line says it was overdue, not that it is.
function test_workspace_back_from_leave_a_finished_or_moved_task_is_not_overdue()
{
	$run = pg_test_php_run(workspace_back_from_leave_stubs() . '
date_default_timezone_set("UTC");
$task = array();
function pg_schema_has($table, $column = "") { return false; }
function db_item($sql) { return null; }
function db_items($sql) { return array(); }
function db_value($sql) { return 0; }
function db_values($sql) { return array(); }
function ws_person_name($id) { return ""; }
function ws_task($id) { global $task; return $task; }
function ws_task_number($id) { return "T-" . $id; }
function ws_task_due_label($task, $today = "") { return $task["due_date"]; }
function ws_task_today_of($user_id) { return date("Y-m-d"); }
function ws_task_is_open($status) { return in_array($status, array("todo", "doing", "waiting"), true); }
require $pg_dir . "/includes/workspace/notify.php";
require $pg_dir . "/includes/workspace/reminders.php";
$look = function ($kind, $status, $due) use (&$task) {
	$task = array("id" => 4, "title" => "Report", "status" => $status, "due_date" => $due, "due_time" => "");
	$row = array("id" => 5, "kind" => $kind, "actor_id" => 0, "channel_id" => 0, "message_id" => 0, "task_id" => 4, "created_at" => 1);
	return array(ws_inbox_describe(array("id" => 75), $row)["title"], ws_push_outdated($row, time()));
};
$past = date("Y-m-d", time() - 86400 * 3); $later = date("Y-m-d", time() + 86400 * 9);
echo json_encode(array($look("task_overdue", "doing", $past), $look("task_overdue", "done", $past), $look("task_overdue", "todo", $later), $look("task_overdue", "todo", ""),
	$look("task_reminder", "todo", $later), $look("task_reminder", "cancelled", $later), $look("assigned", "done", $past)));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('T-4 is overdue', false), $run[0] ?? $run, 'still late');
	pg_assert_same(array('T-4 was overdue', true), $run[1], 'finished');
	pg_assert_same(array('T-4 was overdue', true), $run[2], 'given a later date');
	pg_assert_same(array('T-4 was overdue', true), $run[3], 'its date taken off');
	pg_assert_same(false, $run[4][1], 'a reminder of an open task goes');
	pg_assert_same(true, $run[5][1], 'one of a cancelled task does not');
	pg_assert_same(false, $run[6][1], 'who gave the task is news still');
}

// A task's reminder or overdue notice was never read, the task was given a
// new date, and its time comes again: the older line goes, or the new one
// folds into it and neither the inbox nor the device says a word.
function test_workspace_back_from_leave_a_second_notice_is_not_swallowed()
{
	$body = workspace_back_from_leave_source('includes/workspace/notify.php', 'ws_notify');
	$gone = strpos($body, 'ws_inbox_delete("id = \'" . $existing . "\'")');

	pg_assert_true($gone !== false, 'the unread one is taken away');
	pg_assert_true(($gone !== false) && ($gone < strpos($body, 'INSERT INTO ws_inbox')), 'before the new one is written');
	pg_assert_contains('if (($existing > 0) && ws_notice_replaces_unread($kind))', $body);

	$run = pg_test_php_run(workspace_back_from_leave_stubs() . '
require $pg_dir . "/includes/workspace/notify.php";
echo json_encode(array_map("ws_notice_replaces_unread", array("task_reminder", "task_overdue", "mention", "assigned", "meeting_soon")));');

	if ($run !== null) {
		pg_assert_same(array(true, true, false, false, false), $run);
	}
}

// The request's own line, read or not, says how it ended once it is settled,
// and the bell offers no "Approve" for it.
function test_workspace_back_from_leave_a_settled_request_says_how_it_ended()
{
	$run = pg_test_php_run(workspace_back_from_leave_stubs() . '
$approval = array();
function ws_row_ahead($kind, $id) { return false; }
function db_item($sql) { global $approval; return $approval; }
function db_items($sql) { return array(array("approval_id" => "3", "who" => "user", "user_id" => "75", "name" => "", "decision" => "pending")); }
function ws_people($ids) { return array(); }
function ws_person_name($id) { return ""; }
function ws_approval_guests_ready() { return false; }
function ws_approval_agents_ready() { return false; }
function ws_approvals_ready() { return true; }
eval("?>" . str_replace("function ws_approvals_ready(", "function ws_approvals_ready_file(", (string) file_get_contents($pg_dir . "/includes/workspace/approvals.php")));
$look = function ($kind, $closed_at, $outcome) use (&$approval) {
	$approval = array("id" => 3, "title" => "Price list", "closed_at" => $closed_at, "closes_at" => 0, "outcome" => $outcome);
	return ws_approval_inbox_describe(array("id" => 75), array("kind" => $kind, "message_id" => 5, "channel_id" => 1, "actor_id" => 76), "Mert", "/");
};
echo json_encode(array("open" => $look("approval_requested", 0, ""), "approved" => $look("approval_requested", 9, "approved"), "expired" => $look("approval_reminder", 9, "expired")));');

	if ($run === null) {
		return;
	}

	pg_assert_same('Mert asks you to approve', $run['open']['title'] ?? $run);
	pg_assert_same(false, !empty($run['open']['settled']));
	pg_assert_same('Approved: Price list', $run['approved']['title']);
	pg_assert_same(true, $run['approved']['settled'] ?? false);
	pg_assert_same('Expired without a decision: Price list', $run['expired']['title']);
	pg_assert_contains("!empty(\$described['settled']) ? 'approval_decided'", workspace_back_from_leave_source('includes/workspace/notify.php', 'ws_bell_describe'));
}
