<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a task's parts written by an assistant: the task change kind's
 * due time, estimate, labels, column, checklist and cover
 * (includes/workspace/ai_ws_writes.php), the task_file kind, and
 * POST /workspace/tasks/{id}/files, which adds a file to a task as the
 * drawer's "Add a file" does (includes/workspace/api_task_files.php,
 * includes/fn/ws_task_files.php).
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/router.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_ws_writes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/ws_task_files.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_task_parts_test_route($id)
{
	foreach (ws_api_routes() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

function workspace_task_parts_test_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
	$start = strpos($source, 'function ' . $function . '(');

	return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

// The file's tag goes on a line of its own at the description's end, as
// the drawer saves it; an empty description is the tag alone.
function test_ws_task_file_tagged()
{
	pg_assert_same('<#file:7>', ws_task_file_tagged('', 7), 'an empty description');
	pg_assert_same("- [ ] measure\n<#file:7>", ws_task_file_tagged("- [ ] measure\n\n  ", 7), 'trailing blank lines dropped');
	pg_assert_same("Text\n<#file:3>\n<#file:9>", ws_task_file_tagged("Text\n<#file:3>", 9), 'after the tags already there');
}

// The route: tasks:write, rehearsable, a form part or base64 or a file of
// the site, cover in the same call, an MCP tool.
function test_ws_api_task_files_create_route()
{
	$route = workspace_task_parts_test_route('workspace.tasks.files.create');

	pg_assert_true(is_array($route), 'the route is declared');
	pg_assert_same('POST', $route['method']);
	pg_assert_same('/workspace/tasks/{id}/files', $route['path']);
	pg_assert_same('tasks:write', $route['scope'], 'no new scope');
	pg_assert_true(!empty($route['dry_run']), 'a dry run');
	pg_assert_same('file', $route['form_file'], 'a form part named file');
	pg_assert_true(($route['mcp'] ?? true) !== false, 'Claude gets it as a tool');
	pg_assert_same(201, $route['status']);
	pg_assert_same('WorkspaceTask', $route['returns']);
	pg_assert_same(array('id', 'name', 'content_base64', 'file_id', 'cover'), array_column($route['params'], 'name'));
}

// The handler checks before the dry run stops it, and writes through the
// shared function: the check and the write are one rule with the change kind.
function test_ws_api_task_files_create_checks_before_the_dry_run()
{
	$body = workspace_task_parts_test_body('/includes/workspace/api_task_files.php', 'ws_api_task_files_create');
	$check = strpos($body, 'ws_task_file_add_check(');
	$stop = strpos($body, 'api_dry_run_stop(');
	$write = strpos($body, 'ws_task_file_add($viewer');

	pg_assert_true(($check !== false) && ($stop !== false) && ($write !== false), 'check, dry run and write are there');
	pg_assert_true(($check < $stop) && ($stop < $write), 'the check comes first, the write last');
	pg_assert_contains("api_fail(403, 'forbidden'", $body, 'who may not change the task hears 403');

	$add = workspace_task_parts_test_body('/includes/fn/ws_task_files.php', 'ws_task_file_add');
	pg_assert_contains("'<#task:' . (int) \$task['id'] . '>'", $add, 'posted with the task\'s tag, as the drawer');
	pg_assert_contains('ws_task_file_tagged(', $add, 'tagged at the end of the description');
	pg_assert_contains('ws_task_cover_write(', $add, 'the cover in the same call');
}

// The parts a task change carries, update only; clashes are refused before
// any write.
function test_ws_ai_ws_task_parts()
{
	pg_assert_same(array('due_time', 'labels', 'cover'), ws_ai_ws_task_parts_sent(array('cover' => 4, 'title' => 'x', 'due_time' => '10:00', 'labels' => array(2))), 'in their order');
	pg_assert_same(array(), ws_ai_ws_task_parts_sent(array('title' => 'x')), 'no part');

	$refused = ws_ai_ws_task_check(array('id' => 1), 'create', array(), array('title' => 'New', 'column' => 3));
	pg_assert_contains('column', $refused, 'a new task takes no part: named');

	pg_assert_true(ws_ai_ws_task_parts_clash(array('column' => 3, 'status' => 'done')) !== '', 'a column carries its status');
	pg_assert_true(ws_ai_ws_task_parts_clash(array('item_checked' => 0, 'description' => 'x')) !== '', 'items counted in the description as it is');
	pg_assert_true(ws_ai_ws_task_parts_clash(array('item_checked' => 2, 'item_cleared' => 2)) !== '', 'one item ticked and cleared');
	pg_assert_same('', ws_ai_ws_task_parts_clash(array('item_checked' => 1, 'item_cleared' => 2, 'checklist_add' => 'x', 'column' => 4)), 'parts that do not clash');
}

// The due time, the estimate and the labels go to ws_task_update() as the
// API's update gives them.
function test_ws_ai_ws_task_data_maps_the_parts()
{
	$data = ws_ai_ws_task_data(array('due_time' => '14:30', 'estimate_minutes' => '90', 'labels' => array('4', 2), 'cover' => 5, 'column' => 3));

	pg_assert_same('14:30', $data['due_time']);
	pg_assert_same(90, $data['estimate_minutes']);
	pg_assert_same(array(4, 2), $data['labels']);
	pg_assert_false(array_key_exists('cover', $data) || array_key_exists('column', $data), 'the cover and the column are written apart');
	pg_assert_same('', ws_ai_ws_task_data(array('due_time' => ''))['due_time'], 'an empty time clears it');
}

// The kinds: the task's parts as fields of the task kind, a file put on a
// task as its own create-only kind under tasks:write.
function test_ws_change_types_task_parts_and_task_file()
{
	$types = pg_test_ws_change_types();
	$fields = $types['task']['fields'];

	foreach (array('due_time', 'estimate_minutes', 'labels', 'column', 'checklist_add', 'item_checked', 'item_cleared', 'cover') as $name) {
		pg_assert_true(isset($fields[$name]), 'task.' . $name);
	}

	pg_assert_same(array(-1, 2147483647), $fields['cover'][1], 'the cover takes -1 and 0');
	pg_assert_same('label', $fields['labels'][1], 'labels by their ids');
	pg_assert_same(array('create'), $types['task_file']['actions'], 'a file is put on a task');
	pg_assert_same(array('file_id'), $types['task_file']['required']);
	pg_assert_true(isset($types['task_file']['create']['task_id']), 'on a task');
	pg_assert_same('tasks:write', ws_ai_ws_writes_scopes()['task_file'], 'the route\'s scope');
	pg_assert_same('ws_labels', ws_change_id_tables()['label'], 'labels are checked against their table');
	pg_assert_contains('file_id', ws_ai_ws_writes_guide('task_file'), 'the model is told how');
	pg_assert_contains('item_checked', ws_ai_ws_writes_guide('task'), 'and of the parts');
}

// The register's tasks line names no step: each write PP5d owed has its tool.
function test_ws_ai_parity_tasks_writes_given()
{
	$writes = ws_ai_parity()['tasks']['writes'];

	pg_assert_false(in_array('PP5d', $writes, true), 'no write is owed to PP5d');
	pg_assert_same('propose_change:task_file', $writes['workspace.tasks.files.create'], 'a file put on a task');

	foreach (array('check', 'items.create', 'column.set', 'labels.set', 'cover') as $route) {
		pg_assert_same('propose_change:task', $writes['workspace.tasks.' . $route], $route);
	}
}
