<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for direct messages in the external API
 * (includes/workspace/api_direct.php) that need no database: who reads a
 * direct message over the API (the person, the other person, a third
 * person, an application key, an OAuth connection), which routes open the
 * reads, the three routes with no MCP tool and their person-only gate, and
 * the shapes of a listed talk and a person.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function ws_api_direct_test_route($id)
{
	foreach (ws_api_routes() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

// The read verdict of ws_direct_can_read() for one caller: of the team,
// direct messages on, in a route that opened the reads.
function ws_api_direct_test_reads($in, $app_calling, $own_session, $route_open = true)
{
	return ws_direct_read_verdict(true, true, !ws_direct_api_caller_passes($app_calling, $own_session, $route_open), $in);
}

function test_workspace_api_direct_who_reads_over_the_api()
{
	pg_assert_true(ws_api_direct_test_reads(true, true, true), 'the person, from their team devices session');
	pg_assert_true(ws_api_direct_test_reads(true, true, true), 'the other person, from their own team devices session: both are its people');
	pg_assert_false(ws_api_direct_test_reads(false, true, true), 'a third person, an administrator too');
	pg_assert_false(ws_api_direct_test_reads(true, true, false), 'an application key, even its owner\'s');
	pg_assert_false(ws_api_direct_test_reads(true, true, false), 'an OAuth connection, an MCP client among them');
	pg_assert_false(ws_api_direct_test_reads(true, true, true, false), 'a route that did not open the reads: every write until GD2');
	pg_assert_true(ws_api_direct_test_reads(true, false, false, false), 'the panel, no application calling');
}

function test_workspace_api_direct_reach_is_the_route_own()
{
	pg_assert_false(ws_direct_api_reach(), 'closed by default');
	pg_assert_true(ws_direct_api_reach(true));
	pg_assert_false(ws_direct_api_reach(false));
	pg_assert_false(ws_direct_api_reach(), 'stays as last set');

	pg_assert_contains('ws_direct_api_caller_passes($app, $own, ws_direct_api_reach())', pg_test_function_source('ws_direct_can_read'));
	pg_assert_contains('ws_direct_api_reach(ws_api_device_writes_as_person($device))', pg_test_function_source('ws_api_direct_reads_open'), 'opened for the person\'s own session only');
}

function test_workspace_api_direct_reads_open_where_the_step_names()
{
	foreach (array('ws_api_messages_list', 'ws_api_files_get', 'ws_api_files_content', 'ws_api_channel_files_list', 'ws_api_directs_open') as $handler) {
		pg_assert_contains('ws_api_direct_reads_open();', pg_test_function_source($handler), $handler);
	}

	foreach (array('ws_api_messages_create', 'ws_api_messages_update', 'ws_api_messages_delete', 'ws_api_files_create') as $handler) {
		pg_assert_false(strpos(pg_test_function_source($handler), 'ws_api_direct_reads_open') !== false, $handler . ' still answers 404 for a direct message');
	}
}

function test_workspace_api_direct_routes_are_the_person_own_and_no_tools()
{
	foreach (array('workspace.directs.list' => 'ws_api_directs_list', 'workspace.directs.open' => 'ws_api_directs_open', 'workspace.directs.people' => 'ws_api_directs_people') as $id => $handler) {
		$route = ws_api_direct_test_route($id);

		pg_assert_true(is_array($route), $id);
		pg_assert_same($handler, $route['handler'], $id);
		pg_assert_false(pg_mcp_route_is_offered($route), $id . ' is no MCP tool');
		pg_assert_contains('ws_api_direct_person_only();', pg_test_function_source($handler), $id . ': key and connection refused');
	}

	pg_assert_true(!empty(ws_api_direct_test_route('workspace.directs.open')['dry_run']), 'opening a talk rehearses');
	pg_assert_contains('ws_api_own_words_only(', pg_test_function_source('ws_api_direct_person_only'));
	pg_assert_contains('ws_direct_open(', pg_test_function_source('ws_api_directs_open'), 'the panel\'s own opening');
	pg_assert_contains('ws_directs_for(', pg_test_function_source('ws_api_directs_list'), 'the panel\'s own list');
	pg_assert_contains('ws_direct_people(', pg_test_function_source('ws_api_directs_people'), 'the panel\'s own people');
	pg_assert_true(strpos(pg_test_function_source('ws_api_directs_open'), 'api_dry_run_stop(') > strpos(pg_test_function_source('ws_api_directs_open'), 'ws_direct_can_pair('), 'the dry run stops after the checks');
}

function test_workspace_api_direct_row_shape()
{
	$entry = array(
		'channel_id'      => 41,
		'last_message_id' => 900,
		'unread'          => 3,
		'read_only'       => true,
		'person'          => array('id' => 9, 'name' => 'Ayşe', 'username' => 'ayse', 'title' => 'Sales', 'presence' => 'online', 'avatar' => 'x.png'),
	);
	$line = array('id' => 900, 'text' => 'Hello', 'mine' => false, 'file_name' => '', 'deleted' => false, 'at' => '2026-12-06T10:00:00Z');
	$row = ws_api_direct_row($entry, $line);

	pg_assert_same(41, $row['channel_id']);
	pg_assert_same(array('user_id' => 9, 'name' => 'Ayşe', 'title' => 'Sales', 'presence' => 'online', 'last_seen' => ''), $row['person'], 'no username or picture address');
	pg_assert_same(3, $row['unread']);
	pg_assert_true($row['read_only']);
	pg_assert_same($line, $row['last_message']);
	pg_assert_same(null, ws_api_direct_row(array('unread' => -2), null)['last_message']);
	pg_assert_same(0, ws_api_direct_row(array('unread' => -2), null)['unread']);
	pg_assert_same('offline', ws_api_direct_person(array('id' => 3))['presence']);
	pg_assert_same(array_keys(ws_api_direct_schema()), array_keys($row), 'the row is its schema');
	pg_assert_same(array_keys(ws_api_direct_person_schema()), array_keys($row['person']));
}
