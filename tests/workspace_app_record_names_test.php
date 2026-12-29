<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that every text of the Workspace an application is given names a
 * record with the scope that reads such a record, by the one list of
 * includes/workspace/change_scopes.php: the # tags, the decisions a proposal,
 * the record drawer and a scheduled action write, and the searches, which
 * find a text by the words the application is given of it. A person reads
 * everything as it stands (tests/helpers/app_record_names_run.php).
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/auth.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/palette.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/app_commands.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_app_record_names_test_run()
{
	static $answer = null;

	if ($answer !== null) {
		return $answer;
	}

	$at = 1700000000;
	$message = function ($id, $kind, $body, $locked = 0, $created = 0) use ($at) {
		return array('id' => $id, 'channel_id' => 1, 'parent_id' => 0, 'sender_kind' => 'user', 'sender_id' => 1, 'kind' => $kind, 'body' => $body, 'task_id' => 0,
			'file_id' => 0, 'file_name' => '', 'marked_at' => 0, 'marked_by' => 0, 'deleted_at' => 0, 'locked' => $locked, 'created_at' => $created ?: $at + $id);
	};
	$fields = json_encode(array(array('name' => 'name', 'from' => 'Oldname', 'to' => 'Newname')));
	$change = array('id' => 1, 'request_id' => 0, 'channel_id' => 1, 'message_id' => 0, 'requested_by' => 1, 'record_type' => 'product', 'action' => 'update',
		'record_id' => 7, 'fields' => $fields, 'snapshot' => '', 'decided_at' => $at + 3, 'decision_message_id' => 0, 'undone_at' => 0);
	$groups = json_encode(array(array('name' => 'contact_group', 'from' => array(), 'to' => array(5))));
	$action = array('type' => 'change', 'record' => 'product', 'action' => 'update', 'id' => 7, 'fields' => array('name' => 'Nightname'));
	$run = array('id' => 1, 'action_id' => 1, 'message_id' => 5);

	$ask = array(
		'readers' => array('person' => null, 'narrow' => array('workspace:read'), 'products' => array('workspace:read', 'products:read')),
		'queries' => array('words', 'Newname', 'Nightname', 'Goneword', 'nightly', 'Friends'),
		'tables'  => array(
			'products'             => array(array('id' => 7, 'name' => 'Sku7', 'short_description' => 'Bluebike', 'enabled' => 1, 'price' => 0, 'recycled' => 0, 'timestamp' => 0)),
			'user'                 => array(array('user_id' => 1, 'user_username' => 'ada', 'user_role' => 0, 'user_contact' => 0, 'manage_workspace' => 1, 'user_disabled_at' => 0)),
			'contacts'             => array(array('id' => 0, 'first_name' => '', 'last_name' => '', 'business_country' => '')),
			'ws_profiles'          => array(array('user_id' => 0, 'excluded' => 0, 'display_name' => '')),
			'ws_channels'          => array(array('id' => 1, 'name' => 'sales', 'kind' => 'public', 'topic' => '', 'icon' => '', 'department_id' => 0, 'contact_id' => 0, 'archived_at' => 0, 'agent_channel' => 0)),
			'ws_channel_members'   => array(array('channel_id' => 1, 'user_id' => 1, 'via_group' => 0)),
			'ws_thread_copies'     => array(array('channel_message_id' => 0, 'thread_message_id' => 0)),
			'ws_ai_changes'        => array($change, array_merge($change, array('id' => 2, 'record_id' => 8, 'fields' => $groups, 'decided_at' => $at + 7))),
			'ws_scheduled_actions' => array(array('id' => 1, 'name' => 'nightly', 'action' => json_encode($action), 'then_action' => '', 'follow' => '', 'updated_at' => $at)),
			'ws_scheduled_runs'    => array($run + array('source_action_id' => 0)),
			'ws_messages'          => array(
				$message(1, 'message', 'words of <#product:7> in <#channel:1>'),
				$message(2, 'message', 'see <#message:1>'),
				// The record drawer's, found by who, where and when.
				$message(3, 'decision', '<#product:7> was changed. Name: “Oldname” → “Newname”', 1),
				// One whose change is gone.
				$message(4, 'decision', 'Name: “Goneword”', 1, $at + 4000),
				$message(5, 'decision', '<#product:7> was changed by the scheduled action “nightly”. Name: “Oldname” → “Nightname”', 1),
				// A sentence of tags and counts, and a person's own words.
				$message(6, 'decision', '3 entries on <#product:7>', 1, $at + 5000),
				// Its own kind is read, the record it names is not.
				$message(7, 'decision', '<#product:8> was changed. Groups: “Friends”', 1),
				$message(8, 'decision', 'words “quoted” about <#product:7>'),
			),
		),
	);

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/app_record_names_run.php') . ' ' . escapeshellarg(base64_encode(json_encode($ask))) . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);

	if (!is_array($answer)) {
		throw new RuntimeException('The run gave no answer: ' . substr(implode("\n", $lines), 0, 600));
	}

	return $answer;
}

function test_workspace_app_record_names_texts()
{
	$run = workspace_app_record_names_test_run();

	pg_assert_same('words of Bluebike in #sales', $run['person']['texts'][1]);
	pg_assert_same($run['person']['texts'][1], $run['products']['texts'][1], 'with the scope, as a person');
	pg_assert_same('words of Product #7 in #sales', $run['narrow']['texts'][1], 'the Workspace\'s own things keep their names');
	pg_assert_contains('Product #7', $run['narrow']['texts'][2], 'the words of a message pointed at');

	pg_assert_same('Product #7 was changed. Name', $run['narrow']['texts'][3], 'the record drawer');
	pg_assert_contains('“Newname”', $run['products']['texts'][3]);
	pg_assert_same('Product #7 was changed by the scheduled action “nightly”. Name', $run['narrow']['texts'][5], 'a scheduled action');
	pg_assert_contains('“Nightname”', $run['products']['texts'][5]);
	pg_assert_same('Product #8 was changed. Groups', $run['narrow']['texts'][7]);
	pg_assert_contains('was changed. Groups', $run['products']['texts'][7]);
	pg_assert_same(false, strpos($run['products']['texts'][7], 'Friends'), 'a value that names a record of another scope');

	pg_assert_same('A record was changed.', $run['narrow']['texts'][4], 'a change that cannot be found');
	pg_assert_same('3 entries on Product #7', $run['narrow']['texts'][6]);
	pg_assert_same('words “quoted” about Product #7', $run['narrow']['texts'][8], 'a person\'s own decision');

	foreach (array(3 => 'Newname', 4 => 'Goneword', 5 => 'Nightname', 7 => 'Friends') as $id => $word) {
		pg_assert_contains($word, $run['person']['texts'][$id], 'a person reads what is written');
	}
}

// A search finds a text by the words its answer gives, page by page.
function test_workspace_app_record_names_search()
{
	$run = workspace_app_record_names_test_run();
	$finds = array('words' => 8, 'Newname' => 3, 'Nightname' => 5, 'Goneword' => 4, 'nightly' => 5, 'Friends' => 7);

	foreach ($finds as $query => $id) {
		pg_assert_same(array($id), $run['person']['found'][$query]['decisions'], $query . ' for a person');
		pg_assert_true(in_array($id, $run['person']['found'][$query]['messages'], true), $query . ' among the messages for a person');

		$told = in_array($query, array('words', 'nightly'), true);
		pg_assert_same($told ? array($id) : array(), $run['narrow']['found'][$query]['decisions'], $query);
		pg_assert_same($told, in_array($id, $run['narrow']['found'][$query]['messages'], true), $query . ' among the messages');
	}

	// A channel's own search and the search box hand the words asked for on.
	foreach (array('ws_message_search' => 'use ($viewer, $channel_id, $query)', 'ws_palette_search' => 'use ($viewer, $where, $channel_id, $query)') as $function => $code) {
		pg_assert_contains($code, pg_test_function_source($function), $function);
	}

	pg_assert_same(array(3), $run['products']['found']['Newname']['decisions'], 'with the scope');
	pg_assert_same(array(), $run['products']['found']['Friends']['decisions']);
}

// Every kind a tag may point at stands in the list, or is no record.
function test_workspace_app_record_names_every_tag()
{
	$named = ws_change_named_kinds();

	foreach (array_diff(ws_tag_type_keys(), array('user', 'dept', 'app')) as $kind) {
		pg_assert_true(isset($named[$kind]), $kind . ' has a scope');

		$ref = array('type' => $kind, 'id' => 41, 'label' => 'Ada', 'plain' => 'Ada', 'url' => '/ada', 'meta' => 'Ada', 'status' => 'Paid', 'end' => '9.00', 'tone' => 'teal', 'known' => true, 'icon' => 'i');
		$viewer = ws_viewer_scoped(array('id' => 1), array());
		$given = ws_change_scoped_refs(array($kind . ':41' => $ref), $viewer['record_scopes'])[$kind . ':41'];

		pg_assert_same($named[$kind]['label'] . ' #41', $given['label'], $kind);
		pg_assert_same(false, strpos(json_encode(array_diff_key($given, array('type' => 1))), 'Ada'), $kind . ' tells nothing more');
		pg_assert_false(isset($given['end']) || isset($given['tone']) || ($given['status'] !== ''), $kind . ' has no state');
	}
}

function test_workspace_app_record_names_reader()
{
	$person = array('id' => 1, 'role' => 0);

	pg_assert_same($person, ws_viewer_scoped($person, null), 'a person');
	pg_assert_same(null, ws_viewer_scoped(null, array('workspace:read')));
	pg_assert_same($person, ws_viewer_scoped(ws_viewer_scoped($person, array('workspace:read')), null), 'a person again');
	pg_assert_same(array('orders:read', 'orders:write'), ws_viewer_of_app($person, array('scopes' => '["orders:write"]'))['record_scopes'], 'a scope that writes reads');
	pg_assert_same(array(), ws_viewer_of_app($person, array('scopes' => ''))['record_scopes']);

	// The API's reader, whom a request is read for, the brief of an agent's
	// request, its answered question, a mention's and a command's webhook.
	foreach (array('ws_api_viewer' => 'ws_api_reader(', 'ws_api_reader' => 'ws_change_reader_scopes()', 'ws_api_assistant_channel_reader' => 'ws_api_reader(', 'ws_api_claude_brief' => 'ws_api_reader(',
		'ws_api_claude_task_present' => 'ws_api_reader(', 'ws_api_claude_talk_open' => 'ws_api_reader(', 'ws_agent_brief' => 'ws_viewer_scoped($asker, $scopes)', 'ws_message_tell_apps' => 'ws_viewer_of_app(', 'ws_agent_question_wake' => 'ws_viewer_of_app(', 'ws_app_command_send' => 'ws_viewer_of_app(') as $function => $call) {
		pg_assert_contains($call, pg_test_function_source($function), $function);
	}

	// A task's file opened by its address is named by the same rule.
	pg_assert_contains('ws_change_scoped_refs($resolved, $viewer[\'record_scopes\'])', pg_test_function_source('ws_task_files_resolve'));

	// A mark in a message stays where the team made it, whoever edits it.
	pg_assert_contains('ws_viewer_scoped($viewer, null)', pg_test_function_source('ws_highlights_remap'));
}

// A comment is read with its own scope and proposed as before.
function test_workspace_app_record_names_comment()
{
	$types = array('comment' => ws_assist_up_types()['comment']);

	pg_assert_same('comments:read', ws_change_own_scope($types['comment']));
	pg_assert_same('comments:read', ws_change_named_kinds()['comment']['scope']);
	pg_assert_same(array('workspace:read'), ws_proposal_scopes(array(array('type' => 'comment', 'id' => 4)), $types));

	$row = array('record_type' => 'comment', 'action' => 'update', 'fields' => json_encode(array(array('name' => 'reply', 'to' => 'Thanks'))));
	pg_assert_true(ws_change_scopes_lack($types, $row, array('workspace:read')));
	pg_assert_false(ws_change_scopes_lack($types, $row, array('workspace:read', 'comments:read')));
}
