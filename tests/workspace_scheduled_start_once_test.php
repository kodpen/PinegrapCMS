<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for one start of a waiting start (includes/workspace/scheduled.php):
 * a row of ws_scheduled_queue whose request died is taken again, and what it
 * started must not happen a second time. A flow is started under a key that
 * names the row, the row remembers the run it began, a run that ended is
 * not repeated and an action that stopped half way is told as failed.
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

function test_workspace_scheduled_start_once_key_names_the_queue_row()
{
	$join = array('id' => '12', 'created_at' => '1764500000', 'taken_at' => '1764500010', 'context' => '{"newcomer":5,"channel_id":3}');

	pg_assert_same('queue:12-1764500000', ws_scheduled_queue_start_key($join));
	pg_assert_same(ws_scheduled_queue_start_key($join), ws_scheduled_queue_start_key(array('taken_at' => '1764500700') + $join), 'taken again, the key is the same');
	pg_assert_true(ws_scheduled_queue_start_key($join) !== ws_scheduled_queue_start_key(array('id' => '90', 'created_at' => '1775000000') + $join), 'the same newcomer joining again months later is another start');
	pg_assert_true(ws_scheduled_queue_start_key($join) !== ws_scheduled_queue_start_key(array('created_at' => '1775000000') + $join), 'nor does a number given again after the table was emptied');
	pg_assert_same('queue:13-1764500000', ws_scheduled_queue_start_key(array('id' => 13, 'created_at' => 1764500000, 'source_action_id' => 4, 'context' => null)), 'a start another action wrote');
	pg_assert_same('', ws_scheduled_queue_start_key(array('id' => 14, 'created_at' => 1764500000, 'context' => '{"event":"order.created","payload":{},"event_id":7}')), 'an event names its start itself');
}

function test_workspace_scheduled_start_once_row_remembers_its_run()
{
	$kept = ws_scheduled_queue_context_with_run('{"newcomer":5,"channel_id":3}', 77, true);

	pg_assert_same(array('newcomer' => 5, 'channel_id' => 3, 'run_id' => 77, 'run_anchor' => 1), json_decode($kept, true), 'what the start carried stays');
	pg_assert_same(array('run_id' => 77, 'run_anchor' => 0), json_decode(ws_scheduled_queue_context_with_run(null, 77, false), true), 'a start that carried nothing');
	pg_assert_same('', ws_scheduled_queue_context_with_run(json_encode(array('event' => 'x', 'payload' => str_repeat('a', 65525))), 77, true), 'one the column cannot hold is not written');
	pg_assert_contains('Ğ', ws_scheduled_queue_context_with_run('{"payload":{"name":"Ğ"}}', 77, true), 'letters are kept as they are, so the text does not grow');
}

function test_workspace_scheduled_start_once_what_a_row_taken_again_does()
{
	// What the run was begun as: an action converted into a flow meanwhile is
	// still one that may have posted.
	$flow = true;
	$action = false;

	pg_assert_same('run', ws_scheduled_queue_again(null, $action), 'nothing was begun');
	pg_assert_same('run', ws_scheduled_queue_again(null, $flow));
	pg_assert_same('done', ws_scheduled_queue_again(array('id' => 5, 'finished_at' => '1764500000'), $action), 'the run ended, only the row was not closed');
	pg_assert_same('done', ws_scheduled_queue_again(array('id' => 5, 'finished_at' => '1764500000'), $flow));
	pg_assert_same('resume', ws_scheduled_queue_again(array('id' => 5, 'finished_at' => '0'), $flow), 'the key finds the flow run that was started');
	pg_assert_same('stopped', ws_scheduled_queue_again(array('id' => 5, 'finished_at' => '0'), $action), 'it may have posted or sent already');
}

function test_workspace_scheduled_start_once_is_wired()
{
	$take = pg_test_function_source('ws_scheduled_queue_take');
	$execute = pg_test_function_source('ws_scheduled_execute');

	pg_assert_contains('ws_scheduled_queue_start_key($item)', $take);
	pg_assert_contains('ws_scheduled_queue_again(', $take);
	pg_assert_true(strpos($take, 'ws_scheduled_queue_again(') < strpos($take, 'ws_scheduled_execute('), 'asked before anything runs');

	$written = strpos($execute, 'ws_scheduled_record_run(');
	$linked = strpos($execute, 'ws_scheduled_queue_began(');
	pg_assert_true(($written !== false) && ($linked !== false) && ($written < $linked), 'the row is told its run as soon as it is written');
	pg_assert_true(strpos($execute, 'SET finished_at = 0') < $linked, 'and only once the run reads as open');
	pg_assert_true($linked < strpos($execute, 'ws_scheduled_do('), 'before the action does anything');
	pg_assert_true($linked < strpos($execute, 'ws_flow_anchor_start('), 'and before a flow starts');
}
