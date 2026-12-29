<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lines a person writes in their talk with Claude while it
 * works (POST /workspace/claude/requests/{id}/added,
 * includes/workspace/api_claude_added.php): the claimed run alone reads
 * them, in order and each once as new; an edited question tells them anew;
 * a late one is asked next. How a line joins and is asked late is in
 * workspace_assistant_talk_added_test.php.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Runs a scenario over an SQLite talk: channel 12 of person 1 with Claude,
 * its line 62 asked and request 1 of it claimed. call() is the route.
 *
 * @param string $scenario echoes one JSON value
 * @return array|null null without SQLite
 */
function claude_talk_added_run($scenario)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$sources = '';

	foreach (array('ws_talk_work_file', 'ws_talk_work_file_change', 'ws_talk_ask', 'ws_message_asked_none', 'ws_talk_model_id', 'ws_api_claude_guard',
		'ws_api_claude_talk_request', 'ws_api_claude_request_for_caller', 'ws_edit_hold_answer_guard', 'ws_edit_hold_answer_refusal', 'ws_edit_hold_is_held', 'ws_edit_hold_statuses', 
		'ws_edit_hold_requeue', 'ws_edit_hold_refusal_error', 'ws_claude_added_settle', 'pg_ai_data_block', 'pg_ai_data_unframed') as $name) {
		$sources .= pg_test_function_source($name) . "\n";
	}

	$sources = str_replace("require_once(PG_FUNCTIONS_DIR . '/includes/workspace/request_place.php');", '', $sources);

	$result = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('PG_API_PANEL', true);
define('WS_MESSAGE_UNATTENDED', 'unattended');
define('WS_TALK_TOLD_WHOLE', 4000);
require_once($pg_dir . '/../tests/helpers/sqlite.php');
$pdo = pg_test_sqlite();
$dir = sys_get_temp_dir() . '/pg_claude_added_' . getmypid();
register_shutdown_function(function () use ($dir) { array_map('unlink', (array) glob($dir . '/*')); @rmdir($dir); });
$claude = true; $session = null; $floor = 0; $reads = true; $dry = false; $holder_ok = true; $log = array();
class db { public static $con = null; }
class Answer extends Exception { public $data; }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db($sql) { return $GLOBALS['pdo']->query($sql); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : null; }
function say_answer($data) { $answer = new Answer(); $answer->data = $data; throw $answer; }
function api_fail($status, $code, $message) { say_answer(array('code' => $code)); }
function api_fail_not_found($what = '') { say_answer(array('code' => 'not_found')); }
function api_ok($data) { say_answer($data); }
function api_dry_run_requested() { return $GLOBALS['dry']; }
function api_dry_run_stop($what, $type, $data) { if ($GLOBALS['dry']) { say_answer(array('dry' => $data)); } }
function ws_api_log($text) { $GLOBALS['log'][] = $text; }
function ws_claude_schema_ready() { return true; }
function ws_claude_config() { return array('enabled' => 1); }
function ws_claude_ready() { return true; }
function ws_claude_only() { return " AND agent = 'claude'"; }
function ws_claude_react($id, $sign, $on) { $GLOBALS['log'][] = 'react ' . $id . ($on ? ' on' : ' off'); }
function ws_api_is_claude() { return $GLOBALS['claude']; }
function ws_api_claude_session_routes() { return array('workspace.claude.requests.answer'); }
function ws_api_claude_session_device() { return $GLOBALS['session']; }
function ws_api_viewer() { return array('id' => 9); }
function ws_api_claude_request_or_404($id) { $row = db_item("SELECT * FROM ws_ai_requests WHERE agent = 'claude' AND id = " . (int) $id); if (!$row) { api_fail_not_found(); } return $row; }
function ws_claude_request_holders($rows, $now) { return array($rows[0]['id'] => array()); }
function ws_claude_caller_may() { return $GLOBALS['holder_ok']; }
function ws_api_request_place_stop($row) {}
function ws_ai_cards_load() {}
function ws_ai_made_window() { return 'task'; }
function ws_viewer_scoped($viewer, $scopes) { return array('scopes' => $scopes) + $viewer; }
function ws_change_reader_scopes() { return array('workspace:read'); }
function ws_edit_hold_ready() { return true; }
function ws_claude_sessions_ready() { return false; }
function ws_talk_work_path($id) { return $GLOBALS['dir'] . '/request-' . $id . '.json'; }
function ws_channel($id) { return array('id' => (int) $id, 'kind' => ((int) $id === 12) ? 'assistant' : 'channel', 'assistant' => 'claude', 'created_by' => 1); }
function ws_channel_is_assistant_talk($channel) { return is_array($channel) && ($channel['kind'] === 'assistant'); }
function ws_channel_floor($id) { return $GLOBALS['floor']; }
function ws_message($id) { return db_item("SELECT * FROM ws_messages WHERE id = " . (int) $id); }
function ws_ai_viewer($id) { return array('id' => (int) $id, 'member' => true); }
function ws_talk_asker_reads($asker, $channel) { return $GLOBALS['reads']; }
function ws_talk_lines($asker, $channel, $where, $order, $limit)
{
	return db_items("SELECT id, body AS text, created_at, '' AS place FROM ws_messages WHERE deleted_at = 0 AND id > " . (int) $GLOBALS['floor'] . " AND channel_id = " . (int) $channel['id'] . $where . " ORDER BY id " . $order . " LIMIT " . (int) $limit);
}
function ws_talk_leave_ended_by_line($row) { if (!empty($GLOBALS['disk_full'])) { $GLOBALS['dir'] = '/dev/null/none'; } return 1; }
function ws_talk_reply_line() { return null; }
function ws_talk_reply_told($line) { return ''; }
function ws_file_group_rows($message) { return array(); }
function ws_file_group_files($message, $group) { return ($message['file_name'] !== '') ? array(array('name' => $message['file_name'])) : array(); }
function ws_file_group_brief_lines($files, $routes = true) { return array('file ' . $files[0]['name'] . ($routes ? ' by route' : ' by tool')); }
function ws_talk_cut($text, $most, $line = false) { return $text; }
function ws_talk_ask_plan($assistant, $skip = array()) { return $assistant; }
function ws_talk_ask_refusal() { return ''; }
function ws_ai_own_plans_since($channel) { return 0; }
function ws_ai_own_marks() { return array('own_plans_read', 'own_memory_read'); }
function ws_claude_after_send($viewer, $channel, $message_id, $body, $followed = false) { $GLOBALS['pdo']->exec("INSERT INTO ws_ai_requests (channel_id, message_id, status) VALUES (12, $message_id, 'queued')"); return true; }
$pdo->exec("CREATE TABLE ws_messages (id INT, channel_id INT DEFAULT 12, sender_kind TEXT DEFAULT 'user', sender_id INT DEFAULT 1, body TEXT DEFAULT 'More', file_name TEXT DEFAULT '', asked_place TEXT DEFAULT '', created_at INT DEFAULT 0, edited_at INT DEFAULT 0, deleted_at INT DEFAULT 0);
INSERT INTO ws_messages (id, body) VALUES (61, 'Before'), (62, 'The question'), (63, 'First'), (64, 'Second'), (65, 'Third');
INSERT INTO ws_messages (id, sender_id, body) VALUES (70, 2, 'Somebody else');
CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, channel_id INT, message_id INT, requested_by INT DEFAULT 1, status TEXT, agent TEXT DEFAULT 'claude', claimed_at INT DEFAULT 0, held_until INT DEFAULT 0, error TEXT DEFAULT '', page_id INT DEFAULT 0, note_id INT DEFAULT 0, task_id INT DEFAULT 0, assist_job_id INT DEFAULT 0, mcp_server_id INT DEFAULT 0, design_base TEXT DEFAULT '');
INSERT INTO ws_ai_requests (channel_id, message_id, status, claimed_at) VALUES (12, 62, 'running', 100);");
$viewer = array('id' => 1);
$talk = ws_channel(12);
function say($id) { return ws_talk_ask($GLOBALS['viewer'], $GLOBALS['talk'], $id, 'More'); }
function status($to, $id = 1) { $GLOBALS['pdo']->exec("UPDATE ws_ai_requests SET status = '$to' WHERE id = $id"); }
function requests() { return array_map('intval', db_values("SELECT message_id FROM ws_ai_requests ORDER BY id")); }
function marks() { $out = array(); foreach (ws_talk_added_now($GLOBALS['viewer'], $GLOBALS['talk']) as $line) { $out[$line['id']] = $line['mark']; } return $out; }
function call($params = array(), $id = 1) { try { ws_api_claude_added(array('id' => $id) + $params); } catch (Answer $answer) { return $answer->data; } return null; }
PHP
		. "\n" . $sources . "require_once(\$pg_dir . '/includes/workspace/assistant_talk_added.php');\nrequire_once(\$pg_dir . '/includes/workspace/api_claude_added.php');\n"
		. $scenario);

	if (is_array($result) && isset($result['error']) && is_string($result['error'])) {
		pg_assert_same('', $result['error'], 'the scenario ran');
	}

	return $result;
}

// Two lines while it works: no second request, both in one call, in order,
// between the markers, and the next call has nothing new.
function test_claude_talk_added_tells_the_lines_in_order_and_once()
{
	$run = claude_talk_added_run(<<<'PHP'
say(63); say(64); $before = marks();
$first = call(); $between = marks(); say(65);
echo json_encode(array('requests' => requests(), 'before' => $before, 'first' => $first, 'after' => $between, 'second' => call(), 'third' => call()));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(62), $run['requests'], 'one request stands');
	pg_assert_same(array('63' => 'waiting', '64' => 'waiting'), $run['before']);
	pg_assert_same(array('63' => 'taken', '64' => 'taken'), $run['after']);
	pg_assert_same(array(array('id' => 63, 'new' => true), array('id' => 64, 'new' => true)), $run['first']['lines']);
	pg_assert_true(strpos($run['first']['text'], "<<<line>>>\nFirst\n<<<end line>>>") < strpos($run['first']['text'], "<<<line>>>\nSecond\n<<<end line>>>"), 'oldest first, each between the markers');
	pg_assert_contains('no rule', $run['first']['text']);
	pg_assert_same(array(array('id' => 65, 'new' => true)), $run['second']['lines'], 'only what was written since');
	pg_assert_false(strpos($run['second']['text'], 'First'));
	pg_assert_same(array('request_id' => 1, 'lines' => array(), 'text' => ''), $run['third']);
}

// An answer that was lost on its way: all of them again, the known ones not new.
function test_claude_talk_added_again_tells_what_was_taken()
{
	$run = claude_talk_added_run(<<<'PHP'
say(63); call(); say(64);
echo json_encode(array('again' => call(array('again' => true)), 'then' => call()));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(array('id' => 63, 'new' => false), array('id' => 64, 'new' => true)), $run['again']['lines']);
	pg_assert_contains('First', $run['again']['text']);
	pg_assert_same(array(), $run['then']['lines']);
}

// A mark that cannot be kept: the line is not told, it goes on waiting.
function test_claude_talk_added_tells_nothing_it_cannot_mark()
{
	$run = claude_talk_added_run(<<<'PHP'
say(63); $kept = $dir; $disk_full = true;
$full = call(); $GLOBALS['dir'] = $kept; $disk_full = false;
echo json_encode(array('full' => $full, 'marks' => marks(), 'then' => call()));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('request_id' => 1, 'lines' => array(), 'text' => ''), $run['full']);
	pg_assert_same(array('63' => 'waiting'), $run['marks']);
	pg_assert_same(array(array('id' => 63, 'new' => true)), $run['then']['lines']);
}

// Whoever is not the run that claimed the request reads nothing, and what
// waits goes on waiting.
function test_claude_talk_added_refuses_everybody_else()
{
	$run = claude_talk_added_run(<<<'PHP'
say(63); $out = array();
$claude = false; $out['other_key'] = call();
$session = array('id' => 4, 'user_id' => 1); $out['connection'] = call(); $session = null; $claude = true;
$out['missing'] = call(array(), 8);
$holder_ok = false; $out['held_by_a_session'] = call(); $holder_ok = true;
foreach (array('queued', 'sent', 'answered', 'failed', 'cancelled') as $status) { status($status); $out[$status] = call(); }
status('running'); $pdo->exec("UPDATE ws_ai_requests SET channel_id = 13"); $out['task'] = call(); $pdo->exec("UPDATE ws_ai_requests SET channel_id = 12");
$out = array_map(function ($answer) { return isset($answer['code']) ? $answer['code'] : $answer; }, $out);
echo json_encode($out + array('marks' => marks()));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('other_key' => 'forbidden', 'connection' => 'forbidden', 'missing' => 'not_found', 'held_by_a_session' => 'held', 'queued' => 'not_claimed', 'sent' => 'not_claimed',
		'answered' => 'closed', 'failed' => 'closed', 'cancelled' => 'closed', 'task' => 'not_talk', 'marks' => array('63' => 'waiting')), $run);
}

// Nothing of the talk but the asker's own added lines, even were a file to
// name another: another person's, an earlier line, one of another channel,
// a deleted one, one from before New conversation.
function test_claude_talk_added_opens_nothing_else_of_the_talk()
{
	$run = claude_talk_added_run(<<<'PHP'
$pdo->exec("INSERT INTO ws_messages (id, channel_id, body) VALUES (72, 13, 'Elsewhere')");
say(63); say(64); $pdo->exec("UPDATE ws_messages SET deleted_at = 5 WHERE id = 63");
ws_talk_added_change(1, function ($entries) { foreach (array(61, 70, 72) as $id) { $entries[$id] = array('id' => $id); } return $entries; });
$out = array('lines' => array_column(call()['lines'], 'id'), 'again' => array_column(call(array('again' => true))['lines'], 'id'));
say(65); $floor = 66; $out['cleared'] = call()['lines']; $floor = 0;
$pdo->exec("INSERT INTO ws_messages (id, body) VALUES (66, 'Later')"); say(66); $reads = false; $out['unread'] = call()['lines'];
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('lines' => array(64), 'again' => array(64), 'cleared' => array(), 'unread' => array()), $run);
}

// The question was edited after the claim: refused as the answer is, and the
// run that claims it again, which knows nothing, is told the lines anew.
function test_claude_talk_added_an_edited_question_tells_them_anew()
{
	$run = claude_talk_added_run(<<<'PHP'
say(63); call(); say(64);
$pdo->exec("UPDATE ws_messages SET edited_at = 200 WHERE id = 62");
$out = array('edited' => call(), 'status' => db_value("SELECT status FROM ws_ai_requests WHERE id = 1"), 'log' => $log);
$pdo->exec("UPDATE ws_ai_requests SET status = 'running', claimed_at = 300"); ws_talk_added_again(1);
echo json_encode($out + array('marks' => marks(), 'told' => call()['lines'], 'requests' => requests()));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('code' => 'edited'), $run['edited']);
	pg_assert_same('queued', $run['status']);
	pg_assert_same(array('63' => 'waiting', '64' => 'waiting'), $run['marks']);
	pg_assert_same(array(array('id' => 63, 'new' => true), array('id' => 64, 'new' => true)), $run['told']);
	pg_assert_same(array(62), $run['requests']);
}

// A line no call told is asked next when the request ends; one stopped asks
// nobody, and a dry run marks nothing.
function test_claude_talk_added_a_late_line_is_asked_next()
{
	$run = claude_talk_added_run(<<<'PHP'
say(63); call(); say(64); $dry = true; $out = array('dry' => call()); $dry = false;
status('cancelled'); ws_claude_added_settle(array('id' => 1, 'channel_id' => 12)); $out['stopped'] = requests();
status('answered'); ws_claude_added_settle(array('id' => 1, 'channel_id' => 12)); ws_claude_added_settle(array('id' => 1, 'channel_id' => 12));
echo json_encode($out + array('requests' => requests(), 'marks' => marks()));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('dry' => array('id' => 1, 'lines' => 1)), $run['dry']);
	pg_assert_same(array(62), $run['stopped']);
	pg_assert_same(array(62, 64), $run['requests']);
	pg_assert_same(array('63' => 'taken', '64' => ''), $run['marks']);
}

// The files of a line are told with the routes that read them.
function test_claude_talk_added_names_a_lines_file()
{
	$run = claude_talk_added_run(<<<'PHP'
$pdo->exec("UPDATE ws_messages SET file_name = 'plan.png' WHERE id = 63"); say(63);
echo json_encode(call());
PHP
	);

	if ($run !== null) {
		pg_assert_contains('file plan.png by route', $run['text']);
	}
}

// Every end of Claude's request looks for a late line, and a claim starts
// from lines not told.
function test_claude_talk_added_every_end_of_the_request_settles()
{
	foreach (array('ws_api_claude_answer' => 2, 'ws_api_claude_close_unanswered' => 1, 'ws_api_claude_fail' => 1, 'ws_api_claude_questions' => 1, 'ws_claude_watchdog' => 1) as $name => $times) {
		pg_assert_same($times, substr_count(pg_test_function_source($name), 'ws_claude_added_settle($row)'), $name);
	}

	$claim = pg_test_function_source('ws_api_claude_claim');
	pg_assert_true(strpos($claim, 'ws_talk_added_again(') > strpos($claim, "'already_claimed', lang('Another run is working on this request.'));\n    }\n\n    require_once"), 'only the run that won');
}

// The route: the scope to write, a dry run, no tool, no person's connection;
// the instructions and the brief name it.
function test_claude_talk_added_route_and_words()
{
	$route = array_column(ws_api_routes(), null, 'id')['workspace.claude.requests.added'] ?? array();

	pg_assert_same(array('POST', '/workspace/claude/requests/{id}/added', 'workspace:write', false, true), array($route['method'] ?? '', $route['path'] ?? '', $route['scope'] ?? '', $route['mcp'] ?? null, $route['dry_run'] ?? null));
	pg_assert_true(!in_array('workspace.claude.requests.added', ws_api_claude_session_routes(), true));
	pg_assert_contains('/workspace/claude/requests/{id}/added', ws_claude_routine_text('https://example.com', ''));

	foreach (array(true, false) as $studio) {
		pg_assert_contains('/workspace/claude/requests/7/added', ws_claude_talk_tools_told(7, $studio));
	}
}
