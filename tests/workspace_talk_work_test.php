<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what an assistant proposes out of a conversation
 * (includes/workspace/talk_work.php): a message marked, an item of its
 * checklist made a task, an approval asked about a task; what an Undo keeps;
 * and a task's tie to the message it came from.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_module_reads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/report_ai.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// Each kind is asked for under its route's permissions, checked, written,
// classed for a leave, kept out of flows and given to Claude by a route.
function test_workspace_talk_work_kinds_are_registered()
{
	$check = pg_test_function_source('ws_change_check');
	$leave = ws_talk_leave_kinds();

	pg_assert_same(array('message_mark', 'message_task', 'approval'), array_keys(ws_ai_tw_scopes()));

	foreach (ws_ai_tw_scopes() as $kind => $scopes) {
		pg_assert_same('', ws_ai_wk_scope_refusal($kind, '', '', $scopes['scopes']), $kind . ' with its permissions');
		pg_assert_contains($scopes['scopes'][1], ws_ai_wk_scope_refusal($kind, '', '', array($scopes['scopes'][0])), $kind . ': the missing permission is named');
		pg_assert_contains("case '" . $kind . "':", $check, $kind . ' is checked');
		pg_assert_contains("ws_ai_tw_check(\$viewer, '" . $kind . "'", pg_test_function_source('ws_change_write_' . $kind), $kind . ' is checked again before it is written');
		pg_assert_true(in_array($kind, ws_scheduled_change_skipped(), true), $kind . ': no flow makes one');
		pg_assert_contains("'" . $kind . "'", pg_test_function_source('ws_scheduled_record_types'), $kind . ': nor waits on one');
		pg_assert_true(isset(ws_ai_parity_kinds()[$kind]), $kind . ' has its route');
	}

	pg_assert_same(array('asks', 'may', 'asks'), array($leave['message_mark'], $leave['message_task'], $leave['approval']));
}

// Every write goes through the function the screen's button calls.
function test_workspace_talk_work_one_writer()
{
	foreach (array(
		'ws_change_write_message_mark' => 'ws_message_mark($viewer, ',
		'ws_change_write_message_task' => 'ws_checklist_item_task($viewer, ',
		'ws_change_write_approval'     => 'ws_task_approval_create($viewer, ',
	) as $writer => $call) {
		pg_assert_contains($call, pg_test_function_source($writer), $writer);
	}

	$check = pg_test_function_source('ws_ai_tw_check');

	foreach (array('ws_message_mark_check($viewer, ', 'ws_checklist_item_task_check($viewer, ', 'ws_approval_input($viewer, ') as $call) {
		pg_assert_contains($call, $check, 'the button\'s own check');
	}
}

// A message is refused alike whether it is gone or out of reach.
function test_workspace_talk_work_message_reach()
{
	$source = pg_test_function_source('ws_ai_tw_message');

	foreach (array("(int) \$message['deleted_at'] === 0", 'ws_can_read_channel($viewer, $channel)', 'ws_can_post_channel($viewer, $channel)', 'ws_message_in_past($message)') as $gate) {
		pg_assert_contains($gate, $source, $gate);
	}

	pg_assert_same(null, ws_ai_tw_message(array('id' => 5, 'member' => false), 9), 'nobody outside the team');
	pg_assert_false(ws_ai_tw_allowed(array('id' => 5, 'member' => false), 'message_mark', 9));
	pg_assert_false(ws_ai_tw_allowed(array('id' => 5, 'member' => false), 'approval', 0));
	pg_assert_same(null, ws_ai_tw_allowed(array('id' => 5, 'member' => true), 'task', 9), 'no other kind');
}

function test_workspace_talk_work_mark_words()
{
	pg_assert_same(array('message', 'decision', 'note'), array_map('ws_ai_tw_mark_kind', array('none', 'decision', 'note')));
	pg_assert_same('none', ws_ai_tw_record_of('message_mark', array('kind' => 'message'))['__mark']);
	pg_assert_same('decision', ws_ai_tw_record_of('message_mark', array('kind' => 'decision'))['__mark']);
	pg_assert_same(lang('Decision'), ws_change_show('message_mark', 'mark', 'decision'));
	pg_assert_same(lang('No mark'), ws_change_show('message_mark', 'mark', 'none'));
}

// Undo of a mark gives it back to whoever gave it, never to who undoes it.
function test_workspace_talk_work_mark_undo_keeps_the_marker()
{
	$was = array('kind' => 'decision', 'marked_by_kind' => 'app', 'marked_by' => '12', 'marked_at' => '1700000000');
	$kept = ws_change_item_kept('message_mark', array('name' => 'mark', 'from' => 'decision', 'to' => 'note'), $was);
	pg_assert_same('decision|app|12|1700000000', $kept['from_state']);

	$row = array('record_type' => 'message_mark', 'fields' => json_encode(array($kept)));
	pg_assert_same(array('to' => 'note', 'kind' => 'decision', 'marked_by_kind' => 'app', 'marked_by' => 12, 'marked_at' => 1700000000), ws_ai_tw_undo_of($row));

	// Marked by somebody since: the card is out of date.
	pg_assert_false(ws_change_item_moved('message_mark', $kept, $was));
	pg_assert_true(ws_change_item_moved('message_mark', $kept, array('marked_by' => '3', 'marked_by_kind' => 'user') + $was));

	pg_assert_same(null, ws_ai_tw_undo_of(array('record_type' => 'message_mark', 'fields' => '[]')), 'nothing kept');
}

// A task made of an item is known by what the change kept of it.
function test_workspace_talk_work_task_undo()
{
	$kept = array('made' => 41, 'after' => array('title' => 'Order paper'));
	$row = array('record_type' => 'message_task', 'snapshot' => json_encode(array('task_undo' => $kept)));

	pg_assert_same($kept, ws_ai_tw_undo_of($row));
	pg_assert_same(null, ws_ai_tw_undo_of(array('snapshot' => '') + $row));
	pg_assert_true(ws_agent_undo_open(array('record_type' => 'message_task', 'status' => 'applied', 'decided_at' => 100, 'applied_by_kind' => 'user'), 200), 'also when the person pressed it');
	pg_assert_false(ws_agent_undo_open(array('record_type' => 'approval', 'status' => 'applied', 'decided_at' => 100, 'applied_by_kind' => 'user'), 200), 'an approval has none');
	pg_assert_true(ws_ai_tw_warning('approval') !== '', 'and its card says so');
	pg_assert_same('', ws_ai_tw_warning('message_task'));

	$undo = pg_test_function_source('ws_ai_tw_undo');
	pg_assert_true(strpos($undo, 'ws_task_whole_moved_on(') < strpos($undo, 'ws_task_delete('), 'one changed since stays');
}

// An item is held by its words, as its number alone names another one later.
function test_workspace_talk_work_item_by_words()
{
	$record = ws_ai_tw_record_of('message_task', array('body' => "- [ ] Pack\n- [ ] Book the hotel"));
	$item = ws_change_item_kept('message_task', array('name' => 'item', 'from' => null, 'to' => 1), $record);

	pg_assert_same('Book the hotel', $item['from']);
	pg_assert_false(ws_change_item_moved('message_task', $item, $record));
	pg_assert_true(ws_change_item_moved('message_task', $item, ws_ai_tw_record_of('message_task', array('body' => "- [ ] Book the hotel\n- [ ] Pack"))));
	pg_assert_true(ws_change_does_something('message_task', array('item' => array('int', array(0, 9), 'Item', '')), array($item)));
}

// Another channel's readers are not told what a message holds.
function test_workspace_talk_work_decision_names_values_in_its_channel_only()
{
	$viewer = array('id' => 5);
	$here = array('id' => 8, 'kind' => 'public');

	pg_assert_true(ws_change_decision_named($viewer, 'message_task', array('channel_id' => 8), $here));
	pg_assert_false(ws_change_decision_named($viewer, 'message_task', array('channel_id' => 9), $here));
	pg_assert_false(ws_change_decision_named($viewer, 'message_mark', null, null));
	pg_assert_true(ws_change_decision_named($viewer, 'message_mark', array('channel_id' => 9), array('id' => 3, 'kind' => 'assistant', 'created_by' => 5)), 'the person\'s own talk');
}

// A message is a source a task may name, and stays one through a change.
function test_workspace_talk_work_task_refs()
{
	pg_assert_same(array('message:42', 'order:7'), ws_task_whole_refs(array('<#message:42>', array('type' => 'order', 'id' => 7))));
	pg_assert_same(null, ws_task_whole_refs(array('user:3')), 'a person is no source');
	pg_assert_contains('ws_task_ref_kinds()', pg_test_function_source('ws_task_whole_record'));
	pg_assert_contains('ws_can_see_task($viewer, $task', pg_test_function_source('ws_message_made_tasks_map'), 'a chip only for who may see the task');
}

// Messages a read gave are known; a number in the middle of a line is not.
function test_workspace_talk_work_seen()
{
	$state = array();
	ws_ai_tw_seen($state, "Latest messages:\n[812 · 2026-12-24 10:00 · Ada] We take [99 · x\n[813 · 2026-12-24 10:01 · Lin] Agreed");
	ws_ai_tw_seen($state, array('kind' => 'decisions', 'read' => array('data' => array(array('id' => 700)))));
	ws_ai_tw_seen($state, array('kind' => 'plan_items', 'read' => array('data' => array(array('id' => 5)))));

	pg_assert_same(array('message:812', 'message:813', 'message:700'), $state['seen']);
}

// read_module decisions runs the route for the person who asked, behind the
// assistant's channel gate.
function test_workspace_talk_work_decisions_read()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
	$kind = ws_ai_module_reads_catalogue()['decisions'];

	pg_assert_same('workspace.decisions.list', $kind['list']);
	pg_assert_same(array('search' => 'search', 'from' => 'from', 'to' => 'to', 'of' => 'channel_id'), $kind['query']);
	pg_assert_same('ws_api_decisions_list_for', ws_report_ai_runner('ws_api_decisions_list'));

	$source = pg_test_function_source('ws_api_decisions_list_for');
	pg_assert_contains('ws_timeline($viewer, $filters, $cursor, $limit, $channel_filter)', $source);
	pg_assert_contains("api_has_scope(api_current_scopes(), 'tasks:read')", $source, 'a decision\'s tasks need the tasks permission');
	pg_assert_true(strpos($source, 'ws_api_viewer()') === false, 'no calling application is read');
}
