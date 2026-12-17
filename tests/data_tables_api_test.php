<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Data tables in the external API on a site whose Workspace is
 * off: api_modules() merges the table routes, their objects and the row
 * events alone, under the Workspace's own ids, paths and scopes.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/modules.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_data_alone.php');

// Merged alone only with the Workspace off and the Data tables there.
function test_data_tables_api_module_switch()
{
	pg_assert_true(api_modules_data_alone(false, true), 'Workspace off, tables there');
	pg_assert_false(api_modules_data_alone(true, true), 'Workspace on: its own file carries the tables');
	pg_assert_false(api_modules_data_alone(false, false), 'no tables');
	pg_assert_false(api_modules_data_alone(true, false), 'neither');

	$modules = api_modules();

	pg_assert_true(isset($modules['data']), 'the data module is listed');
	pg_assert_same('ws_data_alone_', $modules['data']['prefix'], 'its prefix');
	pg_assert_true(file_exists($modules['data']['file']), 'its file is there');

	// Read after flows and mail, whose permission row comes first.
	$keys = array_keys($modules);
	pg_assert_true(array_search('data', $keys, true) > array_search('flows', $keys, true), 'after the flows module');
}

// The table routes, unchanged, and nothing else of the Workspace.
function test_data_tables_api_routes()
{
	$all = ws_api_routes();
	$picked = ws_data_alone_api_routes();
	$ids = array();
	$scopes = array();

	foreach ($picked as $route) {
		$ids[] = $route['id'];
		$scopes[$route['scope']] = isset($scopes[$route['scope']]) ? $scopes[$route['scope']] + 1 : 1;
		pg_assert_true((strpos($route['path'], '/workspace/tables') === 0) || (strpos($route['path'], '/workspace/deleted-tables') === 0), $route['id'] . ' is under /workspace/tables or the bin');
		pg_assert_true(function_exists($route['handler']), $route['id'] . ' has its handler');
		pg_assert_true(in_array($route, $all, true), $route['id'] . ' is the Workspace\'s own row');
	}

	pg_assert_same(34, count($picked), 'the 34 table routes, site access included');
	pg_assert_same(array('workspace:read', 'workspace:write'), array_values(array_intersect(array('workspace:read', 'workspace:write'), array_keys($scopes))), 'both scopes asked');
	pg_assert_same(2, count($scopes), 'no other scope');

	// Every route of a table's path is picked: a new one keeps an id prefix.
	foreach ($all as $route) {
		if ((strpos($route['path'], '/workspace/tables') === 0) || (strpos($route['path'], '/workspace/deleted-tables') === 0)) {
			pg_assert_true(in_array($route['id'], $ids, true), $route['id'] . ' is picked');
		}
	}

	pg_assert_same(array(), ws_data_alone_pick_routes(array(array('id' => 'workspace.channels.list'), array('id' => 'workspace.tablesx'), array('id' => 'workspace.flows.list'))), 'other ids stay out');
}

// The row events and the table objects, every object a route or an object
// names among them.
function test_data_tables_api_events_and_objects()
{
	$events = ws_data_alone_webhook_events();

	pg_assert_same(array('workspace.wtable.row.created', 'workspace.wtable.row.updated', 'workspace.wtable.row.deleted', 'workspace.wtable.row.restored'), array_keys($events), 'the row events');
	pg_assert_same(array_keys($events), array_keys(ws_data_alone_webhook_event_scopes()), 'each with its scope');
	pg_assert_same(array(), ws_data_alone_pick_events(array('workspace.flow.changed' => '', 'workspace.task.created' => '')), 'other names stay out');

	$objects = ws_data_alone_openapi_objects();
	$named = array();

	foreach (ws_data_alone_api_routes() as $route) {
		if (empty($route['returns'])) {
			continue;
		}

		foreach (ws_data_alone_named_objects($route['returns']) as $name) {
			$named[$name] = true;
		}
	}

	foreach ($objects as $name => $declare) {
		pg_assert_true(function_exists($declare), $name . ' is declared');

		foreach (call_user_func($declare) as $field) {
			if (is_string($field) && preg_match('/^(Workspace[A-Za-z]+)/', $field, $m)) {
				$named[$m[1]] = true;
			}
		}
	}

	foreach (array_keys($named) as $name) {
		pg_assert_true(isset($objects[$name]), $name . ' is merged');
	}

	pg_assert_same(array(), ws_data_alone_pick_objects(array('WorkspaceFlow' => 'x', 'WorkspaceBlock' => 'y')), 'other objects stay out by name');
	pg_assert_true(isset($objects['WorkspaceFlow']), 'the draft flow a table makes is merged');
	pg_assert_same(array('WorkspaceFlow', 'WorkspaceTableRow'), ws_data_alone_named_objects(array('flow' => 'WorkspaceFlow?', 'rows' => 'WorkspaceTableRow[]', 'n' => 'integer')), 'names read from a shape');
}

// The permission row and the ceiling are the two scopes the routes ask.
function test_data_tables_api_scopes()
{
	$groups = ws_data_alone_scope_groups();

	pg_assert_same(array('workspace'), array_keys($groups), 'one row');
	pg_assert_same('workspace:read', $groups['workspace']['read'], 'read scope unchanged');
	pg_assert_same('workspace:write', $groups['workspace']['write'], 'write scope unchanged');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_data_alone.php');

	pg_assert_true(strpos($source, "array_intersect(ws_owner_scopes(\$owner), array('workspace:read', 'workspace:write'))") !== false, 'the ceiling is the Workspace\'s, kept to the two scopes');

	// The flows row, read first, names the tables while they are on.
	$flows = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows_alone.php');

	pg_assert_true(strpos($flows, "lang('Automation flows and data tables')") !== false, 'the flows row names the tables');
}
