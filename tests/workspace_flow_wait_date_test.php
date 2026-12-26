<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The sentence a waiting box of a flow keeps
 * (includes/workspace/flow_runs.php): it is written once and read on later
 * days, in the run view, the API's run answer and a webhook, so it names the
 * date and the clock in the site's own form, never Today or Tomorrow. The
 * Wait box, the look that ends it, a box that tries again and a task box
 * with a timeout run here on a clock of their own, moved over midnight,
 * their database writes kept in a list.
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
require_once(__DIR__ . '/helpers/function_text.php');

// The clock of the functions below and what they wrote.
class PgTestFlowWait
{
	public static $now = 0;
	public static $kept = array();
}

// The functions that keep a sentence, read into a namespace whose clock is
// the test's and whose database only keeps what is written.
function ws_flow_wait_date_test_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	$own = 'class db { public static $con = null; }'
		. 'function time() { return \PgTestFlowWait::$now; }'
		. 'function date($format, $time = null) { return \date($format, ($time === null) ? \PgTestFlowWait::$now : $time); }'
		. 'function strtotime($text, $base = null) { return \strtotime($text, ($base === null) ? \PgTestFlowWait::$now : $base); }'
		. 'function mysqli_affected_rows($con) { return 1; }'
		. 'function e($text) { return $text; }'
		. 'function db($sql) { \PgTestFlowWait::$kept[] = $sql; return true; }'
		. 'function ws_flow_result_pack($text, $data = array()) { return "<" . $text . ">"; }'
		. 'function ws_flow_step_settle($step, $from, $status, $outcome, $text, $data = array()) { \PgTestFlowWait::$kept[] = "<" . $text . ">"; return true; }'
		. 'function ws_flow_run($id) { return array("id" => $id, "status" => "waiting"); }'
		. 'function ws_flow_run_refresh($id) {}'
		. 'function ws_flow_run_announce_waiting($id, $key) {}'
		. 'function ws_events_awaited($again) {}'
		. 'function ws_flow_run_context($run) { return array(); }'
		. 'function ws_flow_run_graph($run) { return array("nodes" => array(), "edges" => array()); }'
		. 'function ws_flow_run_channel_id($run) { return 0; }'
		. 'function ws_step_run_values() { return array(); }'
		. 'function ws_step_action_row() { return array(); }'
		. 'function ws_step_run_anchor($context) { return array(); }'
		. 'function ws_step_trigger_context($context) { return array(); }'
		. 'function ws_flow_task_texts($config, $values, $fill) { return array("title" => "Call", "description" => ""); }'
		. 'function ws_flow_box_unique_name($graph, $node) { return "Call"; }'
		. 'function ws_flow_step_task_find() { return 7; }';

	// The two labels are read in too, so they see the same clock.
	eval('namespace PgTestFlowWaitRun;' . $own . implode("\n", pg_test_functions_followed(array('ws_scheduled_moment', 'ws_time_label', 'pg_short_time_text', 'ws_flow_delay_run', 'ws_flow_delay_recheck', 'ws_flow_retry_wait', 'ws_flow_step_task'), $own)));
}

// The sentence of the last write that kept one.
function ws_flow_wait_date_test_kept($run)
{
	PgTestFlowWait::$kept = array();
	$run();

	return preg_match('/<(.*)>/s', implode("\n", PgTestFlowWait::$kept), $match) ? $match[1] : '';
}

// The moment as the site writes it: the run's own settings, whatever they are.
function ws_flow_wait_date_test_moment($time)
{
	return pg_short_time_text($time);
}

// Neither a day by its distance nor a moment whose date is left out.
function ws_flow_wait_date_test_no_relative($text)
{
	foreach (array('Today', 'Tomorrow', 'Yesterday') as $word) {
		pg_assert_false(strpos($text, lang($word)) !== false, $text);
	}
}

function test_workspace_flow_wait_date_delay_box()
{
	ws_flow_wait_date_test_load();

	// Half an hour before midnight, a wait of ten hours: 09:30 the next day.
	PgTestFlowWait::$now = mktime(23, 30, 0, 12, 23, 2026);
	$until = mktime(9, 30, 0, 12, 24, 2026);
	$step = array('id' => 5, 'run_id' => 3, 'wait_key' => ws_flow_delay_key($until));
	$node = array('config' => array('mode' => 'for', 'amount' => 10, 'unit' => 'hours'));

	$waits = ws_flow_wait_date_test_kept(function () use ($step, $node) {
		\PgTestFlowWaitRun\ws_flow_delay_run($step, $node);
	});

	pg_assert_same(lang(array('string' => 'Waits until {var:1}.', 'vars' => ws_flow_wait_date_test_moment($until))), $waits);
	ws_flow_wait_date_test_no_relative($waits);

	// Over midnight, on the day itself: the same words for the same moment.
	PgTestFlowWait::$now = $until + 60;

	$waited = ws_flow_wait_date_test_kept(function () use ($step) {
		\PgTestFlowWaitRun\ws_flow_delay_recheck($step);
	});

	pg_assert_same(lang(array('string' => 'Waited until {var:1}.', 'vars' => ws_flow_wait_date_test_moment($until))), $waited);
	ws_flow_wait_date_test_no_relative($waited);
}

function test_workspace_flow_wait_date_retry()
{
	ws_flow_wait_date_test_load();

	PgTestFlowWait::$now = mktime(23, 50, 0, 12, 23, 2026);
	$until = mktime(0, 20, 0, 12, 24, 2026);

	$said = ws_flow_wait_date_test_kept(function () {
		\PgTestFlowWaitRun\ws_flow_retry_wait(array('id' => 5, 'run_id' => 3, 'attempt' => 1), array('config' => array('retry' => 2, 'retry_after' => 30)), 'It failed.');
	});

	pg_assert_same(lang(array('string' => '{var:1} Tries again at {var:2} (try {var:3} of {var:4}).', 'vars' => array('It failed.', ws_flow_wait_date_test_moment($until), 2, 3))), $said);
	ws_flow_wait_date_test_no_relative($said);
}

function test_workspace_flow_wait_date_task_deadline()
{
	ws_flow_wait_date_test_load();

	PgTestFlowWait::$now = mktime(23, 0, 0, 12, 23, 2026);
	$until = mktime(1, 0, 0, 12, 24, 2026);

	$said = ws_flow_wait_date_test_kept(function () {
		\PgTestFlowWaitRun\ws_flow_step_task(array('id' => 3), array('name' => 'Flow'), array('id' => 5, 'run_id' => 3, 'attempt' => 2, 'ready_at' => 1),
			array('id' => 'call', 'config' => array('title' => 'Call', 'timeout' => 2)), array('id' => 1));
	});

	pg_assert_contains(lang(array('string' => 'leaves on timeout at {var:1}', 'vars' => ws_flow_wait_date_test_moment($until))), $said);
	ws_flow_wait_date_test_no_relative($said);
}

// No sentence of this file is drawn at the moment it is read: none names a
// day by its distance.
function test_workspace_flow_wait_date_no_relative_label()
{
	$code = '';

	foreach (pg_test_source_tokens(substr(pg_test_lf((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php')), 5)) as $token) {
		$code .= is_array($token) ? $token[1] : $token;
	}

	foreach (array('ws_scheduled_moment', 'ws_time_label', 'ws_task_due_label') as $label) {
		pg_assert_false(strpos($code, $label . '(') !== false, $label);
	}
}
