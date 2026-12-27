<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the person's own small reads and writes of the Workspace in the
 * external API: Mark all as read (api_read_all.php), My highlights
 * (api_highlights.php), Remove preview (api_link_preview.php), and the
 * notifications counted on the list's rows (notices on WorkspaceChannel and
 * WorkspaceSyncThread, tool_notices in the sync).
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_sync.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');

function ws_api_own_marks_test_route($id)
{
	foreach (ws_api_routes() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

// The body of one function of a file.
function ws_api_own_marks_test_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	return ($start === false) ? '' : substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

// The three routes are the person's own: no tool, refused to a key and a
// connection, a write rehearsed before it is made.
function test_ws_api_own_marks_routes()
{
	$cases = array(
		'workspace.channels.read_all'                 => array('POST', '/workspace/channels/read-all', 'workspace:write', 'api_read_all.php', 'ws_api_channels_read_all'),
		'workspace.highlights.mine'                   => array('GET', '/workspace/highlights/mine', 'workspace:read', 'api_highlights.php', 'ws_api_highlights_mine'),
		'workspace.messages.link_preview.delete_post' => array('POST', '/workspace/messages/{id}/link-preview/delete', 'workspace:write', 'api_link_preview.php', 'ws_api_messages_link_preview_delete'),
	);

	foreach ($cases as $id => $case) {
		$route = ws_api_own_marks_test_route($id);

		pg_assert_true(is_array($route), $id . ' is declared');
		pg_assert_same($case[0], $route['method'], $id . ' method');
		pg_assert_same($case[1], $route['path'], $id . ' path');
		pg_assert_same($case[2], $route['scope'], $id . ' scope');
		pg_assert_same(false, $route['mcp'], $id . ' is no tool');

		$body = ws_api_own_marks_test_body($case[3], $case[4]);

		pg_assert_true(strpos($body, 'ws_api_own_words_only(') !== false, $id . ' refuses a key and a connection');

		if ($case[0] === 'POST') {
			pg_assert_true(!empty($route['dry_run']), $id . ' rehearses');
			pg_assert_true(strpos($body, 'api_dry_run_stop(') !== false, $id . ' stops for a rehearsal');
		}
	}

	// The panel's own functions, never a second copy.
	pg_assert_true(strpos(ws_api_own_marks_test_body('api_read_all.php', 'ws_api_channels_read_all'), 'ws_read_all($viewer)') !== false, 'Mark all as read is the list\'s');
	pg_assert_true(strpos(ws_api_own_marks_test_body('api_highlights.php', 'ws_api_highlights_mine'), 'ws_highlights_mine(') !== false, 'My highlights is My Notes\'');

	$remove = ws_api_own_marks_test_body('api_link_preview.php', 'ws_api_messages_link_preview_delete');

	pg_assert_true(strpos($remove, 'ws_link_preview_remove(') !== false, 'Remove preview is the menu\'s');
	pg_assert_true(strpos($remove, 'ws_api_message_or_404(') !== false, 'a message in an earlier version is refused');
	pg_assert_true(strpos($remove, 'UPDATE') === false, 'no write of its own');
}

// The objects the routes answer are declared.
function test_ws_api_own_marks_objects()
{
	$objects = ws_openapi_objects();

	pg_assert_same('ws_api_my_highlights_schema', $objects['WorkspaceMyHighlights'] ?? null, 'my highlights');
	pg_assert_same('ws_api_my_highlight_schema', $objects['WorkspaceMyHighlight'] ?? null, 'one highlight');
	pg_assert_same('ws_api_my_highlight_counts_schema', $objects['WorkspaceMyHighlightCounts'] ?? null, 'the counts');
	pg_assert_same('ws_api_sync_tool_notices_schema', $objects['WorkspaceSyncToolNotices'] ?? null, 'the dock\'s counts');
	pg_assert_same('integer', ws_api_channel_schema()['notices'] ?? null, 'notices on a channel');
	pg_assert_same('integer', ws_api_sync_thread_schema()['notices'] ?? null, 'notices on a discussion');
	pg_assert_same('WorkspaceSyncToolNotices?', ws_api_sync_schema()['tool_notices'] ?? null, 'tool_notices in the sync');
	pg_assert_same('boolean', ws_api_message_link_preview_schema()['can_remove'] ?? null, 'can_remove on a card');
}

// A page of My highlights: the declared keys, the times, the next cursor.
function test_ws_api_highlights_mine_present()
{
	$row = array(
		'id' => 41, 'message_id' => 900, 'channel_id' => 7, 'channel_name' => 'sales', 'channel_kind' => 'public',
		'writer' => 'Ada', 'message_at' => 1767000000, 'created_at' => 1767000100, 'scope' => 'me', 'quote' => 'next week', 'note' => 'ask',
	);
	$page = ws_api_highlights_mine_present(array(
		'rows'   => array($row, array('id' => 39) + $row),
		'counts' => array('every' => 60, 'all' => 20, 'me' => 40),
		'more'   => true,
	));

	pg_assert_same(array_keys(ws_api_my_highlights_schema()), array_keys($page), 'the declared keys');
	pg_assert_same(array_keys(ws_api_my_highlight_schema()), array_keys($page['highlights'][0]), 'a row\'s keys');
	pg_assert_same(api_time(1767000000), $page['highlights'][0]['message_at'], 'the message\'s time');
	pg_assert_same(array('every' => 60, 'all' => 20, 'me' => 40), $page['counts'], 'the counts');
	pg_assert_same(true, $page['more'], 'more');
	pg_assert_same(39, $page['next_after'], 'the last id of the page');

	$empty = ws_api_highlights_mine_present(array('rows' => array(), 'counts' => array(), 'more' => false));

	pg_assert_same(array(), $empty['highlights'], 'none');
	pg_assert_same(null, $empty['next_after'], 'no next page');
	pg_assert_same(0, $empty['counts']['me'], 'zero counts');
}

// The dock's counts: every cell named, null where the person has none.
function test_ws_api_sync_tool_notices_present()
{
	pg_assert_same(null, ws_api_sync_tool_notices_present(null), 'none for another caller');

	$counts = ws_api_sync_tool_notices_present(array('tasks' => 2, 'calendar' => 0, 'my_calendar' => '1', 'flows' => 3));

	pg_assert_same(array_keys(ws_api_sync_tool_notices_schema()), array_keys($counts), 'every cell');
	pg_assert_same(2, $counts['tasks'], 'tasks');
	pg_assert_same(1, $counts['my_calendar'], 'as an integer');
	pg_assert_same(null, $counts['notes'], 'a cell not offered');
	pg_assert_same(3, $counts['flows'], 'flows');
}

// notices on a channel row, 0 where the list counts none.
function test_ws_api_channel_present_carries_notices()
{
	$brief = array('id' => 3, 'name' => 'general', 'kind' => 'public', 'topic' => '', 'joined' => true, 'contact_id' => 0,
		'department_id' => 0, 'archived' => false, 'unread' => 4, 'last_message_at' => 0, 'icon' => 'hash');

	pg_assert_same(0, ws_api_channel_present($brief)['notices'], 'none counted');
	pg_assert_same(2, ws_api_channel_present(array('notices' => 2) + $brief)['notices'], 'the list\'s count');
	pg_assert_same(array_keys(ws_api_channel_schema()), array_keys(ws_api_channel_present($brief)), 'the declared keys');

	$thread = ws_api_sync_thread_present(array('id' => 9, 'title' => 'Q', 'channel_id' => 3, 'message_id' => 5, 'unread' => 0, 'notices' => 1, 'last_message_at' => 0));

	pg_assert_same(1, $thread['notices'], 'a discussion\'s count');

	// The list and the sync count as the Workspace list does.
	pg_assert_true(strpos(ws_api_own_marks_test_body('api_resources.php', 'ws_api_channels_noticed'), 'ws_notice_apply(') !== false, 'the list\'s placing');
	pg_assert_true(strpos(ws_api_own_marks_test_body('api_sync.php', 'ws_api_sync'), 'ws_notice_apply(') !== false, 'the sync\'s placing');
}

// can_remove on a card: the writer alone.
function test_ws_api_link_preview_can_remove()
{
	$card = array('url' => 'https://example.com/', 'title' => 'Example', 'description' => '', 'site_name' => 'Example');
	$row = array('id' => 12, 'deleted_at' => 0, 'sender_kind' => 'user', 'sender_id' => 5);

	$mine = ws_api_message_link_preview($row, array(12 => $card), array('id' => 5));
	$theirs = ws_api_message_link_preview($row, array(12 => $card), array('id' => 6));

	pg_assert_same(array_keys(ws_api_message_link_preview_schema()), array_keys($mine), 'the declared keys');
	pg_assert_same(true, $mine['can_remove'], 'the writer may');
	pg_assert_same(false, $theirs['can_remove'], 'another reader may not');
	pg_assert_same(null, ws_api_message_link_preview($row, array(), array('id' => 5)), 'no card');
}
