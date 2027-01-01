<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The discussions under a channel's messages (ws_threads_map()) and the
 * API's list of them (ws_api_threads_list()) are read together: the query
 * count is the same with nine discussions and with ninety, and each kind of
 * reader gets for every discussion what asking its rules one at a time
 * gives, and none ws_can_read_channel() refuses. The functions themselves
 * run, on an SQLite database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Runs the map and the API's list of one channel in a process of its own.
 *
 * Readers: 1 is an administrator, 2 a basic user of the team, 3 a basic user
 * outside it (a guest's account), 4 an administrator inspecting the channel,
 * 5 a basic user taken out of the channel whose places in its discussions
 * stayed, 6 the person an application acts for, who is in the channel.
 *
 * @param int    $size    how many discussions the channel holds
 * @param int    $reader
 * @param string $kind    public or private
 * @param int    $archived
 * @return array|null null without SQLite
 */
function ws_discussions_together_run($size, $reader, $kind = 'private', $archived = 0)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$sources = '';

	foreach (array(
		'includes/workspace/access.php'      => array('ws_channel', 'ws_person_key', 'ws_rows_ahead_store', 'ws_row_ahead', 'ws_channel_rows_held', 'ws_channels_by_ids', 'ws_channels_hold', 'ws_channel_membership_rows', 'ws_channel_membership', 'ws_channel_membership_forget', 'ws_request_carried', 'ws_audit_open', 'ws_channel_has_staff', 'ws_can_read_channel', 'ws_can_post_channel', 'ws_unread_hidden_sql', 'ws_unread_hidden_condition'),
		'includes/workspace/frame.php'       => array('ws_channel_is_thread', 'ws_thread', 'ws_thread_rows', 'ws_thread_row_key', 'ws_threads_hold', 'ws_thread_parent_channel'),
		'includes/workspace/people.php'      => array('ws_people', 'ws_person_name'),
		'includes/workspace/messages.php'    => array('ws_message'),
		'includes/workspace/claude.php'      => array('ws_claude_answers_claude'),
		'includes/workspace/ai.php'          => array('ws_ai_answers_ai'),
		'includes/workspace/mcp_ask.php'     => array('ws_mcp_ask_server'),
		'includes/workspace/agent_queue.php' => array('ws_agent_channel_rows', 'ws_agent_reach_merge', 'ws_agent_reach_rows', 'ws_agent_reach_rows_map'),
		'includes/workspace/threads.php'     => array('ws_thread_can_join', 'ws_thread_can_join_from', 'ws_thread_follow_ready', 'ws_thread_follow_clean', 'ws_thread_follow_is_registry', 'ws_thread_follow_state', 'ws_thread_follow_reach_pick', 'ws_thread_follow_reaches', 'ws_thread_follow_handle', 'ws_thread_follow_last', 'ws_threads_follow_last', 'ws_thread_messages_read', 'ws_thread_answers_app', 'ws_thread_answer_agent', 'ws_thread_writer_agent', 'ws_thread_agents_named', 'ws_thread_agents_asked', 'ws_thread_message_agent', 'ws_threads_read', 'ws_threads_counts', 'ws_thread_present', 'ws_threads_present', 'ws_threads_map'),
		'includes/workspace/api_threads.php' => array('ws_api_threads_list'),
		'includes/fn/ws_file_groups.php'     => array('ws_file_group_counted_sql'),
	) as $file => $names) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		foreach ($names as $name) {
			// One that is missing fails in the process, where it is called.
			preg_match('/^function &?' . $name . '\(.*?^\}/ms', $source, $match);
			$sources .= ($match[0] ?? '') . "\n";
		}
	}

	$world = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_API_ENTRY', true);
require $pg_dir . '/includes/fn/site_keeper_number.php';
define('WS_THREADS_COUNTED', 50);
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$sql_log = array();
function db_items($sql) { $GLOBALS['sql_log'][] = trim(preg_replace('/\s+/', ' ', $sql)); return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ''; }
function lang($text) { return is_array($text) ? $text['string'] . '|' . implode('|', $text['vars']) : $text; }
function pg_schema_has($table, $column = '') { return true; }
function pg_short_time_text($time, $format) { return (string) $time; }
function pg_initials_avatar_url($text, $kind) { return ''; }
function ws_time_label($time) { return 'at ' . $time; }
function ws_ready() { return true; }
function ws_threads_ready() { return true; }
function ws_file_group_ready() { return true; }
function ws_people_select() { return 'SELECT u.user_id AS id, u.user_username AS username FROM user u'; }
function ws_person_brief($row) { return array('id' => (int) $row['id'], 'name' => $row['username']); }
function ws_agents_ready() { return true; }
function ws_channel_is_assistant_talk($channel) { return false; }
function ws_agent_request_value($row) { return (($row['kind'] === 'app') ? 'agent:' : 'model:') . (int) $row['id']; }
function ws_agent_wake_matches($row, $body, $broadcast) { return strpos($body, '@' . $row['handle']) !== false; }
function ws_tokens_normalise($body) { return $body; }
function ws_claude_schema_ready() { return true; }
function ws_claude_config() { return array('app_id' => 40); }
function ws_claude_asked($body) { return strpos($body, '@claude') !== false; }
function ws_ai_schema_ready() { return true; }
function ws_ai_config() { return array('app_id' => 41); }
function ws_ai_asked($body) { return strpos($body, '@ai') !== false; }
function ws_mcp_ready() { return true; }
function ws_mcp_agent_ready() { return true; }
function ws_mcp_agent_mode($server) { return $server['id'] === 7; }
function ws_mcp_servers() { return array(7 => array('id' => 7, 'alias' => 'stock'), 8 => array('id' => 8, 'alias' => 'maps')); }
function ws_mcp_server($id) { return ws_mcp_servers()[$id] ?? null; }
function ws_mcp_alias_named($body, $servers) { foreach ($servers as $server) { if (strpos($body, '@' . $server['alias']) !== false) { return $server; } } return null; }
function ws_api_viewer() { return $GLOBALS['viewer']; }
function ws_api_threads_ready() {}
class Refused extends Exception {}
function ws_api_channel_or_404($viewer, $id) { $channel = ws_channel($id); if (!ws_can_read_channel($viewer, $channel)) { throw new Refused(); } return $channel; }
function ws_api_thread_present($viewer, $thread, $channel, $present = null) { return $present ?? ws_thread_present($viewer, $thread, $channel); }
function api_ok_list($out, $limit) { $GLOBALS['listed'] = $out; }

foreach (array(
	'user (user_id INTEGER PRIMARY KEY, user_username TEXT, user_role INTEGER DEFAULT 3)',
	'ws_channels (id INTEGER PRIMARY KEY, name TEXT, kind TEXT, archived_at INTEGER DEFAULT 0, last_message_at INTEGER DEFAULT 0)',
	'ws_channel_members (channel_id INTEGER, user_id INTEGER, role TEXT DEFAULT \'member\', last_read_id INTEGER DEFAULT 0, joined_at INTEGER DEFAULT 0)',
	'ws_threads (channel_id INTEGER PRIMARY KEY, parent_channel_id INTEGER, message_id INTEGER, created_by INTEGER DEFAULT 0, closed_at INTEGER DEFAULT 0, closed_by INTEGER DEFAULT 0, purge_at INTEGER DEFAULT 0, assistants TEXT DEFAULT \'\', follow_agent TEXT DEFAULT \'\')',
	'ws_messages (id INTEGER PRIMARY KEY, channel_id INTEGER, sender_kind TEXT, sender_id INTEGER, body TEXT DEFAULT \'\', parent_id INTEGER DEFAULT 0, created_at INTEGER DEFAULT 0, deleted_at INTEGER DEFAULT 0, file_group INTEGER DEFAULT 0)',
	'ws_message_hides (message_id INTEGER, user_id INTEGER)',
	'ws_agents (id INTEGER PRIMARY KEY, kind TEXT, handle TEXT, app_id INTEGER, status TEXT)',
	'ws_channel_agents (channel_id INTEGER, agent_id INTEGER, allowed INTEGER, wake_rule TEXT DEFAULT \'mention\', wake_prefix TEXT DEFAULT \'\', tier INTEGER DEFAULT 1, loop_guard INTEGER DEFAULT 1)',
	'ws_ai_requests (id INTEGER PRIMARY KEY, channel_id INTEGER DEFAULT 0, reply_message_id INTEGER DEFAULT 0, agent TEXT, status TEXT, mcp_server_id INTEGER DEFAULT 0)',
) as $table) {
	$pdo->exec('CREATE TABLE ' . $table);
}

function add($table, $row)
{
	$GLOBALS['pdo']->exec('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_map(array($GLOBALS['pdo'], 'quote'), array_map('strval', $row))) . ')');
}

for ($id = 1; $id <= 20; $id++) {
	add('user', array('user_id' => $id, 'user_username' => 'person ' . $id));
}

add('ws_channels', array('id' => 1, 'name' => 'the channel', 'kind' => $kind, 'archived_at' => $archived));
$_SESSION = array();

if (($reader === 1) || ($reader === 2) || ($reader === 6)) {
	add('ws_channel_members', array('channel_id' => 1, 'user_id' => $reader));
}

if ($reader === 4) {
	$_SESSION = array('sessionuserid' => 4, 'software' => array('ws_audit' => array(1 => 1)));
}

// 21 and 22 are in the channel, 23 is switched off, 24 is another channel's.
foreach (array(21 => array('app', 'mimar', 50, 'active'), 22 => array('model', 'muhasebe', 51, 'active'), 23 => array('app', 'eski', 52, 'off'), 24 => array('app', 'uzak', 53, 'active')) as $id => $agent) {
	add('ws_agents', array('id' => $id, 'kind' => $agent[0], 'handle' => $agent[1], 'app_id' => $agent[2], 'status' => $agent[3]));
	add('ws_channel_agents', array('channel_id' => ($id === 24) ? 2 : 1, 'agent_id' => $id, 'allowed' => 1));
}

// What a discussion is about: writer, body, the agent whose answer it is,
// the message it replies to (writer, the request behind it, deleted).
$abouts = array(
	array('user', 9, 'plain words'),
	array('user', 9, 'ask @claude this'),
	array('user', 9, 'ask @ai this'),
	array('user', 9, '@mimar draw it'),
	array('user', 9, '@stock how many'),
	array('user', 9, '@maps where'),
	array('app', 40, 'an answer of Claude'),
	array('app', 41, 'an answer of Pinegrap AI'),
	array('app', 50, 'written by the application of mimar'),
	array('app', 99, 'another application'),
	array('app', 51, 'an answer of the model', array('model:22', 'answered', 0)),
	array('app', 53, 'an agent that does not reach it', array('agent:24', 'answered', 0)),
	array('app', 40, 'not answered yet', array('agent:21', 'waiting', 0)),
	array('user', 9, 'the answer of a server', array('mcp', 'answered', 7)),
	array('user', 9, 'a reply to Claude', null, array('app', 40)),
	array('user', 9, 'a reply to a deleted answer', null, array('app', 40, null, 5)),
	array('user', 9, 'a reply to a server', null, array('user', 9, array('mcp', 'answered', 7))),
	array('user', 9, 'a reply to Pinegrap AI with a server', null, array('app', 41, array('ai', 'answered', 8))),
	array('user', 9, 'a deleted message', null, null, 5),
);
$follows = array('', '', 'claude', '', 'agent:21', 'model:22', '', 'agent:23', 'mcp:7', '', 'agent:24');
$asked = array(null, null, null, 'claude', null, 'agent:21', null, 'agent:24', null, 'mcp', null, null, 'ai');
$message = 100000;
$request = 0;

function request($row)
{
	$GLOBALS['request']++;
	add('ws_ai_requests', array('id' => $GLOBALS['request']) + $row);
}

for ($i = 1; $i <= $size; $i++) {
	$about = $abouts[$i % count($abouts)];
	$id = 1000 + $i;
	$parent = 0;

	if (!empty($about[4])) {
		$parent = 5000 + $i;
		add('ws_messages', array('id' => $parent, 'channel_id' => 1, 'sender_kind' => $about[4][0], 'sender_id' => $about[4][1], 'deleted_at' => $about[4][3] ?? 0));

		if (!empty($about[4][2])) {
			request(array('channel_id' => 1, 'reply_message_id' => $parent, 'agent' => $about[4][2][0], 'status' => $about[4][2][1], 'mcp_server_id' => $about[4][2][2]));
		}
	}

	// The message of one in twenty-three is gone.
	if ($i % 23) {
		add('ws_messages', array('id' => $i, 'channel_id' => 1, 'sender_kind' => $about[0], 'sender_id' => $about[1], 'body' => $about[2], 'parent_id' => $parent, 'deleted_at' => $about[5] ?? 0));
	}

	if (!empty($about[3])) {
		request(array('channel_id' => 1, 'reply_message_id' => $i, 'agent' => $about[3][0], 'status' => $about[3][1], 'mcp_server_id' => $about[3][2]));
	}

	add('ws_channels', array('id' => $id, 'name' => 'discussion ' . $i, 'kind' => 'thread', 'last_message_at' => 500 + ($i * 7 % 50)));
	add('ws_threads', array('channel_id' => $id, 'parent_channel_id' => 1, 'message_id' => $i, 'created_by' => 1 + ($i % 20), 'closed_at' => ($i % 7) ? 0 : 900, 'closed_by' => ($i % 7) ? 0 : 12, 'purge_at' => 990,
		'assistants' => ($i % 5) ? '' : 'ai,claude', 'follow_agent' => $follows[$i % count($follows)]));

	// Some name an agent themselves: one more, or one of the channel's taken out.
	if (($i % 6) === 1) {
		add('ws_channel_agents', array('channel_id' => $id, 'agent_id' => (($i % 4) === 1) ? 21 : 24, 'allowed' => (($i % 4) === 1) ? 0 : 1));
	}

	$agent = $asked[$i % count($asked)];

	if ($agent !== null) {
		request(array('channel_id' => $id, 'agent' => 'claude', 'status' => 'answered'));
		request(array('channel_id' => $id, 'agent' => $agent, 'status' => 'waiting', 'mcp_server_id' => 7));
	}

	$first = $message + 1;

	foreach (array(array('user', 9), array('user', $reader), array('app', $reader), array('guest', 5), array('system', 0), array('user', 9, 1), array('user', 9, 0, 1)) as $n => $line) {
		if ($n > ($i % 8)) {
			break;
		}

		$message++;
		add('ws_messages', array('id' => $message, 'channel_id' => $id, 'sender_kind' => $line[0], 'sender_id' => $line[1], 'created_at' => $message, 'deleted_at' => $line[2] ?? 0));

		if (!empty($line[3])) {
			add('ws_message_hides', array('message_id' => $message, 'user_id' => $reader));
		}
	}

	// Three files sent at once.
	for ($n = 0, $head = $message + 1; $n < (($i % 2) ? 3 : 0); $n++) {
		add('ws_messages', array('id' => ++$message, 'channel_id' => $id, 'sender_kind' => 'user', 'sender_id' => 9, 'created_at' => $message, 'file_group' => $head));
	}

	for ($n = 0; $n < ($i % 12); $n++) {
		add('ws_channel_members', array('channel_id' => $id, 'user_id' => 7 + $n, 'role' => ($n === 3) ? 'owner' : 'member', 'joined_at' => 90 - $n));
	}

	// The reader is in two of three; the outsider (3) in none.
	if (($i % 3) && ($reader !== 3) && ($reader !== 4)) {
		add('ws_channel_members', array('channel_id' => $id, 'user_id' => $reader, 'joined_at' => 50, 'last_read_id' => array(0, $first, $message)[$i % 4 % 3]));
	}
}

// The agent a discussion would follow again, each question a query of its own.
function last_one($thread, $channel)
{
	$row = db_item('SELECT agent, mcp_server_id FROM ws_ai_requests WHERE channel_id = ' . $thread['channel_id'] . ' ORDER BY id DESC LIMIT 1');

	if ($row) {
		$agent = ws_thread_follow_clean(($row['agent'] === 'mcp') ? 'mcp:' . $row['mcp_server_id'] : $row['agent']);

		if (ws_thread_follow_reaches($channel, $agent)) {
			return $agent;
		}
	}

	$message = ws_message($thread['message_id']);
	$agent = $message ? message_agent_one($message, ws_agent_reach_rows($channel), $channel) : '';
	$noted = array_filter(explode(',', $thread['assistants']));

	return ($agent !== '') ? $agent : ws_thread_follow_clean((string) end($noted));
}

function message_agent_one($message, $reach, $channel)
{
	$answered = (string) db_value("SELECT agent FROM ws_ai_requests WHERE reply_message_id = " . $message['id'] . " AND status = 'answered' AND (agent LIKE 'agent:%' OR agent LIKE 'model:%') ORDER BY id DESC LIMIT 1");

	if ($answered !== '') {
		return ws_thread_answer_agent($answered, $reach);
	}

	if (ws_thread_writer_agent($message, $reach) !== '') {
		return ws_thread_writer_agent($message, $reach);
	}

	if ($message['sender_kind'] === 'app') {
		return array(40 => 'claude', 41 => 'ai')[$message['sender_id']] ?? '';
	}

	$server = (int) db_value("SELECT mcp_server_id FROM ws_ai_requests WHERE reply_message_id = " . $message['id'] . " AND agent = 'mcp' AND status = 'answered' ORDER BY id DESC LIMIT 1");
	$asked = ws_thread_agents_asked($message['body'], $message['id'], $channel);

	return $server ? 'mcp:' . $server : (string) end($asked);
}

function present_one($viewer, $thread)
{
	$id = (int) $thread['channel_id'];
	$me = (int) $viewer['id'];
	$channel = ws_channel($id);
	$parent = ws_channel($thread['parent_channel_id']);
	$member = ws_channel_membership($id, $me);
	$counted = "SELECT COUNT(*) FROM ws_messages WHERE channel_id = $id AND deleted_at = 0 AND sender_kind <> 'system'" . ws_file_group_counted_sql();
	$quiet = ($thread['closed_at'] > 0) || ($parent['archived_at'] > 0);
	$followed = ws_thread_follow_reaches($channel, $thread['follow_agent']) ? $thread['follow_agent'] : '';
	$again = (($followed === '') && $member && !$quiet) ? last_one($thread, $channel) : '';

	return array(
		'id' => $id,
		'message_id' => (int) $thread['message_id'],
		'people' => array_map('intval', array_slice(db_values("SELECT user_id FROM ws_channel_members WHERE channel_id = $id ORDER BY role = 'owner' DESC, joined_at"), 0, 8)),
		'count' => (int) db_value($counted),
		'last' => ($last = (int) db_value("SELECT MAX(created_at) FROM ws_messages WHERE channel_id = $id AND deleted_at = 0 AND sender_kind <> 'system'" . ws_file_group_counted_sql())) ? 'at ' . $last : '',
		'unread' => $member ? (int) db_value($counted . " AND id > " . $member['last_read_id'] . " AND NOT (sender_kind = 'user' AND sender_id = $me)" . ws_unread_hidden_sql($me)) : 0,
		'mine' => (bool) $member,
		'can_join' => $viewer['member'] && ($viewer['role'] < 3) && ($parent['archived_at'] == 0) && !$member && ws_can_post_channel($viewer, $parent),
		'closed' => $thread['closed_at'] > 0,
		'follow' => $followed,
		'follow_handle' => ws_thread_follow_handle($followed, $channel),
		'follow_again' => $again,
		'follow_again_handle' => ws_thread_follow_handle($again, $channel),
		'can_follow' => $member && !$quiet && (($followed !== '') || ($again !== '')),
	);
}

function shown($rows)
{
	return array_map(function ($row) {
		$row['people'] = array_column($row['people'], 'id');
		unset($row['title'], $row['channel_id'], $row['closed_text'], $row['assistants']);

		return $row;
	}, array_values($rows));
}
PHP;

	$answer = pg_test_php_run("set_error_handler(function (\$no, \$text, \$at, \$line) { throw new ErrorException(\$text, 0, \$no, \$at, \$line); });\n"
		. '$size = ' . (int) $size . ";\n\$reader = " . (int) $reader . ";\n\$kind = " . var_export($kind, true) . ";\n\$archived = " . (int) $archived . ";\n" . $world . "\n" . $sources . <<<'PHP'

$viewer = array('id' => $reader, 'member' => ($reader !== 3), 'role' => array(1 => 0, 4 => 1)[$reader] ?? 3);
$sql_log = array();
$map = ws_threads_map($viewer, range(1, $size));
$map_queries = count($sql_log);
ws_channel_membership_forget();
$sql_log = array();
$listed = array();
$refused = false;

try {
	ws_api_threads_list(array('id' => 1, 'limit' => 100));
} catch (Refused $e) {
	$refused = true;
}

$list_queries = count($sql_log);
// The rules one at a time, from the database again.
$held = &ws_channel_rows_held();
$held = array();
ws_channel_membership_forget();
$one = array();
$readable = array();

foreach (db_items('SELECT t.* FROM ws_threads t INNER JOIN ws_channels c ON c.id = t.channel_id ORDER BY c.last_message_at DESC, c.id DESC') as $thread) {
	$one[$thread['message_id']] = present_one($viewer, $thread);

	if (ws_can_read_channel($viewer, ws_channel($thread['channel_id']))) {
		$readable[] = $one[$thread['message_id']];
	}
}

ksort($map);
ksort($one);
echo json_encode(array('map' => shown($map), 'map_queries' => $map_queries, 'one' => array_values($one),
	'list' => shown($listed), 'list_queries' => $list_queries, 'refused' => $refused, 'readable' => array_slice($readable, 0, 100)));
PHP
	);

	if ($answer === null) {
		return null;
	}

	pg_assert_false(isset($answer['error']), 'the discussions were read: ' . substr((string) ($answer['error'] ?? ''), 0, 600));

	return isset($answer['error']) ? null : $answer;
}

function test_workspace_channel_discussions_query_count_does_not_grow()
{
	$few = ws_discussions_together_run(19, 1);
	$many = ws_discussions_together_run(95, 1);

	if (!$few || !$many) {
		return;
	}

	pg_assert_same(array(19, 95), array(count($few['map']), count($many['map'])));
	// One more statement counts the messages of the second fifty.
	pg_assert_same($few['map_queries'] + 1, $many['map_queries'], 'the discussions under the messages');
	pg_assert_same($few['list_queries'] + 1, $many['list_queries'], 'the list of the API');
	pg_assert_true($many['map_queries'] <= 14, 'under the messages: ' . $many['map_queries'] . ' queries');
	pg_assert_true($many['list_queries'] <= 18, 'the list of the API: ' . $many['list_queries'] . ' queries');
}

function test_workspace_channel_discussions_each_reader_gets_what_one_gives()
{
	$readers = array(1 => 'an administrator', 2 => 'a basic user', 3 => 'a person outside the team', 4 => 'an administrator inspecting', 5 => 'a person taken out of the channel', 6 => 'the person of an application');
	$again = array();

	foreach (array(array('private', 0), array('public', 0), array('private', 9)) as $channel) {
		foreach ($readers as $reader => $who) {
			$run = ws_discussions_together_run(95, $reader, $channel[0], $channel[1]);

			if (!$run) {
				return;
			}

			$who .= ', ' . $channel[0] . ($channel[1] ? ' archived' : '');
			pg_assert_same(95, count($run['map']), $who);

			foreach ($run['one'] as $n => $one) {
				pg_assert_same($one, $run['map'][$n], $who . ': discussion ' . $one['id']);
			}

			pg_assert_same($run['readable'], $run['list'], $who . ': the list of the API holds what may be read, in its order');
			$out = ($reader === 3) || (($reader === 5) && ($channel[0] === 'private'));
			pg_assert_same($out, $run['refused'], $who . ': the channel itself');
			pg_assert_same($out || ($reader === 4), $run['list'] === array(), $who . ': whether any discussion is listed');

			if ($reader === 4) {
				pg_assert_same(($channel[0] === 'public'), in_array(true, array_column($run['map'], 'can_join'), true), $who . ': inspecting a private channel lets nobody join');
			}

			$again += array_flip(array_column($run['map'], 'follow_again')) + array_flip(array_column($run['map'], 'follow'));
		}
	}

	foreach (array('claude', 'ai', 'mcp:7', 'agent:21', 'model:22', 'agent:24', '') as $agent) {
		pg_assert_true(isset($again[$agent]), 'the data brings ' . (($agent === '') ? 'no agent' : $agent));
	}

	pg_assert_false(isset($again['agent:23']), 'one that is switched off');
}

// Reading ahead decides nothing: who may read, join or be woken is asked of
// the functions that answer for one discussion.
function test_workspace_channel_discussions_one_rule()
{
	pg_assert_contains('ws_threads_read($viewer, array($thread), ', pg_test_function_source('ws_thread_present'), 'one discussion is a list of one');
	pg_assert_contains('ws_threads_follow_last(array($thread), ', pg_test_function_source('ws_thread_follow_last'));
	pg_assert_contains('ws_thread_can_join_from(', pg_test_function_source('ws_thread_can_join'));
	pg_assert_contains('ws_thread_can_join_from(', pg_test_function_source('ws_thread_present'));
	pg_assert_contains('ws_agent_reach_merge(', pg_test_function_source('ws_agent_reach_rows_map'));
	pg_assert_contains('ws_can_read_channel($viewer, $room)', pg_test_function_source('ws_api_threads_list'));
}

// The message a discussion is about is drawn without the discussions, cards
// and reactions under it, and so are the highlights the API reads.
function test_workspace_channel_discussions_words_read_no_discussions()
{
	$source = pg_test_function_source('ws_message_payloads');
	$words = strpos($source, 'if ($words) {');
	pg_assert_true(($words !== false) && ($words < strpos($source, 'ws_threads_map(')), 'words return before the discussions are read');
	pg_assert_contains("'words' => true", pg_test_function_source('ws_thread_about'));
	pg_assert_contains("'words' => true", pg_test_function_source('ws_api_message_highlights_map'));
}
