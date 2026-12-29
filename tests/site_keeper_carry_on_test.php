<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that the site carries on a run of the Site keeper that a ceiling cut
 * (includes/workspace/site_keeper_carry_on.php): one wake of its duty, none
 * for a run that did not move on, ten in a row at most.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_carry_on.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_wakes_card.php');
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Runs $script with the real wakes over tables in SQLite: a keeper (3) with
 * the duty "a", flow 8, at noon on 11 March 2026 in Berlin. ends() lets a run
 * settle, $by names the wake that made it.
 *
 * @param string $script fills $out
 * @return mixed $out, null where PHP cannot be started again
 */
function site_keeper_carry_on_test_run($script)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
date_default_timezone_set('Europe/Berlin');
define('PG_SITE_KEEPER_ID', 900);
define('WS_SITE_KEEPER_SPENT_LOOK', 3600);
$now = mktime(12, 0, 0, 3, 11, 2026); $config = array(); $logged = array(); $held = 0; $moved = true; $cut = ''; $outside = false; $order = '';
$pdo = pg_test_sqlite(array('CONCAT' => function () { return implode('', func_get_args()); }));
$pdo->exec("CREATE TABLE ws_site_keeper_wakes (id INTEGER PRIMARY KEY AUTOINCREMENT, keeper_id INTEGER, duty TEXT, matter TEXT, living INTEGER DEFAULT 1, note TEXT, outside INTEGER DEFAULT 0, chain INTEGER DEFAULT 0, due_at INTEGER, status TEXT, job_id INTEGER DEFAULT 0, run_id INTEGER DEFAULT 0, created_at INTEGER DEFAULT 0, taken_at INTEGER DEFAULT 0, ended_at INTEGER DEFAULT 0, ended_by INTEGER DEFAULT 0, UNIQUE (keeper_id, matter, living))");
$pdo->exec("CREATE TABLE ws_flow_runs (id INTEGER PRIMARY KEY AUTOINCREMENT, flow_id INTEGER, start_key TEXT, status TEXT, context TEXT DEFAULT '', UNIQUE (flow_id, start_key))");
$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY, flow_id INTEGER, node_id TEXT, actor_id INTEGER, run_id INTEGER, trial INTEGER DEFAULT 0, status TEXT, config TEXT, log TEXT DEFAULT '')");
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return $text; }
function pg_schema_has() { return true; }
function db($sql) { $GLOBALS['changed'] = $GLOBALS['pdo']->exec(preg_replace('/(^DELETE .*) LIMIT \d+$/s', '$1', $sql)); }
function db_q($sql, $values) { try { $done = $GLOBALS['pdo']->prepare($sql); $done->execute($values); } catch (PDOException $e) { if (strpos($e->getMessage(), 'UNIQUE') === false) { throw $e; } return false; } $GLOBALS['changed'] = $done->rowCount(); return $done; }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function pg_config_text($name) { return $GLOBALS['config'][$name] ?? ''; }
function ws_site_keeper_acts($keeper) { return $keeper['state'] === 'set_up'; }
function ws_site_keeper() { return $GLOBALS['keeper']; }
function ws_site_keeper_live_flows() { return array('a' => array('id' => 8)); }
function ws_flow_run_open($status) { return in_array($status, array('running', 'waiting'), true); }
function ws_flow_anchor($id) { return array('id' => 1); }
function ws_site_keeper_start_until($flow, $now) { return $GLOBALS['held'] ? $now + $GLOBALS['held'] : 0; }
function ws_scheduled_execute($id, $by_hand, $context) { db_q("INSERT INTO ws_flow_runs (flow_id, start_key, status) VALUES (8, ?, 'running')", array($context['start_key'])); }
function ws_keeper_job_duty($job) { return array('key' => 'a', 'text' => '', 'wakes' => array(array('type' => 'at'), array('type' => 'event'))); }
function ws_keeper_job_cut($id) { return $GLOBALS['cut'] ? array('why' => $GLOBALS['cut']) : array(); }
function ws_keeper_moved_on($job) { return $GLOBALS['moved']; }
function ws_outside_words_read($job) { return $GLOBALS['outside']; }
function ws_keeper_order_of($job) { return $GLOBALS['order']; }
function ws_assist_log($id, $kind, $values) { $GLOBALS['logged'][] = $kind; }
function ws_assist_log_lines($text) { return array_filter(array(json_decode($text, true))); }
function ws_assist_job($id) { return db_item('SELECT * FROM ws_assist_jobs WHERE id = ' . (int) $id); }
function ws_assist_config_change($id, $change) { db_q('UPDATE ws_assist_jobs SET config = ? WHERE id = ?', array(json_encode($change(json_decode(ws_assist_job($id)['config'], true))), $id)); }
function ws_keeper_job_is($job) { return true; }
function ws_keeper_run_kept($id) { return array('opened' => array()); }
function ws_keeper_opened_names($opened) { return array(); }
function ws_keeper_one_line($text, $most) { return (string) $text; }
function ws_keeper_line_refusal($line, $text, $names) { return ''; }
function ws_keeper_permission($keeper) { return array('rev' => 1); }
function pg_user_id_is_keeper($id) { return (int) $id === 900; }
foreach (array('site_keeper_single_wakes', 'site_keeper_article_wake', 'site_keeper_goes_on', 'site_keeper_run', 'site_keeper_carry_on') as $file) {
	eval(preg_replace('/^\s*require_once\(.*\);$/m', '', str_replace(array('<?php', 'mysqli_affected_rows(db::$con)'), array('', '$GLOBALS["changed"]'), (string) file_get_contents($pg_dir . '/includes/workspace/' . $file . '.php'))));
}
$keeper = array('id' => 3, 'state' => 'set_up'); $actor = array('id' => 900); $jobs = 0;
function ends($cut, $by = 'at:1:5', $set = array()) {
	$GLOBALS['cut'] = $cut; $run = 0;
	if (strpos($by, 'wake:') === 0) { $run = (int) db_value("SELECT id FROM ws_flow_runs WHERE start_key = '" . $by . "'"); db("UPDATE ws_flow_runs SET status = 'done' WHERE id = " . $run); }
	$job = $set + array('id' => ++$GLOBALS['jobs'], 'run_id' => $run, 'trial' => 0, 'status' => 'running', 'config' => json_encode(array('keeper_run' => array('wake' => $by, 'in_list' => $run && ws_site_keeper_wake_of($run)['carries']))));
	return ws_keeper_carry_on($job, !isset($set['failed']), $GLOBALS['now']);
}
function rows($columns = 'status') { return array_map(function ($row) { return implode(' ', array_map('strval', $row)); }, db_items("SELECT $columns FROM ws_site_keeper_wakes ORDER BY id")); }
// A run made by $by goes through a list of $many records, ten at most, and
// ends as $how says: cut by a ceiling, or by itself with a wake it sets.
function works($by, $many, $how, $matter = 'the rest', $after = 360) {
	db_q("INSERT OR IGNORE INTO ws_flow_runs (flow_id, start_key, status) VALUES (8, ?, 'running')", array($by));
	$run = db_item("SELECT * FROM ws_flow_runs WHERE start_key = '" . $by . "'"); $id = ++$GLOBALS['jobs'];
	db_q("INSERT INTO ws_assist_jobs (id, flow_id, node_id, actor_id, run_id, status, config) VALUES (?, 8, 'd_a', 900, ?, 'running', ?)", array($id, $run['id'], json_encode(ws_keeper_run_config($run, array('id' => 900), 'd_a', $GLOBALS['keeper']))));
	$pass = ws_keeper_pass(ws_assist_job($id), true); $left = array_values(array_diff(array_map(function ($n) { return 'order:' . $n; }, range(1, $many)), $pass['done'])); $opened = array_slice($left, 0, 10);
	ws_assist_config_change($id, function ($config) use ($opened) { return array('keeper' => array('opened' => $opened, 'last' => array())) + $config; });
	$early = count($left) > 10; $GLOBALS['cut'] = ($early && ($how === 'cut')) ? 'steps' : '';
	if (($early && ($how === 'own')) || ($how === 'always')) { $GLOBALS['answer'] = ws_site_keeper_wake_run(ws_assist_job($id), array('at' => date('Y-m-d H:i', $GLOBALS['now'] + $after), 'matter' => $matter, 'note' => 'go on'), $GLOBALS['now']); }
	ws_keeper_carry_on(ws_assist_job($id), true, $GLOBALS['now']);
	db("UPDATE ws_assist_jobs SET status = 'done', log = '" . ($GLOBALS['cut'] ? '{"kind":"stopped"}' : '') . "' WHERE id = $id"); db("UPDATE ws_flow_runs SET status = 'done' WHERE id = " . $run['id']);
	return $opened;
}
// The runs of one day: the duty's own time, then every wake that comes due.
function day($day, $many, $how) {
	$GLOBALS['now'] = mktime(9, 0, 0, 3, 11 + $day, 2026); $runs = array(works('at:1:' . $day, $many, is_array($how) ? $how[0] : $how));
	while (count($runs) < 40) {
		$GLOBALS['now'] += 420; $GLOBALS['most'] = max($GLOBALS['most'] ?? 0, count(array_keys(rows(), 'waiting')));
		if (!ws_site_keeper_wakes_run($GLOBALS['actor'], $GLOBALS['now'])) { break; }
		$runs[] = works('wake:' . db_value("SELECT MAX(id) FROM ws_site_keeper_wakes WHERE status = 'taken'"), $many, is_array($how) ? $how[count($runs) % count($how)] : $how);
	}
	return $runs;
}
function fresh() { db("DELETE FROM ws_site_keeper_wakes"); }
$out = array();
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_false(is_array($ran) && isset($ran['error']), substr((string) ($ran['error'] ?? ''), 0, 1200));
	}

	return $ran;
}

function test_site_keeper_carry_on_one_wake_for_a_run_that_was_cut()
{
	$out = site_keeper_carry_on_test_run(<<<'PHP'
foreach (array('ceiling', 'steps', 'time', 'share', 'paused', 'duty_held', 'model', 'tokens', 'person') as $why) { fresh(); $out['why'][$why] = ends($why); }
fresh(); $now += 30; $outside = true; ends('ceiling'); $outside = false;
$out['row'] = rows("duty, status, living, outside, chain, due_at - $now, job_id"); $out['logged'] = end($logged);
$out['a second cut'] = array(ends('ceiling'), count(rows()));
fresh(); $moved = false; $out['not moved on'] = array(ends('ceiling'), rows()); $moved = true;
$out['a rehearsal'] = ends('ceiling', 'at:1:5', array('trial' => 1));
$out['settled before'] = ends('ceiling', 'at:1:5', array('status' => 'waiting'));
$out['by a person'] = ends('ceiling', 'manual:x'); fresh();
$order = 'Look at order 7'; $out['an order'] = ends('ceiling', 'manual:x'); $order = '';
$out['an event'] = ends('ceiling', 'event:9-1');
$keeper['state'] = 'paused'; $out['a paused keeper'] = ends('ceiling'); $keeper['state'] = 'set_up';
// The same job asks once, also after a person took its wake away.
$out['once'] = ends('ceiling', 'at:1:5', array('id' => 700)); db("UPDATE ws_site_keeper_wakes SET status = 'removed', living = NULL"); $out['once more'] = ends('ceiling', 'at:1:5', array('id' => 700));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('ceiling', 'steps', 'time'), array_keys(array_filter($out['why'])), 'its own ceilings; a pause, the share and a silent model are waits');
	pg_assert_same(array('a waiting 1 1 0 330 ' . 10), $out['row'], 'at the shortest distance, with the mark of words from outside');
	pg_assert_same('wake_set', $out['logged']);
	pg_assert_same(array(false, 1), $out['a second cut']);
	pg_assert_same(array(false, array()), $out['not moved on']);
	pg_assert_same(array(false, false), array($out['a rehearsal'], $out['settled before']));
	pg_assert_same(array(true, false, false), array($out['by a person'], $out['an order'], $out['an event']), 'a run for one matter is not gone on with');
	pg_assert_same(false, $out['a paused keeper']);
	pg_assert_same(array(true, false), array($out['once'], $out['once more']));
}

// Each run of the chain is cut again: ten follow, then the duty's own time.
function test_site_keeper_carry_on_ten_in_a_row()
{
	$out = site_keeper_carry_on_test_run(<<<'PHP'
$by = 'at:1:5'; $made = 0;
while (ends('steps', $by) && ($made < 30)) {
	$now += 360; ws_site_keeper_wakes_run($actor, $now); $made++;
	$by = 'wake:' . db_value("SELECT MAX(id) FROM ws_site_keeper_wakes");
	$out['went on'][] = ws_site_keeper_wake_of((int) db_value("SELECT MAX(id) FROM ws_flow_runs"))['carries'] && (ws_site_keeper_wake_note((int) db_value("SELECT MAX(id) FROM ws_flow_runs")) === '');
}
$out['made'] = $made; $out['waiting'] = count(array_keys(rows(), 'waiting'));
$out['its own time'] = ends('steps'); fresh();
$config['ws_site_keeper_wakes'] = json_encode(array('chain' => 0)); $out['none allowed'] = ends('steps');
PHP
	);

	if ($out !== null) {
		pg_assert_same(array(10, 0, true, false), array($out['made'], $out['waiting'], $out['its own time'], $out['none allowed']));
		pg_assert_same(array_fill(0, 10, true), $out['went on'], 'known as going on, with no note of a run');
	}
}

// Held as any wake is; gone once a run came to the end of the list.
function test_site_keeper_carry_on_waits_and_goes_with_the_list()
{
	$out = site_keeper_carry_on_test_run(<<<'PHP'
ends('ceiling'); $now += 400; $held = 3600; $out['held'] = array(ws_site_keeper_wakes_run($actor, $now), rows("status, due_at - $now")); $held = 0;
ends('', 'at:1:6', array('failed' => 1)); $out['a failed run'] = rows();
$order = 'x'; ends('', 'manual:x'); $order = ''; $out['an order'] = rows();
ends('', 'at:1:6'); $out['the list is through'] = rows('status, living, ended_by');
// A tool cannot name the site's own matter.
$said = ws_site_keeper_wake_set($keeper, 'a', array('id' => 7, 'run_id' => 0), array('at' => date('Y-m-d H:i', $now + 3600), 'matter' => 'carried on', 'note' => 'x'), false, $now);
$out['a tool'] = array(isset($said['ok']), ws_site_keeper_wake_carries(db_item("SELECT * FROM ws_site_keeper_wakes ORDER BY id DESC LIMIT 1")));
// The hour a clock shows twice: never sooner than the least minutes.
foreach (array('2026-10-25 00:58:00', '2026-10-25 01:10:00', '2026-03-29 00:57:00') as $utc) { fresh(); $now = strtotime($utc . ' UTC'); $out['clock'][] = ends('ceiling') && ((int) rows('due_at')[0] - $now >= 300); }
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(0, array('waiting 3600')), $out['held']);
	pg_assert_same(array(array('waiting'), array('waiting')), array($out['a failed run'], $out['an order']));
	pg_assert_same(array('removed  900'), $out['the list is through']);
	pg_assert_same(array(true, false), $out['a tool']);
	pg_assert_same(array(true, true, true), $out['clock']);
}

// A list of more runs than may follow one another: over two days, with no
// record left out and none done twice, however its runs end.
function test_site_keeper_carry_on_a_list_goes_on_over_two_days()
{
	$out = site_keeper_carry_on_test_run(<<<'PHP'
foreach (array('cut' => 'cut', 'own' => 'own', 'by turns' => array('cut', 'own')) as $name => $how) {
	fresh(); db('DELETE FROM ws_assist_jobs'); db('DELETE FROM ws_flow_runs'); $most = 0; $answer = array();
	$first = day(1, 155, $how); $second = day(2, 155, $how); $third = works('at:1:3', 155, 'own'); $all = array_merge(...$first, ...$second);
	$out[$name] = array(count($first), count($first) + count($second), count($all), count(array_unique($all)), $second[0][0] === 'order:' . (count($first) * 10 + 1), $third[0], $most);
	$out['refused'][$name] = isset($answer['wanted']);
}
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(11, 16, 155, 155, true, 'order:1', 1), $out['cut'], 'runs of the first day, of both, records, the second day goes on, the third begins anew, one wake waits');
	pg_assert_same(array(12, 16, 155, 155, true, 'order:1', 1), $out['own']);
	pg_assert_same(array(16, 155, 155, true, 'order:1', 1), array_slice($out['by turns'], 1));
	pg_assert_same(array(false, false, false), array_values($out['refused']), 'the assistant is not given the mark');
}

function test_site_keeper_carry_on_one_goes_on_beside_a_wake_of_its_own()
{
	$out = site_keeper_carry_on_test_run(<<<'PHP'
$matter = function () { return array_map(function ($row) { return ws_site_keeper_wake_carries($row) ? 'site' : 'own'; }, db_items("SELECT * FROM ws_site_keeper_wakes WHERE status = 'waiting' ORDER BY id")); };
// Cut after it had set one: due soon it is the one that goes on; for next week it is not.
foreach (array('soon' => 360, 'next week' => 7 * 86400) as $name => $after) {
	fresh(); $id = 100 + $after; db_q("INSERT INTO ws_assist_jobs (id, flow_id, node_id, actor_id, run_id, status, config) VALUES (?, 8, 'd_a', 900, 0, 'running', '{\"keeper_run\":{\"wake\":\"at:1:9\"}}')", array($id));
	ws_site_keeper_wake_run(ws_assist_job($id), array('at' => date('Y-m-d H:i', $now + $after), 'matter' => 'x', 'note' => 'y'), $now);
	$cut = 'steps'; ws_keeper_carry_on(ws_assist_job($id), true, $now); $out[$name] = $matter();
}
// A wake for one matter, set by a run that was through: the list closed since, so it looks at that matter alone.
fresh(); db('DELETE FROM ws_assist_jobs'); $cut = '';
works('at:1:21', 5, 'always', 'order 3', 3 * 86400); $out['beside'] = works('at:1:22', 5, 'own'); $out['anew'] = works('at:1:23', 5, 'own');
$now += 3 * 86400 + 60; ws_site_keeper_wakes_run($actor, $now); $run = db_item("SELECT * FROM ws_flow_runs ORDER BY id DESC LIMIT 1");
$out['later'] = ws_keeper_run_config($run, array('id' => 900), 'd_a', $keeper)['keeper_run']['in_list'] ?? false;
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('own'), $out['soon']);
	pg_assert_same(array('own', 'site'), $out['next week']);
	pg_assert_same(array(0, 5), array(count($out['beside']), count($out['anew'])), 'the open list costs one run that finds nothing left');
	pg_assert_same(false, $out['later']);
}

function test_site_keeper_carry_on_an_article_s_wake_is_no_part_of_the_list()
{
	$out = site_keeper_carry_on_test_run(<<<'PHP'
function article($job, $id) { db_q("INSERT INTO ws_site_keeper_wakes (keeper_id, duty, matter, living, note, due_at, status, job_id, created_at) VALUES (3, 'a', ?, 1, ?, ?, 'waiting', ?, ?)", array(ws_keeper_article_matter('a', $id), 'form:' . $id, $GLOBALS['now'] + 300, $job, $GLOBALS['now'])); }
$carries = function () { return count(array_filter(db_items("SELECT * FROM ws_site_keeper_wakes WHERE status = 'waiting'"), 'ws_site_keeper_wake_carries')); };
// Cut, with a wake for next week and the wake of an article it wrote.
db_q("INSERT INTO ws_assist_jobs (id, flow_id, node_id, actor_id, run_id, status, config) VALUES (100, 8, 'd_a', 900, 0, 'running', '{\"keeper_run\":{\"wake\":\"at:1:9\"}}')", array());
ws_site_keeper_wake_run(ws_assist_job(100), array('at' => date('Y-m-d H:i', $now + 7 * 86400), 'matter' => 'x', 'note' => 'y'), $now);
article(100, 41); $cut = 'steps'; ws_keeper_carry_on(ws_assist_job(100), true, $now); $out['carried on'] = $carries();
// A run ends early with a wake of its own for the rest; the article's wake comes first.
fresh(); db('DELETE FROM ws_assist_jobs'); $cut = ''; $jobs = 0;
works('at:1:31', 25, 'own', 'the rest', 3600); article(1, 42); db_q("INSERT INTO ws_flow_runs (flow_id, start_key, status) VALUES (8, ?, 'running')", array('wake:' . db_value('SELECT MAX(id) FROM ws_site_keeper_wakes')));
$run = db_item("SELECT * FROM ws_flow_runs ORDER BY id DESC LIMIT 1"); $out['the run'] = strpos($run['start_key'], 'wake:');
$out['article'] = ws_keeper_article_run(array('run_id' => $run['id']));
$out['in the list'] = ws_keeper_run_config($run, array('id' => 900), 'd_a', $keeper)['keeper_run']['in_list'] ?? false;
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(1, $out['carried on'], 'a run that was cut goes on beside the wake of its article');
	pg_assert_same(array(0, 42), array($out['the run'], $out['article']));
	pg_assert_same(false, $out['in the list'], 'the run that publishes an article closes no list');
}

function test_site_keeper_carry_on_a_turn_is_told_what_is_left()
{
	pg_assert_same('30 turns and 60 tool calls are left in this run.', ws_keeper_left_said(30, 60));
	pg_assert_contains('0 tool calls are left in this run. Finish the record', ws_keeper_left_said(30, -1));
	pg_assert_contains('set_wake', ws_keeper_left_said(WS_KEEPER_LEFT_FEW, 60));
	$source = pg_test_function_source('ws_keeper_tool_run');
	pg_assert_true(strpos($source, 'ws_keeper_told_by(') < strpos($source, 'ws_keeper_left_said('), 'its figures are no reading a text may rest on');
}

function test_site_keeper_carry_on_is_shown_as_going_on()
{
	$wake = array('id' => 4, 'duty' => 'a', 'name' => 'Watch', 'due_at' => 2000000000, 'note' => WS_SITE_KEEPER_WAKE_CARRY_NOTE, 'outside' => false, 'chain' => 0, 'set_at' => 1999990000, 'carries' => true);
	$html = ws_keeper_wakes_html(array($wake), 1999999000);

	pg_assert_contains(h(lang('A ceiling cut its run, so it goes on where that one stopped.')), $html);
	pg_assert_false(strpos($html, WS_SITE_KEEPER_WAKE_CARRY_NOTE));
	pg_assert_contains('data-key="4"', $html, 'with Remove');
	pg_assert_contains(WS_SITE_KEEPER_WAKE_CARRY_NOTE, ws_keeper_wakes_html(array(array('carries' => false) + $wake), 1999999000));
}
