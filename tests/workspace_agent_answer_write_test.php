<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests an assistant's answer written with the close of its request
 * (includes/workspace/answer_write.php): the statements of the transaction in
 * their order, what is undone when a step fails, the mark an answer leaves
 * until the agents it names are woken, and who is not woken again. The
 * database is a list of the statements asked.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/answer_write.php');

// Runs ws_answer_write() in a process of its own, in a namespace where the
// database calls are the script's: $S::$asked lists what was asked.
function workspace_agent_answer_write_test_run($case)
{
	$calls = 'namespace Answer;
		class db { public static $con = null; }
		class S { public static $asked = array(); public static $rows = 1; public static $fails = ""; public static $throws = false; }
		function pg_error_throws($set = null) { if ($set !== null) { S::$throws = $set; } return S::$throws; }
		function error_log($line) {}
		function lang($text) { return $text; }
		function e($text) { return $text; }
		function db($sql) {
			$word = preg_match("/^(START|COMMIT|ROLLBACK)/", $sql, $m) ? $m[1] : (preg_match("/status = .answered./", $sql) ? "close" : (strpos($sql, "INSERT") === 0 ? "message" : "reply " . $sql));
			if ((S::$fails !== "") && (strpos($word, S::$fails) === 0)) { throw new \Exception("down"); }
			S::$asked[] = $word;
			return true;
		}
		function db_value($sql) { return "{\"wake\":{\"kind\":\"at\"},\"progress\":\"reading\",\"progress_at\":5}"; }
		function mysqli_query($con, $sql) { S::$asked[] = $sql; return true; }
		function mysqli_affected_rows($con) { return S::$rows; }
		function mysqli_insert_id($con) { return 41; }';
	$run = 'namespace Answer;
		' . $case . '
		foreach (S::$asked as $i => $word) { S::$asked[$i] = preg_replace("/\s+/", " ", $word); }
		echo json_encode(array("done" => $done, "asked" => S::$asked, "throws" => S::$throws));';

	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);
		require ' . var_export(__DIR__ . '/helpers/function_text.php', true) . ';
		eval(' . var_export($calls, true) . ');
		pg_test_functions_define(array("includes/workspace/answer_write.php" => array("ws_answer_write"), "includes/workspace/agent_shown.php" => array("ws_agent_progress_state")), "Answer");
		eval(' . var_export($run, true) . ');');
}

function test_workspace_agent_answer_write_closes_with_the_message()
{
	$got = workspace_agent_answer_write_test_run('$done = ws_answer_write("INSERT m", array("request_id" => 7, "wake_by" => 74,
		"before" => function () { S::$asked[] = "before"; return ""; }, "after" => function ($id) { S::$asked[] = "after " . $id; }));');

	if ($got === null) {
		return;
	}

	pg_assert_same(array('ok' => true, 'message_id' => 41, 'code' => '', 'error' => ''), $got['done'] ?? $got);
	pg_assert_same(array('START', 'close', 'before', 'message',
		"reply UPDATE ws_ai_requests SET reply_message_id = '41', ai_state = '{\"wake\":{\"kind\":\"at\"},\"answer_wake\":{\"by\":74,\"tries\":0}}' WHERE id = '7'",
		'after 41', 'COMMIT'), $got['asked'], 'the progress note goes, the rest of the state stays, the mark stands with the message');
	pg_assert_same(false, $got['throws'], 'failed queries are shown again as before');
}

function test_workspace_agent_answer_write_undoes_all_of_it()
{
	$got = workspace_agent_answer_write_test_run('
		$closes = array("request_id" => 7, "after" => function ($id) { S::$asked[] = "after"; });
		$done = array();
		foreach (array("closed" => array(0, ""), "refused" => array(1, ""), "message" => array(1, "message"), "reply" => array(1, "reply"), "COMMIT" => array(1, "COMMIT")) as $name => $case) {
			S::$asked = array();
			list(S::$rows, S::$fails) = $case;
			$answer = ws_answer_write("INSERT m", $closes + (($name === "refused") ? array("before" => function () { return "no"; }) : array()));
			$done[$name] = array($answer["ok"], $answer["message_id"], $answer["code"], S::$asked);
		}');

	if ($got === null) {
		return;
	}

	$done = $got['done'] ?? $got;
	pg_assert_same(array(false, 0, 'closed', array('START', 'close', 'ROLLBACK')), $done['closed'] ?? $done, 'another call closed it: no message');
	pg_assert_same(array(false, 0, 'refused', array('START', 'close', 'ROLLBACK')), $done['refused'] ?? null);
	pg_assert_same(array(false, 0, 'failed', array('START', 'close', 'ROLLBACK')), $done['message'] ?? null, 'the message could not be written: the request is open again');
	pg_assert_same(array(false, 0, 'failed', array('START', 'close', 'message', 'ROLLBACK')), $done['reply'] ?? null);
	pg_assert_same('failed', $done['COMMIT'][2] ?? null);
	pg_assert_same(false, $got['throws'] ?? null);
}

function test_workspace_agent_answer_close_sql_only_an_open_request()
{
	$sql = ws_answer_close_sql('7 OR 1', 100);

	pg_assert_contains("status = 'answered', reply_message_id = 0", $sql);
	pg_assert_contains("answered_at = '100'", $sql);
	pg_assert_contains("WHERE id = '7' AND status IN ('queued', 'sent', 'running')", $sql);
}

function test_workspace_agent_answer_wake_mark()
{
	$marked = ws_answer_wake_state('{"wake":{"kind":"at"}}', array('by' => 74, 'tries' => 1));
	$row = array('status' => 'answered', 'reply_message_id' => 41, 'ai_state' => $marked);

	pg_assert_same('{"wake":{"kind":"at"},"answer_wake":{"by":74,"tries":1}}', $marked, 'beside what the state holds');
	pg_assert_same(array('by' => 74, 'tries' => 1), ws_answer_wake_of($row));
	pg_assert_same('{"wake":{"kind":"at"}}', ws_answer_wake_state($marked, null));
	pg_assert_same(null, ws_answer_wake_state(ws_answer_wake_state(null, array('by' => 1, 'tries' => 0)), null), 'nothing is left of it');
	pg_assert_same(null, ws_answer_wake_of(array('status' => 'running') + $row), 'an open request has no wake left');
	pg_assert_same(null, ws_answer_wake_of(array('reply_message_id' => 0) + $row));
	pg_assert_same(null, ws_answer_wake_of(array('ai_state' => null) + $row));
	pg_assert_contains('"answer_wake":', $marked, 'as ws_answer_wakes_where() looks for it');
	pg_assert_contains('%"answer_wake":%', ws_answer_wakes_where(1000000));
	pg_assert_contains("created_at > '740800'", ws_answer_wakes_where(1000000), 'three days back');
}

function test_workspace_agent_answer_wake_had()
{
	$row = function ($agent, $message_id, $note = null) {
		return array('agent' => $agent, 'message_id' => $message_id, 'task_id' => 0, 'note_text' => $note);
	};

	pg_assert_same(array('agent:2', 'agent:3', 'model:4', 'agent:5'), ws_answer_wake_had(array(
		$row('agent:2', 41),
		$row('await:3', 41, 'waits'),
		$row('mwait:4', 41, 'waits'),
		$row('agent:5', 44, '{"waited":[{"m":41},{"m":44}]}'),
		$row('agent:6', 44),
		$row('agent:2', 41),
	), 41), 'woken, waiting at the brake, or handed over with a later message');
}

// The general job and the same answer sent again both finish it; a process
// still at work is left alone.
function test_workspace_agent_answer_wake_is_finished()
{
	$finish = pg_test_function_source('ws_answer_wake_finish');
	pg_assert_true(strpos($finish, 'ws_answer_lock($request_id, 0)') < strpos($finish, 'SELECT * FROM ws_ai_requests'), 'read under the lock');
	pg_assert_true(strpos($finish, "'tries' => \$mark['tries'] + 1") < strpos($finish, 'ws_answer_wake($row'), 'a try is counted before it is made');
	pg_assert_contains('ws_answer_wake_had($rows', $finish);

	$wake = pg_test_function_source('ws_answer_wake');
	pg_assert_true(strpos($wake, 'ws_agent_after_app_send(') < strpos($wake, "'✅', true"));
	pg_assert_true(strpos($wake, "'✅', true") < strpos($wake, 'ws_answer_wake_mark('), 'the mark goes last');

	pg_assert_contains('ws_answer_wake_finish(', pg_test_function_source('ws_agent_waiting_hand_over'));
	pg_assert_contains('ws_answer_wake_finish(', pg_test_function_source('ws_api_agent_answer_closed'));
	pg_assert_contains("'reply_message_id' => \$reply_id", pg_test_function_source('ws_api_agent_answer_closed'), 'sent again, the agent is told which message its answer is');
}

// The cards of Claude's answer stand in the same transaction, which a START
// TRANSACTION of a chain would commit.
function test_workspace_agent_answer_write_holds_the_cards()
{
	$cards = pg_test_function_source('ws_api_claude_cards_store');
	pg_assert_contains('ws_changes_store_rows($row, $message_id, $rows, $made, true)', $cards);
	pg_assert_true(strpos($cards, 'ws_changes_stored(') === false, 'what follows the cards waits for the commit');

	$chain = pg_test_function_source('ws_change_chain_store');
	pg_assert_contains('$within ? "SAVEPOINT ws_change_chain" : "START TRANSACTION"', $chain);
	pg_assert_contains('$within ? "ROLLBACK TO SAVEPOINT ws_change_chain" : "ROLLBACK"', $chain);
	pg_assert_contains('$within ? "RELEASE SAVEPOINT ws_change_chain" : "COMMIT"', $chain);
	pg_assert_contains('$made, $within)', pg_test_function_source('ws_changes_store_rows'));
}
