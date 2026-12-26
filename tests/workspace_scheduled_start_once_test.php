<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for one start of a waiting start (includes/workspace/scheduled.php):
 * a row of ws_scheduled_queue whose request died is taken again, and what it
 * started must not happen a second time. A flow is started under a key that
 * names the row, the row remembers the run it began, a run that ended is
 * not repeated and an action that stopped half way is told as failed. An
 * action or a scheduled message carried out at its own time has no such row:
 * its claim (running_at) names the run that was begun under it.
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
	pg_assert_contains("ws_scheduled_record_run(\$row, 'done', array(), \$context, 0, \$now, true)", $execute, 'and the run is written open, never as ended first');
	pg_assert_true($linked < strpos($execute, 'ws_scheduled_do_or_ask('), 'before the action does anything');
	pg_assert_true($linked < strpos($execute, 'ws_flow_anchor_start('), 'and before a flow starts');
}

function test_workspace_scheduled_start_once_what_a_claim_left_behind_does()
{
	$once = array('next_run_at' => '1764500000', 'rules' => array(array('type' => 'at', 'repeat' => 'none')));
	$daily = array('next_run_at' => '1764500000', 'rules' => array(array('type' => 'at', 'repeat' => 'day')));
	$chained = array('next_run_at' => '0', 'rules' => array(array('type' => 'trigger')));
	$open = array('id' => 5, 'started_at' => '1764500030', 'finished_at' => '0');
	$ended = array('finished_at' => '1764500031') + $open;

	foreach (array($once, $daily, $chained) as $row) {
		pg_assert_same('run', ws_scheduled_left_behind(null, $row), 'nothing was begun');
	}

	pg_assert_same('stopped', ws_scheduled_left_behind($open, $once), 'it may have posted already');
	pg_assert_same('stopped', ws_scheduled_left_behind($open, $daily));
	pg_assert_same('done', ws_scheduled_left_behind($ended, $once), 'only the row was not closed');
	pg_assert_same('done', ws_scheduled_left_behind($ended, $daily));

	// By hand, before its time: one that runs once had its run, one that
	// repeats still has this time to carry out.
	$early = array('started_at' => '1764400000');
	pg_assert_same('stopped', ws_scheduled_left_behind($early + $open, $once));
	pg_assert_same('aside', ws_scheduled_left_behind($early + $open, $daily), 'the earlier run is told, this time is carried out');
	pg_assert_same('run', ws_scheduled_left_behind($early + $ended, $daily));

	pg_assert_same('aside', ws_scheduled_left_behind($open, $chained), 'one with no time of its own is started again');
	pg_assert_same('run', ws_scheduled_left_behind($ended, $chained));
}

function test_workspace_scheduled_start_once_what_comes_after_a_run()
{
	$now = 1764500100;
	$once = array('status' => 'active', 'next_run_at' => 1764500000, 'rules' => array(array('type' => 'at', 'date' => date('Y-m-d', 1764500000), 'time' => date('H:i', 1764500000), 'repeat' => 'none')));
	$often = array('rules' => array(array('type' => 'at', 'date' => date('Y-m-d', 1764500000), 'time' => date('H:i', 1764500000), 'repeat' => 'day', 'every' => 1))) + $once;

	pg_assert_same(array('failed', 0), ws_scheduled_next_state($once, 'failed', $now, false, false), 'one that ran once does not stay due');
	pg_assert_same(array('done', 0), ws_scheduled_next_state($once, 'done', $now, false, false));

	list($status, $next) = ws_scheduled_next_state($often, 'failed', $now, false, false);
	pg_assert_same('active', $status, 'one that repeats goes on');
	pg_assert_true($next > $now, 'from its next time');

	pg_assert_same('paused', ws_scheduled_next_state(array('status' => 'paused') + $often, 'done', $now, true, false)[0], 'paused and run by hand it stays paused');
	pg_assert_same(array('active', 1764500000), ws_scheduled_next_state($once, 'done', $now, false, true), 'a start from a chain leaves its time');
}

function test_workspace_scheduled_start_once_its_own_time_is_wired()
{
	$execute = pg_test_function_source('ws_scheduled_execute');
	$settle = strpos($execute, 'ws_scheduled_settle(');
	pg_assert_true(($settle !== false) && ($settle < strpos($execute, 'SET running_at')), 'asked before the claim that names the run is written over');

	$convert = pg_test_function_source('ws_scheduled_convert');
	$settle = strpos($convert, 'ws_scheduled_settle(');
	pg_assert_true(($settle !== false) && ($settle < strpos($convert, 'SET running_at')), 'a conversion takes the same claim');

	$message = pg_test_function_source('ws_scheduled_message_run');
	$begun = strpos($message, 'ws_scheduled_record_run(');
	$sent = strpos($message, 'ws_message_send(');
	$ended = strpos($message, 'ws_scheduled_run_end(');
	pg_assert_true(($begun !== false) && ($begun < $sent), 'the run is written before the message is posted');
	pg_assert_contains("\$started = (int) \$row['running_at'];", $message, 'under the second of the claim, also when the clock moved on in between');
	pg_assert_true(($ended > $sent) && ($ended < strpos($message, 'ws_message_ask_assistants(')), 'and reads as ended as soon as it is');
}

// A converted action's run whose flow run left as it started is skipped in the
// action's own history too; the result is written after the flow run ended.
function test_workspace_scheduled_start_once_a_run_that_left_at_once_is_skipped()
{
	$execute = pg_test_function_source('ws_scheduled_execute');
	$started = strpos($execute, 'ws_flow_anchor_start(');
	$left = strpos($execute, 'ws_scheduled_flow_run_left($flow_run)');

	pg_assert_true(($left !== false) && ($left > $started), 'asked once the flow was started');
	pg_assert_true($left < strpos($execute, 'ws_scheduled_run_end('), 'before the result is written');
	pg_assert_contains("status = 'left'", pg_test_function_source('ws_scheduled_flow_run_left'));
}

// A message whose request died is looked for in the channel: what is there
// was posted, whatever the run says.
function test_workspace_scheduled_start_once_the_posted_message_is_found()
{
	$rows = array(array('id' => '40', 'body' => 'Good morning'), array('id' => '41', 'body' => 'Good Morning'), array('id' => '42', 'body' => 'Good Morning'));

	pg_assert_same(41, ws_scheduled_message_same($rows, 'Good Morning'), 'the first with the very same words');
	pg_assert_same(0, ws_scheduled_message_same($rows, 'Good evening'));
	pg_assert_same(0, ws_scheduled_message_same(array(array('id' => '43', 'body' => '')), ''), 'a deleted one keeps no words');
	pg_assert_same(0, ws_scheduled_message_same(array(), 'Good Morning'));

	$settle = pg_test_function_source('ws_scheduled_settle');
	$looked = strpos($settle, 'ws_scheduled_message_found(');
	pg_assert_true(($looked !== false) && ($looked < strpos($settle, 'ws_scheduled_stopped_steps(')), 'looked for before it is told as failed');
}

function test_workspace_scheduled_start_once_a_stale_claim_is_let_go()
{
	$now = 1764500700;

	pg_assert_false(ws_scheduled_message_claim_stale(array('running_at' => '0'), $now), 'not claimed');
	pg_assert_false(ws_scheduled_message_claim_stale(array(), $now));
	pg_assert_false(ws_scheduled_message_claim_stale(array('running_at' => (string) ($now - 5)), $now), 'being posted');
	pg_assert_false(ws_scheduled_message_claim_stale(array('running_at' => (string) ($now - WS_SCHEDULED_LOCK)), $now), 'the same limit as the claim of the next run');
	pg_assert_true(ws_scheduled_message_claim_stale(array('running_at' => (string) ($now - WS_SCHEDULED_LOCK - 1)), $now));

	// Edit, Delete and Send now, in the panel and the API, read the row here.
	pg_assert_contains('ws_scheduled_message_let_go(', pg_test_function_source('ws_scheduled_message_mine'));
	pg_assert_contains('ws_scheduled_message_let_go(', pg_test_function_source('ws_scheduled_messages_list'));

	$let_go = pg_test_function_source('ws_scheduled_message_let_go');
	$settle = strpos($let_go, 'ws_scheduled_settle(');
	pg_assert_true(($settle !== false) && ($settle < strpos($let_go, 'running_at = 0')), 'what was begun is closed before the claim is dropped');
	pg_assert_same(1, preg_match('/running_at = 0\s.*AND running_at = .{1,6}\(int\) \$row/s', $let_go), 'only the claim that was read');
}

// It may have been posted: Send now says so once before it posts.
function test_workspace_scheduled_start_once_send_now_tells_first()
{
	foreach (array('ws_scheduled_message_send_check', 'ws_scheduled_message_send_now') as $name) {
		$source = pg_test_function_source($name);
		$told = strpos($source, "\$row['stopped']");
		$next = strpos($source, ($name === 'ws_scheduled_message_send_now') ? 'ws_scheduled_execute(' : 'ws_message_send_check(');
		pg_assert_true(($told !== false) && ($told < $next), $name);
	}
}
