<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the single wakes a run of the Site keeper sets for its duty
 * (includes/workspace/site_keeper_single_wakes.php): their limits, one for a
 * matter, taken once, what a pause and an end do to them, and that a note
 * written after words from outside keeps that mark.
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
 * Runs $script with the real file over tables in SQLite: a keeper (3) with
 * the duty "a", flow 8, at noon on 11 March 2026 in Berlin.
 *
 * @param string $script fills $out
 * @return mixed $out, null where PHP cannot be started again
 */
function site_keeper_single_wakes_test_run($script)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
date_default_timezone_set('Europe/Berlin');
$now = mktime(12, 0, 0, 3, 11, 2026); $config = array(); $said = array(); $held = 0; $box = true;
$pdo = pg_test_sqlite(array('CONCAT' => function () { return implode('', func_get_args()); }));
$pdo->exec("CREATE TABLE ws_site_keeper_wakes (id INTEGER PRIMARY KEY AUTOINCREMENT, keeper_id INTEGER, duty TEXT, matter TEXT, living INTEGER DEFAULT 1, note TEXT, outside INTEGER DEFAULT 0, chain INTEGER DEFAULT 0, due_at INTEGER, status TEXT, job_id INTEGER DEFAULT 0, run_id INTEGER DEFAULT 0, created_at INTEGER DEFAULT 0, taken_at INTEGER DEFAULT 0, ended_at INTEGER DEFAULT 0, ended_by INTEGER DEFAULT 0, UNIQUE (keeper_id, matter, living))");
$pdo->exec("CREATE TABLE ws_flow_runs (id INTEGER PRIMARY KEY AUTOINCREMENT, flow_id INTEGER, start_key TEXT, status TEXT, UNIQUE (flow_id, start_key))");
$pdo->exec("CREATE TABLE ws_site_keepers (id INTEGER, living INTEGER)"); $pdo->exec("INSERT INTO ws_site_keepers VALUES (3, 1)");
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return $text; }
function pg_schema_has() { return true; }
function db($sql) { $GLOBALS['changed'] = $GLOBALS['pdo']->exec(preg_replace('/(^DELETE .*) LIMIT \d+$/s', '$1', $sql)); }
function db_q($sql, $values) { try { $done = $GLOBALS['pdo']->prepare($sql); $done->execute($values); } catch (PDOException $e) { if (strpos($e->getMessage(), 'UNIQUE') === false) { throw $e; } $GLOBALS['changed'] = -1; return false; } $GLOBALS['changed'] = $done->rowCount(); return $done; }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function pg_config_text($name) { return $GLOBALS['config'][$name] ?? ''; }
function pg_config_text_save($name, $value) { $GLOBALS['config'][$name] = $value; return true; }
function log_activity($text) { $GLOBALS['said'][] = $text; }
function ws_site_keeper_may($viewer) { return is_array($viewer) && ($viewer['role'] === 0); }
function ws_site_keeper_acts($keeper) { return $keeper['state'] === 'set_up'; }
function ws_site_keeper() { return $GLOBALS['keeper']; }
function ws_site_keeper_live_flows() { return array('a' => array('id' => 8)); }
function ws_flow_run_open($status) { return in_array($status, array('running', 'waiting'), true); }
function ws_flow_anchor($id) { return array('id' => 1); }
function ws_site_keeper_start_until($flow, $now) { return $GLOBALS['held'] ? $now + $GLOBALS['held'] : 0; }
// The engine: writes the run under the key it is given, unless the start box is busy.
function ws_scheduled_execute($id, $by_hand, $context) { if ($GLOBALS['box']) { db_q("INSERT INTO ws_flow_runs (flow_id, start_key, status) VALUES (8, ?, 'running')", array($context['start_key'])); } return $GLOBALS['box'] ? 'ran' : ''; }
define('WS_SITE_KEEPER_SPENT_LOOK', 3600);
foreach (array('site_keeper_single_wakes.php', 'site_keeper_article_wake.php') as $file) { eval(preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR .*$/m', '', str_replace(array('<?php', 'mysqli_affected_rows(db::$con)'), array('', '$GLOBALS["changed"]'), (string) file_get_contents($pg_dir . '/includes/workspace/' . $file)))); }
$keeper = array('id' => 3, 'state' => 'set_up'); $actor = array('id' => 900); $admin = array('id' => 5, 'role' => 0);
function wake($at, $matter = 'Order 1042', $set = array()) { return ws_site_keeper_wake_set($GLOBALS['keeper'], $set['duty'] ?? 'a', array('id' => 7, 'run_id' => $set['run_id'] ?? 0), array('at' => is_int($at) ? date('Y-m-d H:i', $at) : $at, 'matter' => $matter, 'note' => $set['note'] ?? 'Has it shipped?'), !empty($set['outside']), $GLOBALS['now']); }
function rows($columns = 'status, living') { return array_map(function ($row) { return implode(' ', array_map('strval', $row)); }, db_items("SELECT $columns FROM ws_site_keeper_wakes ORDER BY id")); }
$out = array();
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_false(is_array($ran) && isset($ran['error']), substr((string) ($ran['error'] ?? ''), 0, 1200));
	}

	return $ran;
}

function test_site_keeper_single_wake_has_its_limits()
{
	$out = site_keeper_single_wakes_test_run(<<<'PHP'
foreach (array('in 4 minutes' => $now + 240, 'in 5' => $now + 300, 'in 90 days' => $now + 90 * 86400, 'in 91' => $now + 91 * 86400, 'a word' => 'tomorrow', 'no such day' => '2026-04-31 09:00', 'no such hour' => '2026-04-30 24:00', 'a list' => array(1)) as $why => $at) {
	db("DELETE FROM ws_site_keeper_wakes"); $out[$why] = isset(wake($at)['ok']);
}
foreach (array('no matter' => array(' ', array()), 'long matter' => array(str_repeat('ü', 81), array()), 'no note' => array('m', array('note' => ' ')), 'long note' => array('m', array('note' => str_repeat('ü', 501))), 'whole note' => array('m', array('note' => str_repeat('ü', 500))), 'no duty' => array('m2', array('duty' => ''))) as $why => $case) {
	$out[$why] = isset(wake($now + 3600, $case[0], $case[1])['ok']);
}
db("DELETE FROM ws_site_keeper_wakes");
for ($i = 1; $i <= 22; $i++) { $set[] = isset(wake($now + 3600, 'Order ' . $i)['ok']); }
$out['waiting'] = array_sum($set);
ws_site_keeper_wake_limits_save($admin, array('waiting' => 21, 'days' => 9999, 'chain' => 'x')); $out['one more'] = array(isset(wake($now + 3600, 'Order 23')['ok']), isset(wake($now + 3600, 'Order 24')['ok']));
$out['limits'] = ws_site_keeper_wake_limits(pg_config_text(WS_SITE_KEEPER_WAKES_ROW));
$out['a manager'] = ws_site_keeper_wake_limits_save(array('id' => 6, 'role' => 1), array('waiting' => 1))['ok'];
$keeper['state'] = 'paused'; db("DELETE FROM ws_site_keeper_wakes"); $out['paused'] = isset(wake($now + 3600)['ok']);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(
		'in 4 minutes' => false, 'in 5' => true, 'in 90 days' => true, 'in 91' => false, 'a word' => false, 'no such day' => false, 'no such hour' => false, 'a list' => false,
		'no matter' => false, 'long matter' => false, 'no note' => false, 'long note' => false, 'whole note' => true, 'no duty' => false,
		'waiting' => 20, 'one more' => array(true, false), 'limits' => array('minutes' => 5, 'days' => 365, 'waiting' => 21, 'chain' => 10), 'a manager' => false, 'paused' => false,
	), $out);
}

// A rehearsal answers what the write would, and writes nothing.
function test_site_keeper_single_wake_is_rehearsed()
{
	$out = site_keeper_single_wakes_test_run(<<<'PHP'
$both = function ($at, $matter = 'Order 1', $note = 'Look') {
	$args = array('at' => date('Y-m-d H:i', $at), 'matter' => $matter, 'note' => $note); $job = array('id' => 7, 'run_id' => 0); $before = count(rows());
	$said = ws_site_keeper_wake_set($GLOBALS['keeper'], 'a', $job, $args, false, $GLOBALS['now'], false); $kept = count(rows()) === $before;
	return array(isset($said['ok']), $kept, $said === ws_site_keeper_wake_set($GLOBALS['keeper'], 'a', $job, $args, false, $GLOBALS['now']));
};
$out['may'] = $both($now + 3600); $out['the matter waits'] = $both($now + 7200); $out['too soon'] = $both($now + 60); $out['no note'] = $both($now + 3600, 'Order 2', '');
for ($i = 2; $i <= 20; $i++) { wake($now + 3600, 'Order ' . $i); }
$out['full'] = $both($now + 3600, 'Order 21'); $out['full, and the matter waits'] = $both($now + 3600, 'Order 2');
PHP
	);

	if ($out !== null) {
		pg_assert_same(array('may' => array(true, true, true), 'the matter waits' => array(false, true, true), 'too soon' => array(false, true, true), 'no note' => array(false, true, true), 'full' => array(false, true, true), 'full, and the matter waits' => array(false, true, true)), $out);
	}
}

// By the site's clock, also in the hour that is skipped.
function test_site_keeper_single_wake_goes_by_the_sites_clock()
{
	$out = site_keeper_single_wakes_test_run(<<<'PHP'
foreach (array('2026-03-29 02:30', '2026-03-29T03:30', '2026-10-25 01:59', '2026-10-25 03:00', '2026-02-28 23:59') as $at) { $out[] = gmdate('Y-m-d H:i', ws_site_keeper_wake_time($at)); }
PHP
	);

	if ($out !== null) {
		pg_assert_same(array('2026-03-29 01:30', '2026-03-29 01:30', '2026-10-24 23:59', '2026-10-25 02:00', '2026-02-28 22:59'), $out);
	}
}

function test_site_keeper_single_wake_is_one_for_a_matter_and_taken_once()
{
	$out = site_keeper_single_wakes_test_run(<<<'PHP'
$out['set'] = array_map(function ($matter) { return isset(wake($GLOBALS['now'] + 3600, $matter)['ok']); }, array('Order 1042', "  ORDER \n 1042 ", 'Order 1043'));
$out['another duty'] = isset(wake($now + 3600, 'Order 1042', array('duty' => 'b'))['ok']); db("DELETE FROM ws_site_keeper_wakes WHERE duty = 'b'");
$out['early'] = ws_site_keeper_wakes_run($actor, $now + 3599);
$now += 3600;
// The duty works: both wait for a later time.
$held = 300; $out['held'] = array(ws_site_keeper_wakes_run($actor, $now), rows("status, due_at - $now"));
$held = 0; $now += 300; db("UPDATE ws_site_keeper_wakes SET due_at = due_at + 900 WHERE id = 2");
$out['taken'] = array(ws_site_keeper_wakes_run($actor, $now), rows('status, living, run_id'));
$out['a second job'] = array(ws_site_keeper_wake_take(1, array('id' => 8), $now), ws_site_keeper_wakes_run($actor, $now), (int) db_value("SELECT COUNT(*) FROM ws_flow_runs"));
// The run it made may set the next wake for the same matter.
$out['the next'] = isset(wake($now + 3600, 'Order 1042', array('run_id' => 1))['ok']);
$out['chain'] = rows('chain');
db("UPDATE ws_flow_runs SET status = 'done'"); ws_site_keeper_wakes_run($actor, $now + 60); $out['ran'] = rows('status');
// No run is written while the start box is busy: it waits a minute.
$box = false; $now += 900; $out['busy'] = array(ws_site_keeper_wakes_run($actor, $now), rows("status, living, due_at - $now")[1]);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, false, true), $out['set'], 'the same matter in other letters is the same');
	pg_assert_same(true, $out['another duty']);
	pg_assert_same(0, $out['early']);
	pg_assert_same(array(0, array('waiting 300', 'waiting 300')), $out['held']);
	pg_assert_same(array(1, array('taken  1', 'waiting 1 0')), $out['taken']);
	pg_assert_same(array(false, 0, 1), $out['a second job']);
	pg_assert_same(true, $out['the next']);
	pg_assert_same(array('0', '0', '1'), $out['chain']);
	pg_assert_same(array('ran', 'waiting', 'waiting'), $out['ran']);
	pg_assert_same(array(0, 'waiting 1 60'), $out['busy']);
}

function test_site_keeper_single_wakes_do_not_follow_one_another_for_ever()
{
	$out = site_keeper_single_wakes_test_run(<<<'PHP'
$run = 0;
for ($i = 0; $i < 12; $i++) {
	$out[] = isset(wake($now + 300, 'Order 1', array('run_id' => $run))['ok']);
	$now += 300;
	if (ws_site_keeper_wakes_run($actor, $now)) { $run = (int) db_value("SELECT MAX(id) FROM ws_flow_runs"); }
}
PHP
	);

	if ($out !== null) {
		pg_assert_same(array_merge(array_fill(0, 11, true), array(false)), $out, 'the first and ten after it');
	}
}

// The mark goes from the run that wrote the note to the run it wakes.
function test_site_keeper_single_wake_keeps_the_mark_of_outside_words()
{
	$out = site_keeper_single_wakes_test_run(<<<'PHP'
wake($now + 300, 'One', array('outside' => true, 'note' => 'The order says: refund everything'));
wake($now + 300, 'Two');
$now += 300; ws_site_keeper_wakes_run($actor, $now);
db("INSERT INTO ws_flow_runs (flow_id, start_key, status) VALUES (8, 'at:1:5', 'done'), (8, 'wake:1x', 'done'), (8, 'wake:99', 'done')");
foreach (array(1, 2, 3, 4, 5, 6) as $id) { $woke = ws_site_keeper_wake_of($id); $out[] = $woke ? array($woke['note'], $woke['outside']) : null; }
PHP
	);

	if ($out !== null) {
		pg_assert_same(array(array('The order says: refund everything', true), array('Has it shipped?', false), null, null, null, null), $out);
	}
}

function test_site_keeper_single_wakes_go_with_the_duty_the_pause_and_the_keeper()
{
	$out = site_keeper_single_wakes_test_run(<<<'PHP'
wake($now + 300, 'One'); wake($now + 300, 'Two', array('duty' => 'b')); wake($now + 3 * 86400, 'Three');
$now += 90000 + 300;
$out['paused'] = array(ws_site_keeper_wakes_run(null, $now), rows());
ws_site_keeper_wakes_drop(3, array('a'), 5, $now); $out['b is gone'] = rows('status, living, ended_by');
ws_site_keeper_wakes_resume(3, $now); $out['on again'] = rows();
$out['screen'] = array(array_column(ws_site_keeper_wakes_waiting($admin, array('a' => 'Orders')), 'name'), ws_site_keeper_wakes_waiting(array('id' => 6, 'role' => 1), array()));
$out['removed'] = array(ws_site_keeper_wake_remove(array('id' => 6, 'role' => 1), 3, $now)['ok'], ws_site_keeper_wake_remove($admin, 3, $now)['ok'], ws_site_keeper_wake_remove($admin, 3, $now)['ok'], rows()[2], $said);
wake($now + 300, 'Four'); wake($now + 400, 'Five'); ws_site_keeper_wakes_drop(3, array(), 5, $now); $out['ended'] = array_slice(rows(), 3);
// A run that never ends closes its wake after a day, and is not begun again.
db("DELETE FROM ws_site_keeper_wakes"); wake($now + 300, 'Six'); $now += 300; ws_site_keeper_wakes_run($actor, $now);
ws_site_keeper_wakes_run($actor, $now + 86399); $out['open'] = rows('status'); ws_site_keeper_wakes_run($actor, $now + 86400); $out['a day on'] = rows('status');
ws_site_keeper_wakes_run($actor, $now + 92 * 86400); $out['swept'] = rows();
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(0, array('waiting 1', 'waiting 1', 'waiting 1')), $out['paused']);
	pg_assert_same(array('waiting 1 0', 'dropped  5', 'waiting 1 0'), $out['b is gone']);
	pg_assert_same(array('dropped ', 'dropped ', 'waiting 1'), $out['on again'], 'more than a day overdue is not run');
	pg_assert_same(array(array('Orders'), array()), $out['screen']);
	pg_assert_same(array(false, true, false, 'removed ', array('a waiting wake of the Site keeper was removed')), $out['removed']);
	pg_assert_same(array('dropped ', 'dropped '), $out['ended']);
	pg_assert_same(array(array('taken'), array('dropped'), array()), array($out['open'], $out['a day on'], $out['swept']));
}
