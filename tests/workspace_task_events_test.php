<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the task and board events (includes/workspace/task_events.php):
 * what workspace.task.updated lists as changed, start_date and parent in
 * every task payload, the parts and actions of workspace.board.changed, the
 * hush a bulk import writes under, the board's stamp, and the places that
 * announce them.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/webhook_payloads.php');

function ws_task_events_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_workspace_task_events_changed_names()
{
	$before = array('title' => 'Call', 'description' => 'x', 'start_date' => null, 'due_date' => '2026-11-19', 'priority' => 'normal', 'channel_id' => 4);

	pg_assert_same(array(), ws_task_changed_names($before, array()), 'nothing sent');
	pg_assert_same(array(), ws_task_changed_names($before, array('title' => 'Call', 'due_date' => '2026-11-19', 'channel_id' => '4')), 'the same values');
	pg_assert_same(array('title', 'priority'), ws_task_changed_names($before, array('priority' => 'high', 'title' => 'Call back')), 'in the catalogue\'s order');
	pg_assert_same(array('start_date'), ws_task_changed_names($before, array('start_date' => '2026-11-17')), 'a start date set');
	pg_assert_same(array('due_date'), ws_task_changed_names($before, array('due_date' => null)), 'a due date cleared');
	pg_assert_same(array(), ws_task_changed_names(array('start_date' => '0000-00-00') + $before, array('start_date' => null)), 'an empty date stays empty');
	pg_assert_same(array('channel_id'), ws_task_changed_names($before, array('channel_id' => 9)), 'another channel');
	pg_assert_same(array(), ws_task_changed_names($before, array('estimate_minutes' => 30, 'department_id' => 2)), 'what the event does not list');
}

function test_workspace_task_events_names()
{
	pg_assert_same(array('title', 'description', 'start_date', 'due_date', 'priority', 'channel_id', 'blocked_by', 'cover', 'ticks'), ws_task_updated_names());
	pg_assert_same('tasks:read', ws_webhook_event_scopes()['workspace.task.updated'] ?? '', 'a task\'s change is read with tasks:read');
	pg_assert_same('tasks:read', ws_webhook_event_scopes()['workspace.board.changed'] ?? '', 'the board is read with tasks:read');

	$events = ws_webhook_events();
	pg_assert_true(isset($events['workspace.task.updated']) && isset($events['workspace.board.changed']), 'both are in the catalogue');

	$payloads = ws_webhook_event_payloads();
	pg_assert_contains('changed', implode(' ', array_keys($payloads['workspace.task.updated']['fields'])));

	foreach (ws_task_updated_names() as $name) {
		pg_assert_contains($name, $payloads['workspace.task.updated']['fields']['changed'][1], 'the field names ' . $name);
	}
}

function test_workspace_task_events_payload_has_start_and_parent()
{
	$task = array('id' => 5, 'title' => 'T', 'status' => 'todo', 'priority' => 'normal', 'start_date' => '2026-11-17', 'due_date' => null, 'department_id' => 0, 'channel_id' => 3, 'creator_id' => 1, 'stage_id' => 0, 'parent_task_id' => 2);
	$payload = ws_task_event_payload($task, array(1));

	pg_assert_same('2026-11-17', $payload['start_date']);
	pg_assert_same(2, $payload['parent']);

	$payload = ws_task_event_payload(array('start_date' => null, 'parent_task_id' => 0) + $task, array(1));
	pg_assert_same(null, $payload['start_date'], 'no start date');
	pg_assert_same(null, $payload['parent'], 'not a sub-task');

	$payload = ws_task_event_payload(array_diff_key($task, array('parent_task_id' => 1, 'start_date' => 1)), array(1));
	pg_assert_same(null, $payload['parent'], 'a row before the sub-task column');
	pg_assert_same(null, $payload['start_date']);
}

function test_workspace_task_events_board_parts()
{
	$parts = ws_board_changed_parts();

	pg_assert_same(array('column', 'label', 'field'), array_keys($parts));

	foreach ($parts as $part => $actions) {
		foreach (array('created', 'updated') as $action) {
			pg_assert_true(in_array($action, $actions, true), $part . ' ' . $action);
		}
	}

	pg_assert_same(array('created', 'updated', 'archived', 'restored'), $parts['label'], 'a label is archived, never deleted');
	pg_assert_same(array('created', 'updated', 'moved', 'deleted'), $parts['field']);

	$sample = ws_webhook_event_payloads()['workspace.board.changed']['sample'];
	pg_assert_true(isset($parts[$sample['part']]) && in_array($sample['action'], $parts[$sample['part']], true), 'the sample is one of them');
}

function test_workspace_task_events_hush()
{
	pg_assert_false(ws_events_hush(), 'not held');
	pg_assert_false(ws_events_hushed('workspace.task.created'));

	ws_events_hush(true);
	pg_assert_true(ws_events_hushed('workspace.task.created'), 'a Workspace event is held');
	pg_assert_true(ws_events_hushed('workspace.task.labels_changed'));
	pg_assert_false(ws_events_hushed('order.created'), 'another event is not');
	ws_events_hush(false);

	pg_assert_false(ws_events_hushed('workspace.task.created'), 'released');
	pg_assert_contains('ws_events_hushed($event)', ws_task_events_test_source('includes/fn/events.php'), 'pg_announce() asks');

	$import = ws_task_events_test_source('includes/workspace/board_import_write.php');
	pg_assert_contains('ws_events_hush(true)', $import, 'the Trello import holds its events');
	pg_assert_contains('ws_events_hush($held)', $import, 'and gives back what was before');
}

function test_workspace_task_events_board_stamp()
{
	$a = ws_channel_board_stamp_of(array(3, 100, serialize(array(array('id' => 1, 'name' => 'Review')))));
	$b = ws_channel_board_stamp_of(array(3, 100, serialize(array(array('id' => 1, 'name' => 'Checked')))));

	pg_assert_true($a !== $b, 'a renamed column moves the stamp');
	pg_assert_same($a, ws_channel_board_stamp_of(array(3, 100, serialize(array(array('id' => 1, 'name' => 'Review'))))), 'the same board, the same stamp');
	pg_assert_same(32, strlen($a));

	$source = ws_task_events_test_source('includes/workspace/channel_board.php');

	foreach (array('ws_channel_stages', 'ws_labels', 'ws_channel_task_fields') as $table) {
		pg_assert_contains('FROM ' . $table . ' ', $source, 'the stamp reads ' . $table);
	}
}

function test_workspace_task_events_announcing_places()
{
	$stages = ws_task_events_test_source('includes/workspace/channel_stages.php');

	foreach (array('created', 'updated', 'moved', 'deleted') as $action) {
		pg_assert_contains("ws_board_changed_announce(\$channel['id'], 'column', '" . $action . "'", $stages, 'a column ' . $action);
	}

	pg_assert_contains('UPDATE ws_tasks SET stage_id = ?, updated_at = ? WHERE channel_id = ? AND stage_id = ?', $stages, 'a deleted column touches the tasks it moves');

	pg_assert_contains("ws_task_updated_announce(\$task['id'], ws_task_changed_names(\$task, \$clean))", ws_task_events_test_source('includes/workspace/tasks.php'), 'a task update');
	pg_assert_contains("array('blocked_by')", ws_task_events_test_source('includes/workspace/task_links.php'), 'the tasks it waits for');
	pg_assert_contains("array('cover')", ws_task_events_test_source('includes/fn/ws_task_files.php'), 'the cover');
	pg_assert_contains("array('ticks')", ws_task_events_test_source('includes/workspace/task_work.php'), 'a tick');

	$labels = ws_task_events_test_source('includes/workspace/labels.php');

	foreach (array("'label', 'created'", "'label', 'updated'", "'label', \$archive ? 'archived' : 'restored'") as $needle) {
		pg_assert_contains($needle, $labels, 'a label ' . $needle);
	}

	pg_assert_contains("ws_board_changed_announce(\$channel_id, 'field', \$done[\$action]", ws_task_events_test_source('includes/workspace/task_fields.php'), 'a task field');
}
