<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a task's timer, a note changed and deleted, the approvals of a
 * task and a repeating task moved through the external API: the routes, who
 * may call them, the pure helpers and the update's call of
 * ws_recurrence_moved().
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

function ws_api_task_work_test_routes()
{
	$out = array();

	foreach (ws_api_routes() as $route) {
		$out[$route['id']] = $route;
	}

	return $out;
}

function ws_api_task_work_test_body($function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');
	$start = strpos($source, 'function ' . $function . '(');

	return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

// Starting and stopping the timer: tasks:write, rehearsable, MCP tools.
function test_ws_api_task_timer_routes()
{
	$routes = ws_api_task_work_test_routes();

	foreach (array('workspace.tasks.timer.start' => '/workspace/tasks/{id}/timer/start', 'workspace.tasks.timer.stop' => '/workspace/tasks/{id}/timer/stop') as $id => $path) {
		pg_assert_true(isset($routes[$id]), $id . ' is declared');
		pg_assert_same('POST', $routes[$id]['method']);
		pg_assert_same($path, $routes[$id]['path']);
		pg_assert_same('tasks:write', $routes[$id]['scope']);
		pg_assert_true(!empty($routes[$id]['dry_run']), $id . ' rehearses');
		pg_assert_same('WorkspaceTaskTimer', $routes[$id]['returns']);
		pg_assert_true(pg_mcp_route_is_offered($routes[$id]), $id . ' is a tool');
	}
}

// A note is changed and deleted by who wrote it, with a POST twin of the
// delete that is no second tool.
function test_ws_api_task_note_routes()
{
	$routes = ws_api_task_work_test_routes();

	pg_assert_same('/workspace/tasks/{id}/notes/{note_id}', $routes['workspace.tasks.notes.update']['path']);
	pg_assert_same(array('PATCH'), $routes['workspace.tasks.notes.update']['also_accepts']);
	pg_assert_same('DELETE', $routes['workspace.tasks.notes.delete']['method']);
	pg_assert_same('/workspace/tasks/{id}/notes/{note_id}/delete', $routes['workspace.tasks.notes.delete_post']['path']);
	pg_assert_same($routes['workspace.tasks.notes.delete']['handler'], $routes['workspace.tasks.notes.delete_post']['handler']);

	foreach (array('workspace.tasks.notes.update', 'workspace.tasks.notes.delete', 'workspace.tasks.notes.delete_post') as $id) {
		pg_assert_same('tasks:write', $routes[$id]['scope']);
		pg_assert_true(!empty($routes[$id]['dry_run']), $id . ' rehearses');
		pg_assert_same($id !== 'workspace.tasks.notes.delete_post', pg_mcp_route_is_offered($routes[$id]), $id . ' as a tool');
		pg_assert_contains('ws_api_task_note_own_words(', ws_api_task_work_test_body($routes[$id]['handler']));
	}

	pg_assert_contains('ws_api_own_words_only(', ws_api_task_work_test_body('ws_api_task_note_own_words'));
}

// The checks run before the rehearsal stops, the write after it.
function test_ws_api_task_work_checks_before_the_dry_run()
{
	$pairs = array(
		'ws_api_task_notes_update' => array('ws_task_note_edit_check(', 'ws_task_note_edit('),
		'ws_api_task_notes_delete' => array('ws_task_note_delete_check(', 'ws_task_note_delete('),
		'ws_api_task_timer_start'  => array('ws_task_time_may_log(', 'ws_task_time_start('),
		'ws_api_task_timer_stop'   => array('ws_task_time_stops_here(', 'ws_task_time_stop('),
	);

	foreach ($pairs as $handler => $pair) {
		$body = ws_api_task_work_test_body($handler);
		$stop = strpos($body, 'api_dry_run_stop(');

		pg_assert_true($stop !== false, $handler . ' rehearses');
		pg_assert_true(strpos($body, $pair[0]) < $stop, $handler . ' checks first');
		pg_assert_true(strpos($body, $pair[1], $stop) !== false, $handler . ' writes after the stop');
	}
}

// Where a start finds the person's timer.
function test_ws_api_task_timer_start_finds()
{
	$none = ws_api_task_timer_start_finds(null, 5);
	pg_assert_false($none['here']);
	pg_assert_same(null, $none['elsewhere']);

	$here = ws_api_task_timer_start_finds(array('id' => 9, 'task_id' => 5), 5);
	pg_assert_true($here['here']);
	pg_assert_same(null, $here['elsewhere']);

	$other = ws_api_task_timer_start_finds(array('id' => 9, 'task_id' => 6), 5);
	pg_assert_false($other['here']);
	pg_assert_same(9, $other['elsewhere']['id']);
}

// Deleting a note: its writer, or staff, an application's note among them.
function test_ws_task_note_delete_check()
{
	$mine = array('sender_kind' => 'user', 'sender_id' => 4);
	$app = array('sender_kind' => 'app', 'sender_id' => 4);

	pg_assert_true(ws_task_note_delete_check(array('id' => 4, 'role' => 3), $mine)['ok']);
	pg_assert_false(ws_task_note_delete_check(array('id' => 4, 'role' => 3), $app)['ok'], 'a member cannot delete an application\'s note');
	pg_assert_false(ws_task_note_delete_check(array('id' => 7, 'role' => 3), $mine)['ok']);
	pg_assert_true(ws_task_note_delete_check(array('id' => 7, 'role' => 2), $mine)['ok'], 'staff may');
	pg_assert_true(ws_task_note_delete_check(array('id' => 7, 'role' => 2), $app)['ok']);
}

// Changing a note: only one's own, written as oneself; the text is checked
// as a new note's.
function test_ws_task_note_edit_check()
{
	$viewer = array('id' => 4, 'role' => 0);
	$note = array('sender_kind' => 'user', 'sender_id' => 4, 'deleted_at' => 0);

	$ok = ws_task_note_edit_check($viewer, $note, '  Done today ');
	pg_assert_true($ok['ok'] && $ok['mine']);
	pg_assert_same('Done today', $ok['body']);

	$empty = ws_task_note_edit_check($viewer, $note, '   ');
	pg_assert_false($empty['ok']);
	pg_assert_true($empty['mine'], 'an empty text is a text refusal, not a 403');

	foreach (array(array('sender_id' => 7), array('sender_kind' => 'app'), array('deleted_at' => 5)) as $over) {
		$refused = ws_task_note_edit_check($viewer, array_merge($note, $over), 'x');
		pg_assert_false($refused['ok']);
		pg_assert_false($refused['mine']);
	}
}

// An approval request names its task; the list filters by it and the task
// names the request that waits.
function test_ws_api_approval_task_id()
{
	pg_assert_same(12, ws_api_approval_task_id(array('record_type' => 'task', 'record_id' => 12)));
	pg_assert_same(null, ws_api_approval_task_id(array('record_type' => 'order', 'record_id' => 12)));
	pg_assert_same(null, ws_api_approval_task_id(array('record_type' => '', 'record_id' => 0)));
	pg_assert_true(array_key_exists('task_id', ws_api_approval_schema()));

	$routes = ws_api_task_work_test_routes();
	$names = array_column($routes['workspace.approvals.list']['params'], 'name');
	pg_assert_contains('task_id', $names);
	pg_assert_contains("a.record_type = 'task'", ws_api_task_work_test_body('ws_api_approvals_list'));

	pg_assert_same('WorkspaceTaskApproval?', ws_api_task_detail_schema()['waiting_approval']);
	pg_assert_contains('ws_api_task_waiting_approval(', ws_api_task_work_test_body('ws_api_tasks_get'));

	$wait = ws_api_task_work_test_body('ws_api_task_waiting_approval');
	pg_assert_contains('a.closed_at = 0', $wait);
	pg_assert_contains('ws_can_read_channel(', $wait);
}

// A repeating task moved by the update keeps its day of the rule, or takes
// the copies after it along when series is following.
function test_ws_api_tasks_update_calls_recurrence_moved()
{
	$body = ws_api_task_work_test_body('ws_api_tasks_update');
	$write = strpos($body, 'ws_task_update($viewer');

	pg_assert_true(strpos($body, 'ws_recurrence_moved(', $write) !== false, 'called after the write');
	pg_assert_contains("=== 'following'", $body);

	$routes = ws_api_task_work_test_routes();
	$series = null;

	foreach ($routes['workspace.tasks.update']['params'] as $param) {
		if ($param['name'] === 'series') {
			$series = $param;
		}
	}

	pg_assert_true(is_array($series), 'series is declared');
	pg_assert_same(array('this', 'following'), $series['values']);
	pg_assert_same('this', $series['default']);
}

// Runs one of the API's approval reads in a PHP process of its own, on a fake
// db layer that gives back the query it was asked.
function ws_api_task_work_test_approval_sql($function, $call)
{
	require_once(__DIR__ . '/helpers/php_run.php');

	$result = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_API_ENTRY', true);
$asked = array();
function ws_approvals_ready() { return true; }
function ws_approvals_live_join_sql() { return ' LIVE'; }
function ws_approvals_autoclose($id) {}
function ws_approval_answers_asked($ids) { return array(); }
function ws_api_approval_open_ids($rows) { return array(); }
function ws_api_viewer() { return array('id' => 1); }
function ws_api_channel_or_404($viewer, $id) { return array('id' => (int) $id); }
function api_ok_list($rows, $limit) {}
function db_items($sql) { $GLOBALS['asked'][] = preg_replace('/\s+/', ' ', $sql); return array(); }
PHP
	. "\n" . ws_api_task_work_test_body($function) . "\n}\n" . $call . ' echo json_encode(array("sql" => $asked[0]));');

	pg_assert_false(isset($result['error']), (string) ($result['error'] ?? ''));

	return (string) ($result['sql'] ?? '');
}

// A request asked for before the conversation was cleared takes no answer any
// more: it is not among the open ones, and is listed with all of them.
function test_ws_api_approvals_open_leaves_out_a_cleared_conversation()
{
	$list = function ($state) {
		return ws_api_task_work_test_approval_sql('ws_api_approvals_list', 'ws_api_approvals_list(array("id" => 3, "state" => "' . $state . '"));');
	};

	pg_assert_contains('m.id = a.message_id LIVE WHERE', $list('open'), 'open');
	pg_assert_true(strpos($list('all'), 'LIVE') === false, 'all lists everything');
	pg_assert_true(strpos($list('closed'), 'LIVE') === false, 'closed too');
	pg_assert_contains('before the conversation was cleared', ws_api_task_work_test_routes()['workspace.approvals.list']['details']);
}

function test_ws_api_task_waiting_approval_leaves_out_a_cleared_conversation()
{
	$sql = ws_api_task_work_test_approval_sql('ws_api_task_waiting_approval', 'ws_api_task_waiting_approval(array("id" => 1), array("id" => 5));');

	pg_assert_contains('m.deleted_at = 0 LIVE WHERE', $sql);
}
