<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the joins over a flow's hourly limit (includes/workspace/
 * watch.php): they wait in the queue in the order the people joined and
 * start in the next hours, a chain is still stopped, and the flow's runs
 * say how many wait.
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

function test_workspace_flow_starts_wait_which_starts_wait()
{
	pg_assert_true(ws_starts_event_waits('contact_group.joined', 0), 'a contact who joined a group');
	pg_assert_false(ws_starts_event_waits('contact_group.joined', 1), 'a join a run made is a chain');
	pg_assert_false(ws_starts_event_waits('order.created', 0), 'another event is no join');

	$row = array('source_action_id' => '0', 'depth' => '0');

	pg_assert_true(ws_starts_row_waits($row + array('context' => '{"event":"contact_group.joined","payload":{}}')));
	pg_assert_true(ws_starts_row_waits($row + array('context' => '{"newcomer":5,"channel_id":3}')), 'a person who joined a channel');
	pg_assert_false(ws_starts_row_waits(array('depth' => '2') + $row + array('context' => '{"event":"contact_group.joined","payload":{}}')), 'a chain');
	pg_assert_false(ws_starts_row_waits(array('source_action_id' => '4') + $row + array('context' => null)), 'started by another action');
	pg_assert_false(ws_starts_row_waits($row + array('context' => '{"event":"order.created","payload":{}}')));
	pg_assert_false(ws_starts_row_waits($row + array('context' => null)));
}

function test_workspace_flow_starts_wait_until_a_start_leaves_the_hour()
{
	$now = 1764500000;

	pg_assert_same(0, ws_starts_wait_until(array(0, 0, 0), 0, $now), 'under every limit: its turn now');
	pg_assert_same($now - 1000 + 3600, ws_starts_wait_until(array($now - 1000, 0, 0), 0, $now), 'the start that fills the limit leaves the hour');
	pg_assert_same($now - 100 + 3600, ws_starts_wait_until(array($now - 1000, $now - 100, 0), 0, $now), 'the last of the limits to free');
	pg_assert_same(0, ws_starts_wait_until(array($now - 3600), 0, $now), 'an hour old: it left');
	pg_assert_same($now + WS_STARTS_LOOK, ws_starts_wait_until(array(0), WS_FLOW_MAX_OPEN_RUNS, $now), 'as many runs open as a flow has: looked at again soon');
	pg_assert_same(0, ws_starts_wait_until(array(0), WS_FLOW_MAX_OPEN_RUNS - 1, $now));
}

function test_workspace_flow_starts_wait_only_for_what_the_flow_still_starts_on()
{
	$group = array(array('type' => 'event', 'event' => 'contact_group.joined', 'status' => '7'));
	$joined = array('event' => 'contact_group.joined', 'payload' => array('contact_id' => 3, 'group_id' => 7));

	pg_assert_true(ws_starts_still_meant($group, $joined));
	pg_assert_false(ws_starts_still_meant(array(array('status' => '8') + $group[0]), $joined), 'published again for another group');
	pg_assert_false(ws_starts_still_meant(array(array('type' => 'at')), $joined), 'published again to start at a time');

	$channel = array('newcomer' => 5, 'channel_id' => 3);

	pg_assert_true(ws_starts_still_meant(array(array('type' => 'join', 'channel_id' => 3)), $channel));
	pg_assert_true(ws_starts_still_meant(array(array('type' => 'join', 'channel_id' => 0)), $channel), 'any public channel');
	pg_assert_false(ws_starts_still_meant(array(array('type' => 'join', 'channel_id' => 4)), $channel));
	pg_assert_true(ws_starts_still_meant(array(array('type' => 'weekdays', 'days' => array(1)), array('type' => 'join', 'channel_id' => 3)), $channel), 'beside another rule');
}

function test_workspace_flow_starts_wait_asks_whether_the_person_is_still_there()
{
	$contact = ws_starts_there_sql(array('event' => 'contact_group.joined', 'payload' => array('contact_id' => 3, 'group_id' => 7)));
	pg_assert_contains("contact_id = '3'", $contact);
	pg_assert_contains("contact_group_id = '7'", $contact);
	pg_assert_contains('INNER JOIN contacts', $contact, 'a contact that was deleted is gone too');

	$person = ws_starts_there_sql(array('newcomer' => 5, 'channel_id' => 9));
	pg_assert_contains("user_id = '5'", $person);
	pg_assert_contains("channel_id = '9'", $person);
	pg_assert_contains('INNER JOIN user', $person);

	$turn = pg_test_function_source('ws_starts_turn');
	pg_assert_true(strpos($turn, 'ws_starts_there_sql(') > strpos($turn, 'if ($until <= $now)'), 'asked when the turn has come: one who left and came back during a pause starts');
}

function test_workspace_flow_starts_wait_is_wired()
{
	$start = pg_test_function_source('ws_events_start');
	pg_assert_contains('ws_starts_event_waits($event, $depth)', $start);
	pg_assert_contains('ws_starts_due_at(', $start, 'a join stands behind those that wait');

	$joined = pg_test_function_source('ws_scheduled_joined');
	pg_assert_contains('ws_event_depth()', $joined, 'a join a run made is stopped at the limit');
	pg_assert_contains('ws_starts_due_at(', $joined);

	$take = pg_test_function_source('ws_scheduled_queue_take');
	pg_assert_contains('ws_starts_turn(', $take, 'the limit is asked as a start is taken');
	pg_assert_true(strpos($take, 'ws_starts_turn(') < strpos($take, 'ws_scheduled_execute('), 'before it runs');

	$chain = pg_test_function_source('ws_scheduled_start');
	pg_assert_contains('$recent >= WS_SCHEDULED_CHAIN_HOURLY', $chain, 'a chain is still stopped');

	pg_assert_contains("'starts_waiting'", pg_test_function_source('ws_flow_detail'), 'the runs say how many wait');
}

function test_workspace_flow_starts_wait_notice_is_true()
{
	$missed = pg_test_function_source('ws_events_flow_missed');

	pg_assert_contains('wait and start in the next hours, in the order they joined', $missed);
	pg_assert_contains("'waits'", pg_test_function_source('ws_starts_turn'), 'told where joins are put off');
	pg_assert_contains('What another flow set off after that started nothing.', $missed, 'a chain that was stopped');
}
