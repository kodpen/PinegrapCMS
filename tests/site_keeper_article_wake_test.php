<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one wake the site sets for an article of the Site keeper's
 * that waits only for its second check
 * (includes/workspace/site_keeper_article_wake.php): once for an article,
 * inside the day's number and the quiet hours, and none for one that waits
 * for a person.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_gate.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_context.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_apply.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_article_wake.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

/**
 * Runs $script with the real files over tables in SQLite: a weekly duty "a"
 * whose run (job 7) wrote the draft 12 at noon on Monday 9 March 2026.
 *
 * @param string $script fills $out
 * @return mixed $out, null where PHP cannot be started again
 */
function site_keeper_article_wake_test_run($script)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	$ran = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
date_default_timezone_set('Europe/Berlin'); define('PG_SITE_KEEPER_ID', 900); define('WS_SITE_KEEPER_SPENT_LOOK', 3600);
$now = mktime(12, 0, 0, 3, 9, 2026); $own = array(12, 13); $gate = 'apply'; $trial = 0; $quiet = 0; $today = 0; $live = true; $runs = 0; $viewer = array('id' => 900);
$duty = array('key' => 'a', 'can' => true, 'publish' => true, 'publish_day' => 1);
$pdo = pg_test_sqlite(array('CONCAT' => function () { return implode('', func_get_args()); }));
$pdo->exec("CREATE TABLE ws_site_keeper_wakes (id INTEGER PRIMARY KEY AUTOINCREMENT, keeper_id INTEGER, duty TEXT, matter TEXT, living INTEGER DEFAULT 1, note TEXT, outside INTEGER DEFAULT 0, chain INTEGER DEFAULT 0, due_at INTEGER, status TEXT, job_id INTEGER DEFAULT 0, run_id INTEGER DEFAULT 0, created_at INTEGER DEFAULT 0, taken_at INTEGER DEFAULT 0, ended_at INTEGER DEFAULT 0, ended_by INTEGER DEFAULT 0, UNIQUE (keeper_id, matter, living))");
$pdo->exec("CREATE TABLE ws_flow_runs (id INTEGER PRIMARY KEY AUTOINCREMENT, flow_id INTEGER, start_key TEXT, status TEXT, UNIQUE (flow_id, start_key))");
$pdo->exec("CREATE TABLE ws_ai_changes (id INTEGER PRIMARY KEY, record_type TEXT, action TEXT, record_id INTEGER, requested_by INTEGER, fields TEXT, status TEXT)");
$pdo->exec("INSERT INTO ws_ai_changes VALUES (1, 'record_new', 'create', 12, 900, '[]', 'applied'), (2, 'record_new', 'create', 13, 900, '[]', 'applied')");
function e($text) { return str_replace("'", "''", (string) $text); }
function lang($text) { return $text; }
function pg_schema_has() { return true; }
function pg_config_text($name) { return ''; }
function db($sql) { $GLOBALS['changed'] = $GLOBALS['pdo']->exec(preg_replace('/(^DELETE .*) LIMIT \d+$/s', '$1', $sql)); }
function db_q($sql, $values) { try { $done = $GLOBALS['pdo']->prepare($sql); $done->execute($values); } catch (PDOException $e) { $GLOBALS['changed'] = -1; return false; } $GLOBALS['changed'] = $done->rowCount(); return $done; }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { return $GLOBALS['pdo']->query($sql)->fetchColumn(); }
function ws_site_keeper() { return array('id' => 3, 'state' => 'set_up'); }
function ws_site_keeper_acts($keeper) { return true; }
function ws_site_keeper_duty_node($key) { return 'd_' . $key; }
function ws_site_keeper_live_flows() { return $GLOBALS['live'] ? array('a' => array('id' => 8)) : array(); }
function ws_site_keeper_start_until($flow, $now) { return 0; }
function ws_flow_run_open($status) { return $status === 'running'; }
function ws_flow_anchor($id) { return array('id' => 1); }
function ws_scheduled_execute($id, $by_hand, $context) { $GLOBALS['runs']++; db_q("INSERT INTO ws_flow_runs (flow_id, start_key, status) VALUES (8, ?, 'done')", array($context['start_key'])); return 'ran'; }
function ws_assist_job($id) { return ((int) $id === 7) ? array('id' => 7, 'actor_id' => 900, 'node_id' => 'd_a', 'run_id' => 1, 'trial' => 0, 'config' => '{}') : null; }
function ws_keeper_job_is($job) { return (int) $job['actor_id'] === 900; }
function ws_keeper_job_duty($job) { return $GLOBALS['duty']; }
function ws_keeper_permission($keeper) { return array('trial_until' => $GLOBALS['trial']); }
function ws_assist_gate($job, $type, $action, $id, $fields) { return $GLOBALS['gate']; }
function ws_keeper_own_draft($id, $duty) { return ($duty === 'd_a') && in_array($id, $GLOBALS['own'], true); }
function ws_keeper_duty_publishes($duty) { return !empty($duty['publish']); }
function ws_keeper_zone() { return 'Europe/Berlin'; }
function ws_keeper_held_until($act, $now) { return ($GLOBALS['quiet'] > $now) ? $GLOBALS['quiet'] : 0; }
function ws_keeper_publish_held($node, $duty, $now) { return (ws_keeper_held_until('publish', $now) && empty($duty['at_night'])) ? 'quiet' : (($GLOBALS['today'] >= $duty['publish_day']) ? 'day' : ''); }
$load = function ($file) use ($pg_dir) { eval(preg_replace('/^\s*require_once\(PG_FUNCTIONS_DIR .*$/m', '', str_replace(array('<?php', 'mysqli_affected_rows(db::$con)'), array('', '$GLOBALS["changed"]'), (string) file_get_contents($pg_dir . '/includes/workspace/' . $file)))); };
$load('site_keeper_single_wakes.php'); $load('site_keeper_article_wake.php');
function wrote($id = 12, $change = array()) { return ws_keeper_article_wake_set(ws_assist_job(7), $change + array('id' => $id - 11, 'record_type' => 'record_new', 'action' => 'create'), $GLOBALS['now']); }
function tick($at) { return ws_site_keeper_wakes_run($GLOBALS['viewer'], $at); }
function rows($columns = 'status, living') { return array_map(function ($row) { return implode(' ', array_map('strval', $row)); }, db_items("SELECT $columns FROM ws_site_keeper_wakes ORDER BY id")); }
$out = array();
PHP
		. "\n" . $script . "\n" . 'echo json_encode($out);');

	if ($ran !== null) {
		pg_assert_false(is_array($ran) && isset($ran['error']), substr((string) ($ran['error'] ?? ''), 0, 1200));
	}

	return $ran;
}

function test_site_keeper_article_of_a_weekly_duty_goes_on_within_the_hour()
{
	$out = site_keeper_article_wake_test_run(<<<'PHP'
$out['set'] = wrote(); $out['again'] = wrote();
$out['in'] = (int) db_value('SELECT due_at FROM ws_site_keeper_wakes') - $now;
$out['row'] = rows('duty, note, outside, chain, job_id');
$out['early'] = tick($now + 60); $out['made'] = tick($now + 3600); $out['later'] = tick($now + 7200);
$out['about'] = ws_keeper_article_run(array('run_id' => 1)); $out['other'] = ws_keeper_article_run(array('run_id' => 5));
// The run ended and the article is still a draft: no second wake.
$out['once'] = wrote(); $out['rows'] = rows(); $out['runs'] = $runs;
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, false, array('a form:12 0 0 7')), array($out['set'], $out['again'], $out['row']));
	pg_assert_true(($out['in'] > 0) && ($out['in'] <= 3600), 'within the hour');
	pg_assert_same(array(0, 1, 0), array($out['early'], $out['made'], $out['later']));
	pg_assert_same(array(12, 0), array($out['about'], $out['other']), 'the run is told of its article alone');
	pg_assert_same(array(false, array('ran '), 1), array($out['once'], $out['rows'], $out['runs']));
}

function test_site_keeper_article_waits_for_the_day_and_the_quiet_hours()
{
	$out = site_keeper_article_wake_test_run(<<<'PHP'
wrote(); $today = 1;
$out['day'] = tick($now + 600); $out['due'] = date('Y-m-d H:i', (int) db_value('SELECT due_at FROM ws_site_keeper_wakes')); $out['row'] = rows();
// The next day begins in the quiet hours.
$today = 0; $quiet = mktime(8, 0, 0, 3, 10, 2026);
$out['night'] = tick(mktime(0, 1, 0, 3, 10, 2026)); $out['until'] = date('Y-m-d H:i', (int) db_value('SELECT due_at FROM ws_site_keeper_wakes'));
$out['morning'] = tick(mktime(8, 0, 0, 3, 10, 2026));
// A duty that may publish in them waits for nothing.
wrote(13); $duty['at_night'] = true; $out['at night'] = tick(mktime(0, 1, 0, 3, 10, 2026)); $out['runs'] = $runs;
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(0, '2026-03-10 00:00', array('waiting 1')), array($out['day'], $out['due'], $out['row']), 'the wake waits and nothing is lost');
	pg_assert_same(array(0, '2026-03-10 08:00', 1), array($out['night'], $out['until'], $out['morning']));
	pg_assert_same(array(1, 2), array($out['at night'], $out['runs']));
}

function test_site_keeper_article_that_waits_for_a_person_wakes_nobody()
{
	$out = site_keeper_article_wake_test_run(<<<'PHP'
$gate = 'propose'; $out[] = wrote(); $gate = 'apply';
$trial = $now + 60; $out[] = wrote(); $trial = 0;
$duty['publish'] = false; $out[] = wrote(); $duty['publish'] = true;
$own = array(); $out[] = wrote(); $own = array(12, 13);
$out[] = wrote(12, array('record_type' => 'form', 'action' => 'update'));
// Its publication was asked for already: the check held it, or a person has it.
$pdo->exec("INSERT INTO ws_ai_changes VALUES (3, 'form', 'update', 12, 900, '[{\"name\":\"complete\",\"to\":true}]', 'pending')");
$out[] = wrote(); $out[] = count(rows());
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(false, false, false, false, false, false, 0), $out);
}

function test_site_keeper_article_held_by_the_check_gets_no_second_wake()
{
	$out = site_keeper_article_wake_test_run(<<<'PHP'
wrote(); $out['made'] = tick($now + 600);
$pdo->exec("INSERT INTO ws_ai_changes VALUES (3, 'form', 'update', 12, 900, '[{\"name\":\"complete\",\"to\":true}]', 'pending')");
$out['again'] = wrote(); $out['later'] = tick($now + 86400); $out['runs'] = $runs;
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('made' => 1, 'again' => false, 'later' => 0, 'runs' => 1), $out);
}

function test_site_keeper_article_of_a_duty_that_may_no_more_starts_no_run()
{
	$out = site_keeper_article_wake_test_run(<<<'PHP'
// Paused: it waits. Gone on: it runs.
wrote(); $live = false; $out['paused'] = tick($now + 600); $out['kept'] = rows();
$live = true; $out['on'] = tick($now + 600 + 3600);
// The right was taken back, or a person touched or published the draft: it ends and starts nothing.
wrote(13); $gate = 'propose'; $out['taken'] = tick($now + 9000); $out['rows'] = rows(); $out['runs'] = $runs;
$gate = 'apply'; $out['dropped'] = ws_site_keeper_wakes_dropped(3, 0, $now + 99999);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(0, array('waiting 1'), 1), array($out['paused'], $out['kept'], $out['on']));
	pg_assert_same(array(0, array('ran ', 'removed '), 1), array($out['taken'], $out['rows'], $out['runs']));
	pg_assert_same(0, $out['dropped'], 'it is no wake the site dropped as overdue');
}

function test_site_keeper_article_run_writes_that_publication_alone()
{
	$open = array('type' => 'form', 'action' => 'update', 'id' => 12, 'fields' => array('complete' => true));

	foreach (array(array('read_record', array('type' => 'form', 'id' => 12)), array('find_records', array()), array('answer', array()), array('propose_change', $open)) as $call) {
		pg_assert_same('', ws_keeper_article_refused(12, $call[0], $call[1]), $call[0]);
	}

	foreach (array(array('propose_change', array('id' => 13) + $open), array('propose_change', array('action' => 'delete') + $open), array('propose_change', array('type' => 'record_new', 'action' => 'create')),
		array('propose_change', array('chain' => array($open)) + $open), array('set_wake', array()), array('draw_picture', array()), array('propose_page_text', array('page' => 12))) as $call) {
		pg_assert_contains('<#form:12>', ws_keeper_article_refused(12, $call[0], $call[1]), $call[0]);
	}

	pg_assert_same('', ws_keeper_article_refused(0, 'propose_change', array('type' => 'record_new')), 'any other run');
	pg_assert_contains('<#form:12>', ws_keeper_article_brief(12));
	// The assistant's own name for a matter never meets the site's.
	pg_assert_true(ws_keeper_article_matter('a', 12) !== ws_site_keeper_wake_matter('a', "article\n12"));
}

function test_site_keeper_article_wake_is_wired()
{
	$apply = pg_test_function_source('ws_keeper_apply');
	pg_assert_true(strpos($apply, 'ws_keeper_after_web_follow(') < strpos($apply, 'ws_keeper_article_wake_set('), 'after the publication that may follow at once');
	pg_assert_contains('ws_keeper_article_refused(', pg_test_function_source('ws_keeper_call_refused'));
	pg_assert_contains('ws_keeper_article_brief(', pg_test_function_source('ws_keeper_wake_brief'));
}
