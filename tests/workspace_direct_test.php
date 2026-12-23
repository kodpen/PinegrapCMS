<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for direct messages (includes/workspace/direct.php): a ws_channels
 * row of kind "direct" whose two members are its people. Who may talk, the
 * three gates by kind and by the other person's state, the class of every
 * action that takes a channel, the notice to the other person, the readers
 * that never see one, and the file verdict. Finding or making the pair's
 * row needs the database and is not run here; that no list or picker reads
 * one is held by tests/workspace_mail_room_hidden_test.php.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/workspace_file_gate.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The cases of ws_handle_action() that take a channel: their body resolves
// one through ws_action_channel() or asks one of the channel gates.
function workspace_direct_test_channel_cases()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$source = substr($source, (int) strpos($source, 'function ws_handle_action('));

	preg_match_all("/^\s*case '(ws_[a-z0-9_]+)':/m", $source, $cases, PREG_OFFSET_CAPTURE);

	$found = array();
	$count = count($cases[1]);

	for ($i = 0; $i < $count; $i++) {
		$start = $cases[0][$i][1];
		$end = ($i + 1 < $count) ? $cases[0][$i + 1][1] : strlen($source);
		$body = substr($source, $start, $end - $start);

		if (preg_match('/\b(?:ws_action_channel|ws_can_read_channel|ws_can_post_channel|ws_can_manage_channel)\(/', $body)) {
			$found[] = $cases[1][$i][0];
		}
	}

	return $found;
}

function test_workspace_direct_kind()
{
	pg_assert_true(ws_channel_is_direct(array('kind' => 'direct')));
	pg_assert_false(ws_channel_is_direct(array('kind' => 'private')));
	pg_assert_false(ws_channel_is_direct(null));
}

function test_workspace_direct_pair_two_different_team_accounts()
{
	$a = array('id' => 3, 'role' => 0, 'member' => true);
	$b = array('id' => 7, 'role' => 3, 'member' => true);

	pg_assert_true(ws_direct_can_pair($a, $b));
	pg_assert_true(ws_direct_can_pair($b, $a), 'either side starts it');
	pg_assert_false(ws_direct_can_pair($a, $a), 'nobody talks to themselves');
	pg_assert_false(ws_direct_can_pair($a, array('id' => 7, 'role' => 3, 'member' => false)), 'an account outside the team keeps the chat');
	pg_assert_false(ws_direct_can_pair(array('id' => 3, 'role' => 0, 'member' => false), $b), 'staff taken out of the team');
	pg_assert_false(ws_direct_can_pair(array('id' => 0, 'role' => 0, 'member' => true), $b), 'no account');
}

function test_workspace_direct_read_by_its_two_people_only()
{
	pg_assert_true(ws_direct_read_verdict(true, true, false, true), 'one of its people');
	pg_assert_false(ws_direct_read_verdict(true, true, false, false), 'anybody else, an administrator too');
	pg_assert_false(ws_direct_read_verdict(false, true, false, true), 'one of its people who left the team');
	pg_assert_false(ws_direct_read_verdict(true, false, false, true), 'direct messages off with the chat');
	pg_assert_false(ws_direct_read_verdict(true, true, true, true), 'never through an application\'s key');
}

function test_workspace_direct_read_only_once_the_other_person_left()
{
	pg_assert_true(ws_direct_post_verdict(true, false, true));
	pg_assert_false(ws_direct_post_verdict(true, false, false), 'the other person left the team: read only');
	pg_assert_false(ws_direct_post_verdict(true, true, true), 'archived');
	pg_assert_false(ws_direct_post_verdict(false, false, true), 'not a reader');
}

function test_workspace_direct_the_three_gates_by_kind()
{
	$admin = array('id' => 1, 'role' => 0, 'member' => true);
	$direct = array('id' => 9, 'kind' => 'direct', 'owner_user_id' => 1, 'archived_at' => 0);

	pg_assert_false(ws_can_manage_channel($admin, $direct), 'nobody manages a direct message, not even one named as its owner');
	pg_assert_false(ws_can_audit_channel($admin, $direct), 'never opened for inspection');
	pg_assert_false(ws_can_read_channel(array('id' => 1, 'role' => 0, 'member' => false), $direct), 'team accounts only');

	// Membership is read from the database: the order of the rules is held
	// in source.
	$read = pg_test_function_source('ws_can_read_channel');
	$post = pg_test_function_source('ws_can_post_channel');

	pg_assert_contains("if (\$channel['kind'] === 'direct') {\n        return ws_direct_can_read(\$rights, \$channel);", $read);
	pg_assert_true(strpos($read, "'direct'") < strpos($read, 'ws_audit_open('), 'a direct message answers before the inspection');
	pg_assert_contains("if (\$channel['kind'] === 'direct') {\n        return ws_direct_can_post(\$rights, \$channel);", $post);
	pg_assert_contains("api_current_app()", pg_test_function_source('ws_direct_can_read'), 'an application\'s key reads none');
	pg_assert_contains('ws_direct_reachable($other)', pg_test_function_source('ws_direct_can_post'), 'the other person still of the team');

	// A disabled account keeps its rights: asked for beside them, or a
	// message goes to somebody who can no longer sign in to read it.
	$reachable = pg_test_function_source('ws_direct_reachable');
	pg_assert_contains('ws_rights_for_id($user_id)[\'member\']', $reachable);
	pg_assert_contains('!pg_user_id_is_disabled($user_id)', $reachable);
	pg_assert_contains('ws_direct_reachable($user_id)', pg_test_function_source('ws_direct_open'), 'none is started with one');
	pg_assert_contains('ws_direct_reachable($user_id)', pg_test_function_source('ws_api_directs_open'), 'nor over the API');
	pg_assert_contains('ws_direct_reachable($other)', pg_test_function_source('ws_direct_present'), 'the screen says why it is read only');
	pg_assert_contains('in_array($other, $disabled, true)', pg_test_function_source('ws_directs_for'), 'the list agrees');
}

function test_workspace_direct_every_action_that_takes_a_channel_is_classed()
{
	$classes = ws_direct_action_classes();
	$cases = workspace_direct_test_channel_cases();

	pg_assert_true(count($cases) > 60, 'the cases were found');

	foreach ($cases as $action) {
		pg_assert_true(isset($classes[$action]), $action . ' takes a channel and is not classed for a direct message (ws_direct_action_classes())');
	}

	foreach ($classes as $action => $class) {
		pg_assert_true(in_array($class, array('message', 'item', 'manage'), true), $action . ': ' . $class);
	}

	foreach (array('ws_send', 'ws_edit', 'ws_delete', 'ws_react', 'ws_attach', 'ws_file_group_done', 'ws_channel_notify', 'ws_sync', 'ws_search', 'ws_call_join') as $action) {
		pg_assert_same('message', ws_direct_action_class($action), $action . ' answers');
	}

	foreach (array('ws_task_save', 'ws_poll_create', 'ws_note_from_message', 'ws_thread_start', 'ws_flow_run_start', 'ws_mark') as $action) {
		pg_assert_same('item', ws_direct_action_class($action), $action . ' makes an item');
	}

	foreach (array('ws_channel_update', 'ws_channel_members_add', 'ws_channel_leave', 'ws_pin', 'ws_channel_claude', 'ws_channel_archive') as $action) {
		pg_assert_same('manage', ws_direct_action_class($action), $action . ' manages a channel');
	}
}

function test_workspace_direct_refusal_by_class()
{
	$direct = array('id' => 9, 'kind' => 'direct');
	$said = lang('A direct message takes messages only.');

	pg_assert_same('', ws_direct_refusal($direct, 'ws_send'));
	pg_assert_same($said, ws_direct_refusal($direct, 'ws_poll_create'));
	pg_assert_same($said, ws_direct_refusal($direct, 'ws_channel_update'));
	pg_assert_same($said, ws_direct_refusal($direct, 'ws_something_new'), 'an action not classed is refused');
	pg_assert_same($said, ws_direct_refusal($direct, ''), 'outside ws_handle_action()');
	pg_assert_same('', ws_direct_refusal(array('id' => 9, 'kind' => 'private'), 'ws_poll_create'), 'any other channel');
	pg_assert_same('', ws_direct_request_refusal('ws_send', array('channel_id' => 9)), 'a message action reads nothing');
	pg_assert_same('', ws_direct_request_refusal('ws_task_save', array()), 'no channel named');
}

function test_workspace_direct_the_check_sits_where_the_channel_is_resolved()
{
	pg_assert_contains('ws_direct_refusal($channel, ws_action_current())', pg_test_function_source('ws_action_channel'));

	$handle = pg_test_function_source('ws_handle_action');

	pg_assert_contains('ws_action_current($action);', $handle);
	pg_assert_true(strpos($handle, 'ws_direct_request_refusal($action, $request)') < strpos($handle, 'switch ($action) {'), 'an item or a change is refused before it starts');
}

function test_workspace_direct_a_line_tells_the_other_person_as_a_mention()
{
	$tokens = array(array('sigil' => '@', 'type' => 'dept', 'id' => 2));

	pg_assert_same(array_merge($tokens, array(array('sigil' => '@', 'type' => 'user', 'id' => 7))), ws_direct_notice_tokens($tokens, 7));
	pg_assert_same(array(array('sigil' => '@', 'type' => 'user', 'id' => 7)), ws_direct_notice_tokens(array(array('sigil' => '@', 'type' => 'user', 'id' => 7)), 7), 'once, whatever the line says');
	pg_assert_same($tokens, ws_direct_notice_tokens($tokens, 0), 'any other channel');

	$send = pg_test_function_source('ws_message_send');

	pg_assert_contains('ws_direct_notice_tokens($tokens, ws_direct_other_id($channel, (int) $viewer[\'id\']))', $send);
	pg_assert_contains('$notice_tokens, $app_id', $send, 'through ws_message_notify_mentions(): notify choice, quiet hours, status');
	pg_assert_contains("lang('Direct message')", pg_test_function_source('ws_inbox_place'), 'its notices name a direct message, not a #channel');
}

function test_workspace_direct_hidden_from_applications_events_agents_and_today()
{
	pg_assert_contains('(ws_channel_is_direct($channel) && !ws_direct_api_reach()) ||', pg_test_function_source('ws_api_channel_or_404'), 'no channel to an application; its two people\'s session in a route that opened the reads (tests/workspace_api_direct_test.php)');
	pg_assert_contains('ws_direct_event_quiet($event, (array) $data)', pg_test_function_source('pg_announce'), 'no webhook, flow or outside target');
	pg_assert_contains('ws_direct_event_quiet($event, (array) $payload)', pg_test_function_source('ws_event'), 'no scheduled action or waiting box');
	pg_assert_contains("((string) (\$channel['kind'] ?? '') === 'direct')", pg_test_function_source('ws_agent_reach_rows'), 'no agent wakes or is briefed');
	pg_assert_contains('!ws_channel_is_direct($channel)', pg_test_function_source('ws_home_talk'), 'Today');
	pg_assert_contains('ws_channel_is_direct($channel) ||', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/workspace_channel_export.php'), 'the channel export');

	// The two message searches give a line to whoever reads its channel:
	// a direct message's to its two people only.
	pg_assert_contains('ws_can_read_channel($viewer, $channel)', pg_test_function_source('ws_message_readable_rows'));
	pg_assert_contains('ws_message_readable_rows($viewer, ', pg_test_function_source('ws_message_search'));
	pg_assert_contains('ws_message_readable_rows($viewer, ', pg_test_function_source('ws_palette_message_rows'));
}

function test_workspace_direct_event_quiet_reads_only_workspace_events()
{
	pg_assert_false(ws_direct_event_quiet('order.created', array('channel_id' => 9)), 'an event outside the Workspace');
	pg_assert_false(ws_direct_event_quiet('workspace.message.created', array()), 'an event of no channel');
}

function test_workspace_direct_files_open_to_its_two_people_only()
{
	pg_assert_same('open', pg_ws_channel_file_verdict('direct', 3, true, true, false), 'one of its people');
	pg_assert_same('refuse', pg_ws_channel_file_verdict('direct', 0, true, false, true), 'an administrator, inspection or not');
	pg_assert_same('folder', pg_ws_channel_file_verdict('direct', 3, true, false, false), 'a user is left to the folder, given to its people only');
	// Out of the team nobody reads a direct message (ws_direct_read_verdict());
	// the folder right its people were given stays while they are out.
	pg_assert_same('refuse', pg_ws_channel_file_verdict('direct', 3, false, true, false), 'one of its people who left the team');

	pg_assert_contains('pg_explorer_direct_folders_hidden()', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php'), 'the File Manager drops the folder for everybody else');
}

function test_workspace_direct_the_schema_step()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_contains("upgrade_2026_11_0_ws_direct_kind();", $source, 'called');
	pg_assert_contains("ENUM('public','private','guest','thread','mailbox','direct') NOT NULL DEFAULT 'public'", $source);
	pg_assert_contains("strpos((string) \$kind['Type'], \"'direct'\") === false", $source, 'widened only when the value is missing');
}

// A group of files sent at once is one unread line, as in a channel: both
// unread counts of direct messages (the list's rows and GET /workspace/directs
// through ws_directs_for(), the Workspace row through ws_direct_unread_count())
// count a group by its head only.
function test_workspace_direct_unread_counts_a_file_group_once()
{
	$directs = pg_test_function_source('ws_directs_for');
	$subquery = substr($directs, (int) strpos($directs, '(SELECT COUNT(*) FROM ws_messages msg'));
	$subquery = substr($subquery, 0, (int) strpos($subquery, ' AS unread'));

	pg_assert_contains("ws_file_group_counted_sql('msg')", $subquery, 'the unread subquery of ws_directs_for()');
	pg_assert_contains("ws_file_group_counted_sql('msg')", pg_test_function_source('ws_direct_unread_count'), 'the Workspace row\'s count');
}
