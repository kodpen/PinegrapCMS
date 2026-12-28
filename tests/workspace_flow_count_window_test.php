<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the window of a flow's "since the last run" counts
 * (ws_flow_count_window(), flow_records.php; ws_scheduled_count_bounds(),
 * scheduled.php): where it opens and closes for a flow that starts at a time,
 * on an event or by hand, and that the runs of a flow tell each record once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_runs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/flow_records.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/scheduled.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/steps.php');

/**
 * What the product's own functions answer on an in-memory database: a flow 3
 * with the anchor 5, its version published at $given['published'].
 * $given: published, anchor (hidden | converted), sched (id, started, status,
 * detail), runs (id, sched, started, status), orders (their moments), ask
 * (id, sched, started, event: the run that reads; id 0 for Try). Every moment
 * is seconds after the base. Null without pdo_sqlite.
 */
function workspace_flow_count_window_test_ask($given)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run('$given = ' . var_export($given, true) . ";\n"
		. pg_test_function_source('ws_flow_run_open') . "\n"
		. pg_test_function_source('ws_scheduled_count_bounds') . "\n"
		. pg_test_function_source('ws_step_action_row') . "\n"
		. pg_test_function_source('ws_scheduled_anchor_converted') . "\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('WS_FLOW_RUNS_KEEP', 2592000);
require $pg_dir . '/includes/workspace/flow_records.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }

$pdo->exec('CREATE TABLE ws_scheduled_actions (id INTEGER PRIMARY KEY, flow_id INT, anchor TEXT, status TEXT)');
$pdo->exec('CREATE TABLE ws_flows (id INTEGER PRIMARY KEY, version_id INT)');
$pdo->exec('CREATE TABLE ws_flow_versions (id INTEGER PRIMARY KEY, published_at INT)');
$pdo->exec('CREATE TABLE ws_scheduled_runs (id INTEGER PRIMARY KEY, action_id INT, started_at INT, finished_at INT, status TEXT, detail TEXT)');
$pdo->exec('CREATE TABLE ws_flow_runs (id INTEGER PRIMARY KEY, flow_id INT, status TEXT, start_key TEXT, context TEXT, started_at INT)');
$pdo->exec('CREATE TABLE orders (order_date INT)');

// The last moment named is ten minutes ago.
$base = time() - 600 - (int) $given['ask']['started'];

if ($given['anchor'] !== '') {
	$pdo->exec("INSERT INTO ws_scheduled_actions VALUES (5, 3, '" . $given['anchor'] . "', 'active')");
}

$pdo->exec('INSERT INTO ws_flows VALUES (3, ' . (($given['published'] === null) ? 0 : 8) . ')');

if ($given['published'] !== null) {
	$pdo->exec('INSERT INTO ws_flow_versions VALUES (8, ' . ($base + $given['published']) . ')');
}

foreach ($given['sched'] as $row) {
	$pdo->prepare('INSERT INTO ws_scheduled_runs VALUES (?, 5, ?, ?, ?, ?)')->execute(array($row[0], $base + $row[1], $base + $row[1] + 1, $row[2], $row[3] ?? '[{"step":"action"}]'));
}

foreach ($given['runs'] as $row) {
	$pdo->prepare('INSERT INTO ws_flow_runs VALUES (?, 3, ?, ?, ?, ?)')->execute(array($row[0], $row[3], 'k' . $row[0], ($row[1] > 0) ? '{"sched_run":' . $row[1] . '}' : '{"trigger":"manual"}', $base + $row[2]));
}

foreach ($given['orders'] as $moment) {
	$pdo->exec('INSERT INTO orders VALUES (' . ($base + $moment) . ')');
}

$ask = $given['ask'];
$run = array('id' => $ask['id'], 'flow_id' => 3, 'version_id' => 8, 'started_at' => $base + $ask['started']);
$context = array('sched_run' => $ask['sched']) + (!empty($ask['event']) ? array('event' => 'order.created') : array());
list($from, $before) = ws_scheduled_count_bounds(ws_step_action_row($run, $context, null));

echo json_encode(array(
	'from'   => $from - $base,
	'before' => ($before > 0) ? $before - $base : 0,
	'day'    => abs($from - (time() - 86399)) <= 1,
	'orders' => (int) db_value('SELECT COUNT(*) FROM orders WHERE order_date >= ' . $from . (($before > 0) ? ' AND order_date < ' . $before : '')),
));
PHP
	);
}

function workspace_flow_count_window_test_same($from, $before, $given, $message)
{
	$got = workspace_flow_count_window_test_ask($given + array('published' => -9000, 'anchor' => 'hidden', 'sched' => array(), 'runs' => array(), 'orders' => array()));

	if ($got !== null) {
		pg_assert_same(array($from, $before), array($got['from'], $got['before']), $message);
	}

	return $got;
}

// An hourly flow, one order: the run after it tells it, the later ones do not.
function test_workspace_flow_count_window_tells_an_order_once()
{
	$sched = array(array(1, 3600, 'done'), array(2, 7200, 'done'), array(3, 10800, 'done'));
	$runs = array(array(11, 1, 3600, 'done'), array(12, 2, 7200, 'done'), array(13, 3, 10800, 'running'));
	$told = array();

	foreach (array(1, 2, 3) as $n) {
		$got = workspace_flow_count_window_test_ask(array('published' => 0, 'anchor' => 'hidden', 'sched' => array_slice($sched, 0, $n), 'runs' => array_slice($runs, 0, $n),
			'orders' => array(1800, 7200), 'ask' => array('id' => 10 + $n, 'sched' => $n, 'started' => 3600 * $n)));

		if ($got === null) {
			return;
		}

		$told[] = $got['orders'];
	}

	pg_assert_same(array(1, 0, 1), $told, 'one placed in the second the second run starts is told by the third');
}

// A weekly flow, and a daily one whose run came late: nothing between two
// runs is left out, however far apart they are.
function test_workspace_flow_count_window_leaves_nothing_out()
{
	$week = 7 * 86400;
	$got = workspace_flow_count_window_test_same(0, $week, array('sched' => array(array(1, 0, 'done'), array(2, $week, 'done')),
		'runs' => array(array(11, 1, 0, 'done'), array(12, 2, $week, 'running')), 'orders' => array(60, 86400, $week - 60),
		'ask' => array('id' => 12, 'sched' => 2, 'started' => $week)), 'weekly');

	if ($got !== null) {
		pg_assert_same(3, $got['orders'], 'six days ago too');
	}

	$late = 86400 + 2100;
	workspace_flow_count_window_test_same(0, $late, array('sched' => array(array(1, 0, 'done'), array(2, $late, 'done')),
		'runs' => array(array(11, 1, 0, 'done'), array(12, 2, $late, 'running')), 'ask' => array('id' => 12, 'sched' => 2, 'started' => $late)), 'a daily run 35 minutes late');
}

// The first run ever opens at the publication; a run that failed or started
// nothing leaves its records to the next; a pause is no edge; an earlier run
// read again (Try with a run chosen) keeps its own window.
function test_workspace_flow_count_window_which_run_opens_it()
{
	workspace_flow_count_window_test_same(-9000, 3600, array('sched' => array(array(1, 3600, 'done')), 'runs' => array(array(11, 1, 3600, 'running')),
		'ask' => array('id' => 11, 'sched' => 1, 'started' => 3600)), 'the first run ever');

	$sched = array(array(1, 0, 'done'), array(2, 3600, 'done'), array(3, 7200, 'skipped'), array(4, 10800, 'done'));

	workspace_flow_count_window_test_same(0, 10800, array('sched' => $sched, 'runs' => array(array(11, 1, 0, 'done'), array(12, 2, 3600, 'failed'), array(14, 4, 10800, 'running')),
		'ask' => array('id' => 14, 'sched' => 4, 'started' => 10800)), 'after a failed and a skipped run');
	workspace_flow_count_window_test_same(0, 3600, array('sched' => $sched, 'runs' => array(array(11, 1, 0, 'done'), array(12, 2, 3600, 'done'), array(14, 4, 10800, 'done')),
		'ask' => array('id' => 12, 'sched' => 2, 'started' => 3600)), 'an earlier run chosen for Try');

	$month = 20 * 86400;
	workspace_flow_count_window_test_same(0, $month, array('sched' => array(array(1, 0, 'done'), array(2, $month, 'done')),
		'runs' => array(array(11, 1, 0, 'done'), array(12, 2, $month, 'running')), 'ask' => array('id' => 12, 'sched' => 2, 'started' => $month)), 'taken up again after a pause');
}

// Try without a run: from the last run that counted to now; a flow never
// published counts the last day.
function test_workspace_flow_count_window_try()
{
	workspace_flow_count_window_test_same(3600, 0, array('sched' => array(array(1, 3600, 'done')), 'runs' => array(array(11, 1, 3600, 'done')),
		'ask' => array('id' => 0, 'sched' => 0, 'started' => 7200)), 'a run starting now');

	$got = workspace_flow_count_window_test_ask(array('published' => null, 'anchor' => '', 'sched' => array(), 'runs' => array(), 'orders' => array(),
		'ask' => array('id' => 0, 'sched' => 0, 'started' => 7200)));

	if ($got !== null) {
		pg_assert_true($got['day'], 'never published: the last day');
	}
}

// A flow an event starts: what started it was made in the second it starts
// in, so that second is in and the earlier run's is out.
function test_workspace_flow_count_window_event_start()
{
	$got = workspace_flow_count_window_test_same(3601, 7201, array('sched' => array(array(1, 3600, 'done'), array(2, 7200, 'done')),
		'runs' => array(array(11, 1, 3600, 'done'), array(12, 2, 7200, 'running')), 'orders' => array(3600, 7200),
		'ask' => array('id' => 12, 'sched' => 2, 'started' => 7200, 'event' => true)), 'an event');

	if ($got !== null) {
		pg_assert_same(1, $got['orders'], 'the order that started it, not the one before');
	}
}

// A run nothing on a clock started (by hand, a web address, another flow):
// the flow's own earlier run; with every run cleared, the days they are kept.
function test_workspace_flow_count_window_without_an_anchor()
{
	workspace_flow_count_window_test_same(3600, 7200, array('anchor' => '', 'runs' => array(array(11, 0, 3600, 'done'), array(12, 0, 5400, 'failed'), array(13, 0, 7200, 'running')),
		'ask' => array('id' => 13, 'sched' => 0, 'started' => 7200)), 'the last run that counted');
	workspace_flow_count_window_test_same(-9000, 7200, array('anchor' => '', 'runs' => array(array(13, 0, 7200, 'running')),
		'ask' => array('id' => 13, 'sched' => 0, 'started' => 7200)), 'the first one');

	$got = workspace_flow_count_window_test_ask(array('published' => -100 * 86400, 'anchor' => '', 'sched' => array(), 'runs' => array(array(13, 0, 7200, 'running')), 'orders' => array(),
		'ask' => array('id' => 13, 'sched' => 0, 'started' => 7200)));

	if ($got !== null) {
		pg_assert_same(7200 - 2592000, $got['from'], 'published long ago, no run kept');
	}
}

// A converted action goes on from its last run as an action; a hidden
// anchor's run that started no flow is no edge.
function test_workspace_flow_count_window_converted()
{
	$given = array('published' => 1000, 'sched' => array(array(1, 0, 'done'), array(2, 3600, 'done')), 'runs' => array(array(12, 2, 3600, 'running')),
		'ask' => array('id' => 12, 'sched' => 2, 'started' => 3600));

	workspace_flow_count_window_test_same(0, 3600, array('anchor' => 'converted') + $given, 'the run before it became a flow');
	workspace_flow_count_window_test_same(1000, 3600, array('anchor' => 'hidden') + $given, 'a start that made no run');
}

// The condition box, its Try, a text's {{count:…}} and a report ask the one
// reader; a row that is no flow's counts from its own last run as before.
function test_workspace_flow_count_window_one_reader()
{
	foreach (array('ws_flow_condition_run', 'ws_flow_box_try') as $name) {
		$source = pg_test_function_source($name);

		pg_assert_contains("ws_scheduled_rules_hold(\$owner, array(\$check['rule']), ", $source, $name);
		pg_assert_false(strpos($source, "'last_run_at' => 0") !== false, $name . ' asks for no fixed day');
	}

	foreach (array('ws_scheduled_fill', 'ws_scheduled_rules_hold', 'ws_scheduled_summary') as $name) {
		pg_assert_same(1, preg_match('/ws_scheduled_metric_value\([^;]*, (\$row|\(array\) \$row)\)/', pg_test_function_source($name)), $name . ' hands the row on');
	}

	pg_assert_same(array(101, 0), ws_scheduled_count_bounds(array('last_run_at' => 100)));
	pg_assert_true(abs(ws_scheduled_count_bounds(array())[0] - (time() - 86399)) <= 1, 'one that has not run: the last day');

	foreach (ws_scheduled_metrics() as $key => $metric) {
		pg_assert_same(strpos($metric['label'], 'since the last run') !== false, !empty($metric['since']), $key);
	}
}
