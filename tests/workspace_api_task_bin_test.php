<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the bin of tasks in the external API, MCP and the assistants
 * (api_task_bin.php): the routes and their dry run, the bin's moments a
 * task answers with, the list's deleted parameter, the change kind both
 * assistants propose a delete through, and the two webhook events.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function ws_api_task_bin_test_route($id)
{
	foreach (ws_api_routes() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

function ws_api_task_bin_test_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
	$start = strpos($source, 'function ' . $function . '(');

	return ($start === false) ? '' : substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

function test_ws_api_task_bin_routes()
{
	$delete = ws_api_task_bin_test_route('workspace.tasks.delete');
	$twin = ws_api_task_bin_test_route('workspace.tasks.delete_post');
	$restore = ws_api_task_bin_test_route('workspace.tasks.restore');

	pg_assert_true(is_array($delete) && ($delete['method'] === 'DELETE') && ($delete['path'] === '/workspace/tasks/{id}'), 'DELETE /workspace/tasks/{id}');
	pg_assert_true(is_array($twin) && ($twin['method'] === 'POST') && ($twin['path'] === '/workspace/tasks/{id}/delete'), 'the POST twin for IIS');
	pg_assert_true(is_array($restore) && ($restore['method'] === 'POST') && ($restore['path'] === '/workspace/tasks/{id}/restore'), 'POST /workspace/tasks/{id}/restore');

	foreach (array($delete, $twin, $restore) as $route) {
		pg_assert_same('tasks:write', $route['scope'], $route['id'] . ' scope');
		pg_assert_true(!empty($route['dry_run']), $route['id'] . ' has a dry run');
	}

	// The delete and the restore are MCP tools; the twin is the same tool.
	pg_assert_true(!array_key_exists('mcp', $delete), 'delete is an MCP tool');
	pg_assert_true(!array_key_exists('mcp', $restore), 'restore is an MCP tool');
	pg_assert_same(false, $twin['mcp'], 'the POST twin is no second tool');

	// Deleting for good stays the person's own: no route.
	foreach (ws_api_routes() as $route) {
		pg_assert_true(strpos((string) $route['path'], '/workspace/tasks/{id}/purge') === false && strpos((string) $route['path'], '/forever') === false, $route['id'] . ' deletes for good');
	}
}

function test_ws_api_task_bin_dry_run_after_every_check()
{
	foreach (array('ws_api_task_delete' => 'ws_task_delete(', 'ws_api_task_restore' => 'ws_task_restore(') as $handler => $write) {
		$body = ws_api_task_bin_test_body('/includes/workspace/api_task_bin.php', $handler);
		$stop = strpos($body, 'api_dry_run_stop(');
		$check = strpos($body, 'ws_api_task_bin_refused(');

		pg_assert_true(($stop !== false) && ($check !== false) && ($check < $stop), $handler . ' checks before the dry run stops');
		pg_assert_true(strpos($body, $write, $stop) !== false, $handler . ' writes after the dry run stops');
		pg_assert_true(strpos($body, 'ws_api_as_owner(') !== false, $handler . ' logs in the owner\'s name');
	}

	$delete = ws_api_task_bin_test_body('/includes/workspace/api_task_bin.php', 'ws_api_task_delete');
	pg_assert_true(strpos($delete, 'ws_api_is_assistant()') < strpos($delete, 'api_dry_run_stop('), 'an assistant is refused before the dry run');
}

function test_ws_api_task_bin_moments()
{
	pg_assert_same(array('deleted_at' => null, 'restore_until' => null), ws_api_task_bin_moments(array('deleted_at' => 0), 30), 'a live task');
	pg_assert_same(array('deleted_at' => null, 'restore_until' => null), ws_api_task_bin_moments(array(), 30), 'before the upgrade');
	pg_assert_same(array('deleted_at' => 1000, 'restore_until' => 1000 + (30 * 86400)), ws_api_task_bin_moments(array('deleted_at' => 1000), 30), 'thirty days');
	pg_assert_same(array('deleted_at' => 1000, 'restore_until' => 1000 + (7 * 86400)), ws_api_task_bin_moments(array('deleted_at' => '1000'), 7), 'the site\'s days');
}

function test_ws_api_task_bin_task_answer()
{
	$schema = ws_api_task_schema();

	pg_assert_same('datetime?', $schema['deleted_at'] ?? '', 'deleted_at');
	pg_assert_same('datetime?', $schema['restore_until'] ?? '', 'restore_until');

	$list = ws_api_task_bin_test_route('workspace.tasks.list');
	$names = array_column($list['params'], 'name');

	pg_assert_true(in_array('deleted', $names, true), 'GET /workspace/tasks takes deleted');
	pg_assert_true(strpos(ws_api_task_bin_test_body('/includes/workspace/api_resources.php', 'ws_api_tasks_list'), 'ws_api_tasks_binned_list(') !== false, 'deleted lists the bin');
}

function test_ws_api_task_bin_assistants_propose_it()
{
	// Pinegrap AI (propose_change) and Claude (its answer's changes) read
	// the actions of ws_change_types(): a delete of a task is one of them.
	$types = ws_change_types();

	pg_assert_true(in_array('delete', $types['task']['actions'], true), 'a task can be proposed for deletion');

	// A deletion is tier 3: asked every time, under a job's leave too.
	pg_assert_true(!ws_talk_leave_may('task', 'delete', array(), null), 'deleting a task is asked every time');
	pg_assert_true(ws_talk_leave_may('task', 'update', array('title'), null), 'a title change may go under a leave');

	$check = ws_api_task_bin_test_body('/includes/workspace/changes.php', 'ws_change_check');
	pg_assert_true(strpos($check, 'ws_task_delete_check(') !== false, 'the change asks who may delete');

	$write = ws_api_task_bin_test_body('/includes/workspace/changes.php', 'ws_change_write_task');
	pg_assert_true(strpos($write, 'ws_task_delete(') !== false, 'the change deletes to the bin');
	pg_assert_true(strpos($write, "'binned'") !== false, 'the audit records it as moved to the bin');
}

function test_ws_api_task_bin_webhook_events()
{
	$events = ws_webhook_events();
	$scopes = ws_webhook_event_scopes();

	foreach (array('workspace.task.deleted', 'workspace.task.restored') as $event) {
		pg_assert_true(isset($events[$event]), $event . ' is listed');
		pg_assert_same('tasks:read', $scopes[$event] ?? '', $event . ' is read under tasks:read');
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ws_task_bin.php');
	pg_assert_true(strpos($source, "pg_announce('workspace.task.deleted'") !== false, 'the delete announces it');
	pg_assert_true(strpos($source, "pg_announce('workspace.task.restored'") !== false, 'the restore announces it');
}
