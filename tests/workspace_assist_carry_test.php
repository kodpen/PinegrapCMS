<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the assistants' requests the general job carries on
 * (includes/workspace/assist_carry.php): how long a tick may call, what only
 * waits for its next tick and is no failure, the time at work a job's
 * "Longest time" is held against, one carrier at a time, and where the work
 * is called from.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_carry.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// a tick begins calls for half of what the server leaves it, and none that would be cut off
function test_workspace_assist_carry_budget()
{
	pg_assert_same(240, ws_requests_carry_budget(480, true), 'the command line without a limit');
	pg_assert_same(20, ws_requests_carry_budget(480, false), 'a web request');
	pg_assert_same(12, ws_requests_carry_budget(24, true), 'a host that allows thirty seconds');
	pg_assert_same(0, ws_requests_carry_budget(9, true), 'too little left for a call');
	pg_assert_same(0, ws_requests_carry_budget(1, false));
}

// a request nobody has gone on with waits; only a day without a step gives it up
function test_workspace_assist_carry_waits_is_no_failure()
{
	$now = 1800000000;
	$row = array('sent_at' => $now - 3 * 3600, 'claimed_at' => $now - 4 * 3600, 'ai_attempts' => 0, 'assist_job_id' => 7);

	pg_assert_true(ws_request_waits_carrier($row, $now), 'its last call came back three hours ago');
	pg_assert_true(ws_request_waits_carrier(array('ai_attempts' => 1) + $row, $now), 'a job\'s call that was cut off is made again');
	pg_assert_false(ws_request_waits_carrier(array('ai_attempts' => 1, 'assist_job_id' => 0) + $row, $now), 'a person\'s question whose call hangs');
	pg_assert_false(ws_request_waits_carrier(array('sent_at' => $now - 86401, 'claimed_at' => 0) + $row, $now), 'a day without a step');
	pg_assert_false(ws_request_waits_carrier(array('sent_at' => $now - 3600), $now), 'a row that does not say');

	$agent = array('door_failures' => 0, 'door_last_knock' => 0);
	pg_assert_false(ws_model_request_stale($row, $agent, $now), 'a model assistant\'s too');
	pg_assert_true(ws_model_request_stale($row, null, $now), 'one whose assistant is gone');

	foreach (array('ws_ai_watchdog', 'ws_model_request_stale') as $function) {
		pg_assert_contains('ws_request_waits_carrier($row, $now)', pg_test_function_source($function), $function . '()');
	}
}

// "Longest time" is the time an assistant worked; the wait between two ticks does not end a run
function test_workspace_assist_carry_time_at_work()
{
	$now = 1800000000;
	$job = array('status' => 'running', 'started_at' => $now - 6 * 3600, 'config' => json_encode(array('time' => 1800, 'worked' => 90, 'worked_last' => array(5, 90))));
	$request = array('id' => 5, 'agent' => 'ai', 'status' => 'running', 'created_at' => $now - 6 * 3600, 'claimed_at' => $now - 6 * 3600, 'sent_at' => $now - 3600);

	pg_assert_same('wait', ws_assist_recheck_verdict($job, $request, $now), 'six hours after its start with cron once an hour');
	pg_assert_same('wait', ws_assist_recheck_verdict($job, array('agent' => 'model:3') + $request, $now));
	pg_assert_same('time', ws_assist_recheck_verdict($job, array('agent' => 'claude') + $request, $now), 'one that works elsewhere goes by the clock');
	pg_assert_same('stale', ws_assist_recheck_verdict($job, array('sent_at' => 0, 'claimed_at' => 0, 'created_at' => $now - 86400) + $request, $now), 'a day without a step');

	$job['config'] = json_encode(array('time' => 1800, 'worked' => 2000, 'worked_last' => array(5, 1800)));
	pg_assert_same('time', ws_assist_recheck_verdict($job, $request, $now), 'half an hour at work');
	pg_assert_same('wait', ws_assist_recheck_verdict($job, array('id' => 6) + $request, $now), 'a further request has its own time');
}

// "If it does not answer" passes no job on while it answers
function test_workspace_assist_carry_fallback()
{
	$now = 1800000000;
	$config = array('assistant' => 'ai', 'fallback' => array('assistant' => 'model:4', 'after' => 15));
	$request = array('id' => 9, 'agent' => 'ai', 'status' => 'running', 'message_id' => 0, 'note_text' => 'Look after the blog', 'created_at' => $now - 7200,
		'claimed_at' => $now - 7200, 'sent_at' => $now - 3600, 'ai_steps' => 3, 'ai_attempts' => 0);

	pg_assert_false(ws_assist_fallback_due($config, $request, $now), 'three answers came, the next call waits for a tick');
	pg_assert_true(ws_assist_fallback_due($config, array('ai_attempts' => 1) + $request, $now), 'its call brings no answer');
	pg_assert_true(ws_assist_fallback_due($config, array('ai_steps' => 0) + $request, $now), 'none ever came');
}

// two callers at once: one is in, the other leaves at once
function test_workspace_assist_carry_one_carrier()
{
	$dir = sys_get_temp_dir() . '/pg_carry_' . getmypid();
	mkdir($dir . '/data', 0755, true);
	$command = array(PHP_BINARY, __DIR__ . '/helpers/request_carry_lock_run.php', $dir, PG_FUNCTIONS_DIR . '/includes/workspace/run_lock.php');
	$start = function ($seconds) use ($command) {
		$pipes = array();
		$process = proc_open('exec ' . implode(' ', array_map('escapeshellarg', array_merge($command, array($seconds)))), array(1 => array('pipe', 'w')), $pipes);

		return array($process, $pipes[1]);
	};
	$end = function ($caller) {
		$said = stream_get_contents($caller[1]);
		fclose($caller[1]);
		proc_close($caller[0]);

		return $said;
	};

	$tick = $start('30');
	pg_assert_same('in', fread($tick[1], 2), 'the general job carries on');
	pg_assert_same('busy', $end($start('0')), 'the next tick or an open screen finds it under way');
	proc_terminate($tick[0], 9);
	fclose($tick[1]);
	proc_close($tick[0]);

	// Killed with its process, it is let go.
	for ($try = 0; ($try < 50) && (($said = $end($start('0'))) === 'busy'); $try++) {
		usleep(100000);
	}

	pg_assert_same('in', $said, 'the tick after one that was killed goes on');

	array_map('unlink', glob($dir . '/data/assistant_talk/*'));
	rmdir($dir . '/data/assistant_talk');
	rmdir($dir . '/data');
	rmdir($dir);
}

// the general job carries on last of all; the command line leaves its work to it
function test_workspace_assist_carry_is_called()
{
	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');
	pg_assert_true(strpos($job, 'ws_requests_carry_later();') > strpos($job, "pg_job_part('site_keeper_published');"), 'after the scheduled actions');
	pg_assert_true(strpos($job, 'ws_carry_upkeep(time());') < strpos($job, 'pg_job_parts_done();'));

	pg_assert_contains('ws_requests_carry_later(false)', pg_test_function_source('ws_assist_kick_later'));
	pg_assert_contains('ws_requests_carry_later(false)', pg_test_function_source('ws_ai_job'));
	pg_assert_contains('pg_demo() || pg_maintenance_active()', pg_test_function_source('ws_requests_carry_may'));

	// Twenty calls end a round, not the tick: a model assistant's round reads "idle".
	$carry = pg_test_function_source('ws_requests_carry');
	pg_assert_contains('$stand !== $was', $carry);
	pg_assert_false(strpos($carry, "'working'"), 'not by the status of the round');

	// Its sweeps stand back while the Workspace's scheduled job does them.
	pg_assert_contains("job_name = 'workspace_recurring_job'", pg_test_function_source('ws_carry_upkeep'));

	pg_assert_same('Waits for the next scheduled run', ws_assist_record_sentence(array('kind' => 'waits_tick', 'values' => array()), array('title' => 'strval', 'place' => 'strval'))['text']);
}

// "Longest time" is held against the time at work, a trial's too; an
// assistant that works elsewhere has the clock alone.
function test_workspace_assist_carry_time_used()
{
	$job = array('assistant' => 'ai', 'started_at' => 1000);

	pg_assert_same(286, ws_assist_time_used($job, array('worked' => 286), 9000));
	pg_assert_same(0, ws_assist_time_used($job, array(), 9000), 'only waited');
	pg_assert_same(286, ws_assist_time_used(array('assistant' => 'model:3') + $job, array('worked' => 286), 9000));
	pg_assert_same(8000, ws_assist_time_used(array('assistant' => 'claude') + $job, array('worked' => 286), 9000));

	pg_assert_contains('ws_assist_time_used(', pg_test_function_source('ws_assist_trial_read'));
	pg_assert_contains('ws_assist_time_used(', pg_test_function_source('ws_assist_job_advance'));
}
