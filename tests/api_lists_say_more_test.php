<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What an answer of the external API and the MCP server leaves out: a list
 * that was cut says so in page.has_more (api_ok_list()), with a cursor or
 * without one; the tool search counts and goes on; a poll names the settings
 * it did not take; the pages are filtered by who they are open to.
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

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/list_order.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/folders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_inbox.php');

// Runs $script in a process of its own, over a SQLite database, beside the
// functions named as the product writes them and stand-ins for what they ask.
function api_lists_say_more_test_run($functions, $script)
{
	$sources = '';

	foreach ($functions as $name) {
		$sources .= pg_test_function_source($name) . "\n";
	}

	return pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_API_ENTRY', true);
define('WS_MESSAGES_SINCE_MAX', 200);
define('WS_API_INBOX_MAX', 100);
define('WS_INBOX_DELETED_KEEP', 1);
class Answered extends Exception { public $body; public function __construct($body) { parent::__construct(''); $this->body = $body; } }
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_value($sql) { $rows = db_items($sql); return $rows ? reset($rows[0]) : ''; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function api_send($status, $body) { throw new Answered($body); }
function api_fail($status, $code) { throw new Answered(array('error' => $code)); }
function ws_api_viewer() { return array('id' => 1); }
function ws_api_channel_or_404($viewer, $id) { return array('id' => (int) $id); }
function ws_approvals_ready() { return true; }
function ws_approvals_autoclose($id) {}
function ws_approvals_live_join_sql() { return ''; }
function ws_approval_answers_asked($ids) { return array(); }
function ws_api_approval_open_ids($rows) { return array(); }
function ws_api_approval_present($viewer, $row, $asked) { return array('id' => (int) $row['id']); }
function ws_api_direct_reads_open() {}
function ws_interact_ready() { return true; }
function ws_channel_floor($id) { return 0; }
function ws_file_group_whole($rows, $after = 0) { return $rows; }
function ws_message_hidden_since() { return array(); }
function ws_messages_touched_where($channel, $since, $upto, $after) { return "touched_at >= '" . $since . "' AND id > '" . $after . "'"; }
function ws_api_messages_present($viewer, $rows) { return array_map(function ($row) { return array('id' => (int) $row['id']); }, $rows); }
function ws_api_inbox_reload() { return false; }
// Seven changed lines, three a read.
function ws_api_inbox_changed($viewer, $since, $after, $limit, $note)
{
	$ids = array_slice(array_values(array_filter(range(1, 7), function ($id) use ($after) { return $id > $after; })), 0, $limit);
	return array('lines' => array_map(function ($id) { return array('id' => $id); }, $ids), 'next_since_id' => ($ids && (end($ids) < 7)) ? end($ids) : 0);
}
function call($handler, $params) { try { $handler($params); } catch (Answered $answer) { return $answer->body; } return null; }
function ids($answer) { return array_column($answer['data'], 'id'); }
PHP
	. "\n" . $sources . $script);
}

function test_api_list_cut_says_so_without_a_cursor()
{
	$run = api_lists_say_more_test_run(array('api_ok_list'), <<<'PHP'
function api_ok_list_page($arguments) { try { call_user_func_array('api_ok_list', $arguments); } catch (Answered $answer) { return $answer->body['page']; } }
echo json_encode(array(
	api_ok_list_page(array(array(1), 1)),
	api_ok_list_page(array(array(1), 1, 'next')),
	api_ok_list_page(array(array(1), 1, null, null, array(), true)),
));
PHP
	);

	pg_assert_same(array(
		array('limit' => 1, 'has_more' => false, 'next_cursor' => null),
		array('limit' => 1, 'has_more' => true, 'next_cursor' => 'next'),
		array('limit' => 1, 'has_more' => true, 'next_cursor' => null),
	), $run);
}

function test_api_list_page_next_reads_one_past_the_page()
{
	$rows = array(array('id' => 9, 'at' => 50), array('id' => 8, 'at' => 50), array('id' => 3, 'at' => 40));

	$whole = $rows;
	pg_assert_same(null, api_list_page_next($whole, 3, true, 'id', 'at'), 'nothing past the page');
	pg_assert_same($rows, $whole);

	$next = api_list_page_next($rows, 2, true, 'id', 'at');
	pg_assert_same(array(9, 8), array_column($rows, 'id'), 'the row past the page is not listed');
	pg_assert_same(" AND (t.at < '50' OR (t.at = '50' AND t.id < '8'))", api_list_after_sql(array('cursor' => $next), true, 't.id', 't.at'));
	pg_assert_same('', api_list_after_sql(array(), true, 't.id'));

	$failed = false;
	pg_assert_same(null, api_list_page_next($failed, 2, true), 'a failed query is an empty list');
	pg_assert_same(array(), $failed);
}

// The approvals are read to their end by the cursor, each once.
function test_api_approvals_list_is_read_to_its_end()
{
	$run = api_lists_say_more_test_run(array('api_ok_list', 'api_cursor_encode', 'api_cursor_decode', 'ws_api_approvals_list'), <<<'PHP'
$pdo->exec('CREATE TABLE ws_approvals (id INTEGER, channel_id INTEGER, message_id INTEGER, closed_at INTEGER)');
$pdo->exec('CREATE TABLE ws_messages (id INTEGER, deleted_at INTEGER)');
foreach (range(1, 5) as $id) { $pdo->exec("INSERT INTO ws_approvals VALUES ($id, 3, $id, 0)"); $pdo->exec("INSERT INTO ws_messages VALUES ($id, 0)"); }
$pages = array();
$cursor = '';
do {
	$answer = call('ws_api_approvals_list', array('id' => 3, 'limit' => 2, 'cursor' => $cursor));
	$pages[] = array(ids($answer), $answer['page']['has_more']);
	$cursor = $answer['page']['next_cursor'];
} while (($cursor !== null) && (count($pages) < 9));
echo json_encode(array('pages' => $pages, 'bad' => call('ws_api_approvals_list', array('id' => 3, 'cursor' => 'no'))));
PHP
	);

	pg_assert_same(array(array(array(5, 4), true), array(array(3, 2), true), array(array(1), false)), $run['pages'] ?? $run);
	pg_assert_same(array('error' => 'invalid_cursor'), $run['bad'] ?? null);
}

// since_id and before_id go on with a channel's messages: has_more tells the
// truth on each side and no cursor is given.
function test_api_messages_list_says_whether_more_follow()
{
	$run = api_lists_say_more_test_run(array('api_ok_list', 'ws_messages_page', 'ws_messages_since', 'ws_messages_has_older', 'ws_messages_touched', 'ws_api_messages_list'), <<<'PHP'
$pdo->exec('CREATE TABLE ws_messages (id INTEGER, channel_id INTEGER, touched_at INTEGER)');
foreach (range(1, 4) as $id) { $pdo->exec("INSERT INTO ws_messages VALUES ($id, 3, " . (($id < 4) ? 100 : 0) . ")"); }
$out = array();
foreach (array('newest' => array(), 'older' => array('before_id' => 3), 'empty' => array('before_id' => 1), 'after' => array('since_id' => 1), 'last' => array('since_id' => 2),
	'changed' => array('changed_since' => 90), 'changed on' => array('changed_since' => 90, 'since_id' => 2)) as $name => $params) {
	$answer = call('ws_api_messages_list', $params + array('id' => 3, 'limit' => 2));
	$out[$name] = array(ids($answer), $answer['page']['has_more'], $answer['page']['next_cursor']);
}
echo json_encode($out);
PHP
	);

	pg_assert_same(array(
		'newest'     => array(array(3, 4), true, null),
		'older'      => array(array(1, 2), false, null),
		'empty'      => array(array(), false, null),
		'after'      => array(array(2, 3), true, null),
		'last'       => array(array(3, 4), false, null),
		'changed'    => array(array(1, 2), true, null),
		'changed on' => array(array(3), false, null),
	), $run);
}

function api_lists_say_more_test_inbox($script)
{
	return api_lists_say_more_test_run(array('api_ok_list', 'ws_api_inbox_list'), $script);
}

// A client that goes on while it is given a cursor asks once and stops.
function test_api_inbox_changes_stop_a_client_that_follows_the_cursor()
{
	$run = api_lists_say_more_test_inbox(<<<'PHP'
$reads = 0;
$params = array('changed_since' => 5, 'limit' => 3);
do {
	$answer = call('ws_api_inbox_list', $params);
	$reads++;
	$params['cursor'] = $answer['page']['next_cursor'];
} while (($params['cursor'] !== null) && ($reads < 9));
echo json_encode(array($reads, $answer['page']));
PHP
	);

	pg_assert_same(array(1, array('limit' => 3, 'has_more' => true, 'next_cursor' => null)), $run);
}

// A client that goes on with next_since_id reads every line, as before, and
// the last page says that it is the last.
function test_api_inbox_changes_are_read_on_with_next_since_id()
{
	$run = api_lists_say_more_test_inbox(<<<'PHP'
$pages = array();
$since_id = 0;
do {
	$answer = call('ws_api_inbox_list', array('changed_since' => 5, 'limit' => 3, 'since_id' => $since_id));
	$pages[] = array(ids($answer), $answer['page']['has_more']);
	$since_id = $answer['next_since_id'];
} while (($since_id > 0) && (count($pages) < 9));
echo json_encode($pages);
PHP
	);

	pg_assert_same(array(array(array(1, 2, 3), true), array(array(4, 5, 6), true), array(array(7), false)), $run);
}

// A search of every kind takes two of each: it is cut when a kind has a third.
function test_api_records_search_of_every_kind_says_when_it_was_cut()
{
	$run = api_lists_say_more_test_run(array('ws_ref_search'), <<<'PHP'
function escape_like($text) { return $text; }
function e($text) { return $text; }
function ws_ref_search_number($query) { return ''; }
function ws_ref_types($viewer) { return array('waybill' => array('label' => 'Waybill')); }
function pg_search_text_length($text) { return strlen($text); }
function pg_trim_letters($text, $letters) { return trim($text, $letters); }
function ws_record_module_on($type) { return true; }
function ws_ref_search_like_sql() { return '1 = 1'; }
function pg_name_search_column($column) { return $column; }
function ws_ref_search_row($ref) { return array(); }
function db_values($sql) { preg_match('/LIMIT (\d+)/', $sql, $limit); return array_slice(range(1, $GLOBALS['there']), 0, (int) $limit[1]); }
function ws_refs_resolve($viewer, $tokens)
{
	$out = array();
	foreach ($tokens as $token) { $out[$token['type'] . ':' . $token['id']] = $token + array('known' => true, 'label' => 'x', 'meta' => '', 'status' => '', 'icon' => ''); }
	return $out;
}
$out = array();
foreach (array(1, 2, 3) as $n) { $there = $n; $found = ws_ref_search(array(), 'all', 'north', 10, null, $cut); $out[] = array(count($found), $cut); }
echo json_encode($out);
PHP
	);

	pg_assert_same(array(array(1, false), array(2, false), array(2, true)), $run);
}

// tools_find counts what matches, and its cursor reads the rest, each once.
function test_mcp_tools_find_is_read_to_its_end()
{
	$routes = array();

	foreach (array_merge(api_schema(), ws_api_routes()) as $route) {
		$routes[pg_mcp_tool_name($route['id'])] = $route;
	}

	$ask = array('words' => 'list', 'area' => 'workspace');
	$first = pg_mcp_compact_target($routes, 'tools_find', $ask)['answer'];
	$names = array_column($first['tools'], 'name');
	$answer = $first;

	for ($page = 0; ($page < 50) && isset($answer['next_cursor']); $page++) {
		$answer = pg_mcp_compact_target($routes, 'tools_find', $ask + array('cursor' => $answer['next_cursor']))['answer'];
		$names = array_merge($names, array_column($answer['tools'], 'name'));
	}

	pg_assert_true($first['more'] && ($first['total'] > 20), 'more match than one answer names');
	pg_assert_same($first['total'], count($names));
	pg_assert_same($names, array_values(array_unique($names)), 'each once');
	pg_assert_same(array(false, null), array($answer['more'], $answer['next_cursor']), 'the last page');

	foreach (array(array('words' => 'orders', 'cursor' => $first['next_cursor']), $ask + array('cursor' => 'no'), $ask + array('cursor' => array())) as $arguments) {
		pg_assert_same('invalid_cursor', pg_mcp_compact_target($routes, 'tools_find', $arguments)['refuse'][1] ?? '', 'a cursor of another search');
	}
}

function test_ws_api_poll_names_what_it_did_not_keep()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_question.php');

	$sent = array('multiple' => true, 'anonymous' => true, 'closes_at' => 1900000000);

	pg_assert_same(array('anonymous', 'closes_at'), array_column(ws_api_poll_not_kept($sent, 1), 'field'), 'an agent question');
	pg_assert_same(array('closes_at'), array_column(ws_api_poll_not_kept(array('anonymous' => false) + $sent, 1), 'field'), 'only what was sent');
	pg_assert_same(array(), ws_api_poll_not_kept($sent, 0), 'a person\'s poll keeps both');
	pg_assert_same(array(), ws_api_poll_not_kept(array('anonymous' => false, 'closes_at' => 0), 1));
	pg_assert_contains('+ $not_kept);', pg_test_function_source('ws_api_polls_create'), 'the 201 answer carries it');
}

// Every page falls under one access, the one its folder is served under.
function test_api_pages_list_filters_by_access()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/pages.php');

	$tree = array(
		1 => array('parent' => 0, 'access' => ''),
		2 => array('parent' => 1, 'access' => 'private'),
		3 => array('parent' => 2, 'access' => ''),
		4 => array('parent' => 3, 'access' => 'guest'),
		5 => array('parent' => 1, 'access' => 'public'),
		6 => array('parent' => 1, 'access' => 'public'),
	);

	pg_assert_same('page.page_folder IN (2,3,6)', api_page_access_sql($tree, 'private', array(6)), 'inherited, and the bin');
	pg_assert_same('page.page_folder IN (4)', api_page_access_sql($tree, 'guest', array(6)));
	pg_assert_same('page.page_folder NOT IN (2,3,4,6)', api_page_access_sql($tree, 'public', array(6)), 'a folder that is gone is public, as it is served');
	pg_assert_same('1 = 0', api_page_access_sql($tree, 'membership', array(6)));
	pg_assert_same('1 = 1', api_page_access_sql(array(), 'public', array()));

	foreach (api_schema() as $route) {
		if ($route['id'] === 'pages.list') {
			$params = array_column($route['params'], null, 'name');
			pg_assert_same(array_keys(api_folder_access_ranks()), $params['access']['values'], 'the words of the folders\' answer');
		}
	}

	pg_assert_same('string', api_page_schema()['access']);
}

// The lists that were cut in silence and now go on take the cursor they give.
function test_api_lists_take_the_cursor_they_give()
{
	$routes = array();

	foreach (array_merge(api_schema(), ws_api_routes()) as $route) {
		$routes[$route['id']] = $route;
		$told = ($route['description'] ?? '') . ' ' . ($route['details'] ?? '');
		pg_assert_false((bool) preg_match('/has_more (stays false|is false whether)/', $told), $route['id'] . ' says that a cut list ended');
	}

	foreach (array('auth.devices.list', 'design.proposals.list', 'workspace.agent_requests.list', 'workspace.approvals.list', 'workspace.channels.files.list', 'workspace.claude.requests.list',
		'workspace.directs.list', 'workspace.mail_blocks.list', 'workspace.share_links.list', 'workspace.table_rows.deleted', 'workspace.tasks.list', 'workspace.tasks.notes.list', 'workspace.tasks.time.list',
		'workspace.threads.list') as $id) {
		pg_assert_true(in_array('cursor', array_column($routes[$id]['params'] ?? array(), 'name'), true), $id . ' takes a cursor');
	}

	pg_assert_contains('workspace.tables.import', $routes['workspace.tables.create']['description']);
}
