<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An update of a server engine that meets a passing error midway keeps the
 * texts it did not reach waiting, and the scheduled Translations job goes on
 * with the other engine's updates while one engine is on hold. The two job
 * functions are read from their file into a namespace of this test, where the
 * engines, the store and the locks are stand-ins.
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

// One function of jobs.php as written.
function translate_jobs_passing_test_source($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/translate/jobs.php');

	return preg_match('/^function ' . $name . '\(.*?\n\}\n/ms', $source, $match) ? $match[0] : '';
}

// Runs one update. $turns is what the engine answers, one entry a call:
// array(answered ids, error, lasting). Gives the run's result, every text's
// state, the error kept on the update and the number of engine calls.
function translate_jobs_passing_test_run($engine, $ids, $turns)
{
	static $loaded = false;

	if (!$loaded) {
		$loaded = true;

		eval('namespace pg_test_tr_run;' . "\n" . <<<'PHP'
const PG_TR_AI_BATCH_ITEMS = 3;

class store { public static $engine, $items, $turns, $calls, $error, $status, $locked; }

function pg_tr_job_get($id) { return array('id' => $id, 'engine' => store::$engine, 'language' => 'tr', 'status' => store::$status, 'created_by' => 1); }
function pg_tr_engine($key) { return array('kind' => 'server', 'ready' => true, 'reason' => ''); }
function pg_tr_job_lock_sql($id) { return "'lock'"; }
function pg_tr_source_language() { return 'en'; }
function pg_tr_keep_terms($language) { return array(); }
function set_time_limit($seconds) { return true; }
function e($text) { return $text; }
function db($sql) {
	if (preg_match("/SET error = '(.*?)' WHERE/", $sql, $m)) { store::$error = $m[1]; }
	return true;
}
function db_value($sql) {
	if (strpos($sql, 'GET_LOCK') !== false) { store::$locked = true; return '1'; }
	if (strpos($sql, 'RELEASE_LOCK') !== false) { store::$locked = false; return '1'; }
	return in_array('done', store::$items, true) ? '1' : null;
}
function pg_tr_job_waiting($id, $limit) {
	$rows = array();
	foreach (array_slice(array_keys(store::$items, 'waiting', true), 0, $limit) as $string_id) {
		$rows[] = array('id' => $string_id, 'source_text' => 'text ' . $string_id);
	}
	return $rows;
}
function pg_tr_job_item_done($id, $string_id, $status, $error = '') { store::$items[$string_id] = ($error === '') ? $status : $status . ': ' . $error; }
function pg_tr_job_fail($id, $error) { store::$status = 'failed'; store::$error = $error; }
function pg_tr_job_close_if_complete($id) { return in_array('waiting', store::$items, true) ? '' : 'done'; }
function pg_tr_accept_result($string, $language, $text, $engine, $user_id) {
	return ($text === '') ? array('ok' => false, 'error' => 'empty') : array('ok' => true, 'error' => '');
}
function answer(&$error, &$lasting) {
	store::$calls++;
	$turn = array_shift(store::$turns);
	if ($turn === null) { $turn = array(array(), 'one call too many', false); }
	$error = $turn[1];
	$lasting = $turn[2];
	return $turn[0];
}
function pg_tr_google_translate($texts, $source, $target, &$error, $keep_terms, &$lasting) { return answer($error, $lasting); }
function pg_tr_ai_translate($strings, $source, $target, &$error) { return answer($error, $lasting); }
PHP
		. "\n" . translate_jobs_passing_test_source('pg_tr_job_run_server'));
	}

	\pg_test_tr_run\store::$engine = $engine;
	\pg_test_tr_run\store::$items = array_fill_keys($ids, 'waiting');
	\pg_test_tr_run\store::$turns = $turns;
	\pg_test_tr_run\store::$calls = 0;
	\pg_test_tr_run\store::$error = '';
	\pg_test_tr_run\store::$status = 'queued';
	\pg_test_tr_run\store::$locked = false;

	$result = \pg_test_tr_run\pg_tr_job_run_server(7, 20);

	return array(
		'result' => $result,
		'items'  => \pg_test_tr_run\store::$items,
		'error'  => \pg_test_tr_run\store::$error,
		'calls'  => \pg_test_tr_run\store::$calls,
		'locked' => \pg_test_tr_run\store::$locked,
	);
}

// The first request of the turn answered, the second one timed out.
function test_translate_jobs_a_time_out_midway_leaves_the_rest_waiting()
{
	foreach (array('google', 'ai') as $engine) {
		$run = translate_jobs_passing_test_run($engine, array(1, 2, 3), array(array(array(1 => 'bir'), 'Operation timed out', false)));

		pg_assert_same(array(1 => 'done', 2 => 'waiting', 3 => 'waiting'), $run['items'], $engine . ': the texts not reached stay waiting');
		pg_assert_same('Operation timed out', $run['error'], $engine . ': the error stays on the update');
		pg_assert_same(array('done' => 1, 'failed' => 0, 'finished' => false, 'busy' => false, 'error' => 'Operation timed out'), $run['result'], $engine . ': the run says so');
		pg_assert_same(1, $run['calls'], $engine . ': the run ends');
		pg_assert_same(false, $run['locked'], $engine . ': the lock is let go');
	}
}

// An answer that came and is not usable is that text's own fault.
function test_translate_jobs_a_refused_answer_beside_a_time_out_still_fails()
{
	$run = translate_jobs_passing_test_run('google', array(1, 2, 3), array(array(array(1 => 'bir', 2 => ''), 'Operation timed out', false)));

	pg_assert_same(array(1 => 'done', 2 => 'failed: empty', 3 => 'waiting'), $run['items']);
	pg_assert_same(1, $run['result']['failed']);
}

function test_translate_jobs_no_answer_at_all_leaves_every_text_waiting()
{
	$run = translate_jobs_passing_test_run('google', array(1, 2), array(array(array(), 'Google: HTTP 429', false)));

	pg_assert_same(array(1 => 'waiting', 2 => 'waiting'), $run['items']);
	pg_assert_same('Google: HTTP 429', $run['error']);
	pg_assert_same(1, $run['calls']);
}

// A refusal that trying again cannot mend fails the texts it met, and so
// does a text the engine left out of an answer without an error.
function test_translate_jobs_a_lasting_refusal_fails_its_texts()
{
	$run = translate_jobs_passing_test_run('google', array(1, 2), array(array(array(1 => 'bir'), 'Google: too long', true)));

	pg_assert_same(array(1 => 'done', 2 => 'failed: Google: too long'), $run['items']);
	pg_assert_same(true, $run['result']['finished']);

	$run = translate_jobs_passing_test_run('google', array(1, 2), array(array(array(1 => 'bir'), '', false)));

	pg_assert_same(array(1 => 'done', 2 => 'failed: no answer'), $run['items']);
}

// Runs the scheduled job over the open updates $jobs (id => engine);
// $answers is what a run of each update gives, id => array(done, error).
// Gives the updates worked, in order, and the summary.
function translate_jobs_passing_test_due($jobs, $answers)
{
	static $loaded = false;

	if (!$loaded) {
		$loaded = true;

		eval('namespace pg_test_tr_due;' . "\n" . <<<'PHP'
const PG_TR_JOB_STALE = 86400;
const PG_TR_CLAUDE_STALE = 1800;

class store { public static $jobs, $answers, $worked; }

function db($sql) { return true; }
function db_items($sql) {
	if (strpos($sql, 'GREATEST(') !== false) { return array(); }
	// Only the columns the query names, as the database gives them.
	$columns = array_flip(array_map('trim', explode(',', preg_replace('/^SELECT (.*?) FROM.*$/s', '$1', $sql))));
	$rows = array();
	foreach (store::$jobs as $id => $engine) {
		$rows[] = array_intersect_key(array('id' => $id, 'engine' => $engine), $columns);
	}
	return $rows;
}
function pg_tr_job_fail($id, $error) {}
function pg_tr_claude_dispatch() { return array('status' => 'idle'); }
function function_exists($name) { return false; }
function pg_tr_job_run_server($id, $budget) {
	store::$worked[] = $id;
	$answer = isset(store::$answers[$id]) ? store::$answers[$id] : array(1, '');
	return array('done' => $answer[0], 'failed' => 0, 'finished' => ($answer[1] === ''), 'busy' => false, 'error' => $answer[1]);
}
PHP
		. "\n" . translate_jobs_passing_test_source('pg_tr_jobs_run_due'));
	}

	\pg_test_tr_due\store::$jobs = $jobs;
	\pg_test_tr_due\store::$answers = $answers;
	\pg_test_tr_due\store::$worked = array();

	$summary = \pg_test_tr_due\pg_tr_jobs_run_due(40);

	return array('worked' => \pg_test_tr_due\store::$worked, 'summary' => $summary);
}

// Pinegrap AI on hold, its update opened first: Google's updates are worked.
function test_translate_jobs_one_engine_on_hold_does_not_stop_the_other()
{
	$run = translate_jobs_passing_test_due(
		array(1 => 'ai', 2 => 'google', 3 => 'ai', 4 => 'google'),
		array(1 => array(0, 'Pinegrap AI is paused until 14:00.'), 3 => array(0, 'Pinegrap AI is paused until 14:00.'))
	);

	pg_assert_same(array(1, 2, 4), $run['worked'], 'only the held engine\'s other update is skipped');
	pg_assert_same(2, $run['summary']['done']);
	pg_assert_same(3, $run['summary']['jobs']);
}

// An error met after some texts went through meets the engine's next update
// all the same.
function test_translate_jobs_an_error_midway_skips_the_engine_too()
{
	$run = translate_jobs_passing_test_due(
		array(1 => 'google', 2 => 'google', 3 => 'ai'),
		array(1 => array(5, 'Operation timed out'))
	);

	pg_assert_same(array(1, 3), $run['worked']);
}

function test_translate_jobs_without_an_error_every_update_is_worked()
{
	$run = translate_jobs_passing_test_due(array(1 => 'ai', 2 => 'google', 3 => 'ai'), array());

	pg_assert_same(array(1, 2, 3), $run['worked']);
}
