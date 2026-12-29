<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that clearing a conversation closes what its messages had started
 * (includes/workspace/eras.php): the open approval requests, polls and agent
 * questions of the span, and the requests an earlier clear had left open,
 * found by queries over the span and counted before the clear.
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

// Runs $scenario in a process of its own, with eras.php on an SQLite
// database. Channel 3 was cleared once at message 10 by person 4; approval 1
// (message 5) stayed open then. In the conversation of now: approvals 2 and
// 3, approval 4 already decided, poll 1 open, poll 2 past its closing time,
// poll 3 closed, agent question 4, a read receipt person 7 has not given and
// one everybody gave. Approval 9 and poll 9 are of another channel.
function workspace_channel_clear_closes_test_run($scenario)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$world = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
// The named locks of the database server, always free.
$free = function () { return 1; };
$pdo = pg_test_sqlite(array('GET_LOCK' => $free, 'RELEASE_LOCK' => $free));
$affected = 0;
$queries = 0;
$settled = array();
$lines = array();
$bell = array();
$anonymised = array();
class db { public static $con = null; }
function affected() { global $affected; return $affected; }
function ws_row_ahead($kind, $id) { return false; }
function inserted() { global $pdo; return (int) $pdo->lastInsertId(); }
function e($value) { return str_replace("'", "''", (string) $value); }
function lang($text)
{
	if (!is_array($text)) { return $text; }
	$out = $text['string'];
	foreach (array('var' => 'vars', 'suffix' => 'suffix') as $hole => $key) {
		foreach (array_values((array) ($text[$key] ?? array())) as $i => $value) { $out = str_replace('{' . $hole . ':' . ($i + 1) . '}', (string) $value, $out); }
	}
	return $out;
}
function db($sql)
{
	global $pdo, $affected, $queries;
	$queries++;
	$result = $pdo->query(preg_replace('/GREATEST\(/', 'MAX(', $sql));
	$affected = $result->rowCount();
	return $result;
}
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : ''; }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ''; }
function log_activity($text, $user = '') {}
function pg_schema_has($table, $column = '') { return $column !== 'file_group'; }
function waf_table_has_column($table, $column) { return true; }
function ws_file_group_counted_sql() { return ''; }
function get_absolute_time($options) { return ''; }
function ws_interact_ready() { return true; }
function ws_poll_again_ready() { return true; }
function ws_agent_question_ready() { return true; }
function ws_approvals_ready() { return true; }
function ws_acks_ready() { return true; }
function ws_poll_anonymise($poll_id) { $GLOBALS['anonymised'][] = (int) $poll_id; }
function ws_team_ids() { return array(4, 5, 6, 7); }
function ws_bell_sync_read($user_id) { $GLOBALS['bell'][] = (int) $user_id; }
function ws_channel_is_assistant_talk($channel) { return $channel['kind'] === 'assistant'; }
function ws_can_change_channel_kind($viewer, $channel) { return true; }
function ws_can_post_channel($viewer, $channel) { return true; }
function ws_person_name($id) { return 'Person ' . $id; }
function ws_time_label($time) { return ''; }
function ws_message_system($channel_id, $body) { global $lines; db("INSERT INTO ws_messages (channel_id, sender_kind, body) VALUES ($channel_id, 'system', '" . e($body) . "')"); $lines[] = $body; return inserted(); }
function ws_approval_settle($approval, $outcome, $actor_id = 0)
{
	global $settled;
	db("UPDATE ws_approvals SET closed_at = 9, outcome = '$outcome' WHERE id = " . (int) $approval['id'] . " AND closed_at = 0");
	if (affected() < 1) { return 0; }
	$settled[] = array((int) $approval['id'], $outcome, (int) $actor_id, (int) db_value('SELECT era_floor FROM ws_channels WHERE id = ' . (int) $approval['channel_id']));
	return 1;
}
$pdo->exec("CREATE TABLE ws_channels (id INTEGER PRIMARY KEY, era_floor INT DEFAULT 0, pinned_message_id INT DEFAULT 0);
CREATE TABLE ws_channel_eras (id INTEGER PRIMARY KEY, channel_id INT, number INT, title TEXT, first_message_id INT, last_message_id INT, message_count INT, started_at INT, ended_at INT, cleared_by INT);
CREATE TABLE ws_channel_members (channel_id INT, user_id INT, last_read_id INT DEFAULT 0);
CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INT, sender_kind TEXT DEFAULT 'user', sender_id INT DEFAULT 5, body TEXT DEFAULT '', created_at INT DEFAULT 1, deleted_at INT DEFAULT 0, touched_at INT DEFAULT 0);
CREATE TABLE ws_approvals (id INTEGER PRIMARY KEY, channel_id INT, message_id INT, created_by INT DEFAULT 5, closed_at INT DEFAULT 0, closes_at INT DEFAULT 0, outcome TEXT DEFAULT '');
CREATE TABLE ws_polls (id INTEGER PRIMARY KEY, channel_id INT, message_id INT, anonymous INT DEFAULT 0, agent_question INT DEFAULT 0, closed_at INT DEFAULT 0, closed_by INT DEFAULT 0, closes_at INT DEFAULT 0, withdrawn_at INT DEFAULT 0, withdrawn_by INT DEFAULT 0, result_message_id INT DEFAULT 0);
CREATE TABLE ws_ack_requests (message_id INT, requested_by INT, reminded_at INT DEFAULT 0);
CREATE TABLE ws_acks (message_id INT, user_id INT);
CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, channel_id INT, message_id INT, status TEXT);
CREATE TABLE ws_inbox (id INTEGER PRIMARY KEY, user_id INT, channel_id INT, message_id INT, kind TEXT, read_at INT DEFAULT 0);
INSERT INTO ws_channels (id, era_floor) VALUES (3, 10), (8, 0);
INSERT INTO ws_channel_eras VALUES (1, 3, 1, '', 1, 10, 10, 1, 2, 4);
INSERT INTO ws_channel_members (channel_id, user_id) VALUES (3, 5), (3, 6), (3, 7), (8, 5);
INSERT INTO ws_messages (id, channel_id) VALUES (5, 3), (11, 3), (12, 3), (13, 3), (14, 3), (15, 3), (16, 3), (17, 3), (18, 3), (19, 3), (20, 8), (21, 8);
INSERT INTO ws_approvals (id, channel_id, message_id, closed_at) VALUES (1, 3, 5, 0), (2, 3, 11, 0), (3, 3, 12, 0), (4, 3, 13, 7), (9, 8, 20, 0);
INSERT INTO ws_polls (id, channel_id, message_id, agent_question, closed_at, closes_at) VALUES (1, 3, 14, 0, 0, 0), (2, 3, 15, 0, 0, 2), (3, 3, 16, 0, 7, 0), (4, 3, 17, 1, 0, 0), (9, 8, 21, 0, 0, 0);
UPDATE ws_polls SET anonymous = 1 WHERE id IN (1, 3, 4);
INSERT INTO ws_ack_requests (message_id, requested_by) VALUES (18, 5), (19, 5);
INSERT INTO ws_acks VALUES (18, 6), (19, 6), (19, 7);
INSERT INTO ws_inbox (user_id, channel_id, message_id, kind) VALUES (6, 3, 17, 'question_asked'), (7, 3, 11, 'mention'), (6, 8, 21, 'question_asked');");
$source = substr((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/eras.php'), 5);
eval(str_replace(array('mysqli_affected_rows(db::$con)', 'mysqli_insert_id(db::$con)'), array('affected()', 'inserted()'), $source));
$viewer = array('id' => 6, 'role' => 1, 'member' => true);
$channel = array('id' => 3, 'kind' => 'public', 'name' => 'Launch');

PHP;

	$result = pg_test_php_run('require ' . var_export(__DIR__ . '/helpers/sqlite.php', true) . ";\n" . $world . $scenario);

	if (is_array($result) && isset($result['error'])) {
		pg_assert_same('', $result['error'], 'the scenario ran');
	}

	return $result;
}

function test_workspace_channel_clear_closes_the_open_requests()
{
	$run = workspace_channel_clear_closes_test_run(<<<'PHP'
$done = ws_channel_clear($viewer, $channel);
echo json_encode(array(
	'ok' => $done['ok'], 'closes' => $done['closes'] ?? null, 'settled' => $settled,
	'approvals' => db_values('SELECT id FROM ws_approvals WHERE closed_at = 0'),
	'polls' => db_items('SELECT id, closed_at > 0 AS closed, closed_by, withdrawn_at > 0 AS withdrawn, withdrawn_by, result_message_id FROM ws_polls ORDER BY id'),
	'touched' => db_values('SELECT id FROM ws_messages WHERE touched_at > 0 ORDER BY id'),
	'unread' => db_items("SELECT user_id, channel_id, kind FROM ws_inbox WHERE read_at = 0 ORDER BY id"),
	'bell' => $bell, 'anonymised' => $anonymised, 'lines' => count($lines)));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(true, $run['ok']);
	pg_assert_same(array(array(1, 'withdrawn', 4, 19), array(2, 'withdrawn', 6, 19), array(3, 'withdrawn', 6, 19)), $run['settled'],
		'each open request once, after the floor moved: an old one in the name of who cleared it then, the others in the name of who clears now');
	pg_assert_same(array(9), array_map('intval', $run['approvals']), 'another channel keeps its own');

	$polls = array();

	foreach ($run['polls'] as $poll) {
		$polls[(int) $poll['id']] = array_map('intval', array_slice(array_values($poll), 1));
	}

	pg_assert_same(array(1, 6, 0, 0, 0), $polls[1], 'an open poll is closed without a result line');
	pg_assert_same(array(1, 6, 0, 0, 0), $polls[2], 'so is one past its closing time');
	pg_assert_same(array(1, 0, 0, 0, 0), $polls[3], 'a closed one stays as it was');
	pg_assert_same(array(0, 0, 1, 6, 0), $polls[4], 'an agent question is taken back: closed would read as answered');
	pg_assert_same(array(0, 0, 0, 0, 0), $polls[9], 'another channel keeps its own');
	pg_assert_same(array(14, 15, 17), array_map('intval', $run['touched']), 'open screens draw the polls again');
	pg_assert_same(array(array(7, 3, 'mention'), array(6, 8, 'question_asked')), array_map(function ($row) {
		return array((int) $row['user_id'], (int) $row['channel_id'], $row['kind']);
	}, $run['unread']), 'the question asks nobody any more; a mention stays');
	pg_assert_same(array(6), $run['bell']);
	pg_assert_same(array(1), $run['anonymised'], 'an anonymous poll lets its voters go with the closing; never an agent question');
	pg_assert_same(1, $run['lines'], 'no line for a poll');
	pg_assert_same(7, $run['closes'], 'three approvals, two polls, a question and a receipt');
}

function test_workspace_channel_clear_says_what_it_closes_first()
{
	$run = workspace_channel_clear_closes_test_run(<<<'PHP'
$before = ws_channel_clear_open(3);
$said = ws_channel_clear_closes_text($before);
ws_channel_clear($viewer, $channel);
ws_message_system(3, 'x');
echo json_encode(array('before' => $before, 'said' => $said, 'after' => ws_channel_clear_open(3), 'none' => ws_channel_clear_closes_text(ws_channel_clear_open(3)),
	'one' => ws_channel_clear_closes_text(array('approvals' => 1, 'polls' => 0, 'questions' => 0, 'receipts' => 0)),
	'other' => ws_channel_clear_open(8)));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('approvals' => 3, 'polls' => 2, 'questions' => 1, 'receipts' => 1), $run['before'], 'a receipt everybody gave asks nobody');
	pg_assert_same('This also closes 7 open requests: 3 approval requests, 2 polls, 1 question from an agent, 1 read receipt.', $run['said']);
	pg_assert_same('This also closes 1 open request: 1 approval request.', $run['one']);
	pg_assert_same(array('approvals' => 0, 'polls' => 0, 'questions' => 0, 'receipts' => 0), $run['after']);
	pg_assert_same('', $run['none'], 'nothing open, nothing said');
	pg_assert_same(array('approvals' => 1, 'polls' => 1, 'questions' => 0, 'receipts' => 0), $run['other']);
}

// A channel of many messages is cleared with the queries of a small one.
function test_workspace_channel_clear_reads_the_span_not_each_message()
{
	$scenario = <<<'PHP'
if ($many) { $pdo->exec("WITH RECURSIVE n(i) AS (SELECT 100 UNION ALL SELECT i + 1 FROM n WHERE i < 20000) INSERT INTO ws_messages (id, channel_id) SELECT i, 3 FROM n"); }
$queries = 0;
$done = ws_channel_clear($viewer, $channel);
echo json_encode(array($done['ok'], (int) $done['era']['count'] > 1000, $queries));
PHP;
	$small = workspace_channel_clear_closes_test_run('$many = false;' . $scenario);
	$large = workspace_channel_clear_closes_test_run('$many = true;' . $scenario);

	if ($small !== null) {
		pg_assert_same(array(true, false), array_slice($small, 0, 2));
		pg_assert_same(array(true, true, $small[2]), $large);
	}
}

// What an earlier clear left open is closed when the channel is read and by
// the scheduled run, a few at a time; a request of the conversation of now
// is left alone.
function test_workspace_channel_clear_leftovers_are_closed_later()
{
	$run = workspace_channel_clear_closes_test_run(<<<'PHP'
$due = ws_cleared_approvals_due();
$first = ws_cleared_approvals_close(8, 10);
$second = ws_cleared_approvals_close(0, 20);
echo json_encode(array($due, $first, $second, $settled, ws_cleared_approvals_due()));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, 0, 1, array(array(1, 'withdrawn', 4, 10)), false), $run);

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/approvals.php');
	pg_assert_same(3, preg_match_all('/ws_cleared_approvals_(close|due)\(/', $source), 'the channel\'s reading, the scheduled run and its due check');
}

// The panel says it before Clear is pressed, from a fresh read; the API's
// dry run and answer carry the number.
function test_workspace_channel_clear_count_reaches_the_reader()
{
	pg_assert_contains("\$brief['clear_closes'] = ", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/channels.php'));

	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$start = strpos($script, 'clearConversation: function');
	$clear = substr($script, $start, strpos($script, 'showEras: function', $start) - $start);
	pg_assert_true(strpos($clear, "api('ws_channel_get'") < strpos($clear, "ask(t('era_clear_confirm')"), 'read before the question');
	pg_assert_contains('clear_closes', $clear);

	$api = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_channel_access.php');
	pg_assert_contains("'closes'     => 'integer'", $api);
	pg_assert_contains('ws_channel_clear_open(', $api);
}
