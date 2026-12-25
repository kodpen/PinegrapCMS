<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one rule of handing a task to somebody who is away
 * (ws_task_handover(), includes/workspace/schedule.php): every place that
 * writes a task's people or days asks it, and none keeps a check of its own.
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
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

// The code of one action of ws_handle_action().
function workspace_task_handover_test_action($action)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$start = strpos($source, "        case '" . $action . "':");

	pg_assert_true($start !== false, $action);

	return substr($source, $start, strpos($source, "\n        case '", $start + 10) - $start);
}

function test_workspace_task_handover_every_place_asks_the_one_rule()
{
	foreach (array('ws_task_check', 'ws_task_save', 'ws_task_move') as $action) {
		pg_assert_contains('ws_task_handover(', workspace_task_handover_test_action($action), $action);
	}

	foreach (array('ws_task_save', 'ws_task_move') as $action) {
		pg_assert_contains("return ws_action_error(\$check['refusal']);", workspace_task_handover_test_action($action), $action);
	}

	foreach (array('ws_api_task_check', 'ws_command_task', 'ws_subtask_check', 'ws_checklist_item_task_check') as $name) {
		pg_assert_contains('ws_task_handover(', pg_test_function_source($name), $name);
		pg_assert_contains("\$check['refusal']", pg_test_function_source($name), $name);
	}

	pg_assert_contains('ws_task_handover($viewer, $data', pg_test_function_source('ws_followup_task_open'), 'a follow-up a person opens');
	pg_assert_contains("\$handover['refusal'] !== ''", pg_test_function_source('ws_followup_task_open'), 'and is refused with the sentence');

	foreach (array('ws_task_whole_new', 'ws_task_whole_next', 'ws_claude_draft_accept', 'ws_command_run_assign', 'ws_command_run_postpone', 'ws_meeting_note_read', 'ws_calsync_apply_move', 'ws_ai_tk_copy') as $name) {
		pg_assert_contains('ws_task_handover_refusal(', pg_test_function_source($name), $name);
	}
}

function test_workspace_task_handover_no_place_keeps_a_check_of_its_own()
{
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $path) {
		$source = (string) file_get_contents($path);
		$own = (basename($path) === 'schedule.php') ? 1 : 0;

		pg_assert_same($own, preg_match_all('/(?<!function )ws_assignment_check\(\$/', $source), basename($path) . ' asks through ws_task_handover()');
		pg_assert_same($own, preg_match_all('/(?<!function )ws_may_override\(\$/', $source), basename($path) . ' leaves who may to ws_task_handover()');
	}
}

function test_workspace_task_handover_answers_for_a_closed_task_and_for_nobody()
{
	$viewer = array('id' => 3, 'board' => false, 'role' => 3);
	$task = array('id' => 0, 'title' => 'Order tiles', 'due_date' => '2027-01-04', 'department_id' => 0);
	$none = array('hard' => false, 'items' => array(), 'suggestions' => array());

	pg_assert_same($none + array('may_override' => false, 'refusal' => ''), ws_task_handover($viewer, $task + array('status' => 'done'), array(5)), 'a closed task is handed to nobody');
	pg_assert_same($none + array('may_override' => true, 'refusal' => ''), ws_task_handover(array('board' => true) + $viewer, $task, array()), 'the team board may');
	pg_assert_same('', ws_task_handover_refusal($viewer, $task, array()));
}

// The functions that call ws_task_create() or ws_task_update() and do not ask
// themselves, each with where it is asked, or why it is not.
function workspace_task_handover_test_not_here()
{
	return array(
		// Asked by what calls them or by the check they run first.
		'ws_api_tasks_create'      => array('asked', 'ws_api_task_check('),
		'ws_api_tasks_update'      => array('asked', 'ws_api_task_check('),
		'ws_checklist_item_task'   => array('asked', 'ws_checklist_item_task_check('),
		'ws_subtask_create'        => array('asked', 'ws_subtask_check('),
		'ws_task_whole_create'     => array('asked', 'ws_task_whole_new('),
		'ws_task_whole_put'        => array('by', 'ws_task_whole_next() or ws_task_whole_new() of what calls it'),
		'ws_meeting_note_transfer' => array('asked', 'ws_meeting_note_read('),

		// They write neither people nor days.
		'ws_task_file_tag'           => array('neither', 'a file\'s tag in the description'),
		'ws_api_task_labels_set'     => array('neither', 'labels'),
		'ws_task_field_panel_action' => array('neither', 'a field\'s value'),
		'ws_task_item_add'           => array('neither', 'a checklist item'),

		// No person's hand-over.
		'ws_flow_step_task'   => array('job', 'a flow'),
		'ws_scheduled_task'   => array('job', 'a scheduled task'),
		'ws_recurrence_spawn' => array('job', 'the next copy of a repeating task'),

		// Left out on purpose.
		'ws_template_apply'                => array('left out', 'a template makes many at once; its result says how many fall on days their person is away'),
		'ws_board_import_card_write_quiet' => array('left out', 'a board brought in makes many at once; its result says how many fall on days their person is away'),
	);
}

// Every function that calls ws_task_create() or ws_task_update(), as
// name => its code without its comments.
function workspace_task_handover_test_writers()
{
	$found = array();
	$paths = array_merge(
		glob(PG_FUNCTIONS_DIR . '/includes/*/*.php'),
		glob(PG_FUNCTIONS_DIR . '/includes/*.php'),
		glob(PG_FUNCTIONS_DIR . '/*.php')
	);

	foreach ($paths as $path) {
		$source = (string) pg_test_read_source($path);

		if (!preg_match('/ws_task_(create|update)\(/', $source)) {
			continue;
		}

		foreach (preg_split('/^(?=function )/m', $source) as $part) {
			$code = preg_replace('~^\s*(//|\*|/\*).*$~m', '', $part);

			if (preg_match('/\bws_task_(create|update)\(\$/', preg_replace('/^function .*$/m', '', $code))) {
				$found[preg_match('/^function (\w+)/', $part, $name) ? $name[1] : basename($path)] = $code;
			}
		}
	}

	return $found;
}

function test_workspace_task_handover_every_writer_of_a_task_is_known()
{
	$known = workspace_task_handover_test_not_here();
	$writers = workspace_task_handover_test_writers();

	pg_assert_true(count($writers) > 20, 'the writers are found');

	foreach ($writers as $name => $code) {
		if (preg_match('/ws_task_handover(_refusal)?\(/', $code)) {
			pg_assert_false(isset($known[$name]), $name . ' asks: it is not on the list of those that do not');
			continue;
		}

		pg_assert_true(isset($known[$name]), $name . '() writes a task: it asks ws_task_handover(), or stands in workspace_task_handover_test_not_here() with its reason');

		if (isset($known[$name]) && ($known[$name][0] === 'asked')) {
			pg_assert_contains($known[$name][1], $code, $name . ' is asked there');
		}
	}

	foreach (array_keys($known) as $name) {
		pg_assert_true(isset($writers[$name]), $name . ' still writes a task');
	}
}

// Opening a closed task again gives nobody anything new: its status alone is
// written, so it is not asked.
function test_workspace_task_handover_a_task_opened_again_is_not_asked()
{
	$source = pg_test_function_source('ws_task_set_status');

	pg_assert_false(strpos($source, 'ws_task_handover') !== false, 'left out on purpose');
	pg_assert_false((bool) preg_match('/due_date\s*=|start_date\s*=|(INSERT|DELETE)[^"]*ws_task_assignees/', $source), 'it writes neither people nor days');
}

// A follow-up a job opens says so; every other caller is a person's.
function test_workspace_task_handover_follow_ups_of_jobs_and_of_people()
{
	$jobs = array('erp_overdue_followups', 'erp_quote_expiry_followups', 'pg_feedback_followup_start');
	$people = array('ws_customer_followup_open', 'ws_contact_followup_open', 'pg_content_review_task_open', 'pg_proto_comment_task_open');
	$found = array();

	foreach (array_merge(glob(PG_FUNCTIONS_DIR . '/includes/*/*.php'), glob(PG_FUNCTIONS_DIR . '/*.php')) as $path) {
		foreach (preg_split('/^(?=function )/m', (string) pg_test_read_source($path)) as $part) {
			$code = preg_replace('~^\s*(//|\*|/\*).*$~m', '', $part);

			if (preg_match('/^function (\w+)/', $part, $name) && ($name[1] !== 'ws_followup_task_open') && preg_match('/\bws_followup_task_open\(.*;|\bws_followup_task_open\((?s:.*?)\n    \)[^;]*;/', $code, $call)) {
				$found[$name[1]] = (bool) preg_match('/, (true|false), false, true\);$/', $call[0]);
			}
		}
	}

	ksort($found);
	$expected = array_fill_keys($jobs, true) + array_fill_keys($people, false);
	ksort($expected);

	pg_assert_same($expected, $found, 'a job names itself, a person\'s follow-up is asked');
}

// The stand-ins both runs below share: lang() fills its {var:N}, somebody is
// away on 2027-01-04, and $may says who may hand a task over all the same.
function workspace_task_handover_test_stand_ins()
{
	return '
error_reporting(E_ALL & ~E_DEPRECATED);
define("PG_FUNCTIONS_DIR", $pg_dir);
$may = false;
$said = array();
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function log_activity($line, $user) { $GLOBALS["said"][] = "log"; }
function ws_task_handover($viewer, $task, $people) {
	$hard = ($task["due_date"] === "2027-01-04") && !empty($people);
	return array("hard" => $hard, "items" => $hard ? array(array("level" => "hard", "message" => "Ada is away."), array("level" => "info", "message" => "Not in the department.")) : array(),
		"may_override" => $GLOBALS["may"], "refusal" => ($hard && !$GLOBALS["may"]) ? "Somebody is away." : "");
}
function ws_task_handover_refusal($viewer, $task, $people) { return ws_task_handover($viewer, $task, $people)["refusal"]; }
' . pg_test_function_source('ws_task_handover_away') . "\n";
}

function test_workspace_task_handover_a_move_in_the_calendar_is_refused_and_written_back()
{
	$out = pg_test_php_run(workspace_task_handover_test_stand_ins() . '
$task = array("id" => 7, "status" => "todo", "due_date" => "2027-01-02", "start_date" => null, "due_time" => "");
function ws_task($id) { return $GLOBALS["task"]; }
function ws_task_assignee_ids($id) { return array(3, 5); }
function ws_task_update_check($viewer, $task, $fields) { return array("ok" => true, "error" => ""); }
function ws_task_update($viewer, $task, $fields) { $GLOBALS["task"] = $fields + $GLOBALS["task"]; return array("ok" => true); }
function ws_notify($user_id, $kind, $data) { $GLOBALS["said"][] = $user_id . " " . $kind . " " . $data["task_id"]; }
function ws_task_number($id) { return "#" . $id; }
function ws_calsync_due_text($task) { return $task["due_date"]; }
' . pg_test_function_source('ws_calsync_move_fields') . "\n" . pg_test_function_source('ws_calsync_apply_move') . '
$out = array();
$go = function ($date) use (&$out) {
	$GLOBALS["said"] = array();
	$result = ws_calsync_apply_move(array("id" => 3), array("username" => "ada"), 7, array("date" => $date, "time" => ""));
	$out[] = array($result, $GLOBALS["task"]["due_date"], $GLOBALS["said"]);
};
$go("2027-01-04");
$go("2027-01-05");
$may = true;
$go("2027-01-04");
echo json_encode($out);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		array('refused', '2027-01-02', array('3 calendar_refused 7')),
		array('kept', '2027-01-05', array('log')),
		array('kept', '2027-01-04', array('log')),
	), $out, 'refused and told on the day; another day is kept; so is that day for who may');
}

function test_workspace_task_handover_a_follow_up_asks_for_a_person_and_not_for_a_job()
{
	$out = pg_test_php_run(workspace_task_handover_test_stand_ins() . '
$made = 0;
$open = 0;
function ws_followup_task_data($viewer_id, $input, $now) { return array("ok" => true, "data" => $input + array("channel_id" => 0, "refs" => array("<#contact:1>"))); }
function ws_can_post_channel() { return true; }
function ws_followup_task_lock_sql($ref) { return ""; }
function ws_followup_task_find() { return $GLOBALS["open"]; }
function ws_task_create_check($viewer, $data) { return array("ok" => true, "error" => "", "field" => ""); }
function ws_task_create($viewer, $data) { return array("ok" => true, "error" => "", "field" => "", "task_id" => ++$GLOBALS["made"]); }
' . pg_test_function_source('ws_followup_task_open') . '
$out = array();
$go = function ($once, $dry, $job) use (&$out) {
	$r = ws_followup_task_open(array("id" => 3, "member" => true), array("due_date" => "2027-01-04", "assignees" => array(3)), $once, $dry, $job);
	$out[] = array($r["ok"], $r["error"], $r["field"], $r["task_id"], $r["existing"], $r["away"]);
};
$go(false, false, false);
$go(true, false, false);
$go(false, true, false);
$go(true, false, true);
$may = true;
$go(false, true, false);
$go(false, false, false);
$may = false;
$open = 40;
$go(true, false, false);
echo json_encode($out);');

	if ($out === null) {
		return;
	}

	$refused = array(false, 'Somebody is away.', 'due_date', 0, false, 'Ada is away.');

	pg_assert_same(array(
		$refused,
		$refused,
		$refused,
		array(true, '', '', 1, false, ''),
		array(true, '', '', 0, false, 'Ada is away.'),
		array(true, '', '', 2, false, 'Ada is away.'),
		array(true, '', '', 40, true, ''),
	), $out, 'a person, one asked once, a rehearsal; a job; who may, rehearsed and made; one already open');
}

function test_workspace_task_handover_the_follow_up_route_takes_force()
{
	$source = pg_test_function_source('ws_api_channel_customer_followup');
	$ask = strpos($source, "api_fail_validation(\$checked['away'], 'due_date')");

	pg_assert_true(($ask !== false) && ($ask < strpos($source, 'api_dry_run_stop(')), 'who is away and when, before the dry run');
	pg_assert_contains("(\$checked['away'] !== '') && (!\$checked['ok'] || empty(\$params['force']))", $source, 'until force is sent, and always to who may not');

	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
	$start = strpos($api, "'workspace.channels.customer_followup'");
	pg_assert_contains("'name' => 'force'", substr($api, $start, strpos($api, "'id'          =>", $start) - $start), 'the route takes force');
}

// What a template or a board brought in says: the tasks whose work falls on
// a day somebody on them is away, as the plan's list of clashes counts them.
function test_workspace_task_handover_tasks_on_days_away_are_counted()
{
	$event = function ($kind, $from, $to, $people, $scope = 'people', $department_id = 0) {
		return array('kind' => $kind, 'scope' => $scope, 'department_id' => $department_id, 'people' => $people, 'all_day' => 1,
			'starts_at' => strtotime($from . ' 00:00:00'), 'ends_at' => strtotime($to . ' 23:59:59'));
	};
	$row = function ($task_id, $user_id, $start, $due) {
		return array('task_id' => $task_id, 'user_id' => $user_id, 'start_date' => $start, 'due_date' => $due);
	};

	// 2027-01-04 is a Monday.
	$events = array(
		$event('leave', '2027-01-04', '2027-01-06', array(5)),
		$event('holiday', '2027-01-07', '2027-01-07', array(), 'company'),
		$event('leave', '2027-01-12', '2027-01-12', array(), 'department', 2),
	);
	$count = function ($rows, $today = '2027-01-01') use ($events) {
		return ws_tasks_away_count($rows, $events, array(6 => array(2)), array(5 => 31, 6 => 31), $today);
	};
	$none = array('count' => 0, 'from' => '', 'user_ids' => array());

	pg_assert_same($none, $count(array()), 'no task');
	pg_assert_same($none, $count(array($row(1, 5, null, '2027-01-08'), $row(2, 6, null, '2027-01-05'))), 'another day, another person');
	pg_assert_same(array('count' => 1, 'from' => '2027-01-05', 'user_ids' => array(5)), $count(array($row(1, 5, null, '2027-01-05'))), 'due while away');
	pg_assert_same(array('count' => 1, 'from' => '2027-01-06', 'user_ids' => array(5)), $count(array($row(1, 5, '2027-01-04', '2027-01-06'))), 'away the whole of it');
	pg_assert_same($none, $count(array($row(1, 5, '2027-01-01', '2027-01-05'))), 'the work goes on the day left before the leave');
	pg_assert_same($none, $count(array($row(1, 5, null, '2027-01-07'))), 'a holiday is nobody away');
	pg_assert_same($none, $count(array($row(1, 5, null, '2027-01-05')), '2027-01-06'), 'a day gone by');
	pg_assert_same(array('count' => 2, 'from' => '2027-01-05', 'user_ids' => array(5, 6)), $count(array(
		$row(1, 5, null, '2027-01-05'),
		$row(1, 6, null, '2027-01-05'),
		$row(3, 6, null, '2027-01-12'),
		$row(4, 5, null, null),
	)), 'a task counts once, a department\'s leave is its members\'');
}

function test_workspace_task_handover_what_makes_many_says_how_many()
{
	foreach (array('ws_template_apply', 'ws_board_import_finish') as $name) {
		$source = pg_test_function_source($name);
		pg_assert_same(1, substr_count($source, 'ws_tasks_away_told('), $name . ' counts once, after the last task');
		pg_assert_contains("if (\$away['count'] > 0)", $source, $name . ' says nothing for none');
	}

	$source = pg_test_function_source('ws_tasks_away_told');
	pg_assert_same(2, substr_count($source, 'db_items('), 'one read of the tasks, one of the departments, whatever their number');
	pg_assert_false((bool) preg_match('/ws_task\(|ws_assignment_check\(|ws_task_handover/', $source), 'nothing is asked task by task');
	pg_assert_contains("&clashes=1", $source, 'the way to the plan\'s list');
	pg_assert_contains("params().clashes === '1'", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'), 'which the plan opens');
}
