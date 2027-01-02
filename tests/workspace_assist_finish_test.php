<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests an outside assistant's answer to a flow's job
 * (includes/workspace/assist_finish.php): what it brought is written with the
 * close of its request or not at all, and its finish, cut at any of its
 * writes, is run again to the same end, with no change written twice.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_finish.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/job_looks.php');

/**
 * Runs a script in a world of one job (1) with one open request (1) of an
 * outside assistant, over a database in memory. $answer($changes) answers it
 * with changes of tasks 1 and 2, $again() is the general job's turn, $seen()
 * what stands, and $cut = n ends the process at the n-th write from then on.
 *
 * @param string $script fills $out
 * @return array|null null where it cannot run
 */
function workspace_assist_finish_test_run($script)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); define("WS_ASSIST_FINISH_TRIES", 3); define("WS_ASSIST_ANSWER_MAX", 4000); define("WS_ASSIST_LOG_LINES", 500); define("WS_ASSIST_LOG_BYTES", 500000);
		require $pg_dir . "/../tests/helpers/sqlite.php"; require $pg_dir . "/../tests/helpers/function_text.php";' . <<<'PHP'

ini_set('error_log', '/dev/null');
$pdo = null; $cut = 0; $rows = 0; $writes = 0; $throws = false; $fails = ''; $mode = 'single'; $out = array();
class db { public static $con = null; }
class Cut extends Exception {}

function e($text) { return str_replace("'", "''", (string) $text); }
function db_q($sql, $values = array()) {
	global $pdo, $cut, $rows, $writes, $fails;

	$word = strtoupper((string) strtok(trim($sql), " \n"));

	if (($fails !== '') && (strpos($sql, $fails) !== false)) { throw new RuntimeException('down'); }

	if ($word !== 'SELECT') {
		$writes++;

		if (($cut > 0) && ($writes === $cut)) { throw new Cut('the process ended'); }
	}

	if ($word === 'START') { $pdo->beginTransaction(); return true; }
	if ($word === 'COMMIT') { $pdo->commit(); return true; }
	if ($word === 'ROLLBACK') { if ($pdo->inTransaction()) { $pdo->rollBack(); } return true; }

	$sql = preg_replace(array('/CONCAT\((COALESCE\(log, \'\'\)), (\?)\)/', '/\bIF\(/'), array('($1 || $2)', 'IIF('), $sql);
	$done = $pdo->prepare($sql);

	foreach (array_values($values) as $i => $value) { $done->bindValue($i + 1, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR); }

	$done->execute();
	$rows = $done->rowCount();

	return $done;
}
function db($sql) { return db_q($sql); }
function db_items($sql) { return db($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? array(); }
function db_value($sql) { return db($sql)->fetchColumn(); }
function db_values($sql) { return db($sql)->fetchAll(PDO::FETCH_COLUMN); }
function pg_error_throws($set = null) { if ($set !== null) { $GLOBALS['throws'] = $set; } return $GLOBALS['throws']; }
function pg_user_id_is_keeper() { return false; }
function ws_answer_lock($id, $wait) { return !$GLOBALS['busy']; }
function ws_answer_unlock($id) {}
function ws_message_touch() {}
function ws_assist_job($id) { return db_item('SELECT * FROM ws_assist_jobs WHERE id = ' . (int) $id) ?: null; }
function ws_assist_job_settings() { return array('second' => array('assistant' => ''), 'deciders' => array('kind' => 'all')); }
function ws_ai_viewer($id) { return array('id' => $id); }
function ws_assist_item_type($type) { return $type; }
function ws_assist_record_ref() { return array('label' => 'x'); }
function ws_assist_item($job, $type, $id, $label, $status) {
	db("UPDATE ws_assist_items SET status = '" . $status . "' WHERE record_id = " . (int) $id);
	return (int) $id;
}
function ws_assist_second_item($job, $change) { return (int) $change['record_id']; }
function ws_assist_second_is() { return false; }
function ws_assist_second_answered() { return false; }
function ws_assist_second_did_job() { return false; }
function ws_assist_followup_answered() { return false; }
function ws_assist_replace_older() {}
function ws_assist_request_tokens() {}
function ws_assist_words_kept() {}
function ws_assist_card_touch() {}
function ws_assist_design_go_on() {}
function ws_changes_stored() {}
function ws_keeper_digest_answered() {}
function ws_assist_pn_held_why() { return ''; }
function ws_keeper_job_stop() { return ''; }
function ws_keeper_check_stop() { return ''; }
function ws_agent_undo_ready() { return true; }
function ws_change_deletes_upload() { return false; }
function ws_change_takes_canvas() { return false; }
function ws_assist_change_fields() { return array(); }
function ws_assist_gate($job, $type, $action, $id) { return ((int) $id === (int) ($GLOBALS['held'] ?? 0)) ? 'propose' : 'apply'; }
function ws_assist_applying() {}
function ws_assist_job_changed($change) { ws_assist_log(1, 'decided', array('change' => 'c' . $change['id'], 'status' => 'applied')); }
function ws_assist_two_sentences($text) { return $text; }
function ws_assist_request_item($row) { return db_item('SELECT * FROM ws_assist_items WHERE request_id = ' . (int) $row['id']) ?: null; }
function ws_assist_item_done($item, $status) { db("UPDATE ws_assist_items SET status = '" . $status . "' WHERE id = " . (int) $item['id'] . " AND status = 'running'"); }
// A list's next record: its request and the item's place in one transaction.
function ws_assist_job_advance($id) {
	$GLOBALS['advanced']++;
	$next = (int) db_value("SELECT id FROM ws_assist_items WHERE request_id = 0 ORDER BY id LIMIT 1");
	if ($next) {
		db('START TRANSACTION');
		db("INSERT INTO ws_ai_requests (assist_job_id, message_id, status, answered_at) VALUES (1, 0, 'queued', 0)");
		db("UPDATE ws_assist_items SET status = 'running', request_id = (SELECT MAX(id) FROM ws_ai_requests) WHERE id = " . $next);
		db('COMMIT');
	}
}
function ws_change_apply($actor, $id) {
	db("UPDATE ws_ai_changes SET status = 'applying' WHERE id = " . (int) $id . " AND status = 'pending'");
	if ($GLOBALS['rows'] !== 1) { return array('ok' => false, 'error' => 'taken'); }
	db('UPDATE things SET written = written + 1 WHERE id = (SELECT record_id FROM ws_ai_changes WHERE id = ' . (int) $id . ')');
	db("UPDATE ws_ai_changes SET status = 'applied' WHERE id = " . (int) $id);
	ws_assist_job_changed(array('id' => $id, 'assist_job_id' => 1));
	return array('ok' => true, 'error' => '');
}
function ws_assist_job_settle($id) {
	$open = (int) db_value("SELECT COUNT(*) FROM ws_ai_changes WHERE status IN ('pending', 'applying')");
	db("UPDATE ws_assist_jobs SET status = '" . ($open ? 'waiting' : 'done') . "' WHERE id = 1 AND status = 'running'");
	if ($GLOBALS['rows'] === 1) { $open ? ws_assist_job_waits(array()) : ws_assist_job_ended(array()); }
}
function ws_assist_job_waits() {}
// The next step of the run has one row, whoever asks for it.
function ws_assist_job_ended() { db('INSERT OR IGNORE INTO steps (id) VALUES (2)'); return true; }
function ws_assist_tools_api_check() { return array('ok' => true, 'rows' => array()); }
function ws_assist_tools_api_keep() {
	foreach ($GLOBALS['brings'] as $task) { db("INSERT INTO ws_ai_changes (assist_job_id, request_id, status, record_type, record_id, action) VALUES (1, 1, 'pending', 'task', " . $task . ", 'update')"); }
}

$busy = false; $advanced = 0; $brings = array();
$code = '';
foreach (array('assist_finish' => null, 'assist_claude' => array('ws_assist_claude_answer'),
	'job_looks' => array('ws_assist_finishes_where'), 'assist_jobs' => array('ws_assist_log', 'ws_assist_log_lines', 'ws_assist_log_line', 'ws_assist_answered', 'ws_assist_answer_summary', 'ws_assist_finishing', 'ws_assist_cut_ids', 'ws_assist_cut_once', 'ws_assist_apply_at_once')) as $file => $names) {
	foreach (pg_test_functions_of_file('includes/workspace/' . $file . '.php') as $name => $text) {
		if ((($names === null) || in_array($name, $names, true)) && !function_exists($name)) { $code .= "\n" . $text; }
	}
}
eval(str_replace(array('mysqli_affected_rows(db::$con)', '@mysqli_query(db::$con, "ROLLBACK")'), array('$GLOBALS["rows"]', 'db("ROLLBACK")'), preg_replace('/^\s*require_once\(.*$/m', '', $code)));

$begin = function () {
	global $pdo, $cut, $writes, $mode, $advanced, $fails, $busy;
	$pdo = pg_test_sqlite(); $cut = $writes = $advanced = 0; $fails = ''; $busy = false;
	$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY, status TEXT, mode TEXT, config TEXT, actor_id INT, message_id INT, summary TEXT, log TEXT, updated_at INT);
		CREATE TABLE ws_ai_requests (id INTEGER PRIMARY KEY, assist_job_id INT, message_id INT, status TEXT, reply_message_id INT, answered_at INT, claimed_at INT, error TEXT, ai_state TEXT);
		CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, assist_job_id INT, request_id INT, status TEXT, chain_id INT DEFAULT 0, record_type TEXT, record_id INT, action TEXT, decided_by INT, decided_at INT);
		CREATE TABLE ws_assist_items (id INTEGER PRIMARY KEY, job_id INT, record_id INT, status TEXT, request_id INT);
		CREATE TABLE things (id INTEGER PRIMARY KEY, written INT); CREATE TABLE steps (id INTEGER PRIMARY KEY);
		INSERT INTO ws_assist_jobs VALUES (1, 'running', '" . $mode . "', '{}', 5, 40, '', '', 0);
		INSERT INTO ws_ai_requests VALUES (1, 1, 0, 'running', 0, 0, 0, '', '{\"proposals\":{\"kept\":1}}');
		INSERT INTO ws_assist_items VALUES (1, 1, 1, 'running', 1), (2, 1, 2, 'queued', 0), (3, 1, 3, 'queued', 0);
		INSERT INTO things VALUES (1, 0), (2, 0);");
};
// A process that ends leaves no finish running and its transaction undone.
$end = function () { global $pdo, $cut; $cut = 0; ws_assist_finishing(false); if ($pdo->inTransaction()) { $pdo->rollBack(); } };
$answer = function ($changes, $logged = true) use ($end) {
	$GLOBALS['brings'] = $changes;
	try { return ws_assist_claude_answer(db_item('SELECT * FROM ws_ai_requests WHERE id = 1'), 'Its words.', $logged); } catch (Cut $gone) { $end(); return null; }
};
$again = function () use ($end) { try { ws_assist_finishes_run(); } catch (Cut $gone) { $end(); } };
$seen = function () {
	$lines = array_map(function ($line) { return $line['kind'] . ' ' . ($line['values']['change'] ?? '') . (isset($line['values']['why']) ? ' ' . $line['values']['why'] : ''); }, ws_assist_log_lines((string) db_value('SELECT log FROM ws_assist_jobs')));
	return array('request' => db_value('SELECT status FROM ws_ai_requests WHERE id = 1'), 'state' => db_value('SELECT ai_state FROM ws_ai_requests WHERE id = 1'), 'job' => db_value('SELECT status FROM ws_assist_jobs'), 'summary' => db_value('SELECT summary FROM ws_assist_jobs'),
		'changes' => db_values('SELECT status FROM ws_ai_changes ORDER BY id'), 'written' => array_map('intval', db_values('SELECT written FROM things ORDER BY id')), 'items' => db_values('SELECT status FROM ws_assist_items ORDER BY id'),
		'log' => $lines, 'steps' => (int) db_value('SELECT COUNT(*) FROM steps'), 'requests' => (int) db_value('SELECT COUNT(*) FROM ws_ai_requests'));
};
PHP
	. "\n" . $script . "\n" . 'echo json_encode($out);');
}

function test_workspace_assist_finish_mark_is_kept_beside_the_state()
{
	$mark = array('logged' => 12, 'tries' => 1, 'text' => 'Şu "söz"', 'at' => -4, 'cut' => array(7));
	$state = ws_assist_finish_state('{"proposals":{"a":1}}', $mark);
	$row = array('status' => 'answered', 'assist_job_id' => 3, 'ai_state' => $state);

	pg_assert_same($mark, ws_assist_finish_of($row));
	pg_assert_same('{"proposals":{"a":1}}', ws_assist_finish_state($state, null), 'the rest of the state stays');
	pg_assert_same(null, ws_assist_finish_state(ws_assist_finish_state(null, $mark), null), 'nothing is left of it');
	pg_assert_same(null, ws_assist_finish_of(array('status' => 'running') + $row), 'an open request has no finish left');
	pg_assert_same(null, ws_assist_finish_of(array('assist_job_id' => 0) + $row));
	pg_assert_same(null, ws_assist_finish_of(array('ai_state' => null) + $row));
	pg_assert_contains('"assist_finish":', $state, 'as ws_assist_finishes_where() looks for it');
	pg_assert_contains('%"assist_finish":%', ws_assist_finishes_where(1000000));
	pg_assert_contains("answered_at > '740800'", ws_assist_finishes_where(1000000), 'three days back');
}

function test_workspace_assist_finish_knows_its_lines_and_what_was_cut()
{
	$lines = array(array('t' => 50, 'kind' => 'decided', 'values' => array('change' => 'c1', 'status' => 'applied')), array('t' => 90, 'kind' => 'not_applied', 'values' => array('change' => 4, 'why' => 'cut')));

	pg_assert_true(ws_assist_finish_has($lines, array('kind' => 'decided', 'values' => array('status' => 'applied', 'change' => 'c1')), 50));
	pg_assert_false(ws_assist_finish_has($lines, array('kind' => 'decided', 'values' => array('change' => 'c1', 'status' => 'applied')), 51), 'one before the answer is another\'s');
	pg_assert_false(ws_assist_finish_has($lines, array('kind' => 'decided', 'values' => array('change' => 'c2', 'status' => 'applied')), 50));

	$job = array('log' => implode('', array_map('ws_assist_log_line', $lines)));
	pg_assert_true(ws_assist_cut_once($job, 4));
	pg_assert_false(ws_assist_cut_once($job, 1));
	pg_assert_false(ws_assist_cut_once($job, -4), 'a page design has a number of its own');
	pg_assert_false(ws_assist_cut_once(array('log' => null), 4));
}

// Nothing of an answer stands while its request is open, and the answer sent
// again is the first one.
function test_workspace_assist_finish_the_write_is_whole_or_not_at_all()
{
	$out = workspace_assist_finish_test_run('
		foreach (array("INSERT INTO ws_ai_changes", "SET summary", "assist_finish", "COMMIT") as $at) {
			$begin(); $fails = $at; $done = $answer(array(1, 2)); $fails = "";
			$left = $seen(); $out["cut"][] = array($done, $left["request"], $left["job"], $left["summary"], $left["changes"], $left["state"], $throws);
			$out["sent again"][] = array($answer(array(1, 2)), $seen()["written"], $seen()["job"]);
		}
		$begin(); db("UPDATE ws_ai_requests SET status = \'canceled\'"); $out["closed"] = array($answer(array(1)), $seen()["changes"], $seen()["state"]);
		$begin(); $busy = true; $out["busy"] = array($answer(array(1)), $seen()["request"]);');

	if ($out === null) {
		return;
	}

	$kept = '{"proposals":{"kept":1}}';
	pg_assert_same(array_fill(0, 4, array(false, 'running', 'running', '', array(), $kept, false)), $out['cut'] ?? $out);
	pg_assert_same(array_fill(0, 4, array(true, array(1, 1), 'done')), $out['sent again']);
	pg_assert_same(array(false, array(), $kept), $out['closed'], 'another call closed it');
	pg_assert_same(array(false, 'running'), $out['busy']);
}

function test_workspace_assist_finish_cut_at_any_write_ends_as_an_uncut_one()
{
	$out = workspace_assist_finish_test_run('
		$begin(); $answer(array(1, 2)); $out["uncut"] = $seen(); $all = $writes;
		$again(); $out["no more"] = ($seen() === $out["uncut"]);
		$out["bad"] = array(); $out["cuts"] = 0; $out["waits"] = 0;
		for ($n = 1; $n <= $all; $n++) {
			foreach (array(0, 1, 4) as $twice) {
				$begin(); $cut = $n; $answer(array(1, 2));
				if ($seen()["request"] === "running") { $answer(array(1, 2)); }
				if ($twice) { $writes = 0; $cut = $twice; $again(); $cut = 0; }
				$half = count(array_keys($seen()["changes"], "applying"));
				$again(); $end = $seen(); $was = $end; $again(); $out["cuts"]++;
				if ($seen() !== $was) { $out["bad"][] = array($n, $twice, "moved once more"); }
				if (max($end["written"]) > 1) { $out["bad"][] = array($n, $twice, "written twice", $end); }
				if (count($end["log"]) !== count(array_unique($end["log"]))) { $out["bad"][] = array($n, $twice, "said twice", $end["log"]); }
				if (in_array("pending", $end["changes"], true)) {
					$out["waits"]++;
					if (!array_filter($end["log"], function ($line) { return strpos($line, "not_applied") === 0 && substr($line, -4) === " cut"; }) || ($end["job"] !== "waiting") || $end["steps"]) { $out["bad"][] = array($n, $twice, "waits unsaid", $end); }
				} elseif ($end != $out["uncut"]) { $out["bad"][] = array($n, $twice, "another end", $end); }
				if ($half && !in_array("pending", $end["changes"], true)) { $out["bad"][] = array($n, $twice, "applied again", $end); }
			}
		}');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('applied', 'applied'), $out['uncut']['changes'] ?? $out);
	pg_assert_same(array('done', 1, '{"proposals":{"kept":1}}'), array($out['uncut']['job'], $out['uncut']['steps'], $out['uncut']['state']));
	pg_assert_same(true, $out['no more'], 'a finish that is through is not run again');
	pg_assert_same(array(), $out['bad']);
	pg_assert_true($out['cuts'] > 30, 'each write was cut');
	pg_assert_true($out['waits'] > 0, 'and some in the middle of a change');
}

// The record's item is done and the next has its request: not a second one.
function test_workspace_assist_finish_moves_a_list_once()
{
	$out = workspace_assist_finish_test_run('$mode = "list";
		$begin(); $answer(array(1)); $out["uncut"] = $seen(); $all = $writes; $out["bad"] = array();
		for ($n = 1; $n <= $all; $n++) {
			$begin(); $cut = $n; $answer(array(1)); if ($seen()["request"] === "running") { $answer(array(1)); }
			$again(); $again(); $end = $seen();
			if (($end["requests"] !== 2) || ($end["items"][2] !== "queued") || ($end["items"][1] !== "running")) { $out["bad"][] = array($n, $end); }
		}');

	if ($out === null) {
		return;
	}

	pg_assert_same(2, $out['uncut']['requests'] ?? $out);
	pg_assert_same(array(), $out['bad']);
}

function test_workspace_assist_finish_is_left_to_its_process_and_given_up_in_the_end()
{
	$out = workspace_assist_finish_test_run('
		$begin(); $cut = 8; $answer(array(1, 2)); $was = $seen(); $busy = true; $again(); $out["held"] = ($seen() === $was);
		$busy = false; for ($i = 0; $i < 3; $i++) { $writes = 0; $cut = 2; $again(); $cut = 0; }
		$out["tries"] = json_decode($seen()["state"], true)["assist_finish"]["tries"] ?? null;
		$again(); $out["left"] = $seen();');

	if ($out === null) {
		return;
	}

	pg_assert_same(true, $out['held'] ?? $out, 'its process is still at work');
	pg_assert_same(3, $out['tries']);
	pg_assert_same('{"proposals":{"kept":1}}', $out['left']['state']);
	pg_assert_true($out['left']['job'] !== 'running', 'the job goes on from what stands');
}

// Both roads to it: the general job, and the same answer sent again.
function test_workspace_assist_finish_is_run_from_both_roads()
{
	pg_assert_contains('ws_assist_finishes_run()', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/agent_wait.php') . file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/job_looks.php'));
	$closed = pg_test_function_text('includes/workspace/assist_finish.php', 'ws_assist_answer_closed');
	pg_assert_true(strpos($closed, 'ws_assist_finish(') < strpos($closed, "'reply_message_id' => \$card"));
	pg_assert_contains('api_dry_run_requested()', $closed, 'a dry run writes nothing');
}

// An MCP agent's changes come with its answer, by what the caller gives: they
// are logged and get their items, and the gate says which of them are applied.
function test_workspace_assist_finish_takes_in_what_the_caller_stores()
{
	$out = workspace_assist_finish_test_run('
		$answer_with = function () { return ws_assist_claude_answer(db_item("SELECT * FROM ws_ai_requests WHERE id = 1"), "Its words.", true, function () { $GLOBALS["brings"] = array(1, 2); ws_assist_tools_api_keep(); }); };
		$begin(); $held = 2; $out["done"] = $answer_with(); $out["seen"] = $seen(); $held = 0;
		$begin(); $fails = "assist_finish"; $out["down"] = array($answer_with(), $seen()["changes"], $seen()["request"]);');

	if ($out === null) {
		return;
	}

	pg_assert_same(true, $out['done'] ?? $out);
	pg_assert_same(array('applied', 'pending'), $out['seen']['changes']);
	pg_assert_same(array(1, 0), $out['seen']['written']);
	pg_assert_same(array('proposed 1', 'proposed 2'), array_values(preg_grep('/^proposed/', $out['seen']['log'])));
	pg_assert_same('waiting', $out['seen']['job']);
	pg_assert_same(array(false, array(), 'running'), $out['down'], 'nothing of it is left with an open request');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_agents.php');
	$send = pg_test_function_source('ws_assist_mcp_run');
	pg_assert_contains("\$split['text']), true, \$store)", $send);
	pg_assert_false(strpos(pg_test_function_source('ws_assist_mcp_store'), 'ws_changes_store('), 'nothing is written before the request is closed');
}
