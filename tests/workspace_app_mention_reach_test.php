<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the @ list of a Workspace channel offers the applications a
 * mention there reaches, and no other: one list of applications is run
 * through the list and through the sending (helpers/app_mention_run.php),
 * and what the writer is told about the rest.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');

// The applications: scopes, owner (1 an administrator in every channel, 2 a
// designer in none but the public one, 3 a manager, 4 disabled, 5 deleted,
// 6 a designer kept out of the team), what differs from an active key, and
// the subscriptions as [events, channel group].
function workspace_app_mention_reach_test_apps()
{
	$heard = array('workspace.app.mentioned');
	$both = array('workspace:read', 'webhooks:manage');

	return array(
		11 => array($both, 1, array(), array(array($heard, 0))),
		12 => array(array('workspace:write', 'webhooks:manage'), 1, array(), array(array($heard, 0))),
		13 => array($both, 3, array(), array(array($heard, 0))),
		14 => array(array('workspace:read'), 1, array(), array(array($heard, 0))),
		15 => array(array('tasks:read', 'webhooks:manage'), 1, array(), array(array($heard, 0))),
		16 => array($both, 1, array('status' => 'disabled'), array(array($heard, 0))),
		17 => array($both, 1, array('expires_at' => 1000), array(array($heard, 0))),
		18 => array($both, 4, array(), array(array($heard, 0))),
		19 => array($both, 5, array(), array(array($heard, 0))),
		20 => array($both, 6, array(), array(array($heard, 0))),
		21 => array($both, 1, array('kind' => 'oauth'), array(array($heard, 0))),
		22 => array($both, 1, array(), array()),
		23 => array($both, 1, array(), array(array(array('workspace.message.created'), 0))),
		24 => array($both, 1, array(), array(array($heard, 3))),
		25 => array($both, 1, array(), array(array($heard, 8))),
		26 => array($both, 1, array(), array(array($heard, 8), array($heard, 7), array($heard, 0))),
		27 => array($both, 2, array(), array(array($heard, 0))),
	);
}

function workspace_app_mention_reach_test_run($channel_id, $apps)
{
	$tables = array(
		'user' => array(array('user_id' => 0, 'user_username' => '', 'user_role' => 0, 'user_disabled_at' => 0, 'manage_workspace' => 0,
			'user_manage_ecommerce' => '', 'user_manage_contacts' => '', 'user_manage_forms' => '')),
		'api_apps' => array(array('id' => 0, 'name' => '', 'owner_user_id' => 0, 'scopes' => '', 'status' => '', 'expires_at' => 0, 'kind' => '')),
		'api_webhooks' => array(array('id' => 0, 'app_id' => 0, 'events' => '', 'status' => '', 'channel_group_id' => 0)),
		'api_webhook_queue' => array(array('webhook_id' => 0, 'event' => '', 'payload' => '', 'attempts' => 0, 'next_attempt_at' => 0, 'created_timestamp' => 0)),
		'ws_channels' => array(array('id' => 0, 'name' => '', 'kind' => '', 'group_id' => 0, 'archived_at' => 0)),
		'ws_channel_members' => array(array('channel_id' => 0, 'user_id' => 0, 'via_group' => 0)),
		'ws_channel_groups' => array(array('id' => 0, 'parent_id' => 0, 'name' => '', 'sort' => 0)),
		'ws_channel_group_access' => array(array('group_id' => 0, 'user_id' => 0)),
		'ws_threads' => array(array('channel_id' => 0, 'parent_channel_id' => 0, 'message_id' => 0)),
		'ws_messages' => array(array('id' => 0, 'channel_id' => 0, 'parent_id' => 0, 'sender_kind' => '', 'sender_id' => 0, 'kind' => '', 'body' => '', 'task_id' => 0, 'deleted_at' => 0)),
		'ws_profiles' => array(array('user_id' => 0, 'excluded' => 0)),
	);

	foreach (array('ws_tasks', 'ws_inbox', 'ws_event_people', 'ws_thread_copies') as $table) {
		$tables[$table] = array(array('id' => 0));
	}

	foreach (array(1 => 0, 2 => 1, 3 => 2, 4 => 1, 6 => 1) as $id => $role) {
		$tables['user'][] = array($id, 'user' . $id, $role, ($id === 4) ? 900 : 0, 0, 'no', 'no', 'no');
	}

	$tables['ws_profiles'][] = array(6, 1);
	array_push($tables['ws_channel_groups'], array(3, 0, 'Sales', 1), array(7, 3, 'Abroad', 1), array(8, 0, 'Stock', 2));
	array_push($tables['ws_channels'], array(1, 'open', 'public', 7, 0), array(2, 'closed', 'private', 7, 0),
		array(3, 'about', 'thread', 0, 0), array(4, 'direct', 'direct', 0, 0), array(5, 'visitor', 'guest', 0, 0));
	array_push($tables['ws_channel_members'], array(2, 1, 0), array(3, 1, 0), array(4, 1, 0));
	$tables['ws_threads'][] = array(3, 1, 90);

	$hook_id = 0;

	foreach ($apps as $id => $app) {
		$tables['api_apps'][] = array($id, $app[2]['name'] ?? 'App ' . $id, $app[1], json_encode($app[0]), $app[2]['status'] ?? 'active', $app[2]['expires_at'] ?? 0, $app[2]['kind'] ?? 'server');

		foreach ($app[3] as $hook) {
			$tables['api_webhooks'][] = array(++$hook_id, $id, json_encode($hook[0]), 'active', $hook[1]);
		}
	}

	$body = implode(' ', array_map(function ($id) {
		return '<@app:' . $id . '>';
	}, array_keys($apps)));
	$tables['ws_messages'][] = array(100, $channel_id, 0, 'user', 1, 'message', $body, 0, 0);

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/app_mention_run.php') . ' '
		. escapeshellarg(base64_encode(json_encode(array('tables' => $tables, 'channel' => $channel_id, 'message' => 100)))) . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);

	pg_assert_true(is_array($answer), 'the run answers: ' . implode("\n", $lines));

	return (array) $answer + array('offered' => null, 'queued' => null, 'told' => null, 'unread' => array(), 'untold' => array(), 'queries' => 0, 'typed' => null);
}

// One list of applications through both: whoever is offered is told, and
// whoever is told is offered. Everybody else is named to the writer once.
function test_workspace_app_mention_reach_list_and_sending_agree()
{
	$places = array(
		'a public channel in group 7 of 3' => array(1, array(11, 12, 24, 26, 27)),
		'a private channel'                => array(2, array(11, 12, 24, 26)),
		'a discussion about the public channel' => array(3, array(11, 12, 24, 26)),
		'a direct message'                 => array(4, array()),
	);
	$apps = workspace_app_mention_reach_test_apps();

	foreach ($places as $name => $place) {
		$run = workspace_app_mention_reach_test_run($place[0], $apps);

		pg_assert_same($place[1], $run['queued'], $name . ': an event is queued for');
		pg_assert_same($run['queued'], $run['offered'], $name . ': the list offers whom the sending reaches');
		pg_assert_same($run['queued'], $run['told'], $name . ': told');

		$named = array_merge((array) $run['told'], $run['unread'], $run['untold']);
		sort($named);
		pg_assert_same(array_keys($apps), $named, $name . ': every other one is named to the writer, once');
	}
}

// The writer reads "cannot read this channel" for the owner who is not in
// it, and the line without a cause for a stopped one and one that lost its
// permission alike.
function test_workspace_app_mention_reach_the_writer_is_told()
{
	$run = workspace_app_mention_reach_test_run(2, workspace_app_mention_reach_test_apps());

	pg_assert_true(in_array(27, $run['unread'], true), 'its owner is not in the private channel');

	foreach (array(14, 16, 17, 22) as $id) {
		pg_assert_true(in_array($id, $run['untold'], true), 'application ' . $id);
	}

	$run = workspace_app_mention_reach_test_run(1, workspace_app_mention_reach_test_apps());

	pg_assert_true(in_array(13, $run['untold'], true), 'its owner reads the channel and may not hand on event subscriptions');

	pg_assert_same(array(3, 9), ws_app_mention_untold(array(7, 3, 8, 5, 9, 3), array(7), array(8), array('5')), 'told, unread and an allowed agent are settled');
	pg_assert_same('', ws_app_mention_untold_line(array()), 'no line');

	$one = ws_app_mention_untold_line(array('@acme'));

	pg_assert_contains('@acme', $one, 'names it');
	pg_assert_contains('@acme, @beta', ws_app_mention_untold_line(array('@acme', '@beta')), 'names each');
	pg_assert_same($one, ws_message_writer_notice(array(), array(), array('@acme')), 'alone');
	pg_assert_same(ws_app_mention_unread_line(array('@beta')) . ' ' . $one . ' Off.', ws_message_writer_notice(array('@beta'), array('off' => 'Off.'), array('@acme')), 'after the other line');
}

// A typed handle names an application that has a subscription to mentions,
// stopped, expired or told nothing now included. One that never asked for
// mentions (22, 23) is not named, nor two that share a name, nor any in a
// direct message or a guest's room, where the list offers none.
function test_workspace_app_mention_reach_typed_handles()
{
	$apps = workspace_app_mention_reach_test_apps();
	$asked = array_values(array_diff(array_keys($apps), array(22, 23)));

	foreach (array(1, 2, 3) as $channel_id) {
		pg_assert_same($asked, workspace_app_mention_reach_test_run($channel_id, $apps)['typed'], 'channel ' . $channel_id);
	}

	foreach (array(4, 5) as $channel_id) {
		pg_assert_same(array(), workspace_app_mention_reach_test_run($channel_id, $apps)['typed'], 'channel ' . $channel_id);
	}

	$apps[11][2]['name'] = $apps[16][2]['name'] = 'Order Bot';

	pg_assert_same(array_values(array_diff($asked, array(11, 16))), workspace_app_mention_reach_test_run(1, $apps)['typed'], 'a name two of them share');
}

// The list settles an application once and an owner once, however many
// subscriptions and applications there are.
function test_workspace_app_mention_reach_queries_do_not_grow()
{
	$apps = workspace_app_mention_reach_test_apps();
	$few = array(11 => $apps[11]);
	$many = array();

	foreach (range(11, 40) as $id) {
		$many[$id] = array($apps[11][0], 1, array(), array_fill(0, 5, $apps[11][3][0]));
	}

	$one = workspace_app_mention_reach_test_run(1, $few);
	$all = workspace_app_mention_reach_test_run(1, $many);

	pg_assert_same(30, count((array) $all['offered']), 'all are offered');
	pg_assert_same($one['queries'], $all['queries'], 'thirty applications with five subscriptions each cost what one costs');
}

// Every way of writing a message carries the line.
function test_workspace_app_mention_reach_every_writer_gets_the_line()
{
	foreach (array('ws_api_messages_create', 'ws_api_messages_update', 'ws_api_files_create', 'ws_api_agent_request_answer') as $handler) {
		$file = ($handler === 'ws_api_agent_request_answer') ? 'api_agent_requests.php' : 'api_resources.php';
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		$start = strpos($source, 'function ' . $handler . '(');

		pg_assert_true($start !== false, $handler);
		pg_assert_contains('ws_api_mention_notice(', substr($source, (int) $start, strpos($source . "\n}\n", "\n}\n", (int) $start) - (int) $start), $handler);
	}

	pg_assert_contains("'notice' => ws_message_writer_notice(", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/ai_channel_tools.php'), 'an assistant\'s own message');
	pg_assert_same(2, substr_count(pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'), "\$result['apps_untold']"), 'the panel\'s send and edit');
}
