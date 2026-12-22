<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a task's files, cover and Duplicate in the external API and MCP
 * (api_task_files.php): the two write routes, the files GET
 * /workspace/tasks/{id} answers as objects, the message each is fetched
 * through, and the body a copy is made with.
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

function ws_api_task_files_test_route($id)
{
	foreach (ws_api_routes() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

function ws_api_task_files_test_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
	$start = strpos($source, 'function ' . $function . '(');

	return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

function ws_api_task_files_test_defaults($over = array())
{
	return $over + array(
		'copy_of'       => 12,
		'title'         => 'Order shelves',
		'description'   => "- [ ] measure\n<#file:7>",
		'assignees'     => array(3, 4),
		'priority'      => 'high',
		'department_id' => 0,
		'channel_id'    => 5,
		'labels'        => array(8),
		'stage_id'      => 21,
		'fields'        => (object) array('2' => 'Blue'),
		'cover_file_id' => 7,
	);
}

// Both writes under tasks:write, rehearsable and open to MCP.
function test_ws_api_task_files_routes()
{
	$cover = ws_api_task_files_test_route('workspace.tasks.cover');
	$copy = ws_api_task_files_test_route('workspace.tasks.duplicate');

	pg_assert_true(is_array($cover) && is_array($copy), 'both routes are declared');
	pg_assert_same('/workspace/tasks/{id}/cover', $cover['path']);
	pg_assert_same('/workspace/tasks/{id}/duplicate', $copy['path']);

	foreach (array($cover, $copy) as $route) {
		pg_assert_same('POST', $route['method']);
		pg_assert_same('tasks:write', $route['scope'], 'no new scope');
		pg_assert_true(!empty($route['dry_run']), 'a dry run');
		pg_assert_true(($route['mcp'] ?? true) !== false, 'an MCP tool');
		pg_assert_same('WorkspaceTask', $route['returns']);
	}

	pg_assert_same(201, $copy['status'], 'a copy is created');
	pg_assert_same(-1, $cover['params'][1]['min'], '-1 clears the cover');
	pg_assert_same('ws_api_task_file_schema', ws_openapi_objects()['WorkspaceTaskFile'] ?? null);
	pg_assert_same(array('WorkspaceTaskFile'), ws_api_task_schema()['files'], 'files are objects');
}

// A file a token can fetch names its message; one the owner reads no message
// of, or may not open, names none.
function test_ws_api_task_files_objects()
{
	$files = ws_api_task_files(array(
		array('id' => 7, 'name' => 'shelf.png', 'size' => 2048, 'picture' => true, 'known' => true, 'cover' => true),
		array('id' => 9, 'name' => 'offer.pdf', 'size' => 10, 'picture' => false, 'known' => true, 'cover' => false),
		array('id' => 11, 'name' => 'file 11', 'size' => 5, 'picture' => false, 'known' => false, 'cover' => false),
	), array(7 => 301, 11 => 302), function ($id) { return '/integration.php/workspace/messages/' . $id . '/file'; });

	pg_assert_same(array(7, 9, 11), array_column($files, 'id'), 'tag order');
	pg_assert_same('image', $files[0]['kind']);
	pg_assert_same('pdf', $files[1]['kind']);
	pg_assert_same(2048, $files[0]['size']);
	pg_assert_true($files[0]['cover'] && $files[0]['picture'], 'the cover shown');
	pg_assert_same(301, $files[0]['message_id']);
	pg_assert_true(substr($files[0]['api_url'], -strlen('/workspace/messages/301/file')) === '/workspace/messages/301/file', 'fetched through its message');
	pg_assert_same(null, $files[1]['message_id'], 'no message the owner reads');
	pg_assert_same(null, $files[1]['api_url']);
	pg_assert_same(null, $files[2]['message_id'], 'a file the owner may not open');
	pg_assert_same(array_keys(ws_api_task_file_schema()), array_keys($files[0]), 'the schema names every key');
}

// The first message of each file, in a channel the reader reads.
function test_ws_task_files_messages_pick()
{
	$rows = array(
		array('id' => 40, 'channel_id' => 2, 'file_id' => 7),
		array('id' => 41, 'channel_id' => 3, 'file_id' => 7),
		array('id' => 42, 'channel_id' => 3, 'file_id' => 7),
		array('id' => 43, 'channel_id' => 2, 'file_id' => 9),
	);

	pg_assert_same(array(7 => 41), ws_task_files_messages_pick($rows, array(3)), 'an unread channel is passed over');
	pg_assert_same(array(7 => 40, 9 => 43), ws_task_files_messages_pick($rows, array(2, 3)), 'the first written');
	pg_assert_same(array(), ws_task_files_messages_pick($rows, array()), 'nothing readable');
}

// The copy is made from the Duplicate defaults: starts todo, keeps a to do
// column only, carries the cover choice.
function test_ws_api_task_duplicate_body()
{
	$todo = array('id' => 21, 'status' => 'todo');
	$body = ws_api_task_duplicate_body(ws_api_task_files_test_defaults(), $todo, array());

	pg_assert_same('todo', $body['status'], 'a copy starts todo');
	pg_assert_same('21', $body['column'], 'its to do column');
	pg_assert_same(5, $body['channel_id']);
	pg_assert_same(array(3, 4), $body['assignees']);
	pg_assert_same(array(8), $body['labels']);
	pg_assert_same(array('2' => 'Blue'), $body['fields'], 'field values as an array');
	pg_assert_same(7, $body['copy_cover']);
	pg_assert_same(12, $body['copy_of']);
	pg_assert_false(isset($body['department_id']), 'no department');
	pg_assert_false(isset($body['due_date']) || isset($body['start_date']), 'no dates');

	$body = ws_api_task_duplicate_body(ws_api_task_files_test_defaults(), array('id' => 21, 'status' => 'done'), array('title' => 'Again', 'force' => true));

	pg_assert_false(isset($body['column']), 'a done column is not kept');
	pg_assert_same('Again', $body['title'], 'title replaced');
	pg_assert_true($body['force']);

	$alone = ws_api_task_duplicate_body(ws_api_task_files_test_defaults(array('channel_id' => 0)), $todo, array('title' => '  '));

	pg_assert_false(isset($alone['channel_id']) || isset($alone['column']) || isset($alone['fields']), 'no channel, no column or fields');
	pg_assert_same('Order shelves', $alone['title'], 'a blank title keeps the task\'s');
}

// The panel's check runs before the dry run stops; the cover check is the
// drawer's own; a copy is made through POST /workspace/tasks.
function test_ws_api_task_files_writes_use_the_panel_checks()
{
	$cover = ws_api_task_files_test_body('/includes/workspace/api_task_files.php', 'ws_api_task_cover');

	pg_assert_true(strpos($cover, 'ws_task_cover_check(') < strpos($cover, 'api_dry_run_stop('), 'checked before the dry run stops');
	pg_assert_true(strpos($cover, 'api_dry_run_stop(') < strpos($cover, 'ws_task_cover_write('), 'written after');

	$set = ws_api_task_files_test_body('/includes/fn/ws_task_files.php', 'ws_task_cover_set');

	pg_assert_true(strpos($set, 'ws_task_cover_check(') !== false && strpos($set, 'ws_task_cover_write(') !== false, 'the drawer shares the check and the write');

	$copy = ws_api_task_files_test_body('/includes/workspace/api_task_files.php', 'ws_api_task_duplicate');

	pg_assert_true(strpos($copy, 'ws_task_duplicate_defaults(') !== false, 'the task menu\'s defaults');
	pg_assert_true(strpos($copy, 'ws_api_tasks_create(') !== false, 'made as POST /workspace/tasks makes a task');

	$create = ws_api_task_files_test_body('/includes/workspace/api_resources.php', 'ws_api_tasks_create');

	pg_assert_true(strpos($create, "copy_cover") > strpos($create, 'api_dry_run_stop('), 'the cover is written after the dry run');
}

// A cover call that asks for the cover the task already has writes nothing:
// before, it moved the task's updated_at and announced
// workspace.task.updated (cover) while its dry run said no change.
function test_ws_api_task_cover_changes()
{
	pg_assert_false(ws_api_task_cover_changes(array('cover_file_id' => '12'), 12), 'the same picture');
	pg_assert_false(ws_api_task_cover_changes(array('cover_file_id' => '0'), 0), 'automatic already');
	pg_assert_false(ws_api_task_cover_changes(array(), 0), 'no column read is automatic');
	pg_assert_false(ws_api_task_cover_changes(array('cover_file_id' => '-1'), -1), 'none already');
	pg_assert_true(ws_api_task_cover_changes(array('cover_file_id' => '0'), -1), 'none asked');
	pg_assert_true(ws_api_task_cover_changes(array('cover_file_id' => '12'), 14), 'another picture');

	$cover = ws_api_task_files_test_body('/includes/workspace/api_task_files.php', 'ws_api_task_cover');

	pg_assert_contains('if ($changes)', $cover, 'the write waits for a change');
	pg_assert_true(strpos($cover, 'if ($changes)') < strpos($cover, 'ws_task_cover_write('), 'the write is inside the guard');
}
