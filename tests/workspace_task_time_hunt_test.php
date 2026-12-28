<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the timer guards of the workspace's task time
 * (includes/workspace/task_time.php: a Stop pressed on a task stops only
 * the timer running there, and a second timer started at the same moment
 * is stopped) and for the guarded tie of a new repeat to its task
 * (includes/workspace/recurrence.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/recurrence.php');

// A tab drawn before the timer moved to task 7 must not stop it from task 3.
function test_task_time_stop_only_on_the_task_pressed()
{
	$running = array('id' => 40, 'task_id' => 7, 'minutes' => 0, 'started_at' => 1700000000);

	pg_assert_true(ws_task_time_stops_here($running, 7));
	pg_assert_true(!ws_task_time_stops_here($running, 3), 'another task');
	pg_assert_true(ws_task_time_stops_here($running, 0), 'no task named: /timer stop');
	pg_assert_true(!ws_task_time_stops_here(null, 0), 'nothing running');
}

function test_task_time_extra_running_keeps_the_new_one()
{
	$rows = array(
		array('id' => 10, 'minutes' => 0, 'started_at' => 1700000000),
		array('id' => 11, 'minutes' => 0, 'started_at' => 1700000001),
		array('id' => 9, 'minutes' => 25, 'started_at' => 1699990000),
	);
	$extra = ws_task_time_extra_running($rows, 11);

	pg_assert_same(1, count($extra));
	pg_assert_same(10, (int) $extra[0]['id']);
	pg_assert_same(array(), ws_task_time_extra_running(array(), 11));
}

// The tie holds only while the task still has the series it was read with.
function test_recurrence_attach_where_guards_the_read_series()
{
	pg_assert_same("id = '5' AND COALESCE(recurrence_id, 0) = '0'", ws_recurrence_attach_where(5, null));
	pg_assert_same("id = '5' AND COALESCE(recurrence_id, 0) = '12'", ws_recurrence_attach_where('5', '12'));
}

// A task with no date is given today and read again before the tie: a series
// another save tied to it in between is not the one it was read with.
function test_recurrence_tie_counts_the_series_read_at_the_start()
{
	$source = '
namespace pg_repeat_run;
class db { public static $con = null; }
$row = array("id" => 7, "due_date" => null, "start_date" => null, "recurrence_id" => 0, "created_at" => 1767225600);
$tie = "";
function mysqli_insert_id($con) { return 12; }
function mysqli_affected_rows($con) { return 0; }
function lang($text) { return $text; }
function e($text) { return $text; }
function db($sql) { if (strpos($sql, "SET recurrence_id") !== false) { $GLOBALS["tie"] = trim(substr($sql, strpos($sql, "WHERE"))); } return true; }
function ws_task($id) { return array("due_date" => "2027-01-04", "recurrence_id" => 11) + $GLOBALS["row"]; }
function ws_recurrence($id) { return null; }
function ws_recurrence_has_lead() { return false; }
function ws_recurrence_save_check($viewer, $task, $data, $before = null) { return array("ok" => true, "error" => "", "field" => "", "rule" => array("frequency" => "weekly", "interval_count" => 1, "weekdays" => 0, "end_date" => null)); }
function ws_recurrence_stands($series, $task, $rule, $before = null) { return false; }
function ws_recurrence_task_after($task, $data, $before = null) { return array("due_date" => "2027-01-04") + $task; }
function ws_task_occurrence_date($task) { return "2027-01-04"; }
function ws_recurrence_base_date($task) { return "2027-01-04"; }
function ws_recurrence_kept_anchor($series, $rule, $date) { return $date; }
function ws_recurrence_lead($task) { return 0; }
function ws_recurrence_next($rule, $after, &$k) { $k = 1; return "2027-01-11"; }
' . pg_test_function_source('ws_recurrence_attach_where') . "\n" . pg_test_function_source('ws_recurrence_save') . '
ws_recurrence_save(array("id" => 1), $row, array("frequency" => "weekly"));
echo json_encode(array($tie));';
	$file = tempnam(sys_get_temp_dir(), 'pgrun');

	file_put_contents($file, "<?php" . $source);

	$out = trim((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1'));

	unlink($file);
	pg_assert_same('["WHERE id = \'7\' AND COALESCE(recurrence_id, 0) = \'0\'"]', $out);
}

// The drawer's timer row: Stop for a timer running on this task even when
// its person may no longer write time here (taken off the task), Start only
// for one who may.
function test_task_time_timer_offer_keeps_stop_for_a_timer_here()
{
	pg_assert_same('stop', ws_task_time_timer_offer(false, array('here' => true)), 'taken off the task, timer still here');
	pg_assert_same('stop', ws_task_time_timer_offer(true, array('here' => true)));
	pg_assert_same('start', ws_task_time_timer_offer(true, array('here' => false)), 'running elsewhere');
	pg_assert_same('start', ws_task_time_timer_offer(true, null));
	pg_assert_same('', ws_task_time_timer_offer(false, array('here' => false)));
	pg_assert_same('', ws_task_time_timer_offer(false, null));
}

// My time's running line says where the timer runs; the drawer's "Starting it
// here stops that one" belongs to a screen with a Start button.
function test_task_time_my_time_running_line_offers_no_start()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/screen.php');

	$strings = ws_task_time_js_strings();

	pg_assert_true(isset($strings['tt_running_on']), 'a sentence of its own');
	pg_assert_true(strpos($strings['tt_running_on'], '{1}') !== false);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_time.js');
	$start = strpos($source, 'function myTime(');
	$body = substr($source, $start, strpos($source, 'function boardTag(') - $start);

	pg_assert_true(strpos($body, "'tt_running_on'") !== false, 'My time uses it');
	pg_assert_true(strpos($body, "'tt_running_other'") === false, 'not the drawer\'s sentence');
}

// The time forms of the drawer: on a phone the duration and the day share a
// line and the note takes its own, so the duration's hint ("1s 30d, 90,
// 1:30") is not cut; a third of the drawer each from md up.
function test_task_time_forms_share_a_phone_line_by_two()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_task_time.js');
	$start = strpos($source, 'function addForm(');
	$body = substr($source, $start, strpos($source, 'function entryList(') - $start);

	pg_assert_true(strpos($body, "cell('col-4'") === false, 'no bare third on a phone');
	pg_assert_same(4, substr_count($body, "cell('col-6 md:col-4'"), 'duration and day, in both forms');
}

// The hour and minute words a task's estimate takes ("2 hours", "45 mins")
// are read when time is written too, not refused as unreadable.
function test_task_time_parse_reads_the_estimate_words()
{
	pg_assert_same(120, ws_task_time_parse('2 hours'));
	pg_assert_same(60, ws_task_time_parse('1 hour'));
	pg_assert_same(90, ws_task_time_parse('1.5 hrs'));
	pg_assert_same(30, ws_task_time_parse('30 mins'));
	pg_assert_same(45, ws_task_time_parse('45 minutes'));
	pg_assert_same(1, ws_task_time_parse('1 minute'));
	pg_assert_same(90, ws_task_time_parse('1 hour 30 minutes'));
	pg_assert_same(90, ws_task_time_parse('1 Hour 30 Mins'), 'upper case');
	pg_assert_same(0, ws_task_time_parse('2 days'), 'still no day unit');
	pg_assert_same(0, ws_task_time_parse('2 hoursx'));
}
