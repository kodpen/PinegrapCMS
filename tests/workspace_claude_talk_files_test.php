<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the files of a person's own talk with Claude, read by Claude for
 * the request it has claimed there (includes/workspace/api_claude_talk_files.php)
 * on an SQLite database, through the module's own gates.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude_talk_files.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Runs $scenario in a process of its own. Person 5 has a talk with Claude (8)
 * and one with Pinegrap AI (7), person 6 a talk with Claude (18); channel 30
 * is public. Talk 8: lines 1 to 10 and 11 to 20 are put away, 41 (the
 * question of request 100), 42 (a line added later), 43 (a picture), 44 (a
 * file deleted) and 45 (no file) are of now. Talk 7: 21 to 30 put away, 46
 * of now.
 *
 * @param string $scenario fills $out
 * @return array|null
 */
function workspace_claude_talk_files_run($scenario)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$world = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
require $pg_dir . '/../tests/helpers/sqlite.php';
require $pg_dir . '/includes/fn/site_keeper_number.php';
$pdo = pg_test_sqlite();
$assistants_on = array('ai' => true, 'claude' => true);
$barred = array();
class db { public static $con = true; }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return $text; }
function db($sql) { return $GLOBALS['pdo']->query(preg_replace(array('/ FORCE INDEX \\(\\w+\\)/', '/CONVERT\\(([\\w.]+) USING \\w+\\)/'), array('', '$1'), $sql)); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ''; }
function pg_schema_has($table, $column = null) { return true; }
function pg_schema_column_type($table, $column) { return "enum('public','assistant')"; }
function waf_table_has_column($table, $column) { return true; }
function api_current_app() { return null; }
function api_fail_not_found($what) { throw new Exception('404 ' . $what); }
function api_fail($status, $code, $message) { throw new Exception($status . ' ' . $code); }
function pg_file_reader_path($name) { return ($name === 'gone.csv') ? '' : '/files/' . $name; }
function ws_message($id) { return db_item("SELECT * FROM ws_messages WHERE id = '" . (int) $id . "'") ?: null; }
function ws_claude_only() { return " AND agent = 'claude'"; }
function ws_api_reader($viewer) { return $viewer; }
function ws_ai_asker($row) { return array('id' => (int) $row['requested_by'], 'role' => 3, 'member' => true, 'of_request' => true); }
function ws_api_claude_channel_stop($channel) {}
function ws_channel_is_mailbox($channel) { return false; }
foreach (array('access', 'eras', 'files', 'assistant_talk', 'assistant_talk_ask', 'assistant_talk_told', 'assistant_talk_channel', 'assistant_conversations', 'assistant_talk_continue', 'api_claude_talk_files') as $file) {
	$source = substr((string) @file_get_contents($pg_dir . '/includes/workspace/' . $file . '.php'), 5);
	foreach (array('ws_ready', 'ws_talk_assistant_on', 'ws_talk_model_rows', 'ws_user_may_use_assistants') as $name) {
		$source = str_replace('function ' . $name . '(', 'function real_' . $name . '(', $source);
	}
	eval(preg_replace('~require_once\\(PG_FUNCTIONS_DIR[^;]*\\);~', '', $source));
}
function ws_ready() { return true; }
function ws_talk_model_rows() { return array(); }
function ws_talk_assistant_on($assistant) { return !empty($GLOBALS['assistants_on'][$assistant]); }
function ws_user_may_use_assistants($user) { return !in_array((int) $user, $GLOBALS['barred'], true); }
$pdo->exec("CREATE TABLE ws_channels (id INTEGER PRIMARY KEY, kind TEXT, assistant TEXT DEFAULT '', created_by INT, era_floor INT DEFAULT 0, era_continues INT DEFAULT 0);
CREATE TABLE ws_channel_members (channel_id INT, user_id INT);
CREATE TABLE ws_channel_eras (id INTEGER PRIMARY KEY, channel_id INT, number INT DEFAULT 1, title TEXT DEFAULT '', first_message_id INT, last_message_id INT, message_count INT DEFAULT 2, started_at INT DEFAULT 100, ended_at INT DEFAULT 200, continues_id INT DEFAULT 0, pinned_at INT DEFAULT 0);
CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INT, sender_kind TEXT DEFAULT 'user', sender_id INT DEFAULT 5, body TEXT DEFAULT 'x', file_id INT DEFAULT 0, file_name TEXT DEFAULT '', created_at INT DEFAULT 100, deleted_at INT DEFAULT 0);
CREATE TABLE files (id INTEGER PRIMARY KEY, name TEXT);
CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, agent TEXT DEFAULT 'claude', channel_id INT, message_id INT, requested_by INT DEFAULT 5, status TEXT DEFAULT 'running', task_id INT DEFAULT 0, assist_job_id INT DEFAULT 0, claimed_device_id INT DEFAULT 0);
INSERT INTO files VALUES (1, 'prices.csv'), (2, 'photo.png'), (3, 'gone.csv');
INSERT INTO ws_channels (id, kind, assistant, created_by, era_floor) VALUES (7, 'assistant', 'ai', 5, 30), (8, 'assistant', 'claude', 5, 20), (18, 'assistant', 'claude', 6, 0), (30, 'public', '', 5, 0);
INSERT INTO ws_channel_members VALUES (7, 5), (8, 5), (18, 6), (30, 5), (30, 6);
INSERT INTO ws_channel_eras (id, channel_id, first_message_id, last_message_id) VALUES (1, 8, 1, 10), (2, 8, 11, 20), (3, 7, 21, 30);
INSERT INTO ws_messages (id, channel_id, file_id, file_name) VALUES (5, 8, 1, 'prices.csv'), (15, 8, 1, 'prices.csv'), (16, 8, 2, 'photo.png'), (25, 7, 1, 'prices.csv'), (41, 8, 1, 'prices.csv'), (42, 8, 1, 'prices.csv'), (43, 8, 2, 'photo.png'), (45, 8, 0, ''), (46, 7, 1, 'prices.csv'), (48, 8, 3, 'gone.csv');
INSERT INTO ws_messages (id, channel_id, file_id, file_name, deleted_at) VALUES (44, 8, 1, 'prices.csv', 9);
INSERT INTO ws_messages (id, channel_id, sender_id, file_id, file_name) VALUES (47, 18, 6, 1, 'prices.csv'), (50, 30, 5, 1, 'prices.csv');
INSERT INTO ws_ai_requests (id, channel_id, message_id) VALUES (100, 8, 41), (102, 30, 50);
INSERT INTO ws_ai_requests (id, channel_id, message_id, requested_by) VALUES (101, 18, 47, 6), (103, 8, 41, 6);
INSERT INTO ws_ai_requests (id, channel_id, message_id, status) VALUES (104, 8, 41, 'answered'), (105, 8, 41, 'queued'), (106, 8, 41, 'sent');
INSERT INTO ws_ai_requests (id, channel_id, message_id, agent) VALUES (107, 8, 41, 'ai');
INSERT INTO ws_ai_requests (id, channel_id, message_id, claimed_device_id) VALUES (108, 8, 41, 3);
INSERT INTO ws_ai_requests (id, channel_id, message_id, assist_job_id) VALUES (109, 8, 41, 2);
INSERT INTO ws_ai_requests (id, channel_id, message_id) VALUES (110, 7, 46);");
/** The file of message $id asked by the owner's key: 'open', or the refusal. */
function asked($id, $request = 100, $read = true, $owner = 5)
{
	ws_channel_floor_forget();
	ws_channel_membership_forget();
	$viewer = array('id' => $owner, 'role' => 3, 'member' => true) + ($request === null ? array()
		: array('answers_in' => array('alone' => false, 'channel' => 0, 'told' => 0, 'outsider' => false, 'task' => 0, 'request' => $request, 'claude' => true)));
	try {
		$found = $read ? ws_api_message_file_or_404($viewer, $id, true) : ws_api_message_file_or_404($viewer, $id);
		return ((int) $found['message']['id'] === (int) $id) ? 'open' : 'another';
	} catch (Exception $refusal) { return $refusal->getMessage(); }
}
function all($ids, $request = 100, $read = true, $owner = 5) { $out = array(); foreach ((array) $ids as $id) { $out[$id] = asked($id, $request, $read, $owner); } return $out; }

PHP;

	$world .= preg_replace('~require_once\\(PG_FUNCTIONS_DIR[^;]*\\);~', '', implode("\n", array_map('pg_test_function_source', array('ws_api_message_file_or_404', 'ws_api_channel_or_404', 'ws_api_claude_talk_open', 'ws_claude_channel_allowed')))) . "\n";
	$result = pg_test_php_run($world . $scenario . "\necho json_encode(\$out);");

	if (is_array($result) && isset($result['error'])) {
		pg_assert_same('', $result['error'], 'the scenario ran');
	}

	return $result;
}

function test_workspace_claude_talk_files_of_the_conversation_open()
{
	$run = workspace_claude_talk_files_run('$out = array("now" => all(array(41, 42, 43)), "refused" => all(array(44, 45, 48, 99, 5, 15, 16)),'
		. ' "other owner" => asked(41, 100, true, 6), "their own" => asked(47, 101, true, 5), "reach" => ws_talk_api_reach());');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(41 => 'open', 42 => 'open', 43 => 'open'), $run['now'], 'the question\'s file, one of a line added later, a picture');
	pg_assert_same(array_fill_keys(array(44, 45, 48, 99, 5, 15, 16), '404 File'), $run['refused'], 'deleted, without a file, its bytes gone, not there, before the last New conversation');
	pg_assert_same(array('open', 'open'), array($run['other owner'], $run['their own']), 'whoever owns the application, for the talk\'s own person');
	pg_assert_same(false, $run['reach'], 'nothing stays open behind the read');
}

function test_workspace_claude_talk_files_only_for_the_request_claimed_in_the_talk()
{
	$run = workspace_claude_talk_files_run('foreach (array(null, 0, 101, 102, 103, 104, 105, 106, 107, 108, 109, 999) as $request) { $out[(string) json_encode($request)] = asked(41, $request); }'
		. ' $out["another talk"] = asked(47); $out["of Pinegrap AI"] = asked(46); $out["of Pinegrap AI, a request there"] = asked(46, 110); $out["a write"] = asked(41, 100, false); $out["a channel"] = asked(50, 100);'
		. ' $out["a channel, no request"] = asked(50, null); $out["a channel, a write"] = asked(50, 102, false);');

	if ($run === null) {
		return;
	}

	foreach (array('a channel', 'a channel, no request', 'a channel, a write') as $channel) {
		pg_assert_same('open', $run[$channel], $channel . ' answers as before');
		unset($run[$channel]);
	}

	// Another application whose owner the talk is.
	pg_assert_same('404 Channel', $run['null'], 'another application is refused as before');
	unset($run['null']);

	foreach ($run as $what => $answer) {
		pg_assert_same('404 File', $answer, 'request ' . $what);
	}

	pg_assert_same(15, count($run));
}

function test_workspace_claude_talk_files_of_a_continued_conversation()
{
	$run = workspace_claude_talk_files_run('$pdo->exec("UPDATE ws_channels SET era_continues = 2 WHERE id = 8"); $out["same"] = all(array(41, 43, 15, 16, 5));'
		. ' $pdo->exec("UPDATE ws_channels SET era_continues = 3 WHERE id = 8"); $out["other"] = all(array(41, 25, 15));');

	if ($run === null) {
		return;
	}

	pg_assert_same(array(41 => 'open', 43 => 'open', 15 => 'open', 16 => '404 File', 5 => '404 File'), $run['same'], 'of an earlier part of the talk the files, not the pictures; of no other part');
	pg_assert_same(array(41 => 'open', 25 => '404 File', 15 => '404 File'), $run['other'], 'of a part held with another assistant nothing');
}

function test_workspace_claude_talk_files_close_with_the_talk()
{
	$run = workspace_claude_talk_files_run('$assistants_on["claude"] = false; $out[] = asked(41); $assistants_on["claude"] = true; $barred = array(5); $out[] = asked(41); $barred = array(); $out[] = asked(41);'
		. ' $pdo->exec("DELETE FROM ws_channel_members WHERE channel_id = 8"); $out[] = asked(41);');

	if ($run === null) {
		return;
	}

	pg_assert_same(array('404 File', '404 File', 'open', '404 File'), $run, 'Claude off, "May use assistants" taken, the person gone from it');
}

function test_workspace_claude_talk_files_three_reads_and_one_gate()
{
	foreach (array('ws_api_files_get', 'ws_api_files_content', 'ws_api_office_file_read') as $handler) {
		pg_assert_contains("ws_api_message_file_or_404(\$viewer, (int) \$params['id'], true)", pg_test_function_source($handler), $handler);
	}

	$others = 0;

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $file) {
		$others += substr_count(pg_test_read_source($file), 'ws_api_message_file_or_404(');
	}

	pg_assert_same(5, $others, 'its definition, the three reads and the copy, which is a write');
	pg_assert_contains("ws_api_message_file_or_404(\$viewer, (int) \$params['id'])", pg_test_function_source('ws_api_office_file_copy'));

	foreach (array('ws_api_claude_talk', 'ws_api_claude_talk_file_open') as $function) {
		pg_assert_contains('ws_api_claude_talk_open($row, ', pg_test_function_source($function), $function);
	}

	$said = 0;

	foreach (ws_api_routes() as $route) {
		if (in_array($route['id'], array('workspace.files.get', 'workspace.files.content', 'workspace.messages.file.office'), true)) {
			$said += substr_count($route['description'] . ' ' . ($route['details'] ?? ''), WS_API_CLAUDE_TALK_FILE_TEXT);
		}
	}

	pg_assert_same(3, $said, 'each read says the rule');
}

// The answer asks nothing of what was read: the rule of unread files is that
// of an application agent's request, and its mark skips every other caller.
function test_workspace_claude_talk_files_no_read_rule_on_the_answer()
{
	$answer = pg_test_function_source('ws_api_claude_answer');

	pg_assert_false(strpos($answer, 'files_unread') !== false);
	pg_assert_false(strpos($answer, 'ws_agent_files_refusal') !== false);
	pg_assert_same(1, preg_match('/\$agent = ws_api_agent_caller_row\(\);.*if \(!\$agent \|\| .*return;/s', pg_test_function_source('ws_agent_files_read_mark')), 'an agent\'s own key only');
}
