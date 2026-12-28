<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What a duty of the Site keeper is worth (includes/workspace/
 * site_keeper_worth.php): when four weeks brought nothing, the readings and
 * standing changes counted from the site's own rows, and the question
 * "Close this duty?" in the summary mail and on the screen.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_screen.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_summary.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_worth.php');
require_once(__DIR__ . '/helpers/php_run.php');

const SITE_KEEPER_WORTH_NOW = 1800000000;

function site_keeper_worth_test_duty($more = array())
{
	return ws_keeper_duty($more + array('key' => 'a1', 'text' => 'Write', 'name' => '<i>Blog</i>', 'can' => true, 'areas' => array('records' => 'propose'),
		'wakes' => array(array('type' => 'at', 'repeat' => 'weekly', 'every' => 1, 'days' => array(1)))));
}

function site_keeper_worth_test_nothing($duty = array(), $facts = array())
{
	$start = SITE_KEEPER_WORTH_NOW - 28 * 86400;

	return ws_keeper_brought_nothing(site_keeper_worth_test_duty($duty), $facts + array('since' => $start, 'paused' => false, 'runs' => 4, 'first' => $start + 3 * 86400, 'made' => 0, 'read' => 0), SITE_KEEPER_WORTH_NOW);
}

function test_site_keeper_worth_four_weeks_without_anything_are_nothing()
{
	pg_assert_same(true, site_keeper_worth_test_nothing());

	foreach (array('made' => 1, 'read' => 1, 'runs' => 0, 'paused' => true) as $fact => $value) {
		pg_assert_same(false, site_keeper_worth_test_nothing(array(), array($fact => $value)), $fact);
	}

	pg_assert_same(false, site_keeper_worth_test_nothing(array(), array('since' => SITE_KEEPER_WORTH_NOW - 28 * 86400 + 1)), 'younger than four weeks');
	pg_assert_same(false, site_keeper_worth_test_nothing(array('can' => false, 'cannot' => array('No list'))), 'one that cannot be done never runs');
}

// A duty that only looks, or hands a task over when something is wrong, is
// worth its money when it found nothing; and what leaves no row of a change
// is not said to be nothing.
function test_site_keeper_worth_a_watch_is_never_nothing()
{
	pg_assert_same(false, site_keeper_worth_test_nothing(array('areas' => array())));
	pg_assert_same(false, site_keeper_worth_test_nothing(array('areas' => array('records' => 'read', 'comments' => 'off'))));
	pg_assert_same(false, site_keeper_worth_test_nothing(array('areas' => array('workspace' => 'apply', 'products' => 'read'))));
	pg_assert_same(false, site_keeper_worth_test_nothing(array('areas' => array('records' => 'propose', 'makes' => 'propose'))));
	pg_assert_same(true, site_keeper_worth_test_nothing(array('areas' => array('records' => 'propose', 'workspace' => 'propose'))));
}

function test_site_keeper_worth_a_rare_rhythm_or_a_long_pause_is_not_asked()
{
	$at = function ($wakes, $day) {
		return site_keeper_worth_test_nothing(array('wakes' => $wakes), array('first' => SITE_KEEPER_WORTH_NOW - (28 - $day) * 86400));
	};
	$time = function ($repeat, $every = 1) {
		return array('type' => 'at', 'repeat' => $repeat, 'every' => $every);
	};
	$event = array('type' => 'event', 'event' => 'comment.created');

	pg_assert_same(array(false, false, false, true), array($at(array($time('monthly')), 1), $at(array($time('weekly', 5)), 1), $at(array($time('daily', 29)), 1), $at(array($time('weekly', 4)), 27)));
	pg_assert_same(array(true, false), array($at(array($time('weekly')), 7), $at(array($time('weekly')), 20)), 'a keeper that was paused for most of the time');
	pg_assert_same(array(true, false, true), array($at(array($event), 10), $at(array($event), 20), $at(array($event, $time('monthly')), 10)));
	pg_assert_same(array(true, false), array($at(array($time('workdays')), 3), $at(array($time('hourly')), 5)));
	pg_assert_same(false, $at(array(), 1), 'one that nothing wakes');
}

// From the moment its present words and rights were allowed, or from the end
// of the trial week.
function test_site_keeper_worth_age_is_that_of_what_is_allowed_now()
{
	$line = function ($at, $code, $key, $side = 'came', $entry = 'allowed') {
		return array('at' => $at, 'by' => 1, 'code' => $entry, 'lines' => array(array('side' => $side, 'code' => $code, 'key' => $key)));
	};
	$permission = array('trial_until' => 0, 'history' => array($line(100, 'duty', 'a'), $line(200, 'duty', '7'), $line(300, 'text', 'a'), $line(400, 'level', 'a', 'went', 'narrowed')));

	pg_assert_same(array(300, 200, 900), array(ws_keeper_duty_since($permission, 'a', 900), ws_keeper_duty_since($permission, 7, 900), ws_keeper_duty_since($permission, 'b', 900)), 'one its history does not name is as old as the last permission');
	pg_assert_same(500, ws_keeper_duty_since(array('trial_until' => 500) + $permission, 'a', 900));
}

/** Runs $script over SQLite tables; job() adds a job, change() a change of it, views() a day's readings. */
function site_keeper_worth_test_run($script)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
date_default_timezone_set('Europe/Berlin'); $noon = mktime(12, 0, 0, 3, 11, 2026); $asked = 0;
$pdo = pg_test_sqlite(array());
$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, node_id TEXT, actor_id INTEGER, status TEXT, outcome TEXT, trial INTEGER, tokens_in INTEGER, tokens_out INTEGER, finished_at INTEGER)");
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY AUTOINCREMENT, assist_job_id INTEGER, record_type TEXT, action TEXT, record_id INTEGER, status TEXT, decided_at INTEGER)");
$pdo->exec("CREATE TABLE submitted_form_view_stats (submitted_form_id INTEGER, page_id INTEGER, view_date TEXT, views INTEGER)");
function db_items($sql) { $GLOBALS['asked']++; return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function pg_sfv_stats_ready() { return true; }
function ws_assist_area_rows() { return array('records' => array('kinds' => array('record_new' => array('create'))), 'workspace' => array('kinds' => array('task' => array('create')))); }
function ws_keeper_permission($keeper) { return $GLOBALS['permission']; }
function ws_keeper_stops($id) { return array('stops' => array('paused' => array('held' => 5))); }
function ws_keeper_report_duties($keeper) { return array('idle' => 'Duty idle'); }
PHP
	. "\n" . preg_replace('/^<\?php|^\s*require_once\([^;]*\);$/m', '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_worth.php')) . "\n" . <<<'PHP'
function add($table, $row) {
	$GLOBALS['pdo']->prepare("INSERT INTO $table (" . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
	return (int) $GLOBALS['pdo']->lastInsertId();
}
function job($duty, $at, $set = array()) { return add('ws_assist_jobs', $set + array('node_id' => 'd_' . $duty, 'actor_id' => 900, 'status' => 'done', 'outcome' => 'changed', 'trial' => 0, 'tokens_in' => 80, 'tokens_out' => 20, 'finished_at' => $at)); }
function change($job, $status, $record = 0, $set = array()) { return add('ws_ai_changes', $set + array('assist_job_id' => $job, 'record_type' => $record ? 'record_new' : 'page', 'action' => $record ? 'create' : 'update', 'record_id' => $record, 'status' => $status, 'decided_at' => 0)); }
function views($record, $day, $count, $page = 1) { add('submitted_form_view_stats', array('submitted_form_id' => $record, 'page_id' => $page, 'view_date' => $day, 'views' => $count)); }
$out = array();
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_false(is_array($ran) && isset($ran['error']), substr((string) ($ran['error'] ?? ''), 0, 900));
	}

	return $ran;
}

function test_site_keeper_worth_counts_what_stands()
{
	$out = site_keeper_worth_test_run('
		$from = $noon - 28 * 86400;
		$a = job("a", $from); job("a", $noon - 9, array("outcome" => "failed")); job("a", $noon - 8); $old = job("a", $from - 1);
		foreach (array("applied", "pending", "undone", "dismissed", "stale", "failed") as $status) { change($a, $status); }
		change($old, "applied"); change($old, "applied", 0, array("decided_at" => $from));
		change(job("b", $noon - 7, array("trial" => 1)), "applied"); change(job("b", $noon - 7, array("actor_id" => 5)), "applied");
		change(job("c", 0, array("status" => "waiting")), "pending");
		$out = ws_keeper_worth_counts(900, $from, $noon);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('a', 'c'), array_keys($out));
	pg_assert_same(array(2, 3, 300), array($out['a']['runs'], $out['a']['made'], $out['a']['tokens']), 'failed runs cost and do not count as a try; undone and refused changes brought nothing');
	pg_assert_same(array(0, 1), array($out['c']['runs'], $out['c']['made']));
}

// Each day is counted in one summary: the days that are over.
function test_site_keeper_worth_reads_the_records_a_duty_made()
{
	$out = site_keeper_worth_test_run('
		$a = job("a", 5); change($a, "applied", 31); change($a, "applied", 32); change($a, "undone", 33); change(job("b", 5), "applied", 34); change(job("c", 5, array("trial" => 1)), "applied", 35);
		change($a, "applied", 36, array("record_type" => "form", "action" => "update"));
		foreach (array(31, 32, 33, 35, 36, 40) as $record) { views($record, "2026-03-10", 5); }
		views(31, "2026-03-10", 7, 2); views(31, "2026-03-09", 100); views(31, "2026-03-11", 1000);
		$out[] = ws_keeper_worth_readings(900, $noon - 86400, $noon, false); $out[] = ws_keeper_worth_readings(900, $noon - 86400, $noon, true); foreach ($out as &$one) { ksort($one); } unset($one);
		$asked = 0; $out[] = ws_keeper_worth_readings(900, $noon - 3600, $noon, false); $out[] = $asked;');

	if ($out !== null) {
		pg_assert_same(array(array('a' => 17, 'b' => 0), array('a' => 1017, 'b' => 0), array(), 0), $out);
	}
}

// From the rows to the duties asked about; a site none of whose duties could
// be one reads no row of a run.
function test_site_keeper_worth_names_the_duties_that_brought_nothing()
{
	$out = site_keeper_worth_test_run('
		$duty = function ($key, $areas) { return array("key" => $key, "can" => true, "areas" => $areas, "wakes" => array(array("type" => "at", "repeat" => "daily", "every" => 1))); };
		$make = array("records" => "propose");
		$permission = array("trial_until" => 0, "history" => array(), "allowed" => array("duties" => array($duty("idle", $make), $duty("made", $make), $duty("read", $make), $duty("held", $make), $duty("7", $make), $duty("look", array()))));
		$keeper = array("id" => 3, "living" => true, "state" => "set_up", "allowed_at" => $noon - 40 * 86400);
		foreach (array("idle", "made", "read", "held", "look") as $key) { job($key, $noon - 27 * 86400); }
		change(job("made", $noon - 5), "applied"); change(job("read", $noon - 90 * 86400), "applied", 31); views(31, "2026-03-11", 1);
		$out[] = ws_keeper_worth_nothing($keeper, 900, $noon); $asked = 0;
		$out[] = ws_keeper_worth_nothing(array("state" => "paused") + $keeper, 900, $noon); $out[] = ws_keeper_worth_nothing(array("allowed_at" => $noon - 5) + $keeper, 900, $noon); $out[] = ws_keeper_worth_nothing(null, 900, $noon);
		$out[] = $asked;');

	if ($out !== null) {
		pg_assert_same(array(array('idle' => array('name' => 'Duty idle', 'tokens' => 100)), array(), array(), array(), 0), $out);
	}
}

function test_site_keeper_worth_stands_in_the_summary()
{
	$did = array('runs' => 4, 'ended' => 4, 'changes' => 0, 'waits' => 0, 'refused' => 0, 'tokens' => 100, 'reasons' => array());
	$names = array('a' => 'Write', 'b' => 'Watch', 'c' => 'Idle');
	$was = array('a' => $did, 'b' => $did);
	$figures = ws_keeper_worth_into($was, array('readings' => array('b' => 12, 'gone' => 5), 'nothing' => array('a' => 1200, 'c' => 7), 'url' => 'https://shop.example/x'));

	// A worth of a duty without a row adds none, and no figure of a row changes.
	pg_assert_same(array('a', 'b'), array_keys($figures));
	pg_assert_same($did, array_intersect_key($figures['a'], $did));
	pg_assert_same($was, ws_keeper_worth_into($was, array('readings' => array('c' => 1), 'nothing' => array(), 'url' => '')));

	$parts = ws_keeper_summary_parts($figures, $names, array('used' => 1, 'expected' => 0));
	pg_assert_same(array(lang('Did not run')), $parts[2]['lines']);
	pg_assert_contains(ws_keeper_worth_said(1200), implode("\n", $parts[0]['lines']));
	pg_assert_same(array('url' => 'https://shop.example/x', 'text' => lang('Close this duty?')), $parts[0]['link'] ?? null);
	pg_assert_contains(lang('Readings of the records it made') . ': 12', implode("\n", $parts[1]['lines']));
	pg_assert_same(false, isset($parts[1]['link']));

}

function test_site_keeper_worth_mail_leads_to_the_screen()
{
	$html = pg_test_php_run('foreach (array("PG_FUNCTIONS_DIR" => $pg_dir, "URL_SCHEME" => "https://", "HOSTNAME_SETTING" => "shop.example", "PATH" => "/", "SOFTWARE_DIRECTORY" => "pinegrap") as $name => $value) { define($name, $value); }
		function lang($text) { return is_array($text) ? $text["string"] : $text; } function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); } function pg_guest_page_html_attrs() { return ""; }
		require $pg_dir . "/includes/workspace/site_keeper_report.php";
		echo json_encode(array(ws_keeper_report_html("T", array(array("title" => "Write", "lines" => array("x"), "link" => array("url" => "https://shop.example/site_keeper.php?a=\"b", "text" => "<b>Close</b>"))), false)));');

	if ($html === null) {
		return;
	}

	$html = (string) ($html[0] ?? json_encode($html));
	pg_assert_contains('href="https://shop.example/site_keeper.php?a=&quot;b"', $html);
	pg_assert_contains('&lt;b&gt;Close&lt;/b&gt;', $html);
	pg_assert_same(false, strpos($html, '<form'), 'nothing acts from the mail');
}

// Daily summaries ask on the weekday of the report, not every morning.
function test_site_keeper_worth_is_asked_once_a_week()
{
	$monday = gmmktime(9, 0, 0, 3, 9, 2026);
	$day = function ($every, $at) {
		return ws_keeper_worth_day(array('every' => $every, 'day' => 1, 'hour' => 8), 'UTC', $at);
	};

	pg_assert_same(array(true, false, true, true), array($day('daily', $monday), $day('daily', $monday + 86400), $day('weekly', $monday), $day('weekly', $monday + 86400)));
}

function test_site_keeper_worth_card_closes_through_the_keepers_own_act()
{
	$html = ws_keeper_worth_around('<p>screen</p>', array('a1' => array('name' => '<i>Blog</i>', 'tokens' => 1200)));

	pg_assert_same('<p>screen</p>', ws_keeper_worth_around('<p>screen</p>', array()));
	pg_assert_contains('&lt;i&gt;Blog&lt;/i&gt;', $html);
	pg_assert_contains('data-ws-keeper-do="ws_site_keeper_duty_remove" data-key="a1"', $html);
	pg_assert_contains('data-title="', $html, 'it is asked first');
	// The script takes the first root of the page, which has to hold both.
	pg_assert_same(true, strpos($html, 'data-ws-keeper-running') < strpos($html, 'data-ws-keeper-do'));
	pg_assert_same(true, strpos($html, '<p>screen</p>') < strrpos($html, '</div>'));
	pg_assert_contains('data-lost="', $html);
}
