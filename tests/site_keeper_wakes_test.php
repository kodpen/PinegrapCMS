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
 * @return mixed $out, null where PHP cannot be started again
 */
function site_keeper_wakes_test_run($script)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
define('TIMEZONE', 'Europe/Berlin'); date_default_timezone_set('Europe/Berlin');
$noon = mktime(12, 0, 0, 3, 11, 2026);
$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE ws_scheduled_actions (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT DEFAULT '', kind TEXT DEFAULT 'action', flow_id INTEGER, channel_id INTEGER DEFAULT 0, note_id INTEGER DEFAULT 0, created_by INTEGER, rules TEXT, action TEXT, follow TEXT DEFAULT '[]', anchor TEXT DEFAULT 'hidden', status TEXT DEFAULT 'active', next_run_at INTEGER DEFAULT 0, last_run_at INTEGER DEFAULT 0, running_at INTEGER DEFAULT 0, updated_by INTEGER DEFAULT 0, created_at INTEGER DEFAULT 0, updated_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE ws_scheduled_queue (id INTEGER PRIMARY KEY AUTOINCREMENT, action_id INTEGER, due_at INTEGER, status TEXT DEFAULT 'waiting', created_at INTEGER DEFAULT 0, taken_at INTEGER DEFAULT 0, context TEXT)");
$pdo->exec("CREATE TABLE ws_scheduled_runs (id INTEGER PRIMARY KEY AUTOINCREMENT, action_id INTEGER, started_at INTEGER, status TEXT)");
$pdo->exec("CREATE TABLE ws_flow_runs (id INTEGER PRIMARY KEY AUTOINCREMENT, flow_id INTEGER, status TEXT, started_at INTEGER)");
$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, flow_id INTEGER, status TEXT, trial INTEGER DEFAULT 0, created_at INTEGER)");
$pdo->exec("CREATE TABLE ws_flows (id INTEGER, name TEXT, owner_id INTEGER, status TEXT, graph TEXT)");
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
require $pg_dir . '/includes/workspace/site_keeper_wakes.php';
require $pg_dir . '/includes/workspace/site_keeper_silence.php';
$keeper_id = PG_SITE_KEEPER_ID;
$pdo->exec("INSERT INTO ws_flows VALUES (8, 'Watch the orders', $keeper_id, 'live', 'd_a')");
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
	pg_assert_same(array('active', 'active', 'active'), $out['resumed']);
	pg_assert_same(array('active', 'active', 'cancelled'), $out['less']);
	pg_assert_same(array(array('daily', 'active'), array('order.created', 'active'), array('hourly', 'active')), $out['more'], 'the ended row is used again');
	pg_assert_same(array('a' => 1), $out['refused']);
	pg_assert_same(array('active', 'active', 'cancelled'), $out['one']);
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
// A job of the duty that works or waits holds the next start.
db("INSERT INTO ws_assist_jobs (flow_id, status, created_at) VALUES (8, 'done', 5), (9, 'running', 5)");
$out['until'][] = ws_site_keeper_start_until(8, $now);
db("INSERT INTO ws_assist_jobs (flow_id, status, created_at) VALUES (8, 'waiting', 5)");
$out['until'][] = ws_site_keeper_start_until(8, $now) - $now;
// So does a run that began this minute, whose box the next tick starts.
db("DELETE FROM ws_assist_jobs");
db("INSERT INTO ws_flow_runs (flow_id, status, started_at) VALUES (8, 'running', $now)");
$out['until'][] = ws_site_keeper_start_until(8, $now) - $now;
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(false, $out['free'], 'nothing holds it: the start goes on');
	pg_assert_same(array(true, true, true), $out['held']);
	pg_assert_same(array(array('done', 0), array('waiting', 300), array('dropped', 0), array('dropped', 0)), $out['rows'], 'one a duty, whichever wake heard it');
	pg_assert_same(array('done', 'waiting', 'dropped', 'dropped'), $out['later']);
	pg_assert_same(array(0, 300, 300), $out['until']);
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
foreach (array(
	'ran' => "INSERT INTO ws_assist_jobs (flow_id, status, created_at) VALUES (8, 'done', " . ($now - 86400) . ")",
	'works' => "INSERT INTO ws_assist_jobs (flow_id, status, created_at) VALUES (8, 'waiting', " . ($now - 9 * 86400) . ")",
	'begins' => "INSERT INTO ws_flow_runs (flow_id, status, started_at) VALUES (8, 'running', " . ($now - 60) . ")",
	'skipped with a reason' => "INSERT INTO ws_scheduled_runs (action_id, started_at, status) VALUES ($id, " . ($now - 86400) . ", 'skipped')",
	'on again since' => "UPDATE ws_scheduled_actions SET updated_at = " . ($now - 3600),
	'paused' => "UPDATE ws_scheduled_actions SET status = 'paused'",
	'flow paused' => "UPDATE ws_flows SET status = 'paused'",
) as $why => $sql) { $pdo->beginTransaction(); db($sql); $out[$why] = count($ask()); $pdo->rollBack(); }
$out['last'] = count($ask());
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(array('name' => 'Watch the orders', 'due_at' => $out['due'])), $out['never']);
	unset($out['never'], $out['due']);
	pg_assert_same(array('a try is no wake' => 1, 'a failed start is none' => 1, 'ran' => 0, 'works' => 0, 'begins' => 0, 'skipped with a reason' => 0, 'on again since' => 0, 'paused' => 0, 'flow paused' => 0, 'last' => 1), $out);
}

// The look at the mails: nothing on a site with no keeper at work, every ten
// minutes at most on one that has it.
function test_site_keeper_look_is_made_every_ten_minutes()
{
	$out = site_keeper_wakes_test_run(<<<'PHP'
$config = array(); $sent = array();
$pdo->exec("CREATE TABLE ws_site_keepers (id INTEGER PRIMARY KEY, living INTEGER, state TEXT, allowed_at INTEGER)");
function db_item($sql) { return db_items($sql)[0] ?? null; }
function pg_config_text($name) { return $GLOBALS['config'][$name] ?? ''; }
function pg_config_text_claim($name, $was, $value) { if (pg_config_text($name) !== $was) { return false; } $GLOBALS['config'][$name] = $value; return true; }
$look = str_replace(array('<?php', 'require_once(PG_FUNCTIONS_DIR'), array('', '(string) (PG_FUNCTIONS_DIR'), (string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_look.php'));
function ws_keeper_permission($keeper) { return array('trial_until' => 77); }
function ws_keeper_trial_mail($keeper, $actor, $until, $now) { $GLOBALS['sent'][] = array('trial', $actor === PG_SITE_KEEPER_ID, $until); }
function ws_keeper_summary_send($keeper, $actor, $until, $now) { $GLOBALS['sent'][] = array('summary', $actor === PG_SITE_KEEPER_ID, $until); }
eval($look);
foreach (array(0, 60, 599, 600, 660, -3600) as $later) { $out['looked'][] = ws_site_keeper_look($now + $later); }
$out['sent'] = array_slice($sent, 0, 2);
define('WORKSPACE_ENABLED', true);
$out['works'][] = pg_site_keeper_works();
foreach (array("INSERT INTO ws_site_keepers VALUES (1, NULL, 'ended', 5)", "INSERT INTO ws_site_keepers VALUES (2, 1, 'set_up', 0)", "UPDATE ws_site_keepers SET allowed_at = 5", "UPDATE ws_site_keepers SET state = 'paused' WHERE id = 2") as $sql) { db($sql); $out['works'][] = pg_site_keeper_works(); }
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, false, false, true, false, true), $out['looked'], 'a clock set back holds nothing up');
	pg_assert_same(array(array('trial', true, 77), array('summary', true, 77)), $out['sent']);
	pg_assert_same(array(false, false, false, true, false), $out['works'], 'none, ended, not allowed, at work, paused');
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
