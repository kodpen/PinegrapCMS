<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Site keeper's wakes (includes/workspace/site_keeper_wakes.php)
 * and for the site's look at a keeper that fell silent
 * (site_keeper_silence.php): every allowed wake has a row the engine reads,
 * a start by event that cannot run yet is kept once a duty, and a due wake
 * that never ran is told of, over the change of clocks and a month's end.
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

/**
 * Runs $script with the real files over tables in SQLite: a keeper with one
 * duty "a", whose flow is 8 and whose start box is row 1.
 *
 * @param string $script fills $out
 * @param bool   $open   WS_SITE_KEEPER_OPEN
 * @return mixed $out, null where PHP cannot be started again
 */
function site_keeper_wakes_test_run($script, $open = true)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$ran = pg_test_php_run('define("WS_SITE_KEEPER_OPEN", ' . ($open ? 'true' : 'false') . '); define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
define('TIMEZONE', 'Europe/Berlin'); date_default_timezone_set('Europe/Berlin');
$noon = mktime(12, 0, 0, 3, 11, 2026);
$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE ws_scheduled_actions (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT DEFAULT '', kind TEXT DEFAULT 'action', flow_id INTEGER, channel_id INTEGER DEFAULT 0, note_id INTEGER DEFAULT 0, created_by INTEGER, rules TEXT, action TEXT, follow TEXT DEFAULT '[]', anchor TEXT DEFAULT 'hidden', status TEXT DEFAULT 'active', next_run_at INTEGER DEFAULT 0, last_run_at INTEGER DEFAULT 0, running_at INTEGER DEFAULT 0, updated_by INTEGER DEFAULT 0, created_at INTEGER DEFAULT 0, updated_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE ws_scheduled_queue (id INTEGER PRIMARY KEY AUTOINCREMENT, action_id INTEGER, due_at INTEGER, status TEXT DEFAULT 'waiting', created_at INTEGER DEFAULT 0, taken_at INTEGER DEFAULT 0, context TEXT)");
$pdo->exec("CREATE TABLE ws_scheduled_runs (id INTEGER PRIMARY KEY AUTOINCREMENT, action_id INTEGER, started_at INTEGER, status TEXT)");
$pdo->exec("CREATE TABLE ws_flow_runs (id INTEGER PRIMARY KEY AUTOINCREMENT, flow_id INTEGER, status TEXT, started_at INTEGER)");
$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, flow_id INTEGER, run_id INTEGER DEFAULT 1, status TEXT, trial INTEGER DEFAULT 0, created_at INTEGER, finished_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE ws_flows (id INTEGER, name TEXT, owner_id INTEGER, status TEXT, graph TEXT, version_id INTEGER DEFAULT 1)");
$pdo->exec("CREATE TABLE ws_site_keeper_wakes (duty TEXT, due_at INTEGER, status TEXT)");
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return is_array($text) ? preg_replace_callback('/\{var:(\d)\}/', function ($m) use ($text) { return ((array) $text['vars'])[$m[1] - 1]; }, $text['string'] ?? '') : $text; }
function db($sql) { return $GLOBALS['pdo']->exec($sql) !== false; }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
require $pg_dir . '/includes/workspace/scheduled.php';
function pg_schema_has() { return true; }
function ws_day_off($day) { return (date('N', strtotime($day)) > 5) ? 'weekend' : ''; }
function ws_flow_anchor_normalize($kind, $config) { unset($config['type'], $config['day']); return $config; }
function ws_flow_anchor_check($viewer, $kind, $config) {
	if ($kind === 'event') { return ($config['event'] === 'gone') ? array('ok' => false, 'error' => 'gone', 'rule' => null, 'next_run_at' => 0) : array('ok' => true, 'error' => '', 'rule' => array('type' => 'event') + $config, 'next_run_at' => 0); }
	$rule = array('type' => 'at') + $config;
	return array('ok' => true, 'error' => '', 'rule' => $rule, 'next_run_at' => ws_scheduled_next_run($rule, $GLOBALS['now'] - 1));
}
function ws_flow_graph_of($row) { return array('nodes' => array(array('id' => $row['graph'], 'kind' => 'assist'))); }
function ws_keeper_plan_duty($plan, $key) { return $plan[$key] ?? null; }
require $pg_dir . '/includes/workspace/site_keeper_duties.php';
// The allowance is asked, not tried: site_keeper_allowance.php has its own tests.
function pg_code_version() { return '1.0'; }
function pg_extract_archive_claim($parent) { return $GLOBALS['updating'] ?? null; }
function pg_extract_archive_claimed($claim, $key, $now) { return (bool) $claim; }
function ws_keeper_start_waits($graph, $now) { return ($GLOBALS['spent'] === '') ? '' : 'It is spent.'; }
function ws_keeper_allowance($keeper, $now) { return array('spent' => $GLOBALS['spent'] === 'share', 'ends_at' => strtotime('tomorrow', $now)); }
function db_item($sql) { return strpos($sql, 'ws_site_keepers') ? (isset($GLOBALS['skips']) ? array_fill_keys(array('share', 'allowed_by', 'allowed_at', 'created_by', 'created_at', 'updated_by', 'updated_at', 'ended_at', 'permission', 'report'), 0) + array('id' => 4, 'living' => 1, 'state' => 'set_up', 'assistant' => 'ai') : null) : (db_items($sql)[0] ?? null); }
eval(str_replace(array('<?php', "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');", "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_week.php');"), '', (string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_wakes.php')));
// What is skipped has its own tests (site_keeper_week_screen_test.php).
function ws_keeper_skips($id) { return array('skips' => $GLOBALS['skips'] ?? array()); }
function ws_keeper_wake_unskipped($rows, $skips) { return array_sum($skips) + count($rows); }
eval(str_replace(array('<?php', "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_wakes.php');"), '', (string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_silence.php')));
$keeper_id = PG_SITE_KEEPER_ID;
$pdo->exec("INSERT INTO ws_flows VALUES (8, 'Watch the orders', $keeper_id, 'live', 'd_a', 1)");
$viewer = array('id' => $keeper_id, 'role' => 2, 'report_channel' => 12);
function at($repeat, $more = array()) { return $more + array('type' => 'at', 'repeat' => $repeat, 'every' => 1, 'time' => '08:30'); }
function anchor($rule, $set = array()) {
	$row = $set + array('flow_id' => 8, 'created_by' => PG_SITE_KEEPER_ID, 'rules' => json_encode(array($rule)), 'status' => 'active', 'updated_at' => 0);
	$GLOBALS['pdo']->prepare('INSERT INTO ws_scheduled_actions (' . implode(',', array_keys($row)) . ') VALUES (' . implode(',', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
	return (int) $GLOBALS['pdo']->lastInsertId();
}
$order = array('type' => 'event', 'event' => 'order.created', 'status' => '', 'page_id' => 0, 'channel_id' => 0);
$now = $noon; $out = array();
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_false(is_array($ran) && isset($ran['error']), substr((string) ($ran['error'] ?? ''), 0, 1500));
	}

	return $ran;
}

// The start box takes one wake; each other one has a row of its own that the
// engine reads as it reads the start box's.
function test_site_keeper_every_allowed_wake_has_its_row()
{
	$out = site_keeper_wakes_test_run(<<<'PHP'
anchor(at('daily'));
$plan = array('duties' => array(array('key' => 'a')), 'a' => array('key' => 'a', 'wakes' => array($order, at('daily'), at('weekly', array('days' => array(5))))));
$out['made'] = ws_site_keeper_wakes_sync($viewer, $plan, $now);
$rows = function () { return array_map(function ($row) { $rule = json_decode($row['rules'], true)[0]; return array((int) $row['id'], $rule['event'] ?? $rule['repeat'], $row['status'], (int) $row['next_run_at'], (int) $row['flow_id'], (int) $row['created_by'] === PG_SITE_KEEPER_ID, $row['anchor']); }, db_items("SELECT * FROM ws_scheduled_actions ORDER BY id")); };
$out['rows'] = $rows();
// The next day nothing changed: no row is written, the day it counts from neither.
$now += 86400;
ws_site_keeper_wakes_sync($viewer, $plan, $now);
$out['again'] = $rows() === $out['rows'];
$out['next'] = ws_site_keeper_next_wakes() === array('a' => mktime(8, 30, 0, 3, 13, 2026));
$skips = array('a' => array(mktime(8, 30, 0, 3, 13, 2026)), 'gone' => array(5));
$out['skipped'] = ws_site_keeper_next_wakes() === array('a' => mktime(8, 30, 0, 3, 13, 2026) + 1);
$skips = array('a' => array(5));
$out['other'] = ws_site_keeper_next_wakes() === array('a' => mktime(8, 30, 0, 3, 13, 2026));
$out['rules'] = array_map(function ($wakes) { return array_map(function ($wake) { return array($wake['row'], $wake['rule']['repeat'], $wake['rule']['date'], $wake['next_at'] === ws_scheduled_next_run($wake['rule'], $GLOBALS['now'])); }, $wakes); }, ws_site_keeper_wake_rules());
// Paused with the flow, and on again.
db("UPDATE ws_scheduled_actions SET status = 'paused'"); db("UPDATE ws_scheduled_actions SET status = 'active' WHERE id = 1");
ws_site_keeper_wakes_sync($viewer, $plan, $now);
$out['resumed'] = array_column($rows(), 2);
// A wake less: its row ends, and a new one takes it over.
$plan['a']['wakes'] = array(at('daily'), $order);
ws_site_keeper_wakes_sync($viewer, $plan, $now);
$out['less'] = array_column($rows(), 2);
$plan['a']['wakes'] = array(at('daily'), $order, at('hourly', array('every' => 6, 'time' => '00:00')));
ws_site_keeper_wakes_sync($viewer, $plan, $now);
$out['more'] = array_map(function ($row) { return array($row[1], $row[2]); }, $rows());
// One the site cannot make is said, and the others go on.
$plan['a']['wakes'] = array(at('daily'), array('event' => 'gone') + $order, $order);
$out['refused'] = ws_site_keeper_wakes_sync($viewer, $plan, $now);
$out['one'] = array_column($rows(), 2);
$out['friday'] = mktime(8, 30, 0, 3, 13, 2026);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('a' => 0), $out['made']);
	pg_assert_same(array(array(1, 'daily', 'active', 0, 8, true, 'hidden'), array(2, 'order.created', 'active', 0, 8, true, 'hidden'), array(3, 'weekly', 'active', $out['friday'], 8, true, 'hidden')), $out['rows']);
	pg_assert_true($out['again'], 'an unchanged duty writes nothing');
	pg_assert_same(array('a' => array(array(3, 'weekly', '2026-03-11', true))), $out['rules'], 'the rule gives its next time');
	pg_assert_true($out['next'], 'the soonest time of a duty; an event has none');
	pg_assert_true($out['skipped'], 'a skipped start is none');
	pg_assert_true($out['other'], 'another skipped time changes nothing');
	pg_assert_same(array('active', 'active', 'active'), $out['resumed']);
	pg_assert_same(array('active', 'active', 'cancelled'), $out['less']);
	pg_assert_same(array(array('daily', 'active'), array('order.created', 'active'), array('hourly', 'active')), $out['more'], 'the ended row is used again');
	pg_assert_same(array('a' => 1), $out['refused']);
	pg_assert_same(array('active', 'active', 'cancelled'), $out['one']);
}

// A duty with three wakes through what a flow meets: the start box's row stays
// the one a publish rewrites, a pause and an end reach all three, and no list
// or count of a person has one of them.
function test_site_keeper_three_wakes_go_with_their_duty()
{
	$out = site_keeper_wakes_test_run(<<<'PHP'
$source = (string) file_get_contents($pg_dir . '/includes/workspace/flow_anchors.php') . (string) file_get_contents($pg_dir . '/includes/workspace/flows.php');
foreach (preg_split('/^(?=function |\/\*\*)/m', $source) as $part) {
	if (preg_match('/^function (ws_flow_anchor|ws_flow_anchor_sync|ws_flow_anchor_set_status|ws_flows_scheduled_rows)\(/', $part)) { eval($part); }
}
$pdo->exec("ALTER TABLE ws_scheduled_actions ADD COLUMN then_action TEXT"); $pdo->exec("ALTER TABLE ws_scheduled_actions ADD COLUMN message_id INTEGER DEFAULT 0");
pg_test_sqlite_function($pdo, 'IF', function ($when, $yes, $no) { return $when ? $yes : $no; });
function ws_flows_ready() { return true; }
function ws_enabled() { return true; }
function ws_flows_scheduled($viewer) { return true; }
function ws_flows_scheduled_groups($rows) { return array('refused' => $rows); }
function ws_flow_trigger_node($graph) { return $graph['start']; }
function ws_flow_anchor_kinds() { return array('schedule' => 1, 'event' => 1); }
function rows() { return array_map(function ($row) { $rule = json_decode($row['rules'], true)[0]; return ($rule['event'] ?? $rule['repeat']) . ' ' . $row['status']; }, db_items("SELECT * FROM ws_scheduled_actions WHERE flow_id = 8 ORDER BY id")); }
$flow = db_items("SELECT * FROM ws_flows")[0];
$start = function ($repeat) { return array('start' => array('kind' => 'schedule', 'config' => array('date' => '2026-03-11') + at($repeat))); };
$weekly = at('weekly', array('days' => array(5)));
$plan = array('duties' => array(array('key' => 'a')), 'a' => array('key' => 'a', 'wakes' => array(at('daily'), $order, $weekly)));
$sync = function () use (&$plan, $viewer) { ws_site_keeper_wakes_sync($viewer, $plan, $GLOBALS['now']); return rows(); };
ws_flow_anchor_sync($viewer, $flow, $start('daily')); $out['published'] = $sync();
ws_flow_anchor_sync($viewer, $flow, $start('hourly')); $out['published anew'] = rows();
ws_flow_anchor_set_status(8, 'paused'); $out['paused'] = rows();
ws_flow_anchor_sync($viewer, $flow, $start('hourly')); $plan['a']['wakes'][0] = at('hourly'); $out['resumed'] = $sync();
$plan['a']['wakes'] = array(at('hourly'), $weekly); $out['narrowed'] = $sync();
ws_flow_anchor_set_status(8, 'paused'); ws_flow_anchor_sync($viewer, $flow, $start('hourly')); $out['narrowed, on again'] = $sync();
$out['lists'] = array(ws_scheduled_targets($viewer), ws_flows_scheduled_rows(array('role' => 0, 'id' => 1, 'member' => true) + $viewer), ws_scheduled_list(array('role' => 0, 'id' => 1, 'member' => true) + $viewer), array_filter(array(ws_scheduled_action(1), ws_scheduled_action(2), ws_scheduled_action(3))));
ws_flow_anchor_set_status(8, 'cancelled'); $out['removed'] = rows();
db("UPDATE ws_flows SET owner_id = 5");
$out['a person'] = array(ws_site_keeper_wakes_write($viewer, db_items("SELECT * FROM ws_flows")[0], array($order), $now), rows() === $out['removed']);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'published'          => array('daily active', 'order.created active', 'weekly active'),
		'published anew'     => array('hourly active', 'order.created active', 'weekly active'),
		'paused'             => array('hourly paused', 'order.created paused', 'weekly paused'),
		'resumed'            => array('hourly active', 'order.created active', 'weekly active'),
		'narrowed'           => array('hourly active', 'order.created cancelled', 'weekly active'),
		'narrowed, on again' => array('hourly active', 'order.created cancelled', 'weekly active'),
		'lists'              => array(array(), array('refused' => 0), array(), array()),
		'removed'            => array('hourly cancelled', 'order.created cancelled', 'weekly cancelled'),
		'a person'           => array(1, true),
	), $out);
}

// Thirty orders while the duty works, or after its share is used up: one
// start is kept and the others end, so the duty runs once when it may.
function test_site_keeper_keeps_one_start_by_event()
{
	$out = site_keeper_wakes_test_run(<<<'PHP'
$anchor = ws_scheduled_decode(array('id' => anchor($order)) + db_items("SELECT * FROM ws_scheduled_actions WHERE id = 1")[0]);
$other = anchor(array('event' => 'form.submitted') + $order);
$start = function ($action_id = 1) { db("INSERT INTO ws_scheduled_queue (action_id, due_at, status) VALUES ($action_id, " . $GLOBALS['now'] . ", 'taken')"); return db_items("SELECT * FROM ws_scheduled_queue ORDER BY id DESC LIMIT 1")[0]; };
$out['free'] = ws_site_keeper_start_kept($start(), $anchor, 0, $now);
db("UPDATE ws_scheduled_queue SET status = 'done'");
foreach (array(1, 1, $other) as $id) { $out['held'][] = ws_site_keeper_start_kept($start($id), $anchor, $now + 300, $now); }
$out['rows'] = array_map(function ($row) use ($now) { return array($row['status'], $row['due_at'] - $now); }, db_items("SELECT status, due_at FROM ws_scheduled_queue ORDER BY id"));
// The kept one is taken again while the duty still may not: it stays.
db("UPDATE ws_scheduled_queue SET status = 'taken' WHERE status = 'waiting'");
$now += 300;
ws_site_keeper_start_kept(db_items("SELECT * FROM ws_scheduled_queue WHERE status = 'taken'")[0], $anchor, $now + 300, $now);
$out['later'] = array_column(db_items("SELECT status FROM ws_scheduled_queue ORDER BY id"), 'status');
// What holds the next start: a job at work while its run is open (one that
// only waits for a person holds nothing, also in a run of this hour), a run that began this minute, and what is spent.
function ws_flow_version($id) { return array('graph' => 'd_a'); }
$flow = db_items("SELECT * FROM ws_flows")[0]; $spent = '';
$until = function () use ($flow, $now) { return ws_site_keeper_start_until($flow, $now) - $now; };
$free = function () use ($flow, $now) { return ws_site_keeper_start_until($flow, $now); };
db("INSERT INTO ws_flow_runs (id, flow_id, status, started_at) VALUES (1, 8, 'done', 5), (2, 9, 'running', $now)");
db("INSERT INTO ws_assist_jobs (flow_id, status, created_at) VALUES (8, 'running', 5)");
$out['until'][] = $free();
db("UPDATE ws_flow_runs SET status = 'waiting' WHERE id = 1"); $out['until'][] = $until();
db("UPDATE ws_assist_jobs SET status = 'waiting'"); $out['until'][] = $free();
db("UPDATE ws_flow_runs SET started_at = $now WHERE id = 1"); $out['until'][] = $free();
db("UPDATE ws_flow_runs SET started_at = 5 WHERE id = 1"); db("DELETE FROM ws_assist_jobs"); $out['until'][] = $free();
db("UPDATE ws_flow_runs SET started_at = $now WHERE id = 1"); $out['until'][] = $until();
db("DELETE FROM ws_flow_runs");
$updating = true; $out['until'][] = $until(); $updating = null;
$spent = 'share'; $out['until'][] = $until(); $spent = 'licence'; $out['until'][] = $until();
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(false, $out['free'], 'nothing holds it: the start goes on');
	pg_assert_same(array(true, true, true), $out['held']);
	pg_assert_same(array(array('done', 0), array('waiting', 300), array('dropped', 0), array('dropped', 0)), $out['rows'], 'one a duty, whichever wake heard it');
	pg_assert_same(array('done', 'waiting', 'dropped', 'dropped'), $out['later']);
	pg_assert_same(array(0, 300, 0, 0, 0, 300, 300, 42900, 3600), $out['until'], 'a job whose run ended holds nothing; the share comes back at midnight, 11 hours and 55 minutes on');
}

// When a due wake counts as missed: once two more of its times passed, six
// hours at least.
function test_site_keeper_wake_is_missed_after_twice_its_rhythm()
{
	$out = site_keeper_wakes_test_run(<<<'PHP'
$day = function ($m, $d, $h = 12, $i = 0, $y = 2026) { return mktime($h, $i, 0, $m, $d, $y); };
$from = function ($rule) { return $rule + array('date' => '2026-01-01'); };
$missed = function ($rule, $since) use ($from) { $at = ws_site_keeper_missed_at($from($rule), $since); return $at ? date('Y-m-d H:i', $at) : ''; };
$out['quarter'] = $missed(at('minutes', array('every' => 15)), $day(3, 11, 12, 1));
$out['daily'] = $missed(at('daily'), $day(3, 11));
$out['weekly'] = $missed(at('weekly', array('days' => array(1))), $day(3, 11));
$out['monthly'] = $missed(array('date' => '2025-12-31') + at('monthly'), $day(2, 1));
// Friday's wake is followed by Monday's.
$out['workdays'] = $missed(at('workdays'), $day(3, 12));
// The night the clock goes on, and the one it goes back.
$out['spring'] = $missed(at('daily', array('time' => '02:30')), $day(3, 28));
$out['autumn'] = $missed(at('daily', array('time' => '02:30')), $day(10, 24));
$out['over'] = $missed(array('until' => '2026-02-01') + at('daily'), $day(3, 11));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'quarter'  => '2026-03-11 18:15',
		'daily'    => '2026-03-14 08:30',
		'weekly'   => '2026-03-30 08:30',
		'monthly'  => '2026-04-30 08:30',
		'workdays' => '2026-03-17 08:30',
		'spring'   => '2026-03-31 02:30',
		'autumn'   => '2026-10-27 02:30',
		'over'     => '',
	), $out);
}

function test_site_keeper_silence_is_told_and_its_reasons_are_not()
{
	$out = site_keeper_wakes_test_run(<<<'PHP'
$id = anchor(array('date' => '2026-01-01') + at('daily'), array('updated_at' => $noon - 10 * 86400));
anchor($order);
$ask = function () { return ws_site_keeper_silent($GLOBALS['now']); };
$out['never'] = $ask(); $out['due'] = mktime(8, 30, 0, 3, 2, 2026);
db("INSERT INTO ws_assist_jobs (flow_id, status, trial, created_at) VALUES (8, 'done', 1, " . ($now - 60) . ")");
$out['a try is no wake'] = count($ask());
db("INSERT INTO ws_scheduled_runs (action_id, started_at, status) VALUES ($id, " . ($now - 86400) . ", 'failed')");
$out['a failed start is none'] = count($ask());
db("INSERT INTO ws_flow_runs (id, flow_id, status, started_at) VALUES (1, 8, 'waiting', " . ($now - 9 * 86400) . ")");
foreach (array(
	'ran' => "INSERT INTO ws_assist_jobs (flow_id, status, created_at) VALUES (8, 'done', " . ($now - 86400) . ")",
	'works' => "INSERT INTO ws_assist_jobs (flow_id, status, created_at) SELECT 8, 'running', " . ($now - 9 * 86400) . " FROM ws_flow_runs WHERE id = 1",
	'only waits' => "INSERT INTO ws_assist_jobs (flow_id, status, created_at) SELECT 8, 'waiting', " . ($now - 9 * 86400) . " FROM ws_flow_runs WHERE id = 1",
	'was decided' => "INSERT INTO ws_assist_jobs (flow_id, status, created_at, finished_at) VALUES (8, 'done', " . ($now - 9 * 86400) . ", " . ($now - 3600) . ")",
	'begins' => "INSERT INTO ws_flow_runs (flow_id, status, started_at) VALUES (8, 'running', " . ($now - 60) . ")",
	'skipped with a reason' => "INSERT INTO ws_scheduled_runs (action_id, started_at, status) VALUES ($id, " . ($now - 86400) . ", 'skipped')",
	'on again since' => "UPDATE ws_scheduled_actions SET updated_at = " . ($now - 3600),
	'paused' => "UPDATE ws_scheduled_actions SET status = 'paused'",
	'flow paused' => "UPDATE ws_flows SET status = 'paused'",
) as $why => $sql) { $pdo->beginTransaction(); db($sql); $out[$why] = count($ask()); $pdo->rollBack(); }
$out['last'] = count($ask());
// A single wake that nobody took: six hours past its time.
db("UPDATE ws_scheduled_actions SET status = 'paused'");
db("INSERT INTO ws_site_keeper_wakes VALUES ('a', " . ($now - 21600) . ", 'waiting'), ('gone', 5, 'waiting'), ('a', 5, 'ran')"); $out['single, six hours'] = count($ask());
$now++; $out['single, longer'] = count($ask());
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('name' => 'Watch the orders', 'due_at' => $out['due'])), $out['never']);
	unset($out['never'], $out['due']);
	pg_assert_same(array('a try is no wake' => 1, 'a failed start is none' => 1, 'ran' => 0, 'works' => 0, 'only waits' => 1, 'was decided' => 0, 'begins' => 0, 'skipped with a reason' => 0, 'on again since' => 0, 'paused' => 0, 'flow paused' => 0, 'last' => 1, 'single, six hours' => 0, 'single, longer' => 1), $out);
}

// The look at the mails: nothing on a site with no keeper at work, every ten
// minutes at most on one that has it.
function test_site_keeper_look_is_made_every_ten_minutes()
{
	$script = <<<'PHP'
$config = array(); $sent = array();
$pdo->exec("CREATE TABLE ws_site_keepers (id INTEGER PRIMARY KEY, living INTEGER, state TEXT, allowed_at INTEGER)");
function pg_config_text($name) { return $GLOBALS['config'][$name] ?? ''; }
function pg_config_text_claim($name, $was, $value) { if (pg_config_text($name) !== $was) { return false; } $GLOBALS['config'][$name] = $value; return true; }
$look = str_replace(array('<?php', 'require_once(PG_FUNCTIONS_DIR'), array('', '(string) (PG_FUNCTIONS_DIR'), (string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_look.php'));
function ws_keeper_permission($keeper) { return array('trial_until' => 77); }
function ws_keeper_tools_look($keeper, $now) {}
function ws_keeper_seen_look($keeper, $now) {}
$beats = 0;
function pg_keeper_beat($now) { $GLOBALS['beats']++; }
function ws_keeper_trial_mail($keeper, $actor, $until, $now) { $GLOBALS['sent'][] = array('trial', $actor === PG_SITE_KEEPER_ID, $until); }
function ws_keeper_summary_send($keeper, $actor, $until, $now) { $GLOBALS['sent'][] = array('summary', $actor === PG_SITE_KEEPER_ID, $until); }
function ws_keeper_watch_mail($keeper, $now) { }
eval($look);
foreach (array(0, 60, 599, 600, 660, -3600) as $later) { $out['looked'][] = ws_site_keeper_look($now + $later); }
$out['sent'] = array_slice($sent, 0, 2);
$out['beats'] = $beats;
define('WORKSPACE_ENABLED', true);
$out['works'][] = pg_site_keeper_works();
foreach (array("INSERT INTO ws_site_keepers VALUES (1, NULL, 'ended', 5)", "INSERT INTO ws_site_keepers VALUES (2, 1, 'set_up', 0)", "UPDATE ws_site_keepers SET allowed_at = 5", "UPDATE ws_site_keepers SET state = 'paused' WHERE id = 2") as $sql) { db($sql); $out['works'][] = pg_site_keeper_works(); }
PHP;
	$out = site_keeper_wakes_test_run($script);
	$shut = site_keeper_wakes_test_run($script, false);

	if (($out === null) || ($shut === null)) {
		return;
	}

	pg_assert_same(array(true, false, false, true, false, true), $out['looked'], 'a clock set back holds nothing up');
	pg_assert_same(array(array('trial', true, 77), array('summary', true, 77)), $out['sent']);
	pg_assert_same(array(false, false, false, true, false), $out['works'], 'none, ended, not allowed, at work, paused');
	pg_assert_same(array($out['looked'], array(), $out['beats']), array($shut['looked'], $shut['sent'], $shut['beats']), 'one whose line says false mails nothing, and the site is still heard of');
}

// A flow that starts at a time and was started by an event has the event's
// record, and its words count as words from outside.
function test_site_keeper_wake_by_event_brings_the_events_words()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/outside_words.php');

	$flow = array('id' => 8, 'name' => 'Watch the orders', 'channel_id' => 0);
	$box = array('id' => 'start', 'kind' => 'schedule', 'config' => array());
	$timed = ws_flow_anchor_context($flow, $box, array('run_id' => 3));
	$heard = ws_flow_anchor_context($flow, $box, array('run_id' => 4, 'event' => 'comment.created', 'event_payload' => array('comment_id' => 9)));

	pg_assert_same(array('schedule', 'event'), array($timed['trigger'], $heard['trigger']));
	pg_assert_same(array(false, true), array(ws_outside_words_start(array(), $timed, array(), 'Look at the orders', ''), ws_outside_words_start(array(), $heard, array(), 'Look at the orders', '')));
	pg_assert_same('event', ws_flow_anchor_started_by('event', array('event' => 'order.created')));
	pg_assert_same('mention', ws_flow_anchor_started_by('mention', array('event' => 'workspace.flow.mentioned')), 'another kind of start stays what it is');
	pg_assert_same('schedule', ws_flow_anchor_started_by('event', array('start_key' => 'wake:7')), 'a single wake is a time');
}

function test_site_keeper_silence_alert_is_the_administrators()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_silence.php');

	pg_assert_same(array(true, false, false, false), array_map(function ($role) {
		return pg_ops_alert_visible('site_keeper_silent', $role, true);
	}, array(0, 1, 2, 3)));
	pg_assert_same('pg_ops_alerts_check_site_keeper', pg_ops_alert_sources()['site_keeper']);
	pg_assert_same('', ws_site_keeper_silence_text(array()));

	$text = ws_site_keeper_silence_text(array_fill(0, 5, array('name' => 'Watch the orders', 'due_at' => 1773216000)));
	pg_assert_same(3, substr_count($text, 'Watch the orders'));
	pg_assert_true(strpos($text, '2 ') !== false, 'the others are counted');
}
