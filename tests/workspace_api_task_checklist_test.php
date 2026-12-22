<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a task's checklist item by item in the external API and MCP
 * (api_task_checklist.php): the two write routes, the items GET
 * /workspace/tasks/{id} answers, and the panel's own checks run before the
 * dry run stops.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/oauth/server.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/dry_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function ws_api_task_checklist_test_route($id)
{
	foreach (ws_api_routes() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

function ws_api_task_checklist_test_body($function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_task_checklist.php');
	$start = strpos($source, 'function ' . $function . '(');

	return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

// Both writes under tasks:write, rehearsable and open to MCP.
function test_ws_api_task_checklist_routes()
{
	$check = ws_api_task_checklist_test_route('workspace.tasks.check');
	$add = ws_api_task_checklist_test_route('workspace.tasks.items.create');

	pg_assert_true(is_array($check) && is_array($add), 'both routes are declared');
	pg_assert_same('/workspace/tasks/{id}/check', $check['path']);
	pg_assert_same('/workspace/tasks/{id}/items', $add['path']);

	foreach (array($check, $add) as $route) {
		pg_assert_same('POST', $route['method']);
		pg_assert_same('tasks:write', $route['scope'], 'no new scope');
		pg_assert_true(!empty($route['dry_run']), 'a dry run');
		pg_assert_true(($route['mcp'] ?? true) !== false, 'an MCP tool');
		pg_assert_same('WorkspaceTaskChecklist', $route['returns']);
	}

	pg_assert_same(201, $add['status'], 'an item is created');

	$objects = ws_openapi_objects();

	pg_assert_same('ws_api_task_checklist_schema', $objects['WorkspaceTaskChecklist'] ?? null);
	pg_assert_same('ws_api_task_checklist_item_schema', $objects['WorkspaceTaskChecklistItem'] ?? null);
	pg_assert_same(array('WorkspaceTaskChecklistItem'), ws_api_task_detail_schema()['items'], 'the task carries its items');
}

// A tick overrides how the item was written; an item made a sub-task follows
// it and takes no tick.
function test_ws_api_task_checklist_items()
{
	$items = array(
		array('index' => 0, 'checked' => false, 'text' => 'Bring the form'),
		array('index' => 1, 'checked' => true, 'text' => 'Call ahead'),
		array('index' => 2, 'checked' => false, 'text' => 'Order the parts'),
		array('index' => 3, 'checked' => false, 'text' => 'Fit them'),
	);
	$ticks = array(
		0 => array('checked' => true, 'user_id' => 7, 'name' => 'Ayşe', 'updated_at' => 1780000000),
		1 => array('checked' => false, 'user_id' => 8, 'name' => 'Can', 'updated_at' => 1780000100),
		2 => array('checked' => false, 'user_id' => 7, 'name' => 'Ayşe', 'updated_at' => 1780000200),
	);
	$subtasks = array(2 => array('id' => 55, 'status' => 'done'));

	$out = ws_api_task_checklist_items($items, $ticks, $subtasks);

	pg_assert_same(4, count($out));
	pg_assert_same(array(true, false, true, false), array_column($out, 'checked'));
	pg_assert_same(array('id' => 7, 'name' => 'Ayşe'), $out[0]['by']);
	pg_assert_same(api_time(1780000000), $out[0]['at']);
	pg_assert_same(null, $out[2]['by'], 'a sub-task\'s item has no tick of its own');
	pg_assert_same(55, $out[2]['task_id']);
	pg_assert_same(null, $out[3]['by'], 'nobody touched it');
	pg_assert_same(null, $out[3]['at']);
	pg_assert_same(null, $out[0]['task_id']);
	pg_assert_same('Fit them', $out[3]['text']);
	pg_assert_same(array(false, false, true, false), array_column($out, 'follows'), 'only the item of an open or done sub-task follows it');
	pg_assert_same(array(null, null, 'done', null), array_column($out, 'subtask_status'));

	// A cancelled sub-task unties its item: its own tick, still its task_id.
	$out = ws_api_task_checklist_items($items, $ticks, array(0 => array('id' => 56, 'status' => 'cancelled'), 1 => array('id' => 57, 'status' => 'cancelled')));

	pg_assert_same(array(true, false), array($out[0]['checked'], $out[1]['checked']), 'the hand tick counts');
	pg_assert_same(array('id' => 7, 'name' => 'Ayşe'), $out[0]['by']);
	pg_assert_same(56, $out[0]['task_id'], 'the link stays');
	pg_assert_same(false, $out[0]['follows'], 'a cancelled sub-task\'s item is untied');
	pg_assert_same('cancelled', $out[0]['subtask_status']);

	$out = ws_api_task_checklist_items($items, array(), array(3 => array('id' => 58, 'status' => 'todo')));

	pg_assert_same(true, $out[3]['follows'], 'an open sub-task holds its item');
	pg_assert_same(false, $out[3]['checked']);
	pg_assert_same('todo', $out[3]['subtask_status']);

	$keys = array_keys(ws_api_task_checklist_item_schema());
	pg_assert_same($keys, array_keys($out[0]), 'every key declared, no other');
}

// The panel's check first, then the dry run's stop, then the write.
function test_ws_api_task_checklist_handlers_check_before_writing()
{
	foreach (array(
		'ws_api_task_checklist_tick' => array('ws_task_check_set_check(', 'api_dry_run_stop(', 'ws_task_check_set('),
		'ws_api_task_checklist_add'  => array('ws_task_item_add_check(', 'api_dry_run_stop(', 'ws_task_item_add('),
	) as $function => $order) {
		$body = ws_api_task_checklist_test_body($function);
		$last = -1;

		pg_assert_contains('ws_api_task_or_404(', $body, $function . ' reads only a task the owner sees');

		foreach ($order as $call) {
			$at = strpos($body, $call);
			pg_assert_true(($at !== false) && ($at > $last), $function . ': ' . $call . ' in its place');
			$last = $at;
		}
	}

	pg_assert_contains('ws_api_writer_app_id()', ws_api_task_checklist_test_body('ws_api_task_checklist_add'), 'the description is saved under the writer');
}

// A tick that asks for what the item already is writes nothing: before, the
// write stored a new tick row and announced workspace.task.updated (ticks)
// though nothing moved, and the route said no event was announced at all.
function test_ws_api_task_checklist_tick_changes()
{
	$items = array(
		array('item' => 0, 'checked' => true),
		array('item' => 1, 'checked' => false),
	);

	pg_assert_false(ws_api_task_checklist_tick_changes($items, 0, true), 'already ticked');
	pg_assert_true(ws_api_task_checklist_tick_changes($items, 0, false), 'cleared');
	pg_assert_false(ws_api_task_checklist_tick_changes($items, 1, false), 'already clear');
	pg_assert_true(ws_api_task_checklist_tick_changes($items, 1, true), 'ticked');
	pg_assert_true(ws_api_task_checklist_tick_changes($items, 5, true), 'an item not listed is no "already"');

	$body = ws_api_task_checklist_test_body('ws_api_task_checklist_tick');

	pg_assert_contains('if ($changes)', $body, 'the write waits for a change');
	pg_assert_true(strpos($body, 'if ($changes)') < strpos($body, 'ws_task_check_set($viewer'), 'the write is inside the guard');

	$route = ws_api_task_checklist_test_route('workspace.tasks.check');

	pg_assert_false(strpos($route['details'], 'Not announced') !== false, 'the tick is announced');
	pg_assert_contains('workspace.task.updated', $route['details'] . $route['description'], 'the event it sends is named');
}
