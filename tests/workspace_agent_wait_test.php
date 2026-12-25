<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the wait at an agent's hourly brake
 * (includes/workspace/agent_wait.php) that need no database: whose wake the
 * hour counts, which message waits, when and in what order the waiting ones
 * are handed over, what drops one, and what the one request carries.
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
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_agent_wait_test_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());

	return preg_replace('~^\s*//.*$~m', '', implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1)));
}

function test_workspace_agent_wake_by_person()
{
	pg_assert_true(ws_agent_wake_by_person(array('by_app' => false)), 'a person\'s message');
	pg_assert_true(!ws_agent_wake_by_person(array('by_app' => true)), 'an application, an agent, an OAuth connection');
	pg_assert_true(ws_agent_wake_by_person(array('by_app' => true, 'answer' => true)), 'a person\'s answer hangs on the agent\'s own question');
	pg_assert_true(!ws_agent_wake_by_person(array('by_app' => false, 'unattended' => true)), 'a flow writes in its owner\'s name, nobody wrote it');
	pg_assert_true(ws_agent_wake_by_person(array('by_app' => true, 'item' => true, 'caller_person' => true)), 'a person\'s tag in a note whose card an application posted');
	pg_assert_true(!ws_agent_wake_by_person(array('by_app' => false, 'item' => true, 'caller_person' => false)), 'an application\'s tag in a cell, hung on a system line');
}

// Every box and scheduled action runs inside ws_event_depth(), so a message
// one posts (scheduled.php) is counted and a flow that answers its own wake
// is held.
function test_workspace_agent_call_unattended()
{
	pg_assert_true(!ws_agent_call_unattended());
	pg_assert_true(ws_agent_call_by_person(), 'the panel');

	$outer = ws_event_depth();
	ws_event_depth(0);
	$inside = array(ws_agent_call_unattended(), ws_agent_call_by_person());
	ws_event_depth($outer - 1);

	pg_assert_same(array(true, false), $inside, 'a box of a flow');
	pg_assert_true(!ws_agent_call_unattended(), 'and out of it again');
	pg_assert_contains('ws_agent_call_unattended()', workspace_agent_wait_test_source('ws_agent_after_send'));
}

function test_workspace_agent_wake_plan()
{
	// person, flow, brake, others wait
	pg_assert_same('make', ws_agent_wake_plan(true, false, '', false));
	pg_assert_same('make', ws_agent_wake_plan(true, false, '', true), 'a person never queues behind the waiting ones');
	pg_assert_same('refuse', ws_agent_wake_plan(true, false, 'depth', false));
	pg_assert_same('make', ws_agent_wake_plan(false, false, '', false));
	pg_assert_same('wait', ws_agent_wake_plan(false, false, 'hourly', false));
	pg_assert_same('join', ws_agent_wake_plan(false, false, '', true), 'the hour has room: handed over with those before it');
	pg_assert_same('refuse', ws_agent_wake_plan(false, false, 'depth', true), 'a chain too deep waits for a person');
	pg_assert_same('refuse', ws_agent_wake_plan(false, true, 'hourly', false), 'a flow\'s box is told at once');
	pg_assert_same('make', ws_agent_wake_plan(false, true, '', true), 'the box waits on a request of its own');
}

function test_workspace_agent_hour_counts_no_person()
{
	$sql = ws_agent_hour_sql("agent = 'agent:4'", 10000);
	pg_assert_contains("(agent = 'agent:4')", $sql);
	pg_assert_contains("created_at > '6400'", $sql);
	pg_assert_contains("mcp_task_note <> 'person'", $sql, 'a person\'s wake takes no room');

	foreach (array('ws_agent_after_send', 'ws_agent_wake_request', 'ws_task_delegation_run_check', 'ws_agent_waiting_turn') as $function) {
		pg_assert_contains('ws_agent_hour_count(', workspace_agent_wait_test_source($function), $function . ' counts by the one rule');
	}

	pg_assert_contains('ws_agent_wake_cause(', workspace_agent_wait_test_source('ws_agent_after_send'));
	pg_assert_contains('ws_agent_wake_cause(', workspace_agent_wait_test_source('ws_task_delegation_run'));
	pg_assert_contains('ws_agent_wake_cause(true)', workspace_agent_wait_test_source('ws_agent_activity_retry_locked'), 'Ask again is a person\'s press');
	pg_assert_same('person', ws_agent_wake_cause(true));
	pg_assert_same('', ws_agent_wake_cause(false), 'a row that says nothing is counted');
	pg_assert_true(strpos(workspace_agent_wait_test_source('ws_agent_wake_request'), 'ws_agent_wake_cause(') === false, 'a scheduled wake is counted as before');
}

function test_workspace_agent_wait_value()
{
	pg_assert_same('await:5', ws_agent_wait_value('agent:5'));
	pg_assert_same('mwait:5', ws_agent_wait_value('model:5'));
	pg_assert_same('', ws_agent_wait_value('claude'));
	pg_assert_same('agent:5', ws_agent_wait_target('await:5'));
	pg_assert_same('model:5', ws_agent_wait_target('mwait:5'));
	pg_assert_same('', ws_agent_wait_target('agent:5'));
	pg_assert_true(strlen(ws_agent_wait_value('agent:4294967295')) <= 16, 'it fits ws_ai_requests.agent');
	pg_assert_same(null, ws_agent_request_parse('await:5'), 'no picker, push door or claim reads it as a request');
	pg_assert_same('agent:5', ws_agent_request_line_value('await:5'), 'the line under the message names the agent');
	pg_assert_same('model:5', ws_agent_request_line_value('mwait:5'));
}

function test_workspace_agent_wait_groups()
{
	$row = function ($id, $channel, $extra = array()) {
		return $extra + array('id' => $id, 'channel_id' => $channel, 'message_id' => 100 + $id, 'held_until' => 0, 'ai_state' => null);
	};
	$groups = ws_agent_wait_groups(array($row(4, 7), $row(2, 9), $row(3, 7), $row(5, 9)), 1000);

	pg_assert_same(array(array(2, 5), array(3, 4)), array_map(function ($group) {
		return array_column($group, 'id');
	}, $groups), 'a request a channel, the one that waited longest first, each in the order written');

	$groups = ws_agent_wait_groups(array($row(1, 7, array('held_until' => 1100)), $row(2, 7)), 1000);
	pg_assert_same(array(2), array_column($groups[0], 'id'), 'one being edited stays, the others go');
	pg_assert_same(array(), ws_agent_wait_groups(array($row(1, 7, array('held_until' => 1100))), 1000));

	// Ordered by the message, not by when the wait was written down.
	$groups = ws_agent_wait_groups(array($row(1, 7, array('message_id' => 300)), $row(2, 7, array('message_id' => 200))), 1000);
	pg_assert_same(array(200, 300), array_column($groups[0], 'message_id'));

	$many = array();

	for ($i = 1; $i <= WS_AGENT_WAIT_BATCH + 3; $i++) {
		$many[] = $row($i, 7);
	}

	$groups = ws_agent_wait_groups($many, 1000);
	pg_assert_same(WS_AGENT_WAIT_BATCH, count($groups[0]), 'the rest keeps its turn');
	pg_assert_same(1, count($groups));

	$big = array('ai_state' => json_encode(array('item' => array('text' => str_repeat('ş', 2000)))));
	$groups = ws_agent_wait_groups(array($row(1, 7, $big), $row(2, 7, $big), $row(3, 7, $big), $row(4, 7, $big), $row(5, 7, $big), $row(6, 7, $big), $row(7, 7, $big), $row(8, 7, $big), $row(9, 7, $big), $row(10, 7, $big), $row(11, 7, $big), $row(12, 7, $big), $row(13, 7, $big), $row(14, 7, $big), $row(15, 7, $big)), 1000);
	pg_assert_true(strlen(ws_agent_waited_note($groups[0])) < 65535, 'the list fits its TEXT column');
	pg_assert_true(count($groups[0]) > 1);
}

function test_workspace_agent_waited_note()
{
	$one = array(array('message_id' => 12, 'ai_state' => null));
	pg_assert_same('', ws_agent_waited_note($one), 'one message alone is a request as any other');

	$note = ws_agent_waited_note(array(array('message_id' => 12, 'ai_state' => null), array('message_id' => 15, 'ai_state' => '{"item":{"kind":"note"}}')));
	pg_assert_same(array(array('message_id' => 12, 'item' => null), array('message_id' => 15, 'item' => array('kind' => 'note'))), ws_agent_waited_of(array('note_text' => $note)));
	pg_assert_same(array(), ws_agent_waited_of(array('note_text' => 'Finish this task')), 'a task\'s instruction');
	pg_assert_same(array(), ws_agent_waited_of(array('note_text' => '{"waited":[{"m":1},{"m":2}]}', 'task_id' => 4)), 'nor one that looks like the list');
	pg_assert_same(array(), ws_agent_waited_of(array()));
	pg_assert_same(array(), ws_agent_waited_of(array('note_text' => WS_AGENT_WAIT_NOTE)));
}

function test_workspace_agent_wait_drop_reason()
{
	$message = array('deleted_at' => 0);
	pg_assert_same('', ws_agent_wait_drop_reason('active', true, $message, false, 100, 100 + 5 * WS_AI_QUEUE_TTL), 'a job that ran seldom loses nothing');
	pg_assert_same(lang('The assistant was removed.'), ws_agent_wait_drop_reason('', true, $message, false, 100, 200));
	pg_assert_same(lang('The channel no longer allows this agent.'), ws_agent_wait_drop_reason('active', false, $message, false, 100, 200));
	pg_assert_same(lang('The message that asked was deleted.'), ws_agent_wait_drop_reason('active', true, array('deleted_at' => 5), false, 100, 200));
	pg_assert_same(lang('The message that asked was deleted.'), ws_agent_wait_drop_reason('active', true, null, false, 100, 200));
	pg_assert_same(ws_agent_request_cleared_reason(), ws_agent_wait_drop_reason('active', true, $message, true, 100, 200));
	pg_assert_same('', ws_agent_wait_drop_reason('paused', false, $message, false, 100, 200), 'a paused agent reaches no channel now: kept');
	pg_assert_same(lang('The agent did not take it within a day.'), ws_agent_wait_drop_reason('paused', false, $message, false, 100, 101 + WS_AI_QUEUE_TTL));
}

function test_workspace_agent_waited_head()
{
	$row = array('message_id' => 15, 'note_text' => '{"waited":[{"m":12},{"m":14},{"m":15}]}');
	pg_assert_same(15, ws_agent_waited_head($row, array(12, 14, 15)));
	pg_assert_same(14, ws_agent_waited_head($row, array(12, 14)), 'the last one deleted: the request goes on under the one before');
	pg_assert_same(15, ws_agent_waited_head($row, array()), 'all deleted: closed as any other');
	pg_assert_same(8, ws_agent_waited_head(array('message_id' => 8), array()), 'an ordinary request');
}

function test_workspace_agent_waited_brief_lines()
{
	$text = implode("\n", ws_agent_waited_brief_lines(array(
		array('message_id' => 12, 'writer' => '@mimar', 'time' => '2026-12-24 09:10', 'text' => 'first words', 'item' => null),
		array('message_id' => 15, 'writer' => '@deploy', 'time' => '2026-12-24 09:40', 'text' => 'second words', 'item' => null),
	)));

	pg_assert_contains('2 messages', $text);
	pg_assert_contains('Message 12, written by @mimar at 2026-12-24 09:10', $text);
	pg_assert_true(strpos($text, 'first words') < strpos($text, 'second words'), 'in order');
	pg_assert_contains('no_answer', $text, 'what the agent read in the channel meanwhile needs no second answer');
	pg_assert_contains(pg_ai_data_block('request', 'first words'), $text, 'the rules read only the block named request as asked');
}

function test_workspace_agent_wait_label()
{
	$waits = array('status' => 'queued', 'agent' => 'await:5', 'note_text' => WS_AGENT_WAIT_NOTE);
	pg_assert_true(ws_agent_request_waits($waits));
	pg_assert_true(ws_agent_request_waits(array('agent' => 'agent:5') + $waits), 'read after the agent value was put right');
	pg_assert_true(!ws_agent_request_waits(array('status' => 'cancelled') + $waits));
	pg_assert_true(!ws_agent_request_waits(array('status' => 'queued', 'agent' => 'agent:5', 'note_text' => null)));
	pg_assert_contains('ws_agent_request_waits(', workspace_agent_wait_test_source('ws_agent_request_state'));
}

function test_workspace_agent_wait_wiring()
{
	pg_assert_contains('ws_agent_waiting_hand_over(', workspace_agent_wait_test_source('ws_agent_knocks_retry'), 'the screens and the hourly job');
	pg_assert_contains('ws_agent_waiting_hand_over(', workspace_agent_wait_test_source('ws_model_kick'), 'a model agent\'s before its queue is read');
	pg_assert_contains('ws_agent_waiting_turn(', workspace_agent_wait_test_source('ws_api_agent_requests_list'), 'an agent that asks for its list, on a site whose job runs seldom');
	pg_assert_contains('ws_agent_waiting_run()', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/job.php'), 'every tick of the general job');

	$turn = workspace_agent_wait_test_source('ws_agent_waiting_turn');
	pg_assert_true(strpos($turn, 'ws_agent_hour_count(') < strpos($turn, 'ws_agent_waiting_take('), 'counted before any is taken');
	pg_assert_true(strpos($turn, 'ws_agent_waiting_take(') < strpos($turn, 'INSERT INTO ws_ai_requests'), 'taken before the request is made, so two runs make one');
	pg_assert_true(strpos($turn, 'INSERT INTO ws_ai_requests') < strpos($turn, 'DELETE FROM ws_ai_requests'), 'the waits go only once the request stands');
	pg_assert_contains('ws_agent_knock(', $turn);

	pg_assert_contains("'flow' => true", workspace_agent_wait_test_source('ws_step_agent_ask'));
	pg_assert_contains('ws_agent_waited_of(', workspace_agent_wait_test_source('ws_thread_follow_ask'), 'a later message of a followed discussion never drops them');
	pg_assert_contains('ws_agent_waited_row(', workspace_agent_wait_test_source('ws_api_agent_request_or_404'));
	pg_assert_contains("note_text", workspace_agent_wait_test_source('ws_agent_activity_retry_locked'), 'Ask again asks all of them');
}
