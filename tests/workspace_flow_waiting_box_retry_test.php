<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a flow's box that waits for somebody else's work and fails
 * (includes/workspace/flow_retry.php): the boxes "Complete with an
 * assistant", "Ask an agent", "Ask Pinegrap AI" and "Write a post" wait for
 * their next try while their settings leave one, two requests that see the
 * same failure write one try, an answer of an earlier try changes nothing,
 * and a try that may have changed something, or that a person ended, is not
 * repeated. The functions run on one row kept in memory, whose UPDATE is
 * read for its conditions.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_failure_reason.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_jobs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_agent_box.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_ai_box.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_retry.php');
require_once(__DIR__ . '/helpers/function_text.php');

// The one row, the requests and what was written.
class PgTestWaitingBox
{
	public static $row = array();
	public static $rows = 0;
	public static $config = array();
	public static $routed = true;
	public static $requests = array();
	public static $changes = 0;
	public static $writes = 0;

	public static function start($config, $row = array(), $routed = true)
	{
		self::$row = $row + array('id' => 5, 'run_id' => 3, 'node_id' => 'box', 'status' => 'waiting', 'outcome' => '', 'attempt' => 1, 'claimed_at' => time(),
			'wait_key' => 'assist:11', 'effect' => 'assist:11', 'wake_at' => 0, 'result' => '{"text":"Waits."}');
		self::$config = $config;
		self::$routed = $routed;
		self::$requests = array();
		self::$changes = 0;
		self::$writes = 0;
	}

	// An UPDATE as MySQL does it: written only where each condition holds.
	public static function write($sql)
	{
		self::$rows = 0;

		if (strpos($sql, 'UPDATE ws_ai_requests') === 0) {
			foreach (self::$requests as $index => $request) {
				if (in_array($request['status'], array('queued', 'sent'), true) && ((int) $request['claimed_at'] === 0)) {
					self::$requests[$index]['status'] = 'cancelled';
					self::$rows = 1;
				}
			}

			return true;
		}

		if (strpos($sql, 'UPDATE ws_flow_run_steps') !== 0) {
			return true;
		}

		$at = strrpos($sql, ' WHERE ');
		preg_match_all("/(\w+) = '((?:[^'\\\\]|\\\\.)*)'/", substr($sql, $at), $conditions, PREG_SET_ORDER);

		foreach ($conditions as $condition) {
			if ((string) self::$row[$condition[1]] !== stripslashes($condition[2])) {
				return true;
			}
		}

		preg_match_all("/(\w+) = '((?:[^'\\\\]|\\\\.)*)'/", substr($sql, 0, $at), $values, PREG_SET_ORDER);

		foreach ($values as $value) {
			self::$row[$value[1]] = stripslashes($value[2]);
		}

		self::$rows = 1;
		self::$writes++;

		return true;
	}
}

// The product's functions beside a database of one row.
function workspace_flow_waiting_box_retry_load()
{
	static $loaded = false;

	if ($loaded) {
		return;
	}

	$loaded = true;
	$own = 'class db { public static $con = null; }'
		. 'function mysqli_affected_rows($con) { return \PgTestWaitingBox::$rows; }'
		. 'function e($text) { return addslashes((string) $text); }'
		. 'function db($sql) { return \PgTestWaitingBox::write(trim($sql)); }'
		. 'function db_value($sql) { return (strpos($sql, "ws_ai_changes") !== false) ? \PgTestWaitingBox::$changes : 0; }'
		. 'function db_items($sql) { return (strpos($sql, "FROM ws_ai_requests") !== false) ? \PgTestWaitingBox::$requests : array(); }'
		. 'function db_item($sql) { if (strpos($sql, "FROM ws_ai_requests") !== false) { return \PgTestWaitingBox::$requests[0] ?? null; }'
		. ' $row = \PgTestWaitingBox::$row; return (($row["status"] === "waiting") && (strpos($sql, "\'" . $row["wait_key"] . "\'") !== false)) ? $row : null; }'
		. 'function ws_flow_run($id) { return array("id" => 3, "status" => "waiting"); }'
		. 'function ws_flow_run_graph($run) { return array("nodes" => array(array("id" => "box", "kind" => "assist", "config" => \PgTestWaitingBox::$config)),'
		. ' "edges" => \PgTestWaitingBox::$routed ? array(array("from" => "box", "to" => "end", "on" => "failed")) : array()); }'
		. 'function ws_flow_run_touch($id) {} function ws_flow_run_refresh($id) {} function ws_flow_run_announce_waiting($id, $key) {}'
		. 'function ws_ai_viewer($id) { return null; } function ws_message_touch($id) {} function ws_step_agent_handle($id) { return "ada"; } function ws_message($id) { return null; } function ws_assist_bulk_more($where) { return 0; }'
		. 'function ws_step_ai_queue($id = 0) { return array(); }';

	eval('namespace PgTestWaitingBoxRun; use \Closure;' . $own . implode("\n", pg_test_functions_followed(array('ws_flow_step_settle', 'ws_flow_retry_wait', 'ws_flow_step_fail', 'ws_flow_again_job', 'ws_flow_again_request', 'ws_assist_step_settle',
		'ws_step_agent_settle', 'ws_step_agent_timeout', 'ws_step_agent_failed', 'ws_step_agent_recheck', 'ws_step_ai_recheck'), $own)));
}

// A failed job of the box, as ws_assist_step_settle() takes it.
function workspace_flow_waiting_box_retry_job($id = 11, $given = array())
{
	return $given + array('id' => $id, 'step_id' => 5, 'actor_id' => 1, 'outcome' => 'failed', 'error' => 'No answer.', 'config' => '{}', 'log' => '', 'summary' => '', 'message_id' => 0,
		'started_at' => 0, 'finished_at' => 0, 'tokens_in' => 0, 'tokens_out' => 0, 'tokens_cached' => 0, 'looked' => 0, 'skipped' => 0, 'proposed' => 0, 'applied' => 0, 'rejected' => 0, 'questions' => 0, 'left_over' => 0);
}

// The job failed: the box waits for its second try, keyed by its moment and
// no longer by the job, and the arrow on failed is taken after the last one.
function test_workspace_flow_waiting_box_retry_failed_job_tries_again()
{
	workspace_flow_waiting_box_retry_load();
	PgTestWaitingBox::start(array('retry' => 1, 'retry_after' => 5));

	pg_assert_true(\PgTestWaitingBoxRun\ws_assist_step_settle(workspace_flow_waiting_box_retry_job()));
	pg_assert_same('waiting', PgTestWaitingBox::$row['status']);
	pg_assert_same('', PgTestWaitingBox::$row['effect'], 'it forgets the first job');

	$until = ws_flow_retry_key_until(PgTestWaitingBox::$row['wait_key']);

	pg_assert_true(abs($until - time() - 300) < 5, 'after the box\'s own minutes');
	pg_assert_same((string) $until, PgTestWaitingBox::$row['wake_at']);

	// The second try, with a job of its own, fails too.
	PgTestWaitingBox::$row = array('attempt' => 2, 'wait_key' => 'assist:12', 'effect' => 'assist:12') + PgTestWaitingBox::$row;
	\PgTestWaitingBoxRun\ws_assist_step_settle(workspace_flow_waiting_box_retry_job(12, array('error' => 'Again none.')));

	pg_assert_same(array('done', 'failed'), array(PgTestWaitingBox::$row['status'], PgTestWaitingBox::$row['outcome']), 'the tries are used: the arrow on failed');
	pg_assert_same(1, count(ws_flow_earlier(PgTestWaitingBox::$row['result'])));

	$shown = ws_flow_text_with_reason(ws_flow_result_text(PgTestWaitingBox::$row['result']), 'done', PgTestWaitingBox::$row['result'], true);

	pg_assert_contains('Again none.', $shown);
	pg_assert_contains('No answer.', $shown, 'the run names the first try too');
	pg_assert_false(strpos(ws_flow_text_with_reason('It failed.', 'done', PgTestWaitingBox::$row['result'], false), 'No answer.') !== false, 'not to who may not change the flow');
}

// Without tries set the box fails at once; with no arrow the run fails.
function test_workspace_flow_waiting_box_retry_only_when_set()
{
	workspace_flow_waiting_box_retry_load();
	PgTestWaitingBox::start(array(), array(), false);
	\PgTestWaitingBoxRun\ws_assist_step_settle(workspace_flow_waiting_box_retry_job());
	pg_assert_same(array('failed', 'failed'), array(PgTestWaitingBox::$row['status'], PgTestWaitingBox::$row['outcome']));
}

// Two runners read the same waiting box and see the same failure: one try is
// written, and neither ends the box over the other's.
function test_workspace_flow_waiting_box_retry_two_runners_one_try()
{
	workspace_flow_waiting_box_retry_load();
	PgTestWaitingBox::start(array('retry' => 3, 'retry_after' => 5));

	$read = PgTestWaitingBox::$row;

	\PgTestWaitingBoxRun\ws_flow_step_fail($read, 'waiting', 'No answer.');
	$kept = PgTestWaitingBox::$row;
	\PgTestWaitingBoxRun\ws_flow_step_fail($read, 'waiting', 'No answer.');

	pg_assert_same(1, PgTestWaitingBox::$writes);
	pg_assert_same($kept, PgTestWaitingBox::$row);
	pg_assert_same(1, count(ws_flow_earlier($kept['result'])), 'one try is counted');

	// Nor does one that finds a reason against the next try.
	\PgTestWaitingBoxRun\ws_flow_step_fail($read, 'waiting', 'No answer.', array(), 'Not again.');
	pg_assert_same($kept, PgTestWaitingBox::$row);
}

// The first try's answer comes late: neither while the box waits for its
// next try nor once that try waits, on another key or, for Pinegrap AI, on
// the box's own key again.
function test_workspace_flow_waiting_box_retry_late_answer_changes_nothing()
{
	workspace_flow_waiting_box_retry_load();

	foreach (array('assist:12', 'ai:5') as $key) {
		PgTestWaitingBox::start(array('retry' => 1, 'retry_after' => 5), array('wait_key' => ($key === 'ai:5') ? $key : 'assist:11'));
		$read = PgTestWaitingBox::$row;

		\PgTestWaitingBoxRun\ws_flow_step_fail($read, 'waiting', 'No answer.');
		$kept = PgTestWaitingBox::$row;
		pg_assert_false(\PgTestWaitingBoxRun\ws_flow_step_settle($read, 'waiting', 'done', 'done', 'Late.'), 'while it waits for its next try');
		pg_assert_same($kept, PgTestWaitingBox::$row);

		PgTestWaitingBox::$row = array('attempt' => 2, 'wait_key' => $key) + $kept;
		pg_assert_false(\PgTestWaitingBoxRun\ws_flow_step_settle($read, 'waiting', 'done', 'done', 'Late.'), 'while the second try waits on ' . $key);
		pg_assert_same('waiting', PgTestWaitingBox::$row['status']);
		pg_assert_true(\PgTestWaitingBoxRun\ws_flow_step_settle(PgTestWaitingBox::$row, 'waiting', 'done', 'done', 'In time.'), 'the second try\'s own answer is taken');
	}
}

// What the first job did decides whether there is a second.
function test_workspace_flow_waiting_box_retry_not_after_a_change()
{
	$request = array('agent' => 'ai', 'status' => 'failed', 'claimed_at' => 5, 'answered_at' => 9);
	$job = workspace_flow_waiting_box_retry_job();

	pg_assert_same('', ws_flow_again_job_why($job, array($request), 0));
	pg_assert_same('changed', ws_flow_again_job_why($job, array($request), 1));
	pg_assert_same('changed', ws_flow_again_job_why(array('config' => '{"token_budget":0,"live_edits":[12]}') + $job, array($request), 0), 'it wrote on a page that is live');
	pg_assert_same('', ws_flow_again_job_why($job, array(array('agent' => 'model:4') + $request), 0));

	// An outside assistant that took the job up works with a key of its own.
	foreach (array('claude', 'agent:4', 'mcp:4') as $agent) {
		pg_assert_same('unknown', ws_flow_again_job_why($job, array(array('agent' => $agent) + $request), 0), $agent);
		pg_assert_same('', ws_flow_again_job_why($job, array(array('agent' => $agent, 'claimed_at' => 0) + $request), 0), $agent . ' never took it up');
	}

	// A person's Cancel keeps its moment; a request nobody took up has none.
	pg_assert_same('person', ws_flow_again_job_why($job, array(array('status' => 'cancelled') + $request), 0));
	pg_assert_same('', ws_flow_again_job_why($job, array(array('status' => 'cancelled', 'answered_at' => 0) + $request), 0));

	// The tries share one budget.
	$spent = workspace_flow_waiting_box_retry_job(11, array('config' => '{"token_budget":1000}', 'tokens_in' => 900, 'tokens_out' => 100));
	pg_assert_same('budget', ws_flow_again_job_why($spent, array($request), 0));
	pg_assert_same('', ws_flow_again_job_why(array('tokens_out' => 0) + $spent, array($request), 0));
	pg_assert_same(100, ws_flow_again_budget(array('tokens_out' => 0) + $spent));

	// The box says why, and leaves on failed at its first try.
	workspace_flow_waiting_box_retry_load();
	PgTestWaitingBox::start(array('retry' => 2, 'retry_after' => 5));
	PgTestWaitingBox::$changes = 1;
	\PgTestWaitingBoxRun\ws_assist_step_settle($job);
	pg_assert_same('done', PgTestWaitingBox::$row['status']);
	pg_assert_contains(ws_flow_again_sentence('changed'), ws_flow_result_text(PgTestWaitingBox::$row['result']));
}

// "Ask an agent" past its hours: a request still in the queue is withdrawn
// and asked again; one the agent took up, or a person cancelled, is not.
function test_workspace_flow_waiting_box_retry_agent()
{
	workspace_flow_waiting_box_retry_load();

	$config = array('agent_id' => 4, 'channel_id' => 2, 'prompt' => 'Do it', 'closes_in' => 1, 'retry' => 1, 'retry_after' => 5);
	$request = array('id' => 40, 'message_id' => 0, 'agent' => 'agent:4', 'status' => 'queued', 'claimed_at' => 0, 'answered_at' => 0, 'requested_by' => 1, 'error' => '');
	$asked = array('wait_key' => 'agent:40', 'claimed_at' => time() - 7200);

	PgTestWaitingBox::start($config, $asked);
	PgTestWaitingBox::$requests = array($request);
	$read = PgTestWaitingBox::$row;

	pg_assert_true(\PgTestWaitingBoxRun\ws_step_agent_recheck($read));
	pg_assert_true(ws_flow_retry_key_until(PgTestWaitingBox::$row['wait_key']) > 0, 'asked again');
	pg_assert_same('cancelled', PgTestWaitingBox::$requests[0]['status'], 'the agent does not do both');

	$kept = PgTestWaitingBox::$row;
	\PgTestWaitingBoxRun\ws_step_agent_recheck($read);
	pg_assert_same($kept, PgTestWaitingBox::$row, 'a second look at that moment');

	PgTestWaitingBox::start($config, $asked);
	PgTestWaitingBox::$requests = array(array('status' => 'running', 'claimed_at' => 9) + $request);
	\PgTestWaitingBoxRun\ws_step_agent_recheck(PgTestWaitingBox::$row);
	pg_assert_same('done', PgTestWaitingBox::$row['status']);
	pg_assert_contains(ws_flow_again_sentence('unknown'), ws_flow_result_text(PgTestWaitingBox::$row['result']));
	pg_assert_same('running', PgTestWaitingBox::$requests[0]['status'], 'the agent\'s work is left');

	PgTestWaitingBox::start($config, array('claimed_at' => time()) + $asked);
	PgTestWaitingBox::$requests = array(array('status' => 'cancelled', 'answered_at' => time()) + $request);
	\PgTestWaitingBoxRun\ws_step_agent_settle(PgTestWaitingBox::$row);
	pg_assert_same('done', PgTestWaitingBox::$row['status'], 'a person\'s Cancel is no failure to repeat');

	// A model assistant that never got an answer out of its service did
	// nothing; one that spoke may have used its tools.
	$model = array('agent' => 'model:4', 'status' => 'failed', 'claimed_at' => 9);
	pg_assert_same('', ws_flow_again_request_why($model));
	pg_assert_same('unknown', ws_flow_again_request_why($model + array('tokens_in' => 10)));

	// A box without tries leaves the queue alone.
	PgTestWaitingBox::start(array('retry' => 0) + $config, $asked);
	PgTestWaitingBox::$requests = array($request);
	\PgTestWaitingBoxRun\ws_step_agent_recheck(PgTestWaitingBox::$row);
	pg_assert_same(array('done', 'queued'), array(PgTestWaitingBox::$row['status'], PgTestWaitingBox::$requests[0]['status']));
}

// "Ask Pinegrap AI" past its hours, and the wait of its second try, which
// counts from that try's claim.
function test_workspace_flow_waiting_box_retry_pinegrap_ai()
{
	workspace_flow_waiting_box_retry_load();
	PgTestWaitingBox::start(array('mode' => 'write', 'prompt' => 'Say', 'closes_in' => 1, 'retry' => 1, 'retry_after' => 5), array('wait_key' => 'ai:5', 'effect' => 'ai:5', 'claimed_at' => time() - 7200));

	\PgTestWaitingBoxRun\ws_step_ai_recheck(PgTestWaitingBox::$row);
	pg_assert_true(ws_flow_retry_key_until(PgTestWaitingBox::$row['wait_key']) > 0);

	PgTestWaitingBox::$row = array('attempt' => 2, 'wait_key' => 'ai:5', 'effect' => 'ai:5', 'claimed_at' => time()) + PgTestWaitingBox::$row;
	pg_assert_false(\PgTestWaitingBoxRun\ws_step_ai_recheck(PgTestWaitingBox::$row), 'it waits its hours again');
	pg_assert_same(1, count(ws_flow_earlier(PgTestWaitingBox::$row['result'])), 'the try before stays named while it waits');
}

// The parts read from the source: the job of the second try, the looks that
// follow a failure, and the boxes that must stay as they were.
function test_workspace_flow_waiting_box_retry_wiring()
{
	$start = pg_test_function_source('ws_assist_job_start');

	pg_assert_contains('ws_flow_again_job($before)', $start, 'the job before is asked again as the next one starts');
	pg_assert_true(strpos($start, 'ws_flow_again_job($before)') < strpos($start, 'INSERT INTO ws_assist_jobs'));
	pg_assert_contains("max(1, ws_flow_again_budget(\$before))", $start);
	pg_assert_contains("\$config['list_after']", $start);
	pg_assert_contains("\$config['list_after']", pg_test_function_source('ws_assist_list_take'), 'a failed list takes its records again');

	// The look that made the box wait for its next try does not move that
	// moment an hour on.
	$look = pg_test_function_source('ws_assist_recheck');
	pg_assert_same(2, substr_count($look, '!ws_assist_step_waits($step)'));
	pg_assert_same(2, substr_count($look, "ws_flow_step_same_wait(\$step, 'waiting')"));

	foreach (array('ws_step_ai_ask_later', 'ws_step_agent_recheck') as $name) {
		pg_assert_contains("ws_flow_step_same_wait(\$step, 'waiting')", pg_test_function_source($name), $name);
	}

	pg_assert_contains("AND attempt = '", pg_test_function_source('ws_step_post_box_claim'), 'the first try\'s answer writes no post for the second');

	// A person's decision, and a task or an approval that ended, is no
	// failure to repeat.
	foreach (array('ws_flow_approval_recheck', 'ws_flow_step_recheck', 'ws_flow_delay_recheck') as $name) {
		pg_assert_false(strpos(pg_test_function_source($name), 'ws_flow_step_fail(') !== false, $name);
	}
}
