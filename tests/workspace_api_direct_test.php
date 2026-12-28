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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_sync.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_inbox.php');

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
	pg_assert_false(ws_api_direct_test_reads(true, true, true, false), 'a route that did not open the reads: a task, a file upload, a pin');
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
	$open = array(
		// Reads (GD1).
		'ws_api_messages_list', 'ws_api_files_get', 'ws_api_files_content', 'ws_api_channel_files_list', 'ws_api_directs_open',
		// Writes, sync and the inbox (GD2).
		'ws_api_messages_create', 'ws_api_messages_update', 'ws_api_messages_delete', 'ws_api_messages_react', 'ws_api_channels_read',
		'ws_api_sync', 'ws_api_direct_inbox_rows',
	);

	foreach ($open as $handler) {
		pg_assert_contains('ws_api_direct_reads_open();', pg_test_function_source($handler), $handler);
	}

	// Each opens before the channel or the message is looked up.
	foreach (array('ws_api_messages_create', 'ws_api_messages_update', 'ws_api_messages_delete', 'ws_api_messages_react', 'ws_api_channels_read') as $handler) {
		$source = pg_test_function_source($handler);

		pg_assert_true(strpos($source, 'ws_api_direct_reads_open();') < strpos($source, 'ws_api_viewer()'), $handler . ' opens first');
	}

	// What a direct message does not take stays refused: an item, a pin, a
	// highlight, a file uploaded as a new message, delete for me.
	foreach (array('ws_api_files_create', 'ws_api_messages_pin', 'ws_api_messages_highlight', 'ws_api_messages_check', 'ws_api_messages_ack_request', 'ws_api_messages_hide') as $handler) {
		pg_assert_false(strpos(pg_test_function_source($handler), 'ws_api_direct_reads_open') !== false, $handler . ' still answers 404 for a direct message');
	}
}

function test_workspace_api_direct_post_takes_messages_only()
{
	$source = pg_test_function_source('ws_api_messages_create');

	pg_assert_contains("ws_channel_is_direct(\$channel) && ((\$kind !== 'message') || \$ack)", $source, 'no decision, note or read receipts in a direct message');
	pg_assert_true(strpos($source, 'ws_channel_is_direct(') < strpos($source, 'api_dry_run_stop('), 'refused before the dry run stops');

	// Editing and deleting are the writer's: a key or a connection reads no
	// direct message, so it finds none to change there.
	pg_assert_contains('ws_api_message_own_writer(', pg_test_function_source('ws_api_messages_update'));
	pg_assert_contains('ws_api_message_own_writer(', pg_test_function_source('ws_api_messages_delete'));
	pg_assert_contains('ws_api_person_only();', pg_test_function_source('ws_api_channels_read'));
}

function test_workspace_api_direct_inbox_lines_kept()
{
	$rows = array(
		array('id' => 1, 'channel_id' => 40),
		array('id' => 2, 'channel_id' => 41),
		array('id' => 3, 'channel_id' => 0),
		array('id' => 4, 'channel_id' => 41),
	);

	pg_assert_same($rows, ws_api_direct_inbox_kept($rows, array(41), true), 'the person\'s own session hears of every line');
	pg_assert_same(array($rows[0], $rows[2]), ws_api_direct_inbox_kept($rows, array(41), false), 'a key or a connection passes over the direct message\'s lines');
	pg_assert_same($rows, ws_api_direct_inbox_kept($rows, array(), false), 'no direct message among them');
	pg_assert_same(array(), ws_api_direct_inbox_kept(array(), array(41), false));

	// Passed over before ws_inbox_visible_rows(), which would mark an
	// unreadable line read and take it off the person's own count.
	foreach (array('ws_api_inbox_reachable_rows', 'ws_api_inbox_changed_rows') as $reader) {
		$source = pg_test_function_source($reader);

		pg_assert_contains('ws_api_direct_inbox_rows($rows)', $source, $reader);
		pg_assert_true(strpos($source, 'ws_api_direct_inbox_rows(') < strpos($source, 'ws_inbox_visible_rows('), $reader . ': before the visibility check');
	}
}

function test_workspace_api_direct_sync_list()
{
	$source = pg_test_function_source('ws_api_sync');

	pg_assert_contains('ws_api_directs_rows($viewer)', $source, 'the list GET /workspace/directs gives');
	pg_assert_true(strpos($source, 'ws_api_direct_reads_open();') < strpos($source, 'ws_can_read_channel('), 'a direct message may be the open channel of the person\'s session');
	pg_assert_true((bool) preg_match('/if \(\$person\) \{\s*\$directs = ws_api_directs_rows/', $source), 'only for the person\'s own session');
	pg_assert_contains('ws_api_directs_rows(', pg_test_function_source('ws_api_directs_list'), 'one builder for both');
	pg_assert_same('WorkspaceDirect[]?', ws_api_sync_schema()['directs']);

	// An old cursor reads with an empty mark, so the list is sent once.
	$before = rtrim(strtr(base64_encode('{"t":1,"c":0,"m":0,"ch":"00000000","th":"00000000"}'), '+/', '-_'), '=');

	pg_assert_same('', ws_api_sync_cursor_read($before)['d']);
	pg_assert_same($before, ws_api_sync_cursor_write(ws_api_sync_cursor_read($before)), 'a key\'s cursor stays as it was');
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
	pg_assert_contains('ws_directs_for(', pg_test_function_source('ws_api_directs_rows'), 'the panel\'s own list');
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

// A line the person took away with "Delete for me" is no longer theirs to
// read: the list's last line names it deleted, without its words or file,
// as the sync names a line hidden since.
function test_workspace_api_direct_last_line_hidden_for_me()
{
	$row = array('id' => 900, 'sender_kind' => 'user', 'sender_id' => 9, 'body' => 'Secret', 'file_name' => 'a.pdf', 'deleted_at' => 0, 'created_at' => 1765015200);
	$shown = ws_api_direct_line($row, 7, false, 'Secret');

	pg_assert_same('Secret', $shown['text']);
	pg_assert_same('a.pdf', $shown['file_name']);
	pg_assert_false($shown['deleted']);
	pg_assert_false($shown['mine']);

	$hidden = ws_api_direct_line($row, 7, true, 'Secret');

	pg_assert_same('', $hidden['text'], 'no words of a line deleted for me');
	pg_assert_same('', $hidden['file_name'], 'no file of a line deleted for me');
	pg_assert_true($hidden['deleted']);

	$gone = ws_api_direct_line(array('deleted_at' => 5) + $row, 7, false, 'Secret');

	pg_assert_same('', $gone['text']);
	pg_assert_true($gone['deleted']);
	pg_assert_true(ws_api_direct_line(array('sender_id' => 7) + $row, 7, false, '')['mine']);
	pg_assert_same(array_keys(ws_api_direct_line_schema()), array_keys($shown), 'the line is its schema');
	pg_assert_contains('ws_message_hidden_ids(', pg_test_function_source('ws_api_direct_lines'), 'the person\'s own hides are read');
}
