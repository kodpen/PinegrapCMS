<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's summary (includes/workspace/site_keeper_summary.php):
 * when it is due, the figures counted from the site's own rows, what it says
 * was not done and why, and that it and the trial week's mail go once.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_plan.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_summary.php');
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Runs $script with the real file over tables in SQLite. job() adds a job of
 * the keeper (number 900), line() a line of its log; $mails is what went out.
 *
 * @param string $script fills $out
 * @return mixed $out, null where PHP cannot be started again
 */
function site_keeper_summary_test_run($script)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
define('TIMEZONE', 'Europe/Berlin'); date_default_timezone_set('Europe/Berlin');
$noon = mktime(12, 0, 0, 3, 11, 2026); $mails = array(); $mail_works = true; $config = array(); $trial = false;
$pdo = pg_test_sqlite(array('CHAR_LENGTH' => function ($text) { return mb_strlen((string) $text); }, 'GREATEST' => function () { return max(func_get_args()); }));
$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, flow_id INTEGER, node_id TEXT, actor_id INTEGER, status TEXT, outcome TEXT, trial INTEGER, applied INTEGER, config TEXT NULL, log TEXT NULL, tokens_in INTEGER, tokens_out INTEGER, started_at INTEGER, finished_at INTEGER, run_id INTEGER DEFAULT 0)"); $pdo->exec("CREATE TABLE ws_flow_runs (id INTEGER, start_key TEXT, context TEXT)");
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY AUTOINCREMENT, assist_job_id INTEGER, record_type TEXT, action TEXT, record_id INTEGER, status TEXT, decided_by INTEGER DEFAULT 0, fields TEXT, applied_by_kind TEXT, undone_by INTEGER DEFAULT 0, decided_at INTEGER)");
$pdo->exec("CREATE TABLE ws_channel_memory (id INTEGER PRIMARY KEY, user_id INTEGER, project TEXT, title TEXT, text TEXT, tags TEXT, created_at INTEGER, expires_at INTEGER)");
$pdo->exec("CREATE TABLE ws_flows (id INTEGER, name TEXT)");
$pdo->exec("CREATE TABLE config_text (name TEXT, value TEXT)");
$pdo->exec("INSERT INTO ws_flows VALUES (8, 'Old duty')");
function lang($text) { return is_array($text) ? preg_replace_callback('/\{var:(\d)\}/', function ($m) use ($text) { return ((array) $text['vars'])[$m[1] - 1]; }, $text['string'] ?? '') : $text; }
function pg_format_number($number, $places = 2) { return number_format($number, $places, ',', '.'); }
function pg_timezone_object($name) { return new DateTimeZone($name); }
function pg_ops_alert_moment($at) { return date('Y-m-d H:i', $at); }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function &pg_config_texts_kept() { static $kept = array(); return $kept; }
function pg_config_text($name) { return $GLOBALS['config'][$name] ?? ''; }
function pg_config_text_claim($name, $was, $value) { if (pg_config_text($name) !== $was) { return false; } $GLOBALS['config'][$name] = $value; return true; }
$licence = 'none here'; function ws_ai_license_problem() { return $GLOBALS['licence']; }
function ws_memory_person_ready() { return true; }
function pg_schema_has() { return false; }
function e($text) { return $text; }
function db_values($sql) { return array_map('current', db_items($sql)); }
function ws_scheduled_draft_line($value, $max) { return is_scalar($value) ? mb_substr(trim((string) $value), 0, $max) : ''; }
function ws_scheduled_draft_int($value) { return is_numeric($value) ? (int) $value : 0; }
function ws_scheduled_draft_addresses($list) { return (array) $list; }
function ws_keeper_zone() { return TIMEZONE; }
function ws_keeper_report($report) { return $report; }
function ws_keeper_report_to($keeper) { return $keeper['to']; }
function ws_keeper_report_site() { return 'Shop'; }
function ws_keeper_report_duties($keeper) { return $keeper['duties']; }
function ws_keeper_report_html($title, $parts, $trial) { return array($title, $parts, $trial); }
function ws_keeper_report_send($keeper, $build) { if (!$GLOBALS['mail_works']) { return array('sent' => false, 'why' => 'failed'); } $GLOBALS['mails'][] = $build(); return array('sent' => true, 'why' => ''); }
function ws_assist_log_lines($text) { return array_values(array_filter(array_map(function ($line) { return json_decode($line, true); }, explode("\n", $text)), 'is_array')); }
function ws_assist_card_stop_reason($log) { return array('tokens' => 'The assistant\'s tokens ran out.', 'time' => 'The job\'s time ran out.')[$log[0]['values']['why']] ?? 'The job ended before its list did.'; }
define('WS_KEEPER_REPORT_RETRY', 3600); define('URL_SCHEME', 'https://'); define('HOSTNAME_SETTING', 'shop.example'); define('PATH', '/'); define('SOFTWARE_DIRECTORY', 'pinegrap');
require_once $pg_dir . '/includes/fn/site_keeper_number.php';
foreach (array('site_keeper_summary', 'site_keeper_report_made') as $file) { require $pg_dir . '/includes/workspace/' . $file . '.php'; }
function line($kind, $values = array()) { return json_encode(array('t' => 1, 'kind' => $kind, 'values' => $values, 'tokens' => 0, 'item' => 0), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n"; }
function job($duty, $at, $set = array()) {
	$row = $set + array('flow_id' => 1, 'node_id' => 'd_' . $duty, 'actor_id' => 900, 'status' => 'done', 'outcome' => 'changed', 'trial' => 0, 'applied' => 0, 'log' => null, 'tokens_in' => 80, 'tokens_out' => 20, 'started_at' => $at, 'finished_at' => $at);
	$GLOBALS['pdo']->prepare('INSERT INTO ws_assist_jobs (' . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
	return (int) $GLOBALS['pdo']->lastInsertId();
}
$keeper = array('id' => 3, 'living' => true, 'state' => 'set_up', 'allowed_at' => $noon - 5 * 86400, 'created_at' => $noon - 6 * 86400, 'to' => array('a@shop.example'), 'duties' => array('a' => 'Watch', 'b' => 'Write'),
	'report' => array('every' => 'daily', 'day' => 1, 'hour' => 8), 'permission' => array('v' => 1, 'allowed' => array('v' => 1, 'tokens_day' => 1000, 'duties' => array())));
$out = array();
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_false(is_array($ran) && isset($ran['error']), substr((string) ($ran['error'] ?? ''), 0, 900));
	}

	return $ran;
}

// Only the keeper's own ended runs of the period; a refusal is a line of the
// log, not words in a title.
function test_site_keeper_summary_counts_the_sites_own_rows()
{
	$out = site_keeper_summary_test_run('
		job("a", $noon - 60, array("applied" => 2, "log" => line("refused", array("record_type" => "order")) . line("record_read", array("title" => "\"kind\":\"refused\"")) . line("source_read", array("refused" => "not_listed")) . line("refused")));
		job("a", $noon - 50, array("outcome" => "failed")); job("c", $noon - 45, array("outcome" => "failed", "config" => json_encode(array("failed_by" => "provider")))); job("c", $noon - 44, array("outcome" => "partial", "config" => json_encode(array("failed_by" => "provider")), "log" => line("stopped", array("why" => "time")))); $no = job("a", $noon - 40, array("outcome" => "rejected"));
		// Set aside by a newer proposal of the keeper itself: nobody said no.
		$aside = job("b", $noon - 35, array("outcome" => "rejected", "log" => line("not_applied", array("why" => "keeper_replaced"))));
		$pdo->exec("INSERT INTO ws_ai_changes (assist_job_id, status, decided_by) VALUES ($no, \'dismissed\', 1), ($aside, \'dismissed\', 0)");
		job("b", $noon - 30, array("outcome" => "partial", "log" => line("stopped", array("why" => "time")) . str_repeat(line("skipped", array("title" => str_repeat("ş", 50))), 60) . line("stopped", array("why" => "tokens")) . line("ended")));
		job("b", $noon - 20, array("outcome" => "partial", "log" => line("stopped", array("why" => "time"))));
		foreach (array(array("actor_id" => 1), array("trial" => 1), array("finished_at" => $noon), array("finished_at" => $noon - 101), array("status" => "running", "finished_at" => 0)) as $other) { job("a", $noon - 60, $other + array("applied" => 50)); }
		$wait = job("a", 0, array("status" => "waiting")); $done = job("a", 0);
		$pdo->exec("INSERT INTO ws_ai_changes (assist_job_id, status) VALUES ($wait, \'pending\'), ($wait, \'pending\'), ($wait, \'applied\'), ($done, \'pending\')");
		$out = ws_keeper_figures(900, $noon - 100, $noon);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('a', 'b', 'c'), array_keys($out));
	pg_assert_same(array('unanswered' => 2), $out['c']['reasons'], 'an outage of the assistant is no failure of the duty');
	pg_assert_same(array(3, 2, 2, 3, 300), array($out['a']['ended'], $out['a']['changes'], $out['a']['waits'], $out['a']['refused'], $out['a']['tokens']));
	pg_assert_same(array('outside' => 3, 'failed' => 1, 'rejected' => 1), $out['a']['reasons']);
	pg_assert_same(array(3, 0), array($out['b']['runs'], $out['b']['waits']));
	ksort($out['b']['reasons']);
	pg_assert_same(array('replaced' => 1, 'time' => 1, 'tokens' => 1), $out['b']['reasons'], 'a value a person changed since is named; a proposal set aside by the site is no refusal');
}

// A run whose changes wait for a person is still open: it counts as a run
// from the moment it begins, once, while what it spent and changed is told
// when it ends.
function test_site_keeper_summary_counts_a_run_that_waits()
{
	$out = site_keeper_summary_test_run('
		foreach (array(60, 50, 40) as $ago) { $id = job("a", $noon - $ago, array("status" => "waiting", "outcome" => "", "finished_at" => 0, "tokens_in" => 0, "tokens_out" => 0)); $pdo->exec("INSERT INTO ws_ai_changes (assist_job_id, status) VALUES ($id, \'pending\')"); }
		job("a", $noon - 30, array("status" => "queued", "started_at" => 0, "finished_at" => 0));
		job("b", $noon - 200, array("finished_at" => $noon - 10, "applied" => 1));
		$out = ws_keeper_figures(900, $noon - 100, $noon);
		$out["said"] = array_column(ws_keeper_summary_parts($out, array("a" => "Watch", "b" => "Write", "c" => "Rest"), array("used" => 0, "expected" => 0), array("a" => 50, "b" => 50)), "lines");');

	if ($out === null) {
		return;
	}

	pg_assert_same(array(3, 0, 3, 0), array($out['a']['runs'], $out['a']['changes'], $out['a']['waits'], $out['a']['ended']));
	pg_assert_same(array(0, 1, 1), array($out['b']['runs'], $out['b']['changes'], $out['b']['ended']), 'begun before, ended now');
	pg_assert_same('Runs: 3 · Changes: 0 · Tokens: 0', $out['said'][0][0]);
	pg_assert_same('Runs: 0 · Changes: 1 · Tokens: 100', $out['said'][1][0]);
	pg_assert_contains('A run spends 100 tokens on average', $out['said'][1][1]);
	pg_assert_same(array('Did not run'), $out['said'][2]);
}

// The notebook: what was cleaned, a full page by its duty's name, a changed
// way of working and the changes paused after two Undos.
function test_site_keeper_summary_says_the_notebook()
{
	$out = site_keeper_summary_test_run('
		$book = array("cleaned" => 12, "percent" => 97, "ways" => array("b" => true), "paused" => array("a" => array("Page · Update"), "b" => array()), "full" => array("a" => true, "" => true));
		foreach (ws_keeper_summary_parts(array(), array("a" => "Watch", "b" => "Write"), array("used" => 1, "expected" => 0), array(), array(), $book) as $part) { $out[$part["title"]] = $part["lines"]; }
		$out["none"] = count(ws_keeper_summary_parts(array(), array(), array("used" => 1, "expected" => 0))[0]["lines"]);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('Did not run', 'Paused, as it was undone twice: Page · Update', 'Its notebook is full: it keeps nothing new until lines are taken out'), $out['Watch']);
	pg_assert_same(array('Did not run', 'It changed its way of working'), $out['Write']);
	pg_assert_same(array('Notebook: 12 lines cleaned, its fullest page at 97 %', 'The common page of the notebook is full: nothing new is kept there until lines are taken out'), array_slice($out['In all'], 2));
	pg_assert_same(2, $out['none']);
}

// The month from its first second by the site's clock, against the plan's
// tokens a day since it was allowed.
function test_site_keeper_summary_lays_the_month_against_the_estimate()
{
	$out = site_keeper_summary_test_run('
		$first = mktime(0, 0, 0, 3, 1, 2026);
		job("a", $first); job("a", $first - 1); job("a", $noon, array("trial" => 1)); job("a", $noon, array("actor_id" => 2));
		$out[] = ws_keeper_month($keeper, 900, TIMEZONE, $noon);
		$old = array("allowed_at" => 1000) + $keeper; $out[] = ws_keeper_month($old, 900, TIMEZONE, $noon);
		$none = array("permission" => array()) + $keeper; $out[] = ws_keeper_month($none, 900, TIMEZONE, $noon);
		$later = array("permission" => array("v" => 2) + $keeper["permission"]) + $keeper; $out[] = ws_keeper_month($later, 900, TIMEZONE, $noon)["expected"];');

	if ($out !== null) {
		pg_assert_same(array(array('used' => 100, 'expected' => 5000), array('used' => 100, 'expected' => 11000), array('used' => 100, 'expected' => 0), 0), $out, 'a permission of another version gives no estimate');
	}
}

// A duty whose runs spend more than the person was shown is named with both
// figures; one within its figure, or without one, is not.
function test_site_keeper_summary_names_a_duty_over_its_figure()
{
	$out = site_keeper_summary_test_run('
		$did = array("runs" => 2, "ended" => 2, "changes" => 0, "waits" => 0, "refused" => 0, "tokens" => 3000, "reasons" => array(), "flow_id" => 1);
		foreach (array(array("a" => 1499), array("a" => 1500), array()) as $guesses) { $out[] = array_slice(ws_keeper_summary_parts(array("a" => $did), array("a" => "Watch"), array("used" => 0, "expected" => 0), $guesses)[0]["lines"], 1); }
		if (!function_exists("ws_keeper_plan")) { function ws_keeper_plan($plan) { return $plan; } }
		$out[] = ws_keeper_report_guesses(array("permission" => array("v" => 1, "allowed" => array("v" => 1, "duties" => array(array("key" => "a", "tokens_run" => 1499))))));');

	if ($out !== null) {
		pg_assert_same(array(array('A run spends 1.500 tokens on average, more than the 1.499 it was planned with'), array(), array(), array('a' => 1499)), $out);
	}
}

// A duty cut at its ceiling on more than half of its runs of seven days is
// named with its figure and what its runs spent; at half it is not.
function test_site_keeper_summary_names_a_duty_cut_often()
{
	$out = site_keeper_summary_test_run('
		$cut = array("outcome" => "changed", "tokens_in" => 6980, "log" => line("stopped", array("why" => "ceiling", "looked" => 1)));
		job("a", $noon - 60, $cut); job("a", $noon - 6 * 86400, $cut); job("a", $noon - 50, array("log" => line("record_read", array("title" => "\\"why\\":\\"ceiling\\"")))); job("a", $noon - 8 * 86400);
		job("b", $noon - 60, $cut); job("b", $noon - 50); job("c", $noon - 60, array("actor_id" => 7) + $cut); job("c", $noon - 60, array("trial" => 1) + $cut);
		$out["cuts"] = ws_keeper_cut_often(900, $noon);
		$did = array("runs" => 1, "ended" => 1, "changes" => 0, "waits" => 0, "refused" => 0, "tokens" => 7000, "reasons" => array(), "flow_id" => 1);
		$out["lines"] = array_slice(ws_keeper_summary_parts(array("a" => $did), array("a" => "Watch"), array("used" => 0, "expected" => 0), array("a" => 2000), $out["cuts"])[0]["lines"], 1);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('a' => array('runs' => 3, 'cut' => 2, 'tokens' => 4700)), $out['cuts']);
	pg_assert_same(array('Cut at its ceiling in 2 of its 3 runs of the last seven days: planned with 2.000 tokens a run, it spent 4.700 on average. It wants a larger figure or a narrower job.'), $out['lines']);
}

// Daily at its hour, weekly on its day, and at its hour on the day the
// clock changes.
function test_site_keeper_summary_is_due_by_the_sites_clock()
{
	$zone = new DateTimeZone('Europe/Berlin');
	$at = function ($time) use ($zone) { return (new DateTime($time, $zone))->getTimestamp(); };
	$daily = array('every' => 'daily', 'day' => 1, 'hour' => 8);
	$weekly = array('every' => 'weekly', 'day' => 3, 'hour' => 8);

	foreach (array(
		array($daily, '2026-03-11 08:00', '2026-03-11 08:00'), array($daily, '2026-03-11 07:59', '2026-03-10 08:00'), array($daily, '2026-03-29 12:00', '2026-03-29 08:00'),
		array(array('hour' => 2) + $daily, '2026-03-29 12:00', '2026-03-29 03:00'), array($weekly, '2026-03-11 08:00', '2026-03-11 08:00'), array($weekly, '2026-03-11 07:00', '2026-03-04 08:00'),
		array($weekly, '2026-03-31 09:00', '2026-03-25 08:00'), array(array('day' => 7) + $weekly, '2026-03-09 09:00', '2026-03-08 08:00'),
	) as $case) {
		pg_assert_same($at($case[2]), ws_keeper_summary_slot($case[0], 'Europe/Berlin', $at($case[1])), $case[1]);
	}
}

// Once a day; the next one counts from where the last one ended; a refused
// one is tried again after an hour and counts the same time.
function test_site_keeper_summary_goes_once_and_misses_nothing()
{
	$out = site_keeper_summary_test_run('
		job("a", $noon - 100, array("applied" => 1));
		$send = function ($at, $change = array()) use ($keeper) { $GLOBALS["mails"] = array(); $done = ws_keeper_summary_send($change + $keeper, 900, 0, $at); $first = $GLOBALS["mails"][0][1][1] ?? null; return array($done["why"], $first ? array($first[1]["lines"], $first[2]["lines"]) : null); };
		$out["idle"] = array($send($noon, array("state" => "paused"))[0], $send($noon, array("living" => false))[0], $send($noon, array("allowed_at" => 0))[0], $send($noon, array("allowed_at" => $noon - 60))[0], $send($noon, array("to" => array()))[0]);
		$mail_works = false; $out["refused"] = array($send($noon)[0], $send($noon + 3599)[0]); $mail_works = true;
		$out["sent"] = $send($noon + 3600); $out["again"] = $send($noon + 7200)[0];
		job("b", $noon + 3600, array("outcome" => "partial", "log" => line("stopped", array("why" => "tokens"))));
		$out["next"] = $send($noon + 86400);
		job("gone", $noon + 86400, array("flow_id" => 8));
		$out["title"] = array(ws_keeper_summary_send($keeper, 900, 0, $noon + 2 * 86400)["sent"], end($mails)[1][1][3]["title"]);
		$out["new"] = $send($noon + 2 * 86400, array("id" => 4))[0];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('not_due', 'not_due', 'not_due', 'not_due', 'no_address'), $out['idle']);
	pg_assert_same(array('failed', 'not_due'), $out['refused']);
	pg_assert_same(array('', array(array('Runs: 1 · Changes: 1 · Tokens: 100'), array('Did not run'))), $out['sent']);
	pg_assert_same('not_due', $out['again']);
	pg_assert_same(array('', array(array('Did not run'), array('Runs: 1 · Changes: 0 · Tokens: 100', 'Not done: The assistant\'s tokens ran out (1)'))), $out['next']);
	pg_assert_same(array(true, 'Old duty'), $out['title']);
	pg_assert_same('', $out['new']);
}

// What went live in the period and still stands, each record once; one of a
// run that still waits for a person too, and one of a duty with no ended run.
function test_site_keeper_summary_knows_what_was_published()
{
	$out = site_keeper_summary_test_run('
		$actor = array("actor_id" => PG_SITE_KEEPER_ID);
		$run = job("a", $noon - 60, $actor); $late = job("a", $noon - 60, $actor); $open = job("c", 0, $actor + array("status" => "waiting", "flow_id" => 8)); $trial = job("a", $noon - 60, $actor + array("trial" => 1)); $person = job("a", $noon - 60);
		$add = function ($job, $type, $id, $field, $status = "applied", $at = 0) use ($pdo, $noon) { $pdo->prepare("INSERT INTO ws_ai_changes (assist_job_id, record_type, action, record_id, status, fields, applied_by_kind, decided_at) VALUES (?, ?, \'update\', ?, ?, ?, \'assist\', ?)")->execute(array($job, $type, $id, $status, json_encode(array(array("name" => $field, "to" => true))), $at ?: $noon - 60)); };
		$add($run, "form", 5, "complete"); $add($run, "form", 5, "complete"); $add($run, "page_publish", 5, "published"); $add($run, "form", 6, "title"); $add($run, "form", 7, "complete", "undone");
		foreach (array($trial, $person) as $other) { $add($other, "form", 8, "complete"); } $add($late, "form", 9, "complete", "applied", $noon); $add($late, "form", 10, "complete", "applied", $noon - 101); $add($open, "form", 11, "complete");
		foreach (ws_keeper_made_into(array("a" => array("runs" => 1), "b" => array("runs" => 1)), $noon - 100, $noon) as $key => $did) { $out[$key] = array_map(function ($change) { return $change["record_type"] . $change["record_id"]; }, $did["published"] ?? array()); }');

	if ($out !== null) {
		pg_assert_same(array('a' => array('form5', 'page_publish5'), 'b' => array(), 'c' => array('form11')), $out);
	}
}

// The trial week's one mail: within its last day, once.
function test_site_keeper_summary_tells_the_end_of_the_trial_week_once()
{
	$body = '
		$end = $noon + 86400;
		foreach (array(array($end, $noon - 1), array($end, $noon), array($end, $noon + 60), array($end, $end), array(0, $noon), array($end + 60, $noon + 120)) as $case) { $out["why"][] = ws_keeper_trial_mail($keeper, 900, $case[0], $case[1])["why"]; }
		$out["trial"] = $mails[0][1][2]; $out["said"] = $mails[0][1][1][0]["lines"];';
	$alone = '$keeper["permission"]["alone"] = true;';
	$out = site_keeper_summary_test_run('define("WS_SITE_KEEPER_ALONE", true);' . $alone . $body);
	$waits = site_keeper_summary_test_run('define("WS_SITE_KEEPER_ALONE", false);' . $alone . $body);
	// A permission given while it only proposed goes on waiting.
	$older = site_keeper_summary_test_run('define("WS_SITE_KEEPER_ALONE", true);' . $body);

	if (($out === null) || ($waits === null) || ($older === null)) {
		return;
	}

	pg_assert_same(array('not_due', '', 'not_due', 'not_due', 'not_due', ''), $out['why']);
	pg_assert_true($out['trial']);
	pg_assert_same(array('It ends on 2026-03-12 12:00. From then on the Site keeper makes the changes you allowed by itself.', 'To stop that, pause it or change its permission in the panel.'), $out['said']);
	pg_assert_same(array('It ends on 2026-03-12 12:00. For now every change waits for you on a card after that too.'), $waits['said']);
	pg_assert_same($waits['said'], $older['said']);
}

// A trial week whose mail never went is said ended by the next summary, once;
// one that is told, that lasts or that never was is not.
function test_site_keeper_summary_says_the_trial_week_ended_without_its_mail()
{
	$body = '
		$end = $noon - 3600; $next = $noon + 86400;
		$send = function ($until, $at) use ($keeper) { $GLOBALS["mails"] = array(); $done = ws_keeper_summary_send($keeper, 900, $until, $at); return array($done["why"], array_slice($GLOBALS["mails"][0][1][1][0]["lines"] ?? array(), 1)); };
		$mail_works = false; $out["refused"] = $send($end, $noon)[0]; $mail_works = true;
		$out["said"] = $send($end, $noon + 3600);
		$out["again"] = $send($end, $next);
		$out["lasts"] = $send($next + 2 * 86400, $next + 86400);
		$out["mail"] = ws_keeper_trial_mail($keeper, 900, $next + 2 * 86400, $next + 86400 + 60)["why"];
		$out["told"] = $send($next + 2 * 86400, $next + 2 * 86400);
		$out["none"] = $send(0, $next + 3 * 86400);';
	$alone = '$keeper["permission"]["alone"] = true;';
	$out = site_keeper_summary_test_run('define("WS_SITE_KEEPER_ALONE", true);' . $alone . $body);
	$waits = site_keeper_summary_test_run('define("WS_SITE_KEEPER_ALONE", false);' . $alone . $body);
	// A permission given while it only proposed goes on waiting.
	$older = site_keeper_summary_test_run('define("WS_SITE_KEEPER_ALONE", true);' . $body);

	if (($out === null) || ($waits === null) || ($older === null)) {
		return;
	}

	pg_assert_same('failed', $out['refused']);
	pg_assert_same(array('', array('Its trial week ended on 2026-03-11 11:00. The Site keeper now makes the changes you allowed by itself.')), $out['said']);

	foreach (array('again', 'lasts', 'told', 'none') as $case) {
		pg_assert_same(array('', array()), $out[$case], $case);
	}

	pg_assert_same('', $out['mail']);
	pg_assert_same(array('', array('Its trial week ended on 2026-03-11 11:00. For now every change goes on waiting for you on a card.')), $waits['said']);
	pg_assert_same(array('', array()), $waits['again']);
	pg_assert_same($waits['said'], $older['said']);
}

// Allowing a changed plan moves the row's date of the permission: what ran
// before it stays in the summary, the trial week's mail and the estimate.
function test_site_keeper_summary_a_changed_permission_loses_no_run()
{
	$out = site_keeper_summary_test_run('
		$first = $noon - 5 * 86400;
		$history = array(array("at" => $first, "by" => 1, "code" => "allowed", "lines" => array()), array("at" => $noon - 7200, "by" => 1, "code" => "allowed", "lines" => array()));
		$changed = array("allowed_at" => $noon - 7200, "permission" => array("history" => $history) + $keeper["permission"]) + $keeper;
		job("a", $noon - 2 * 86400, array("applied" => 1));
		$out["month"] = ws_keeper_month($changed, 900, TIMEZONE, $noon)["expected"];
		$out["trial"] = array(ws_keeper_trial_mail($changed, 900, $noon + 3600, $noon)["why"], $mails[0][1][1][1]["lines"][0] ?? "");
		$out["summary"] = array(ws_keeper_summary_send($changed, 900, 0, $noon + 86400)["why"], $mails[1][1][1][1]["lines"][0] ?? "");
		$out["since"] = array(ws_keeper_allowed_since($changed) - $first, ws_keeper_allowed_since($keeper) - $keeper["allowed_at"]);');

	if ($out === null) {
		return;
	}

	pg_assert_same(5000, $out['month']);
	pg_assert_same(array('', 'Runs: 1 · Changes: 1 · Tokens: 100'), $out['trial']);
	pg_assert_same(array('', 'Runs: 1 · Changes: 1 · Tokens: 100'), $out['summary']);
	pg_assert_same(array(0, 0), $out['since'], 'a permission without a history counts from its own date');
}

function test_site_keeper_summary_counts_what_was_not_read_apart()
{
	$out = site_keeper_summary_test_run(<<<'PHP'
job('a', $noon - 60, array('log' => line('refused', array('tool' => 'read_record')) . line('refused', array('why' => 'unread', 'about' => 'link')) . line('refused', array('why' => 'unread', 'about' => 'amount')) . line('refused', array('why' => 'unsaid', 'about' => 'amount'))));
$did = ws_keeper_figures(900, 0, $noon)['a'];
$out = array($did['refused'], $did['reasons'], ws_keeper_reason('unread'), ws_keeper_reason('unsaid'));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(4, array('outside' => 1, 'unread' => 2, 'unsaid' => 1), 'Not read in this run', 'Sentences not verified'), $out);
}

// A duty with something to tell and no run: its row holds every figure the
// summary reads.
function test_site_keeper_summary_a_duty_without_a_run_has_every_figure()
{
	$out = site_keeper_summary_test_run('
		set_error_handler(function ($no, $said) use (&$out) { $out["warned"][] = $said; return true; });
		job("a", $noon - 60);
		$out["same"] = array_keys(ws_keeper_figures(900, 0, $noon)["a"]) === array_keys(ws_keeper_figures_none());
		$out["lines"] = ws_keeper_summary_parts(array("m" => array("mends" => array("helped" => 1)) + ws_keeper_figures_none()), array("m" => "Mend"), array("used" => 0, "expected" => 0))[0]["lines"];');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('same' => true, 'lines' => array('Did not run', 'Mends looked back at: 1 helped, 0 did not')), $out);
	pg_assert_contains('array(\'mends\' => $mends) + ($figures[$key] ?? ws_keeper_figures_none())', pg_test_function_source('ws_keeper_summary_send'));
}
