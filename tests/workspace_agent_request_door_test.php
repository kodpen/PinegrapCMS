<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the application agent's request door
 * (includes/workspace/api_agent_requests.php): a request whose asking
 * message was deleted, and the progress note of a request taken again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

// The source of one function, for the routes that read and write the database.
function pg_test_agent_door_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1));
}

function test_workspace_agent_request_message_deleted()
{
	$row = array('id' => 7, 'message_id' => 40, 'task_id' => 0, 'assist_job_id' => 0);

	pg_assert_true(ws_agent_request_message_deleted($row, array('id' => 40, 'deleted_at' => 1700000000)), 'the asking message was deleted');
	pg_assert_false(ws_agent_request_message_deleted($row, array('id' => 40, 'deleted_at' => 0)), 'the message stands');
	pg_assert_false(ws_agent_request_message_deleted($row, null), 'no row read: left to the other checks');
	pg_assert_false(ws_agent_request_message_deleted(array('message_id' => 0) + $row, array('id' => 0, 'deleted_at' => 5)), 'a wake has no message');
	pg_assert_false(ws_agent_request_message_deleted(array('task_id' => 3) + $row, array('id' => 40, 'deleted_at' => 5)), 'a task run has its own checks');
	pg_assert_false(ws_agent_request_message_deleted(array('assist_job_id' => 2) + $row, array('id' => 40, 'deleted_at' => 5)), 'a flow job has its own checks');
}

function test_workspace_agent_request_deleted_message_stops_claim_and_answer()
{
	pg_assert_contains('ws_api_agent_request_deleted_stop(', pg_test_agent_door_source('ws_api_agent_request_claim'), 'a claim of a request whose message was deleted is refused');
	pg_assert_contains('ws_api_agent_request_deleted_stop(', pg_test_agent_door_source('ws_api_agent_request_answer'), 'so is its answer');

	$stop = pg_test_agent_door_source('ws_api_agent_request_deleted_stop');
	pg_assert_contains('ws_agent_request_cancel(', $stop, 'the request is cancelled, so it leaves the list');
	pg_assert_contains('api_dry_run_requested()', $stop, 'not on a dry run');
	pg_assert_contains("api_fail(409, 'closed'", $stop, 'answered as a closed request');
}

function test_workspace_agent_request_fail_not_told_under_deleted_message()
{
	pg_assert_contains('ws_agent_request_message_deleted(', pg_test_agent_door_source('ws_api_agent_request_fail'), 'no reason line under a deleted message');
}

function test_workspace_agent_request_claim_clears_old_progress()
{
	// A request the edit of its message put back in the queue keeps the
	// last run's note; the new claim starts without it.
	pg_assert_contains('ws_agent_progress_clear(', pg_test_agent_door_source('ws_api_agent_request_claim'), 'a new claim shows no note of the run before');
}
