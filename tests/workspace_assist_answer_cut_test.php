<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a person's answer to a question of a flow's assistant job
 * (includes/workspace/assist_answers.php) whose process ends half way.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

/**
 * Answers the open question of a job over a database in memory and ends the
 * process at the given write (0: never; $fails: a write that fails instead).
 *
 * @param int    $cut
 * @param string $fails a part of the statement that fails
 * @return array|null the item's state, whether its request is there, ok
 */
function workspace_assist_answer_cut_test_run($cut, $fails = '')
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$own = '';

	foreach (array('ws_assist_answer', 'ws_assist_answer_write') as $name) {
		$own .= function_exists($name) ? pg_test_function_source($name) . "\n" : '';
	}

	return pg_test_php_run('$cut = ' . (int) $cut . '; $fails = ' . var_export($fails, true) . ";\n" . <<<'PHP'
ini_set('error_log', '/dev/null');
class db { public static $con = null; }
class Cut extends Error {}
$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE ws_assist_items (id INTEGER, status TEXT, answer TEXT, request_id INTEGER)");
$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER, status TEXT, updated_at INTEGER, log TEXT)");
$pdo->exec("CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, assist_job_id INTEGER)");
$pdo->exec("INSERT INTO ws_assist_items VALUES (3, 'question', '', 0)");
$pdo->exec("INSERT INTO ws_assist_jobs VALUES (1, 'waiting', 0, '')");
$writes = 0; $rows = 0; $gone = false;

function db_q($sql, $values = array()) {
	global $pdo, $cut, $writes, $rows, $fails, $gone;
	// An ended process writes nothing more.
	if ($gone) { return false; }
	if (++$writes === $cut) { $gone = true; if ($pdo->inTransaction()) { $pdo->rollBack(); } throw new Cut('the process ended'); }
	if (($fails !== '') && (strpos($sql, $fails) !== false)) {
		if (pg_error_throws()) { throw new RuntimeException('down'); }
		$rows = 0;
		return false;
	}
	if ($sql === 'START TRANSACTION') { return $pdo->beginTransaction(); }
	if ($sql === 'COMMIT') { return $pdo->commit(); }
	if ($sql === 'ROLLBACK') { return $pdo->inTransaction() ? $pdo->rollBack() : true; }
	$done = $pdo->prepare($sql);
	$done->execute(array_values($values));
	$rows = $done->rowCount();
	return true;
}
function db($sql) { return db_q($sql); }
function affected() { return $GLOBALS['rows']; }
function undo() { return db_q('ROLLBACK'); }
function pg_error_throws($set = null) { static $now = false; if ($set !== null) { $now = $set; } return $now; }
function lang($text) { return $text; }
function ws_assist_answer_check() {
	return array('ok' => true, 'job' => array('id' => 1, 'message_id' => 9), 'item' => array('id' => 3, 'record_type' => 'product', 'record_id' => 7), 'input' => array('answer' => 'B', 'leave' => false));
}
function ws_assist_log() { db("UPDATE ws_assist_jobs SET log = 'answered' WHERE id = 1"); }
function ws_assist_followup_add() {
	return db("INSERT INTO ws_ai_requests (assist_job_id) VALUES (1)") ? (int) $GLOBALS['pdo']->lastInsertId() : 0;
}
function ws_assist_card_touch() {}
function ws_assist_job_settle() {}
PHP
	. "\n" . str_replace(array('mysqli_affected_rows(db::$con)', '@mysqli_query(db::$con, "ROLLBACK")'), array('affected()', 'undo()'), $own) . "\n" . <<<'PHP'
$ok = null;
try { $ok = ws_assist_answer(array('id' => 5), 1, 3, 'B', false)['ok']; } catch (Cut $ended) {}
$item = $pdo->query('SELECT status, request_id FROM ws_assist_items')->fetch(PDO::FETCH_ASSOC);
$request = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM ws_ai_requests')->fetchColumn();
echo json_encode(array('item' => $item['status'], 'request' => $request, 'linked' => ($request > 0) && ((int) $item['request_id'] === $request), 'ok' => $ok, 'writes' => $writes));
PHP
	);
}

// The answer and the request that carries it stand together or not at all:
// an answer alone would end the job as if nothing was said.
function test_workspace_assist_answer_cut_is_whole_or_nothing()
{
	$whole = workspace_assist_answer_cut_test_run(0);

	if ($whole === null) {
		return;
	}

	pg_assert_same(array('answered', 1, true, true), array($whole['item'] ?? $whole, $whole['request'] ?? 0, $whole['linked'] ?? false, $whole['ok'] ?? null), 'not cut');

	for ($cut = 1; $cut <= (int) $whole['writes']; $cut++) {
		$seen = workspace_assist_answer_cut_test_run($cut);
		pg_assert_same(array('question', 0), array($seen['item'] ?? $seen, $seen['request'] ?? 0), 'ended at write ' . $cut . ': the question is still open');
	}
}

function test_workspace_assist_answer_cut_refused_by_the_database()
{
	$seen = workspace_assist_answer_cut_test_run(0, 'INSERT INTO ws_ai_requests');

	if ($seen !== null) {
		pg_assert_same(array('question', false), array($seen['item'] ?? $seen, $seen['ok'] ?? null), 'the person is told and answers again');
	}
}
