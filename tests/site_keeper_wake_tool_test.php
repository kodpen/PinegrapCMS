<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tool set_wake as a run of the Site keeper calls it
 * (ws_site_keeper_wake_run() in
 * includes/workspace/site_keeper_single_wakes.php): whose run may, what its
 * note may not hold, the mark of words from outside, and what the run it
 * wakes is told.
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
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/site_keeper_notebook_run.php');

/**
 * The notebook's run (duties `orders`, which reads orders, and `blog`) with
 * the table of single wakes; set() lets a job call set_wake, an hour ahead
 * of the second 2000 unless it says otherwise.
 *
 * @param string $script fills $out
 * @return mixed $out, null where PHP cannot be started again
 */
function site_keeper_wake_tool_test_run($script)
{
	return site_keeper_notebook_run(<<<'PHP'
$pdo->exec("CREATE TABLE ws_site_keeper_wakes (id INTEGER PRIMARY KEY AUTOINCREMENT, keeper_id INTEGER, duty TEXT, matter TEXT, living INTEGER DEFAULT 1, note TEXT, outside INTEGER DEFAULT 0, chain INTEGER DEFAULT 0, due_at INTEGER, status TEXT, job_id INTEGER DEFAULT 0, run_id INTEGER DEFAULT 0, created_at INTEGER DEFAULT 0, taken_at INTEGER DEFAULT 0, ended_at INTEGER DEFAULT 0, ended_by INTEGER DEFAULT 0, UNIQUE (keeper_id, matter, living))");
$pdo->exec("CREATE TABLE ws_flow_runs (id INTEGER PRIMARY KEY AUTOINCREMENT, flow_id INTEGER, start_key TEXT, status TEXT)");
$pdo->exec("ALTER TABLE ws_assist_jobs ADD COLUMN run_id INTEGER DEFAULT 0");
require_once $pg_dir . '/includes/workspace/site_keeper_permission.php';
function db($sql) { db::$hit = $GLOBALS['pdo']->exec(str_replace('START TRANSACTION', 'BEGIN', $sql)); }
eval(str_replace(array('<?php', "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_wakes.php');", 'mysqli_affected_rows(', "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_goes_on.php');"), array('', '', 'mysqli_affected(', ''), (string) file_get_contents($pg_dir . '/includes/workspace/site_keeper_single_wakes.php')));
function ws_keeper_goes_through($job, $timed) { return true; }
function set($job, $set = array(), $keep = true) { return ws_site_keeper_wake_run(ws_assist_job($job), $set + array('at' => date('Y-m-d H:i', 5600), 'matter' => 'Order 7', 'note' => 'Has it shipped?'), 2000, $keep); }
function wakes($columns = 'duty, note, outside') { return array_map(function ($row) { return implode('|', $row); }, db_items("SELECT $columns FROM ws_site_keeper_wakes ORDER BY id")); }
PHP
		. "\n" . $script);
}

function test_site_keeper_wake_tool_is_the_keepers_and_sets_its_own_duty()
{
	$out = site_keeper_wake_tool_test_run(<<<'PHP'
$out['a person'] = isset(set(job('blog', array(), array('actor_id' => 5)))['error']);
$out['no such duty'] = isset(set(job('gone'))['error']);
$job = job('blog');
$out['tried'] = array(isset(set($job, array(), false)['ok']), wakes(), ws_assist_job($job)['log']);
$out['set'] = isset(set($job, array('duty' => 'orders', 'note' => "Has it\n shipped?"))['ok']);
$out['wakes'] = wakes();
$out['log'] = array_map(function ($line) { return array($line['kind'], $line['values']); }, ws_assist_log_lines(ws_assist_job($job)['log']));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(true, true), array($out['a person'], $out['no such duty']));
	pg_assert_same(array(true, array(), ''), $out['tried'], 'a rehearsal writes nothing');
	pg_assert_true($out['set']);
	pg_assert_same(array('blog|Has it shipped?|0'), $out['wakes'], 'the duty is the run\'s own, whatever the assistant names');
	pg_assert_same(array(array('wake_set', array('at' => 5580, 'note' => 'Has it shipped?'))), $out['log']);
}

// The same rule as the notebook's lines.
function test_site_keeper_wake_tool_keeps_no_person_and_no_secret()
{
	$out = site_keeper_wake_tool_test_run(<<<'PHP'
$job = job('orders', array('opened' => array('order:7')));
foreach (array('name' => array('note' => 'Ask Ayşe Yılmaz again'), 'name in the matter' => array('matter' => 'Ayşe Yılmaz'), 'address' => array('note' => 'Write to jo.doe@shop-mail.de'), 'the duty' => array('note' => 'Look at the new orders every morning and tell me which ones are late.')) as $why => $set) {
	$said = set($job, $set); $out[$why] = (strpos($said['error'] ?? '', 'Refused: ') === 0) ? $said['field'] : '';
}
$out['wakes'] = wakes(); $out['number'] = isset(set($job, array('note' => 'Has order 7 shipped?'))['ok']);
PHP
	);

	if ($out !== null) {
		pg_assert_same(array('name' => 'note', 'name in the matter' => 'matter', 'address' => 'note', 'the duty' => 'note', 'wakes' => array(), 'number' => true), $out);
	}
}

// A note set after a reading from outside marks the run it wakes; a duty that
// publishes after reading the web is given the records it names, no word.
function test_site_keeper_wake_tool_hands_on_no_words_after_a_reading()
{
	$out = site_keeper_wake_tool_test_run(<<<'PHP'
set(job('orders', array('outside_words' => 1)), array('matter' => 'One', 'note' => 'Blue lamps for order 7'));
set(job('orders'), array('matter' => 'Two'));
$pdo->exec("INSERT INTO ws_flow_runs (id, flow_id, start_key, status) VALUES (1, 8, 'wake:1', 'running'), (2, 8, 'wake:2', 'running'), (3, 8, 'at:1:5', 'running'), (4, 8, 'wake:77', 'running')");
$out['wakes'] = wakes('outside');
foreach (array(1, 2, 3, 4) as $run) { $out['marks'][] = ws_site_keeper_wake_marks($run, true); $out['notes'][] = ws_site_keeper_wake_note($run, true); }
$out['plain'] = array(ws_site_keeper_wake_marks(1), ws_site_keeper_wake_marks(2), ws_site_keeper_wake_note(1));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('1', '0'), array_map('strval', $out['wakes']));
	pg_assert_same(array(false, false, false, true), $out['marks'], 'only a wake whose row is gone is taken for marked');
	pg_assert_same(array('order:7 (written after a reading from outside, so its words are left out)', 'Has it shipped?', '', ''), $out['notes']);
	pg_assert_same(array(true, false, 'Blue lamps for order 7'), $out['plain'], 'any other duty');
	$start = pg_test_function_source('ws_assist_job_start');
	pg_assert_contains("strpos((string) (\$run['start_key'] ?? ''), 'wake:') === 0", $start);
	pg_assert_contains('ws_site_keeper_wake_marks((int) $run[\'id\'],', $start);
	pg_assert_contains("ws_site_keeper_wake_note((int) (\$job['run_id'] ?? 0), !empty(ws_keeper_job_duty(\$job)['after_web']))", pg_test_function_source('ws_keeper_wake_given'));
}

// A duty that is no longer allowed takes its waiting wakes along in the
// transaction that writes the permission; a write that fails takes none.
function test_site_keeper_wake_ends_with_the_permission_of_its_duty()
{
	$out = site_keeper_wake_tool_test_run(<<<'PHP'
$source = file_get_contents($pg_dir . '/includes/workspace/site_keeper_permission.php'); $at = strpos($source, 'function ws_keeper_permission_write(');
eval(preg_replace('~require_once\([^;]*\);~', '', str_replace(array('function ws_keeper_permission_write(', 'mysqli_affected_rows('), array('function write(', 'mysqli_affected('), substr($source, $at, strpos($source, "\n}\n", $at) + 3 - $at))));
set(job('orders')); set(job('blog')); $keeper = ws_site_keeper();
$left = function ($keys) { return array('allowed' => array('v' => 1, 'assistant' => 'ai', 'duties' => array_map(function ($key) { return duty($key, array('can' => $key !== 'orders')); }, $keys))); };
$stale = $keeper; $stale['share'] = 31;
$out['stale'] = array(write($stale, $left(array('blog')), array(), 1, 3000), wakes('duty, status'));
$out['same'] = array(write($keeper, array('allowed' => array('v' => 1, 'assistant' => 'ai', 'duties' => array(duty('orders'), duty('blog')))), array(), 1, 3000), wakes('duty, status'));
$out['off'] = array(write(ws_site_keeper(), $left(array('orders', 'blog')), array(), 1, 3000), wakes('duty, status, ended_by'));
$out['none'] = array(write(ws_site_keeper(), $left(array()), array(), 1, 3000), wakes('duty, status, ended_by'));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(false, array('orders|waiting', 'blog|waiting')), $out['stale']);
	pg_assert_same(array(true, array('orders|waiting', 'blog|waiting')), $out['same']);
	pg_assert_same(array(true, array('orders|dropped|1', 'blog|waiting|0')), $out['off']);
	pg_assert_same(array(true, array('orders|dropped|1', 'blog|dropped|1')), $out['none']);
}

// The summary counts what the site dropped, not what a person took away.
function test_site_keeper_wake_dropped_is_counted_for_the_summary()
{
	$out = site_keeper_wake_tool_test_run(<<<'PHP'
foreach (array(array(100, 0, 'dropped'), array(200, 0, 'dropped'), array(300, 0, 'dropped'), array(300, 5, 'dropped'), array(300, 0, 'ran'), array(301, 0, 'dropped')) as $i => $row) { db_q("INSERT INTO ws_site_keeper_wakes (keeper_id, duty, matter, living, note, status, ended_at, ended_by) VALUES (1, 'blog', ?, NULL, '', ?, ?, ?)", array('m' . $i, $row[2], $row[0], $row[1])); }
$out = array(ws_site_keeper_wakes_dropped(1, 100, 300), ws_site_keeper_wakes_dropped(2, 100, 300));
PHP
	);

	if ($out !== null) {
		pg_assert_same(array(2, 0), $out);
		pg_assert_contains('ws_site_keeper_wakes_dropped(', pg_test_function_source('ws_keeper_summary_send'));
	}
}
