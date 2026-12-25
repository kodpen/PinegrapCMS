<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace task list and create in the API: the Board's
 * filters on GET /workspace/tasks, the cursor that pages it in its own
 * order, and the column, labels and fields a new task is made with.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

// The parameters of a route, by name.
function ws_api_task_list_test_params($id)
{
	foreach (ws_api_routes() as $route) {
		if ($route['id'] === $id) {
			$params = array();

			foreach ($route['params'] as $param) {
				$params[$param['name']] = $param;
			}

			return $params;
		}
	}

	pg_assert_true(false, $id . ' found');

	return array();
}

// Whether place $a comes before place $b in the list's order, as the
// list's ORDER BY sorts.
function ws_api_task_list_test_before($a, $b)
{
	foreach (array('c', 'n', 'd', 'p') as $key) {
		if ($a[$key] !== $b[$key]) {
			return $a[$key] < $b[$key];
		}
	}

	return $a['i'] > $b['i'];
}

function test_ws_api_task_list_takes_the_board_filters()
{
	$params = ws_api_task_list_test_params('workspace.tasks.list');

	foreach (array('label', 'field', 'field_value', 'column', 'search', 'priority', 'parent', 'from', 'to', 'cursor') as $name) {
		pg_assert_true(isset($params[$name]), 'list: ' . $name);
		pg_assert_true(empty($params[$name]['required']), 'list: ' . $name . ' is optional');
		pg_assert_true(!isset($params[$name]['default']), 'list: ' . $name . ' has no default, so an old call reads as before');
	}

	pg_assert_same(-1, $params['label']['min'], 'label -1 for none');
	pg_assert_true(in_array('hot', $params['priority']['values'], true), 'priority hot');
	pg_assert_same(250, $params['limit']['max'], 'limit');
}

function test_ws_api_task_create_takes_column_labels_fields()
{
	$params = ws_api_task_list_test_params('workspace.tasks.create');

	pg_assert_same('string', $params['column']['type'], 'column by id or status key');
	pg_assert_same('list', $params['labels']['type'], 'labels');
	pg_assert_same('object', $params['fields']['type'], 'fields');
}

// A place keeps what the list sorts on.
function test_ws_tasks_place_reads_the_order_keys()
{
	$place = ws_tasks_place(array('id' => '41', 'status' => 'done', 'due_date' => '2026-12-01', 'priority' => 'high'));

	pg_assert_same(array('c' => 1, 'n' => 0, 'd' => '2026-12-01', 'p' => 2, 'i' => 41), $place);

	$undated = ws_tasks_place(array('id' => 7, 'status' => 'todo', 'due_date' => null, 'priority' => 'odd'));

	pg_assert_same(array('c' => 0, 'n' => 1, 'd' => '', 'p' => 0, 'i' => 7), $undated);
}

function test_ws_tasks_cursor_round_trip_and_refusals()
{
	foreach (array(
		array('c' => 0, 'n' => 0, 'd' => '2026-12-08', 'p' => 3, 'i' => 12),
		array('c' => 1, 'n' => 1, 'd' => '', 'p' => 0, 'i' => 99999),
	) as $place) {
		$cursor = ws_tasks_cursor_encode($place);

		pg_assert_true(preg_match('/^[A-Za-z0-9_-]+$/', $cursor) === 1, 'url safe');
		pg_assert_same($place, ws_tasks_cursor_decode($cursor), 'round trip');
	}

	$bad = array(
		'',
		'first',
		'%%%',
		rtrim(strtr(base64_encode(json_encode(array(0, 0, "x' OR 1=1", 1, 5))), '+/', '-_'), '='),
		rtrim(strtr(base64_encode(json_encode(array(0, 1, '2026-01-01', 1, 5))), '+/', '-_'), '='),
		rtrim(strtr(base64_encode(json_encode(array(2, 0, '2026-01-01', 1, 5))), '+/', '-_'), '='),
		rtrim(strtr(base64_encode(json_encode(array(0, 0, '2026-01-01', 1, 0))), '+/', '-_'), '='),
		rtrim(strtr(base64_encode(json_encode(array(0, 0, '2026-01-01', 1))), '+/', '-_'), '='),
	);

	foreach ($bad as $cursor) {
		pg_assert_same(null, ws_tasks_cursor_decode($cursor), 'refused: ' . $cursor);
	}
}

// The SQL after a place reads every key of the order, the newest-first id
// last.
function test_ws_tasks_after_sql_follows_the_order()
{
	$dated = ws_tasks_after_sql(array('c' => 0, 'n' => 0, 'd' => '2026-12-08', 'p' => 3, 'i' => 12));

	pg_assert_contains("(t.status IN ('done', 'cancelled')) > 0", $dated);
	pg_assert_contains("(t.due_date IS NULL) = 1 OR", $dated);
	pg_assert_contains("t.due_date > '2026-12-08'", $dated);
	pg_assert_contains("FIELD(t.priority, 'urgent', 'high', 'normal', 'low') > 3", $dated);
	pg_assert_contains("t.id < '12'", $dated);

	$undated = ws_tasks_after_sql(array('c' => 1, 'n' => 1, 'd' => '', 'p' => 0, 'i' => 5));

	pg_assert_contains("(t.due_date IS NULL) = 1 AND", $undated);
	pg_assert_true(strpos($undated, 't.due_date >') === false, 'no date compared after an undated task');
}

// Pages cut at any place meet every row once, in order: a row is after a
// place exactly when the order puts it later.
function test_ws_tasks_place_order_is_total()
{
	$rows = array(
		array('id' => 1, 'status' => 'todo', 'due_date' => '2026-12-02', 'priority' => 'low'),
		array('id' => 2, 'status' => 'todo', 'due_date' => '2026-12-02', 'priority' => 'urgent'),
		array('id' => 3, 'status' => 'doing', 'due_date' => null, 'priority' => 'normal'),
		array('id' => 4, 'status' => 'done', 'due_date' => '2026-11-01', 'priority' => 'high'),
		array('id' => 5, 'status' => 'todo', 'due_date' => '2026-12-02', 'priority' => 'urgent'),
		array('id' => 6, 'status' => 'cancelled', 'due_date' => null, 'priority' => 'low'),
	);
	$places = array_map('ws_tasks_place', $rows);

	usort($places, function ($a, $b) {
		return ws_api_task_list_test_before($a, $b) ? -1 : 1;
	});

	pg_assert_same(array(5, 2, 1, 3, 4, 6), array_column($places, 'i'), 'the list order');
}

function test_ws_tasks_label_sql()
{
	pg_assert_contains("tl.label_id = '8'", ws_tasks_label_sql(8));
	pg_assert_contains('NOT EXISTS', ws_tasks_label_sql(-1));
}

// The first column of a status holds the tasks that name no other column
// of it; a later column only those that name it.
function test_ws_tasks_stage_sql_places_tasks_as_the_board_does()
{
	$stages = array(
		array('id' => 10, 'status' => 'todo'),
		array('id' => 11, 'status' => 'todo'),
		array('id' => 12, 'status' => 'doing'),
	);

	$first = ws_tasks_stage_sql(array('id' => 10, 'channel_id' => 3, 'status' => 'todo'), $stages);

	pg_assert_contains("t.channel_id = '3' AND t.status = 'todo'", $first);
	pg_assert_contains('t.stage_id NOT IN (11)', $first);

	$later = ws_tasks_stage_sql(array('id' => 11, 'channel_id' => 3, 'status' => 'todo'), $stages);

	pg_assert_contains("t.stage_id = '11'", $later);

	$alone = ws_tasks_stage_sql(array('id' => 12, 'channel_id' => 3, 'status' => 'doing'), $stages);

	pg_assert_true(strpos($alone, 'stage_id') === false, 'the only column of its status holds all its tasks');
}

function test_ws_task_create_stage_status()
{
	$stage = array('id' => 12, 'status' => 'doing');

	pg_assert_same('doing', ws_task_create_stage_status($stage, ''), 'none sent: the column\'s');
	pg_assert_same('doing', ws_task_create_stage_status($stage, 'doing'), 'the same');
	pg_assert_same('', ws_task_create_stage_status($stage, 'todo'), 'another refused');
}

// The list reads the new filters and pages only when a cursor is sent.
function test_ws_api_tasks_list_pages_only_when_asked()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

	pg_assert_contains("(\$cursor !== '') && (\$more !== null)) ? ws_tasks_cursor_encode(\$more) : null", $source);
	pg_assert_contains("api_fail(400, 'invalid_cursor'", $source);
}
