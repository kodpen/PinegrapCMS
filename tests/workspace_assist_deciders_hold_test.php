<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what "Apply none" of a flow box "Complete with an assistant"
 * holds and for the end of a stopped job's proposals
 * (includes/workspace/assist_deciders_hold.php): approved changes wait for the
 * job's open question and for the assistant at work, are written once and
 * without another press, a refusal closes what comes after it, and the
 * proposals of a stopped job close when their time ends.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assist_deciders_hold.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

// Runs $script in a process of its own. Job 1 of Ada (5) is asked of Bo (6)
// and Cem (7), "Everyone approves"; $pending are its proposals, $requests and
// $questions how many are open, $wrote what was written and by whom.
function workspace_assist_deciders_hold_test_run($script)
{
	$code = '';
	$functions = array('ws_assist_approvals_of', 'ws_assist_approvals_need', 'ws_assist_approval_next', 'ws_assist_decide_next', 'ws_assist_decide_count', 'ws_assist_decide_written', 'ws_assist_decide_in_hand',
		'ws_assist_decide_ready', 'ws_assist_decide_waits', 'ws_assist_decide_refused_aside', 'ws_assist_decide_release', 'ws_assist_stopped_until', 'ws_assist_stopped_close');

	foreach ($functions as $function) {
		$code .= preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR[^\n]*\n/m', '', pg_test_function_source($function)) . "\n";
	}

	return pg_test_php_run('
define("WS_ASSIST_CLOSES_DEFAULT", 24);
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function ws_step_assist_deciders_normalize($deciders) { return $deciders; }
function ws_assist_ready() { return true; }
function pg_schema_has($table, $column) { return false; }
function ws_assist_job($id) { return array("log" => "") + $GLOBALS["job"]; }
function ws_assist_job_settings($job) { return $GLOBALS["settings"]; }
function ws_assist_log_lines($log) { return $GLOBALS["log"]; }
function ws_assist_log($id, $kind, $values) { $GLOBALS["log"][] = array("kind" => $kind, "values" => $values); }
function ws_assist_decide_pending($job) { return $GLOBALS["pending"]; }
function ws_assist_deciders_settled($job) {}
function ws_message_touch($id) {}
function db_value($sql) {
	if (strpos($sql, "SELECT status FROM ws_assist_jobs") === 0) { return $GLOBALS["job"]["status"]; }
	if (strpos($sql, "FROM ws_ai_requests") !== false) { return $GLOBALS["requests"]; }
	if (strpos($sql, "FROM ws_assist_items") !== false) { return $GLOBALS["questions"]; }
	if (strpos($sql, "SELECT status FROM ws_ai_changes") === 0) { return $GLOBALS["status"]; }
	return "";
}
function db_items($sql) { $GLOBALS["asked"] = $sql; return $GLOBALS["stopped"]; }
function ws_assist_decide_set_aside($job, $ids, $by, $error) { $GLOBALS["aside"][] = array($ids, $by, $error); $GLOBALS["pending"] = array_values(array_diff($GLOBALS["pending"], $ids)); return count($ids); }
function ws_assist_decide_apply($job, $ids, $by_app, $by) { $GLOBALS["wrote"][] = array($ids, $by); ws_assist_decide_written(true); $GLOBALS["again"][] = ws_assist_decide_release(1); ws_assist_decide_written(false); if ($GLOBALS["left"]) { return array_fill_keys($ids, array("ok" => false, "error" => "Somebody has already decided about this proposal.")); } $GLOBALS["pending"] = array(); return array_fill_keys($ids, array("ok" => true, "error" => "")); }
function ws_assist_decide_close($job) { $GLOBALS["closed"][] = $job["id"]; }
function yes($by, $id) { $done = ws_assist_decide_count(array("id" => $by), ws_assist_job(1), $GLOBALS["settings"], $id, "apply"); return array($done["ok"], !empty($done["waiting"])); }
function fresh($partial = "none", $need = "all") {
	$GLOBALS["settings"] = array("deciders" => array("kind" => "chosen", "ids" => array(6, 7), "need" => $need), "partial" => $partial, "on_close" => "apply");
	$GLOBALS["job"] = array("id" => 1, "actor_id" => 5, "channel_id" => 3, "message_id" => 30, "status" => "waiting", "decide_until" => time() + 3600);
	$GLOBALS["pending"] = array(11, 12); $GLOBALS["log"] = array(); $GLOBALS["requests"] = 0; $GLOBALS["questions"] = 0; $GLOBALS["left"] = false; $GLOBALS["status"] = "pending"; $GLOBALS["stopped"] = array();
	foreach (array("wrote", "again", "aside", "closed") as $key) { $GLOBALS[$key] = array(); }
}
fresh();
' . $code . $script);
}

function test_workspace_assist_deciders_hold_waits_for_the_question()
{
	$ran = workspace_assist_deciders_hold_test_run('
$questions = 1; $out = array("presses" => array(yes(6, 11), yes(6, 12), yes(7, 11)));
$out["people first"] = ws_assist_decide_waits(ws_assist_job(1));
$out["presses"][] = yes(7, 12);
$out["waits"] = ws_assist_decide_waits(ws_assist_job(1));
$out["held"] = array(ws_assist_decide_release(1), $wrote);
$questions = 0; $requests = 1; $job["status"] = "running";
$out["at work"] = array(ws_assist_decide_waits(ws_assist_job(1)), ws_assist_decide_release(1), $wrote);
$requests = 0; $job["status"] = "waiting";
$out["over"] = array(ws_assist_decide_release(1), $wrote, $again, ws_assist_decide_release(1));
echo json_encode($out);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array_fill(0, 4, array(true, true)), $ran['presses'] ?? $ran, 'counted, not written');
	pg_assert_same('', $ran['people first'], 'a person is still missing');
	pg_assert_same('question', $ran['waits']);
	pg_assert_same(array(false, array()), $ran['held']);
	pg_assert_same(array('request', false, array()), $ran['at work']);
	pg_assert_same(array(true, array(array(array(11, 12), 7)), array(false), false), $ran['over'], 'both, once, by who completed them');
}

// A proposal the answer brings waits for its own approvals, and the others
// for it.
function test_workspace_assist_deciders_hold_waits_for_what_the_answer_brings()
{
	$ran = workspace_assist_deciders_hold_test_run('
$questions = 1; foreach (array(6, 7) as $by) { yes($by, 11); yes($by, 12); }
$questions = 0; $pending = array(11, 12, 13);
$out = array(ws_assist_decide_release(1), $wrote, yes(6, 13), yes(7, 13), $wrote);
echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_same(array(false, array(), array(true, true), array(true, false), array(array(array(11, 12, 13), 7))), $ran);
	}
}

// Past the decision time its end decides, in a stopped job nothing is written
// by itself, and "Go on with the approved" holds nothing.
function test_workspace_assist_deciders_hold_writes_nothing_else_by_itself()
{
	$ran = workspace_assist_deciders_hold_test_run('
$out = array();
$all = function () { foreach (array(6, 7) as $by) { ws_assist_log(1, "approved", array("change" => 11, "by" => $by)); ws_assist_log(1, "approved", array("change" => 12, "by" => $by)); } };
$all(); $job["decide_until"] = time() - 1; $out["late"] = array(ws_assist_decide_release(1), $wrote);
fresh(); $all(); $questions = 1; $job["status"] = "stopped"; $out["stopped"] = array(ws_assist_decide_release(1), $wrote, ws_assist_decide_waits(ws_assist_job(1)));
fresh(); $questions = 1; $job["status"] = "stopped"; yes(6, 11); yes(6, 12); yes(7, 11); $out["a press in a stopped job"] = array(yes(7, 12), $wrote);
fresh("go"); $all(); $out["go"] = array(ws_assist_decide_release(1), $wrote, ws_assist_decide_waits(ws_assist_job(1)));
fresh("go"); $questions = 1; yes(6, 11); $out["go, a press"] = array(yes(7, 11), $wrote);
fresh("none", "one"); $questions = 1; yes(6, 11); yes(6, 12); $out["one is enough"] = ws_assist_decide_waits(ws_assist_job(1));
fresh(); $left = true; yes(6, 11); yes(6, 12); yes(7, 11); $status = "applied"; $out["written meanwhile"] = yes(7, 12);
$status = "dismissed"; $out["closed meanwhile"] = yes(7, 12);
echo json_encode($out);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(false, array()), $ran['late'] ?? $ran);
	pg_assert_same(array(false, array(), 'stopped'), $ran['stopped']);
	pg_assert_same(array(array(true, false), array(array(array(11, 12), 7))), $ran['a press in a stopped job'], 'its buttons write as before');
	pg_assert_same(array(false, array(), ''), $ran['go']);
	pg_assert_same(array(array(true, false), array(array(array(11), 7))), $ran['go, a press'], 'a question holds nothing there');
	pg_assert_same('question', $ran['one is enough']);
	pg_assert_same(array(true, false), $ran['written meanwhile'], 'the job wrote it with this approval');
	pg_assert_same(array(false, false), $ran['closed meanwhile']);
}

function test_workspace_assist_deciders_hold_refusal_closes_what_comes_after()
{
	$ran = workspace_assist_deciders_hold_test_run('
$out = array("none refused" => ws_assist_decide_refused_aside(ws_assist_job(1)));
ws_assist_log(1, "declined", array("change" => 9, "by" => 6));
$pending = array(13); $out["refused"] = array(ws_assist_decide_refused_aside(ws_assist_job(1)), $aside);
$out["nothing came"] = ws_assist_decide_refused_aside(ws_assist_job(1));
$keep = $log; fresh("go"); $log = $keep; $out["go"] = ws_assist_decide_refused_aside(ws_assist_job(1));
echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_same(0, $ran['none refused'] ?? $ran);
		pg_assert_same(array(1, array(array(array(13), 6, 'Set aside: another proposal of the job was refused.'))), $ran['refused']);
		pg_assert_same(0, $ran['nothing came']);
		pg_assert_same(0, $ran['go']);
	}
}

function test_workspace_assist_deciders_hold_stopped_job_closes()
{
	$ran = workspace_assist_deciders_hold_test_run('
$row = function ($id, $until, $ended = 0, $hours = 2) { return array("id" => $id, "decide_until" => $until, "finished_at" => $ended, "config" => json_encode(array("closes_in" => $hours))); };
$out = array("until" => array(ws_assist_stopped_until($row(1, 500, 100)), ws_assist_stopped_until($row(1, 0, 100)), ws_assist_stopped_until(array("config" => "") + $row(1, 0, 100))));
$stopped = array($row(1, 0, 100), $row(2, 0, 9000), $row(3, 900), $row(4, 900));
$out["closed"] = array(ws_assist_stopped_close(10000), count($closed)); $closed = array();
$out["a few at a time"] = ws_assist_stopped_close(10000, 1); $out["asked"] = $asked;
echo json_encode($out);');

	if ($ran === null) {
		return;
	}

	pg_assert_same(array(500, 100 + 2 * 3600, 100 + 24 * 3600), $ran['until'] ?? $ran, 'its time, or the box\'s hours after the stop');
	pg_assert_same(array(3, 3), $ran['closed'], 'not the one whose hours still run');
	pg_assert_same(1, $ran['a few at a time']);
	pg_assert_contains("j.status = 'stopped' AND j.trial = 0 AND j.decide_until <= '10000'", $ran['asked']);

	// Always Close, and the job's settling reads the lines in the bell.
	$close = pg_test_function_source('ws_assist_decide_close');
	pg_assert_contains("((string) \$job['status'] === 'stopped') ? 'dismiss' : \$settings['on_close']", $close);
	pg_assert_contains('ws_assist_job_settle(', $close);
	pg_assert_contains('ws_assist_stopped_close(time());', (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_recurring_job.php'));
}

// The order the races rest on: an approval is in the log before the job is
// asked what it has in hand, a job waits before its log is read, and its
// question is seen as taken only once it works again.
function test_workspace_assist_deciders_hold_order()
{
	$before = function ($name, $first, $second) {
		$source = pg_test_function_source($name);
		pg_assert_contains($first, $source);
		pg_assert_contains($second, $source);
		pg_assert_true(strpos($source, $first) < strpos($source, $second), $name . ': ' . $first);
	};

	$before('ws_assist_decide_count', "'approved', \$values)", 'ws_assist_decide_in_hand($job)');
	$before('ws_assist_job_settle', "SET status = 'waiting'", 'ws_assist_decide_release((int) $job[\'id\'])');
	$before('ws_assist_job_settle', 'ws_assist_job_at_work(', 'ws_assist_decide_refused_aside($job)');
	$before('ws_assist_job_settle', 'ws_assist_decide_refused_aside($job)', 'ws_assist_counts(');
	$before('ws_assist_decide_apply', 'ws_assist_decide_written(true);', 'ws_assist_job_settle(');
	$before('ws_assist_answer_write', 'START TRANSACTION', 'UPDATE ws_assist_items SET answer');
	$before('ws_assist_answer_write', 'ws_assist_followup_add(', 'COMMIT');
	pg_assert_contains("SET status = 'running'", pg_test_function_source('ws_assist_followup_add'), 'the job works again in the same transaction');
	pg_assert_contains('ws_assist_decide_refused_aside($job)', pg_test_function_source('ws_assist_answered'), 'of a stopped job whose request ended');
}

function test_workspace_assist_deciders_hold_words()
{
	pg_assert_same('Approved, waits for the job\'s open question', ws_assist_approvals_label(2, 2, array(), true, ws_assist_decide_waits_label('question')));
	pg_assert_same('Approved, waits for the assistant to finish', ws_assist_decide_waits_label('request'));
	pg_assert_same('Approved, but not applied: the run was stopped', ws_assist_decide_waits_label('stopped'));
	pg_assert_same('Approved, waits for the other proposals', ws_assist_approvals_label(2, 2, array(), true, ws_assist_decide_waits_label('')));
	pg_assert_same('1 / 2 approvals', ws_assist_approvals_label(1, 2, array(), true, ws_assist_decide_waits_label('question')));
	pg_assert_same('2 approved, waiting for the job\'s open question.', ws_assist_decide_all_text(true, 0, 0, 0, 2, 0, array(), 'question'));
	pg_assert_same('2 approved, waiting for the assistant to finish.', ws_assist_decide_waiting_said(2, 'request'));
	pg_assert_same('2 approved, waiting for the other deciders.', ws_assist_decide_waiting_said(2));
}

// A row held for the job's own question waits for no other person, and the
// card of a stopped job says how long it can still be decided.
function test_workspace_assist_deciders_hold_card_foot()
{
	$foot = function ($status, $entry, $until = 0) {
		$job = array('id' => 1, 'status' => $status, 'outcome' => '', 'mode' => 'one', 'config' => '{"closes_in":2}', 'log' => '', 'created_at' => 1000, 'started_at' => 1000, 'finished_at' => ($status === 'stopped') ? 1000 : 0, 'decide_until' => $until);
		$reader = array('told' => true, 'sees' => array('page' => true), 'may_stop' => true, 'run_url' => '', 'actor' => 'Ada', 'stopped_by' => '', 'waits_for' => 'Cem');
		$change = array('id' => 101, 'record_type' => 'page', 'record_id' => 101, 'status' => 'pending', 'error' => '');

		return ws_assist_card_data($job, array(), array($change), array(101 => $entry + array('id' => 101, 'type_label' => 'Page', 'status' => 'pending', 'can_apply' => false, 'can_dismiss' => false)), $reader, 2000)['foot'];
	};

	pg_assert_same('Waiting for Cem to decide.', $foot('waiting', array())['others']);
	pg_assert_same('', $foot('waiting', array('waits_job' => true))['others']);
	pg_assert_same('1 hour left', $foot('stopped', array())['time_left'], 'no time of its own yet');
	pg_assert_same('2 hours left', $foot('stopped', array(), 9500)['time_left']);
	pg_assert_same('', $foot('stopped', array(), 1500)['time_left']);
}

// What another decider's answer brings is the person's the flow runs for: as
// the answerer's nobody could have it written.
function test_workspace_assist_deciders_hold_answers_proposal_is_the_actors()
{
	$ran = pg_test_php_run(pg_test_function_source('ws_assist_followup_owned') . '
function ws_assist_job($id) { return ($id === 1) ? array("id" => 1, "actor_id" => 5) : null; }
$of = function ($row) { return ws_assist_followup_owned($row + array("requested_by" => 6))["requested_by"]; };
echo json_encode(array($of(array("assist_job_id" => 1, "message_id" => 30)), $of(array("assist_job_id" => 1, "message_id" => 0)), $of(array("message_id" => 30)), $of(array("assist_job_id" => 2, "message_id" => 30))));');

	if ($ran !== null) {
		pg_assert_same(array(5, 6, 6, 6), $ran);
	}

	$store = pg_test_function_source('ws_changes_store_rows');
	pg_assert_contains('ws_assist_followup_owned($request)', $store);
	pg_assert_contains('ws_assist_followup_owned($request)', pg_test_function_source('ws_changes_stored'), 'what follows them reads the same request');
	pg_assert_contains('ws_change_chain_store($asked,', $store, 'a chain stays with who asked for it');
}
