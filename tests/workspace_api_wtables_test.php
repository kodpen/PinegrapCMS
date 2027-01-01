<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for workflow tables in the external API
 * (includes/workspace/api_wtables.php) that need no database: the routes,
 * which are MCP tools, that every write runs the store's check before the
 * rehearsal stops it, that sharing is the person's own, how a row is handed
 * out, and the body of a row's webhook event.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function ws_api_wtables_test_routes()
{
	$routes = array();

	foreach (ws_api_routes() as $route) {
		if ((strpos($route['id'], 'workspace.table') === 0)) {
			$routes[$route['id']] = $route;
		}
	}

	return $routes;
}

function ws_api_wtables_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return preg_replace('~^\s*//.*$~m', '', implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1)));
}

function test_ws_api_wtables_routes()
{
	$routes = ws_api_wtables_test_routes();

	$expected = array(
		'workspace.tables.list'               => array('GET', '/workspace/tables', 'workspace:read'),
		'workspace.tables.get'                => array('GET', '/workspace/tables/{id}', 'workspace:read'),
		'workspace.tables.create'             => array('POST', '/workspace/tables', 'workspace:write'),
		'workspace.tables.card'               => array('POST', '/workspace/tables/{id}/card', 'workspace:write'),
		'workspace.tables.import'             => array('POST', '/workspace/tables/import', 'workspace:write'),
		'workspace.tables.update'             => array('POST', '/workspace/tables/{id}', 'workspace:write'),
		'workspace.tables.home'               => array('POST', '/workspace/tables/{id}/home', 'workspace:write'),
		'workspace.tables.delete'             => array('DELETE', '/workspace/tables/{id}', 'workspace:write'),
		'workspace.tables.delete_post'        => array('POST', '/workspace/tables/{id}/delete', 'workspace:write'),
		'workspace.tables.deleted'            => array('GET', '/workspace/deleted-tables', 'workspace:read'),
		'workspace.tables.restore'            => array('POST', '/workspace/deleted-tables/{id}/restore', 'workspace:write'),
		'workspace.tables.export'             => array('GET', '/workspace/tables/{id}/export', 'workspace:read'),
		'workspace.table_columns.create'      => array('POST', '/workspace/tables/{id}/columns', 'workspace:write'),
		'workspace.table_columns.update'      => array('POST', '/workspace/tables/{id}/columns/{column_id}', 'workspace:write'),
		'workspace.table_columns.retype'      => array('POST', '/workspace/tables/{id}/columns/{column_id}/type', 'workspace:write'),
		'workspace.table_columns.delete'      => array('DELETE', '/workspace/tables/{id}/columns/{column_id}', 'workspace:write'),
		'workspace.table_columns.delete_post' => array('POST', '/workspace/tables/{id}/columns/{column_id}/delete', 'workspace:write'),
		'workspace.table_rows.list'           => array('GET', '/workspace/tables/{id}/rows', 'workspace:read'),
		'workspace.table_rows.get'            => array('GET', '/workspace/tables/{id}/rows/{row_id}', 'workspace:read'),
		'workspace.table_rows.create'         => array('POST', '/workspace/tables/{id}/rows', 'workspace:write'),
		'workspace.table_rows.update'         => array('POST', '/workspace/tables/{id}/rows/{row_id}', 'workspace:write'),
		'workspace.table_rows.move'           => array('POST', '/workspace/tables/{id}/rows/{row_id}/move', 'workspace:write'),
		'workspace.table_rows.delete'         => array('DELETE', '/workspace/tables/{id}/rows/{row_id}', 'workspace:write'),
		'workspace.table_rows.delete_post'    => array('POST', '/workspace/tables/{id}/rows/{row_id}/delete', 'workspace:write'),
		'workspace.table_rows.deleted'        => array('GET', '/workspace/tables/{id}/deleted-rows', 'workspace:read'),
		'workspace.table_rows.restore'        => array('POST', '/workspace/tables/{id}/deleted-rows/{bin_id}/restore', 'workspace:write'),
		'workspace.table_rows.purge'          => array('POST', '/workspace/tables/{id}/deleted-rows/{bin_id}/delete', 'workspace:write'),
		'workspace.tables.flow'               => array('POST', '/workspace/tables/{id}/flow', 'workspace:write'),
		'workspace.table_shares.list'         => array('GET', '/workspace/tables/{id}/shares', 'workspace:read'),
		'workspace.table_shares.set'          => array('POST', '/workspace/tables/{id}/shares', 'workspace:write'),
		'workspace.table_shares.delete'       => array('DELETE', '/workspace/tables/{id}/shares/{share_id}', 'workspace:write'),
		'workspace.table_shares.delete_post'  => array('POST', '/workspace/tables/{id}/shares/{share_id}/delete', 'workspace:write'),
		'workspace.tables.site_access'        => array('GET', '/workspace/tables/{id}/site-access', 'workspace:read'),
		'workspace.tables.site_access_set'    => array('POST', '/workspace/tables/{id}/site-access', 'workspace:write'),
	);

	pg_assert_same(array_keys($expected), array_keys($routes), 'the routes, in order');

	foreach ($expected as $id => $shape) {
		if (isset($routes[$id])) {
			pg_assert_same($shape, array($routes[$id]['method'], $routes[$id]['path'], $routes[$id]['scope']), $id . ' method, path, scope');
			pg_assert_true(function_exists($routes[$id]['handler']), $id . ' reaches a handler');
			pg_assert_same($routes[$id]['method'] !== 'GET', !empty($routes[$id]['dry_run']), $id . ': a write rehearses');
		}
	}

	foreach (array('workspace.tables.update', 'workspace.table_columns.update', 'workspace.table_rows.update') as $id) {
		pg_assert_same(array('PATCH'), $routes[$id]['also_accepts'] ?? null, $id . ' takes PATCH too');
	}

	foreach (array('tables', 'table_columns', 'table_rows', 'table_shares') as $kind) {
		pg_assert_same($routes['workspace.' . $kind . '.delete']['handler'], $routes['workspace.' . $kind . '.delete_post']['handler'], $kind . ': the POST twin is the same handler');
	}
}

// The rows listing takes the screen's query: where, join, sort, dir.
function test_ws_api_wtables_rows_list_takes_a_query()
{
	$routes = ws_api_wtables_test_routes();
	$params = array();

	foreach ($routes['workspace.table_rows.list']['params'] as $param) {
		$params[$param['name']] = $param;
	}

	pg_assert_same(array('id', 'limit', 'cursor', 'where', 'join', 'sort', 'dir', 'key', 'request'), array_keys($params));
	pg_assert_same('query', $params['where']['in']);
	pg_assert_same(array('all', 'any'), $params['join']['values']);
	pg_assert_same('int', $params['sort']['type']);
	pg_assert_same(array('asc', 'desc'), $params['dir']['values']);
	pg_assert_true(function_exists('ws_api_wtable_rows_query'));
}

// The export answers the file's bytes, Excel or CSV, and takes the rows
// listing's query; a file is no tool's answer.
function test_ws_api_wtables_export_route()
{
	$routes = ws_api_wtables_test_routes();
	$route = $routes['workspace.tables.export'] ?? array();
	$params = array();

	foreach ((array) ($route['params'] ?? array()) as $param) {
		$params[$param['name']] = $param;
	}

	pg_assert_true(!empty($route['binary']), 'the file itself');
	pg_assert_false($route['mcp'] ?? true, 'no MCP tool');
	pg_assert_same(array('id', 'format', 'where', 'join', 'sort', 'dir', 'request'), array_keys($params));
	pg_assert_same(array('xlsx', 'csv'), $params['format']['values'] ?? null);
	pg_assert_same('xlsx', $params['format']['default'] ?? null);
	pg_assert_contains('ws_wtable_export_write(', ws_api_wtables_test_source('ws_api_wtables_export'), 'the screen\'s writer');
	pg_assert_contains('ws_api_wtable_query_refused(', ws_api_wtables_test_source('ws_api_wtables_export'), 'an unfit query refused as the listing refuses it');
}

// Reading and writing tables, columns and rows are tools, as notes are, and
// so is restoring a deleted row; deleting a table or a column takes it from
// everybody, the bin of tables is its owner's, and sharing a table or moving
// it into a channel or out of it is the person's own: those are no tools; nor is the export,
// whose answer is a file.
function test_ws_api_wtables_mcp_tools()
{
	$routes = ws_api_wtables_test_routes();
	$no_tools = array(
		'workspace.tables.home', 'workspace.tables.delete', 'workspace.tables.delete_post', 'workspace.tables.deleted', 'workspace.tables.restore',
		'workspace.table_columns.delete', 'workspace.table_columns.delete_post',
		'workspace.table_shares.set', 'workspace.table_shares.delete', 'workspace.table_shares.delete_post',
		'workspace.table_rows.purge', 'workspace.tables.export', 'workspace.tables.site_access_set',
	);

	foreach ($routes as $id => $route) {
		if (in_array($id, $no_tools, true)) {
			pg_assert_same(false, $route['mcp'] ?? null, $id . ' carries \'mcp\' => false');
			pg_assert_false(pg_mcp_route_is_offered($route), $id . ' is no tool');
		} elseif (substr($id, -5) !== '_post') {
			pg_assert_true(pg_mcp_route_is_offered($route), $id . ' is a tool');
		}
	}
}

// Every write runs the store's own check, then the rehearsal stops it, then
// the write: a dry run meets the refusals of the real call.
function test_ws_api_wtables_writes_check_before_the_rehearsal()
{
	$writes = array(
		'ws_api_wtables_create'        => array('ws_wtable_create_check(', 'ws_wtable_create('),
		'ws_api_wtables_card'          => array('ws_wtable_card_post_check(', 'ws_wtable_card_post('),
		'ws_api_wtables_import'        => array('ws_wtable_import_check(', 'ws_wtable_import_rows('),
		'ws_api_wtables_update'        => array('ws_wtable_update_check(', 'ws_wtable_update('),
		'ws_api_wtables_home'          => array('ws_wtable_home_set_check(', 'ws_wtable_home_set('),
		'ws_api_wtables_delete'        => array('ws_wtable_delete_check(', 'ws_wtable_delete('),
		'ws_api_wtable_rows_purge'     => array('ws_wtable_bin_row_delete_check(', 'ws_wtable_bin_row_delete('),
		'ws_api_wtable_columns_create' => array('ws_wtable_column_create_check(', 'ws_wtable_column_create('),
		'ws_api_wtable_columns_update' => array('ws_wtable_column_update_check(', 'ws_wtable_column_update('),
		'ws_api_wtable_columns_retype' => array('ws_wtable_column_retype_check(', 'ws_wtable_column_retype('),
		'ws_api_wtable_columns_delete' => array('ws_wtable_column_delete_check(', 'ws_wtable_column_delete('),
		'ws_api_wtable_rows_create'    => array('ws_wtable_row_create_check(', 'ws_wtable_row_create('),
		'ws_api_wtable_rows_update'    => array('ws_wtable_row_update_check(', 'ws_wtable_row_update('),
		'ws_api_wtable_rows_move'      => array('ws_wtable_row_move_check(', 'ws_wtable_row_move('),
		'ws_api_wtable_rows_delete'    => array('ws_wtable_row_delete_check(', 'ws_wtable_row_delete('),
		'ws_api_wtables_restore'       => array('ws_wtable_restore_check(', 'ws_wtable_restore('),
		'ws_api_wtable_rows_restore'   => array('ws_wtable_row_restore_check(', 'ws_wtable_row_restore('),
		'ws_api_wtable_shares_set'     => array('ws_wtable_share_set_check(', 'ws_wtable_share_set('),
		'ws_api_wtable_shares_delete'  => array('ws_wtable_share_remove_check(', 'ws_wtable_share_remove('),
	);

	foreach ($writes as $handler => $calls) {
		$source = ws_api_wtables_test_source($handler);
		$check = strpos($source, $calls[0]);
		$stop = strpos($source, 'api_dry_run_stop(');
		$write = strpos($source, $calls[1] . '$viewer');

		pg_assert_true(($check !== false) && ($stop !== false) && ($write !== false), $handler . ': check, rehearsal and write');
		pg_assert_true(($check < $stop) && ($stop < $write), $handler . ': in that order');
	}

	// The column delete the screen and the API share has a check of its own.
	pg_assert_contains('ws_wtable_column_delete_check(', ws_api_wtables_test_source('ws_wtable_column_delete'));
}

// A table is made as the composer's "Table" window makes it: a starter with
// its samples, and its card in the channel, the window's checks before the
// rehearsal stops.
function test_ws_api_wtables_create_takes_starter_and_card()
{
	$routes = ws_api_wtables_test_routes();
	$params = array();

	foreach ($routes['workspace.tables.create']['params'] as $param) {
		$params[$param['name']] = $param;
	}

	pg_assert_same(array('name', 'description', 'channel_id', 'starter', 'samples', 'card', 'request', 'wider'), array_keys($params));
	pg_assert_false(!empty($params['name']['required']), 'a starter gives the name');
	pg_assert_same(array_keys(ws_wtable_starters()), $params['starter']['values'], 'the starters offered');
	pg_assert_same('bool', $params['samples']['type']);
	pg_assert_same('bool', $params['card']['type']);

	$source = ws_api_wtables_test_source('ws_api_wtables_create');
	$stop = strpos($source, 'api_dry_run_stop(');

	pg_assert_true(strpos($source, 'ws_wtable_channel_new_check(') < $stop, 'the window\'s check before the rehearsal');
	pg_assert_true(strpos($source, 'ws_wtable_channel_new($viewer') > $stop, 'the table and its card after it');
	pg_assert_true(strpos($source, 'ws_wtable_starter_create($viewer') > $stop, 'a starter\'s table after it');

	// Posting a card is a message in the owner's name: a tool, as posting is.
	pg_assert_true(pg_mcp_route_is_offered($routes['workspace.tables.card']), 'the card is a tool');
	pg_assert_same(201, $routes['workspace.tables.card']['status']);
	pg_assert_contains('card_message_id', implode(',', array_keys(ws_api_wtable_schema())));
}

// A column's place is a field of its update, the Data screen's move.
function test_ws_api_wtables_column_update_takes_position()
{
	$routes = ws_api_wtables_test_routes();
	$names = array_column($routes['workspace.table_columns.update']['params'], 'name');

	pg_assert_true(in_array('position', $names, true), 'position is a field of the column update');

	$source = ws_api_wtables_test_source('ws_api_wtable_columns_update');
	$stop = strpos($source, 'api_dry_run_stop(');

	pg_assert_true(strpos($source, 'ws_wtable_column_move_check(') < $stop, 'the move is checked before the rehearsal');
	pg_assert_true(strpos($source, 'ws_wtable_column_move($viewer') > $stop, 'and made after it');

	// Sent alone, the place is a change of its own: the check of the name and
	// the options, which refuses an update with neither, is not asked then.
	$alone = strpos($source, 'if (!$data && ($move !== null)) {');

	pg_assert_true(($alone !== false) && ($alone < strpos($source, 'ws_wtable_column_update_check(')), 'the place alone passes that check by');
}

// Sharing widens who reads a table: from the person's team devices session
// only, never for an assistant, and the Site Log line in the owner's name.
function test_ws_api_wtables_shares_are_the_persons_own()
{
	foreach (array('ws_api_wtable_shares_set', 'ws_api_wtable_shares_delete') as $handler) {
		$source = ws_api_wtables_test_source($handler);
		$stop = strpos($source, 'api_dry_run_stop(');

		pg_assert_true(strpos($source, 'ws_api_own_words_only(') < $stop, $handler . ' asks for the team devices session first');
		pg_assert_true(strpos($source, 'if (ws_api_is_assistant())') < $stop, $handler . ' refuses an assistant first');
		pg_assert_true(strpos($source, 'ws_api_as_owner(') > $stop, $handler . ' writes in the owner\'s name after the rehearsal');
		pg_assert_contains('team devices session (POST /auth/login)', $source, $handler . ': the refusal names it');
	}

	foreach (array('ws_api_wtable_shares_list', 'ws_api_wtable_share_answer') as $name) {
		pg_assert_contains('ws_api_wtable_shares_seen($viewer, $table)', ws_api_wtables_test_source($name), $name . ' lists what the application may see');
	}

	pg_assert_contains('ws_claude_channel_allowed(', ws_api_wtables_test_source('ws_api_wtable_shares_seen'));
	pg_assert_contains('ws_api_wtable_claude_channel_test($viewer)', ws_api_wtables_test_source('ws_api_wtable_reachable'));
	pg_assert_contains('ws_api_asked_in_channel(', ws_api_wtables_test_source('ws_api_wtable_claude_channel_test'), 'Claude reads a channel\'s table where it may be asked');
}

// A row is handed out with its cells as an object, an empty one too, so a
// client never meets [] where it reads cells by column id.
function test_ws_api_wtables_row_present()
{
	$row = array(
		'id' => '7', 'position' => '2', 'revision' => '3',
		'cells' => array(), 'formula_errors' => array(),
		'created_by' => '4', 'created_at' => 0, 'updated_by' => '5', 'updated_at' => 86400,
	);

	$out = ws_wtable_row_present($row);

	pg_assert_same('{}', json_encode($out['cells']), 'empty cells are an object');
	pg_assert_same('{}', json_encode($out['formula_errors']));
	pg_assert_same(null, $out['created_at'], 'no time is null');
	pg_assert_same('1970-01-02T00:00:00Z', $out['updated_at']);
	pg_assert_same(array(7, 2, 3, 4, 5), array($out['id'], $out['position'], $out['revision'], $out['created_by'], $out['updated_by']));

	$row['cells'] = array('12' => 1500, '14' => 'Paid');
	pg_assert_same('{"12":1500,"14":"Paid"}', json_encode(ws_wtable_row_present($row)['cells']), 'by column id');
	pg_assert_same(array_keys(ws_api_wtable_row_schema()), array_keys($out), 'the schema names every field');
}

// One event a change, matched by the first public channel the table is
// shared in; the column ids written only on a change.
function test_ws_api_wtables_row_event_body()
{
	$table = array('id' => '9', 'name' => 'Leads');
	$body = ws_wtable_row_event_body($table, array('id' => 3, 'position' => 1), array('40', 12), '6');

	pg_assert_same(40, $body['channel_id'], 'the first channel');
	pg_assert_same(array(40, 12), $body['channel_ids']);
	pg_assert_same(array('id' => 9, 'name' => 'Leads'), $body['table']);
	pg_assert_same(6, $body['by']);
	pg_assert_false(isset($body['changed']), 'no columns on an add');

	$changed = ws_wtable_row_event_body($table, array('id' => 3), array(40), 6, array('12', '14'));

	pg_assert_same(array(12, 14), $changed['changed']);

	$events = ws_webhook_events();

	foreach (array('created', 'updated', 'deleted') as $what) {
		pg_assert_true(isset($events['workspace.wtable.row.' . $what]), 'workspace.wtable.row.' . $what . ' is in the catalogue');
	}

	// Each write of a row announces itself; a move does not.
	foreach (array('ws_wtable_row_create_store' => 'created', 'ws_wtable_row_update_store' => 'updated', 'ws_wtable_row_delete_store' => 'deleted') as $writer => $what) {
		pg_assert_contains("ws_wtable_row_announce('" . $what . "'", ws_api_wtables_test_source($writer), $writer . ' announces ' . $what);
	}

	pg_assert_false(strpos(ws_api_wtables_test_source('ws_wtable_row_move'), 'ws_wtable_row_announce(') !== false, 'a move is not announced');

	// Announced only for a public channel's table, never from a private one.
	pg_assert_contains("c.kind = 'public'", ws_api_wtables_test_source('ws_wtable_event_channels'));
}

function test_ws_api_wtables_objects_declared()
{
	$objects = ws_openapi_objects();

	foreach (array('WorkspaceTable', 'WorkspaceTableColumn', 'WorkspaceTableRow', 'WorkspaceTableShare', 'WorkspaceTableBinRow', 'WorkspaceDeletedTable') as $name) {
		pg_assert_true(isset($objects[$name]) && function_exists($objects[$name]), $name . ' is declared');
	}
}

// An import's map pairs each source column with one table column: two
// sources into one column would show one in the dry run and write the
// other, so the pairing is refused.
function test_ws_api_wtables_import_pairs()
{
	$names = array('Phone', 'Mobile', '2025');
	$columns = array(5 => array('id' => 5, 'type' => 'text'), 6 => array('id' => 6, 'type' => 'money'));

	$pairs = ws_api_wtable_import_pairs($names, $columns, array('Phone' => 5, '2025' => '6', 'Mobile' => 0));
	pg_assert_true($pairs['ok']);
	pg_assert_same(array(0 => 5, 2 => 6), $pairs['pairs'], 'a column id 0 leaves the source out');

	$twice = ws_api_wtable_import_pairs($names, $columns, array('Phone' => 5, 'Mobile' => 5));
	pg_assert_false($twice['ok'], 'one column for two sources');
	pg_assert_true(strpos($twice['message'], '5') !== false, 'the column is named');

	pg_assert_false(ws_api_wtable_import_pairs($names, $columns, array('Fax' => 5))['ok'], 'a source the file lacks');
	pg_assert_false(ws_api_wtable_import_pairs($names, $columns, array('Phone' => 9))['ok'], 'a column the table lacks');

	// JSON turns a numeric object key into an integer.
	$types = json_decode('{"2025": "money", "Phone": ""}', true);
	pg_assert_same('', ws_api_wtable_import_types_refusal($names, $types), 'a year as a column name');
	pg_assert_true(ws_api_wtable_import_types_refusal($names, array('Fax' => 'text')) !== '', 'a source the file lacks');
	pg_assert_true(ws_api_wtable_import_types_refusal($names, array('Phone' => 'person')) !== '', 'a type an import does not make');
}

function test_ws_api_wtables_refusal_message()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_screen.php');

	// A code the table screen has a sentence for is answered with it, and
	// the code after it for a caller that reads the code.
	pg_assert_same(lang('Give it a name.') . ' (name_empty)', ws_api_wtable_message('name_empty'));
	pg_assert_same(lang('Nothing was changed.') . ' (nothing_to_change)', ws_api_wtable_message('nothing_to_change'));
	pg_assert_same(lang('Choose another type.') . ' (type_same)', ws_api_wtable_message('type_same'));
	pg_assert_same(lang('This table has its card in the channel already.') . ' (card_exists)', ws_api_wtable_message('card_exists'));
	pg_assert_same(lang('Only a channel\'s table has a card in the channel.') . ' (not_channel_table)', ws_api_wtable_message('not_channel_table'));
	pg_assert_true(strpos(ws_api_wtable_message('too_many_rows'), '(too_many_rows)') !== false, 'a limit names its code');

	// A code with no sentence is named alone, never the screen's catch-all.
	pg_assert_same(lang(array('string' => 'Refused: {var:1}.', 'vars' => 'zz_unknown')), ws_api_wtable_message('zz_unknown'));
}
