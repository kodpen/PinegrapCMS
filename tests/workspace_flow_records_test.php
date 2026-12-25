<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the box of the workspace's flows that reads the records of a
 * list page (kind list_records, includes/workspace/flow_records.php): the
 * records the page's RSS feed would give, picked by the feed's own query
 * (pg_sw_form_feed_pick(), split out of pg_sw_form_feed_parts()), a page not
 * open to everyone refused, and the window of "only records new since the
 * last run": from the start moment of the last run that sent (in) to this
 * run's start moment (out), the first run from the moment its version was
 * published, a record's date the later of when it was made and the list's
 * one publication-date field, the records dated before the window that were
 * changed inside it counted as left out.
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
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

// A function's source without its comment lines.
function workspace_flow_records_test_source($function)
{
	return (string) preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', pg_test_function_source($function));
}

// One record row as the box reads it.
function workspace_flow_records_test_row($id, $date, $modified = 0)
{
	return array('id' => $id, 'date' => $date, 'modified' => $modified);
}

// The feed reads its records through the pick, with the query it had before
// the split: complete records of the form under the list's filters, the
// newest 50 by the moment they were made.
function test_workspace_flow_records_feed_pick_unchanged()
{
	$clause = array('join' => ' LEFT JOIN x ON 1', 'where' => " AND (x.a = 'b')");
	$expected = "SELECT forms.id, forms.reference_code, forms.address_name, forms.submitted_timestamp
         FROM forms
          LEFT JOIN x ON 1
         WHERE forms.page_id = '7'
           AND forms.complete = 1
            AND (x.a = 'b')
         ORDER BY forms.submitted_timestamp DESC
         LIMIT 50";
	$squash = function ($sql) {
		return trim((string) preg_replace('/\s+/', ' ', $sql));
	};

	pg_assert_same($squash($expected), $squash(pg_sw_form_feed_pick_sql(7, $clause, array())), 'the feed\'s query');

	$source = workspace_flow_records_test_source('pg_sw_form_feed_parts');
	pg_assert_contains('pg_sw_form_feed_pick($page_id, $page_name, $feed)', $source, 'the feed calls the pick with no extras');
	pg_assert_false(strpos($source, 'SELECT forms.id') !== false, 'the feed has no query of its own');
	pg_assert_contains('\'pubDate\'     => date(\'r\', (int)$record[\'feed_timestamp\'])', $source, 'an item is dated by the pick');

	// The box's extras widen the select and the condition, never the feed's.
	$extra = pg_sw_form_feed_pick_sql(7, $clause, array('select' => ', forms.last_modified_timestamp', 'join' => ' LEFT JOIN y ON 1', 'where' => ' AND 1', 'limit' => 500));
	pg_assert_contains('forms.last_modified_timestamp', $extra);
	pg_assert_contains('LIMIT 500', $extra);
	pg_assert_contains("forms.complete = 1", $extra);
}

// A page is read only when everybody may open it and it lists records with
// a feed: a missing page, a folder not open to everyone or a page with no
// public list is refused, at the box's save and again each run.
function test_workspace_flow_records_private_page_refused()
{
	$page = array('page_id' => 4, 'page_name' => 'news', 'page_folder' => 2);
	$list = array('type' => 'form_list_view', 'custom_form_page_id' => 9);

	pg_assert_same('', ws_flow_records_page_refusal($page, 'public', $list));
	pg_assert_true(ws_flow_records_page_refusal(null, 'public', $list) !== '', 'no page');
	pg_assert_true(ws_flow_records_page_refusal($page, 'private', $list) !== '', 'a private folder');
	pg_assert_true(ws_flow_records_page_refusal($page, 'registration', $list) !== '', 'a folder for members');
	pg_assert_true(ws_flow_records_page_refusal($page, 'public', null) !== '', 'no list open to everyone');
	pg_assert_true(ws_flow_records_page_refusal($page, 'public', array('type' => 'form_item_view', 'custom_form_page_id' => 9)) !== '', 'a record page is no list');

	// Checked at the run too, not only when the box is saved.
	pg_assert_contains('ws_flow_records_page(', workspace_flow_records_test_source('ws_step_list_records_check'));
	pg_assert_contains('ws_step_list_records_check(', workspace_flow_records_test_source('ws_step_list_records_do'));
}

// The window holds a record made at the earlier start and leaves out one
// made at this start.
function test_workspace_flow_records_window_edges()
{
	$split = ws_flow_records_split(array(
		workspace_flow_records_test_row(1, 1000),
		workspace_flow_records_test_row(2, 1500),
		workspace_flow_records_test_row(3, 2000),
		workspace_flow_records_test_row(4, 999),
	), 1000, 2000);

	pg_assert_same(array(1, 2), array_column($split['in'], 'id'), 'at the earlier start in, at this start out');
	pg_assert_same(0, $split['left_out_count']);
}

// A record published while a run works is past that run's start: the run
// leaves it, and the next run, whose window opens at that start, gives it.
function test_workspace_flow_records_published_while_running()
{
	$start = 2000;
	$record = workspace_flow_records_test_row(5, 2003);

	pg_assert_same(array(), ws_flow_records_split(array($record), 1000, $start)['in'], 'not in the run that was working');

	$from = ws_flow_records_edge(array(array('started_at' => $start, 'flow_status' => 'done')), 500);
	pg_assert_same($start, $from, 'the next window opens at that start');
	pg_assert_same(array(5), array_column(ws_flow_records_split(array($record), $from, 3000)['in'], 'id'));
}

// A record dated before the window is not sent; it is counted as left out
// only when it was changed inside the window (set live then, as a draft
// usually is), not the whole archive.
function test_workspace_flow_records_left_out()
{
	$split = ws_flow_records_split(array(
		workspace_flow_records_test_row(6, 500, 1500),
		workspace_flow_records_test_row(7, 400, 900),
		workspace_flow_records_test_row(8, 300, 2500),
	), 1000, 2000);

	pg_assert_same(array(), $split['in']);
	pg_assert_same(1, $split['left_out_count'], 'changed inside the window');
	pg_assert_same(array(6), array_column($split['left_out'], 'id'));
}

// With no earlier run that sent, the window opens when the flow's version
// was published: a new digest never mails the archive.
function test_workspace_flow_records_first_run()
{
	pg_assert_same(1200, ws_flow_records_edge(array(), 1200), 'no earlier run');
	pg_assert_same(array(), ws_flow_records_split(array(workspace_flow_records_test_row(9, 1100)), 1200, 1300)['in'], 'the archive stays');
}

// A start that fires twice runs once: its anchor is claimed by one UPDATE
// before its run is written, and the flow's run keyed by that anchor run.
// An anchor run that started no flow run, or whose run failed or was
// cancelled, is no edge: its records go to the next run.
function test_workspace_flow_records_start_twice()
{
	$execute = workspace_flow_records_test_source('ws_scheduled_execute');
	$claim = strpos($execute, 'SET running_at');
	$record = strpos($execute, 'ws_scheduled_record_run(');
	pg_assert_true(($claim !== false) && ($record !== false) && ($claim < $record), 'claimed before the run is written');
	pg_assert_contains("'sched:'", workspace_flow_records_test_source('ws_flow_anchor_start_key'));

	pg_assert_same(1000, ws_flow_records_edge(array(
		array('started_at' => 3000, 'flow_status' => ''),
		array('started_at' => 2000, 'flow_status' => 'failed'),
		array('started_at' => 1500, 'flow_status' => 'cancelled'),
		array('started_at' => 1000, 'flow_status' => 'done'),
	), 10), 'only a run that sent is an edge');
	pg_assert_same(2000, ws_flow_records_edge(array(array('started_at' => 2000, 'flow_status' => 'waiting')), 10), 'an open run counts');
	pg_assert_same(2000, ws_flow_records_edge(array(array('started_at' => 2000, 'flow_status' => 'running')), 10));

	// After a failed run, the next one gives both windows' records.
	$from = ws_flow_records_edge(array(array('started_at' => 2000, 'flow_status' => 'failed'), array('started_at' => 1000, 'flow_status' => 'done')), 10);
	pg_assert_same(array(1, 2), array_column(ws_flow_records_split(array(
		workspace_flow_records_test_row(1, 1500),
		workspace_flow_records_test_row(2, 2500),
	), $from, 3000)['in'], 'id'));

	// An anchor run's flow run: by its start key, or by the anchor run a
	// Run now's context names.
	pg_assert_same(12, ws_flow_records_run_sched('sched:12', ''));
	pg_assert_same(13, ws_flow_records_run_sched('tok:abc', '{"trigger":"schedule","sched_run":13}'));
	pg_assert_same(0, ws_flow_records_run_sched('manual', '{"trigger":"manual"}'));
	pg_assert_same(0, ws_flow_records_run_sched('tok:abc', 'not json'));
}

// The windows of a run and of Try, asked of the product's own queries on an
// in-memory database: a flow published 200 days ago, its anchor 5. $anchors:
// id => days ago it started, status, detail; $runs: sched => days ago,
// status, key (its start key). Days are counted from now, 0.5 is noon
// yesterday. Null without pdo_sqlite.
function workspace_flow_records_test_windows($anchors, $runs, $published = 200)
{
	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	return pg_test_php_run('$given = ' . var_export(array($anchors, $runs, $published), true) . ";\n"
		. pg_test_function_source('ws_flow_run_open') . "\n" . <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('WS_FLOW_RUNS_KEEP', 2592000);
require $pg_dir . '/includes/workspace/flow_records.php';

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }

$pdo->exec('CREATE TABLE ws_scheduled_actions (id INTEGER PRIMARY KEY, flow_id INT)');
$pdo->exec('CREATE TABLE ws_flows (id INTEGER PRIMARY KEY, version_id INT)');
$pdo->exec('CREATE TABLE ws_flow_versions (id INTEGER PRIMARY KEY, published_at INT)');
$pdo->exec('CREATE TABLE ws_scheduled_runs (id INTEGER PRIMARY KEY, action_id INT, started_at INT, finished_at INT, status TEXT, detail TEXT)');
$pdo->exec('CREATE TABLE ws_flow_runs (id INTEGER PRIMARY KEY, flow_id INT, status TEXT, start_key TEXT, context TEXT, started_at INT)');

list($anchors, $runs, $published) = $given;
$now = time();
$at = function ($days) use ($now) { return $now - (int) round($days * 86400); };

$pdo->exec('INSERT INTO ws_scheduled_actions VALUES (5, 3)');
$pdo->exec('INSERT INTO ws_flows VALUES (3, 8)');
$pdo->exec('INSERT INTO ws_flow_versions VALUES (8, ' . $at($published) . ')');

$add = $pdo->prepare('INSERT INTO ws_scheduled_runs VALUES (?, 5, ?, ?, ?, ?)');
$pdo->beginTransaction();

foreach ($anchors as $id => $row) {
	$add->execute(array($id, $at($row[0]), ($row[1] === 'open') ? 0 : $at($row[0]) + 1, ($row[1] === 'open') ? 'done' : $row[1], $row[2] ?? '[{"step":"action","ok":true,"text":"started"}]'));
}

$add = $pdo->prepare('INSERT INTO ws_flow_runs (flow_id, status, start_key, context, started_at) VALUES (3, ?, ?, ?, ?)');

foreach ($runs as $row) {
	$add->execute(array($row[2], 'k' . $row[0] . '-' . $row[1], ($row[0] > 0) ? '{"trigger":"schedule","sched_run":' . $row[0] . '}' : '{"trigger":"flow"}', $at($row[1])));
}

// The run that reads now.
$pdo->exec('INSERT INTO ws_scheduled_runs VALUES (90000, 5, ' . $now . ", 0, 'done', '[]')");
$real = ws_flow_records_window(array('sched_run' => 90000), array('flow_id' => 3, 'version_id' => 8));
$pdo->exec('DELETE FROM ws_scheduled_runs WHERE id = 90000');
$try = ws_flow_records_window_try(array('id' => 3));

echo json_encode(array('run' => round(($now - $real['from']) / 86400, 2), 'try' => round(($now - $try['from']) / 86400, 2)));
PHP
	);
}

function workspace_flow_records_test_opens($days, $anchors, $runs, $message, $published = 200)
{
	$windows = workspace_flow_records_test_windows($anchors, $runs, $published);

	if ($windows !== null) {
		pg_assert_same(array('run' => $days, 'try' => $days), $windows, $message);
	}
}

// A flow's run is cleared 30 days after it ended, its anchor's run never: a
// digest that runs less often than that has no run to read, and its window
// opened when the flow was published, so every mail repeated the last 50
// posts. An old start whose own row ended done is an edge without its run;
// the window of a run and of Try is the same.
function test_workspace_flow_records_swept_run_is_an_edge()
{
	$done = array(1 => array(62, 'done'), 2 => array(31, 'done'));

	workspace_flow_records_test_opens(31, $done, array(array(2, 31, 'done')), 'before the sweep');
	workspace_flow_records_test_opens(31, $done, array(), 'a month, after the sweep');
	workspace_flow_records_test_opens(61, array(1 => array(61, 'done')), array(), 'every two months');
	workspace_flow_records_test_opens(365, array(1 => array(365, 'done')), array(), 'once a year', 800);
	workspace_flow_records_test_opens(31, $done, array(), 'a new version published in between', 5);
	workspace_flow_records_test_opens(200, array(), array(), 'never ran: from its publication');

	// A run still there tells how it went, however old its start is.
	workspace_flow_records_test_opens(62, $done, array(array(2, 31, 'failed')), 'failed and not cleared yet: its records go to this run');
	workspace_flow_records_test_opens(40, array(1 => array(62, 'done'), 2 => array(40, 'done')), array(array(2, 40, 'waiting')), 'open for 40 days');

	// A start of the last 30 days without a run started none.
	workspace_flow_records_test_opens(31, $done + array(3 => array(10, 'done')), array(), 'started nothing ten days ago');
	workspace_flow_records_test_opens(12, $done + array(3 => array(12, 'done')), array(array(3, 12, 'done')), 'a Run now between two planned starts');

	// One that did not end, was refused or skipped is no edge.
	foreach (array('open', 'failed', 'skipped') as $status) {
		workspace_flow_records_test_opens(62, array(1 => array(62, 'done'), 2 => array(31, $status)), array(), $status);
	}
}

// A converted action's run reads skipped when a Condition of its flow left
// on no, and when its run was cancelled: only the first one worked.
function test_workspace_flow_records_swept_converted()
{
	$rows = function ($status, $steps) {
		return array(1 => array(62, 'done'), 2 => array(31, $status, json_encode($steps)));
	};
	$started = array('step' => 'action', 'ok' => true, 'text' => 'started');
	$ended = array('step' => 'flow', 'ok' => false, 'text' => 'ended');
	$rule = array('step' => 'rules', 'ok' => false, 'text' => 'no');

	workspace_flow_records_test_opens(31, $rows('skipped', array($started, $ended, $rule)), array(), 'a Condition left on no');
	workspace_flow_records_test_opens(62, $rows('skipped', array($started, $ended)), array(), 'cancelled');
	workspace_flow_records_test_opens(62, $rows('skipped', array($rule)), array(), 'its rules did not hold');
	workspace_flow_records_test_opens(62, $rows('failed', array($started, $ended)), array(), 'failed');
}

// Any number of starts that sent nothing may lie between: an hourly flow
// whose owner was disabled for days skips every hour, one whose box fails
// does so each time. Only the last 100 were read, and the window opened at
// the publication. Runs another flow started do not hide the last start.
function test_workspace_flow_records_from_past_many()
{
	$skipped = array(1 => array(12, 'done'));
	$failed = $skipped;
	$runs = array(array(1, 12, 'done'));
	$failed_runs = $runs;
	$other = $runs;

	for ($i = 2; $i <= 252; $i++) {
		$days = 11 - ($i / 24);
		$skipped[$i] = array($days, 'skipped', '[{"step":"rules","ok":false,"text":"no longer on the staff"}]');
		$failed[$i] = array($days, 'done');
		$failed_runs[] = array($i, $days, 'failed');
	}

	for ($i = 0; $i < 600; $i++) {
		$other[] = array(0, 10 - $i / 100, 'done');
	}

	workspace_flow_records_test_opens(12, $skipped, $runs, 'skipped 251 times');
	workspace_flow_records_test_opens(12, $failed, $failed_runs, 'failed 251 times');
	workspace_flow_records_test_opens(12, array(1 => array(12, 'done')), $other, '600 runs another flow started');
}

// The moment a record went live: the list's one "date field is at most now"
// filter names it, and the record's date is the later of that and when it
// was made. None or two such filters on different fields: the moment it was
// made only. The same field twice (a list and its detail page both holding
// the filter, merged) is one field.
function test_workspace_flow_records_live_field()
{
	$live = array('field' => 'publish_date', 'operator' => 'is less than or equal to', 'value' => '', 'dynamic_value' => 'current date and time');

	pg_assert_same('publish_date', ws_flow_records_live_field(array(
		array('field' => 'status', 'operator' => 'is equal to', 'value' => 'Live', 'dynamic_value' => ''),
		array('field' => 'publish_date', 'operator' => 'is greater than or equal to', 'value' => '2000-01-01 00:00:00', 'dynamic_value' => ''),
		$live,
	)));
	pg_assert_same('publish_date', ws_flow_records_live_field(array(array('field' => 'Publish_Date', 'operator' => 'is less than', 'value' => '', 'dynamic_value' => 'current date') + $live)), 'its name as the filters compare it');
	pg_assert_same('', ws_flow_records_live_field(array()), 'none');
	pg_assert_same('', ws_flow_records_live_field(array($live, array('field' => 'go_live') + $live)), 'two');
	pg_assert_same('publish_date', ws_flow_records_live_field(array($live, $live)), 'the same filter twice');
	pg_assert_same('publish_date', ws_flow_records_live_field(array($live, array('field' => ' Publish_Date ', 'operator' => 'is less than', 'dynamic_value' => 'current date') + $live)), 'the same field twice, other case and spacing');
	pg_assert_same('', ws_flow_records_live_field(array($live, $live, array('field' => 'go_live') + $live)), 'two fields, one of them twice');
	pg_assert_same('', ws_flow_records_live_field(array(array('value' => '2026-01-01') + $live)), 'a fixed value is no moment of going live');
	pg_assert_same('', ws_flow_records_live_field(array(array('operator' => 'is greater than') + $live)));
	pg_assert_same('', ws_flow_records_live_field(array('x', null)));

	$at = strtotime('2026-11-10 09:00:00');
	pg_assert_same($at, ws_flow_records_date(100, '2026-11-10 09:00:00'), 'set live after it was made');
	pg_assert_same($at, ws_flow_records_date($at, '2026-01-01 00:00:00'), 'made after its date');
	pg_assert_same(100, ws_flow_records_date(100, ''), 'no date');
	pg_assert_same(100, ws_flow_records_date(100, 'soon'), 'not a date');
}

// A list compares its "date field at most now" filter as stored text
// (prepare_sql_operation()): against "current date" ('Y-m-d') a date and
// time value, or any value with "is less than", is shown only from the
// next midnight. The record's date is that moment, or it falls before the
// run that first lists it and no run reads it.
function test_workspace_flow_records_live_shown()
{
	$rule = function ($operator, $dynamic) {
		return array('field' => 'publish_date', 'operator' => $operator, 'value' => '', 'dynamic_value' => $dynamic);
	};
	$filters = array($rule('is less than or equal to', 'current date'), array('field' => 'status', 'operator' => 'is equal to', 'value' => 'Live', 'dynamic_value' => ''));
	$rules = ws_flow_records_live_rules($filters, 'publish_date');

	pg_assert_same(array(array('is less than or equal to', 'current date')), $rules, 'the live field\'s own rules');
	pg_assert_same(array(), ws_flow_records_live_rules($filters, ''), 'no live field');

	$noon = strtotime('2026-11-10 12:00:00');
	$day = strtotime('2026-11-10 00:00:00');
	$next = strtotime('2026-11-11 00:00:00');

	pg_assert_same($day, ws_flow_records_date(100, '2026-11-10', $rules), 'a date at most today: from its midnight');
	pg_assert_same($next, ws_flow_records_date(100, '2026-11-10 12:00:00', $rules), 'a date and time at most today: from the next midnight');
	pg_assert_same($next, ws_flow_records_date(100, '2026-11-10', array(array('is less than', 'current date'))), 'before today: the next day');
	pg_assert_same($noon, ws_flow_records_date(100, '2026-11-10 12:00:00', array(array('is less than or equal to', 'current date and time'))), 'at most now: its moment');
	pg_assert_same($day, ws_flow_records_date(100, '2026-11-10', array(array('is less than or equal to', 'current date and time'))), 'a date at most now: its midnight');
	pg_assert_same($next, ws_flow_records_date(100, '2026-11-10 12:00:00', array(array('is less than or equal to', 'current date and time'), array('is less than', 'current date'))), 'two rules: the later moment');
	pg_assert_same($next + 3600, ws_flow_records_date($next + 3600, '2026-11-10 12:00:00', $rules), 'made after it is shown');
	pg_assert_same(100, ws_flow_records_date(100, 'soon', $rules), 'not a date');
}

// A step kind of its own: a page and the option, nothing filled from the
// run, the count, the left-out count and the list for a For each box;
// classed as a read; the option asks for a flow that starts at a time.
function test_workspace_flow_records_kind()
{
	$kinds = ws_step_kinds();

	pg_assert_true(isset($kinds['list_records']));
	pg_assert_same('list_records', $kinds['list_records']['type']);
	pg_assert_same(array(), $kinds['list_records']['texts']);
	pg_assert_same(array('count', 'left_out', 'records'), array_column($kinds['list_records']['outputs'], 'key'));
	pg_assert_same(array('done', 'failed'), ws_flow_kinds()['list_records']['outcomes']);
	pg_assert_same(WS_TIER_READ, ws_flow_box_tiers()['list_records']);
	pg_assert_false(in_array('list_records', ws_flow_member_kinds(), true), 'not offered to a role-3 member\'s own flow');

	pg_assert_same(array('page_id' => 4, 'only_new' => 1), ws_step_config_normalize('list_records', array('page_id' => '4', 'only_new' => 'yes', 'x' => 1)));
	pg_assert_same(array('page_id' => 0, 'only_new' => 0), ws_step_config_normalize('list_records', array('page_id' => -3)));
	pg_assert_true(count(ws_step_config_problems('list_records', array('page_id' => 0, 'only_new' => 0), 'Read')) === 1, 'needs its page');
	pg_assert_same(array(), ws_step_config_problems('list_records', array('page_id' => 4, 'only_new' => 1), 'Read'));

	pg_assert_true(count(ws_flow_records_time_problems(array('page_id' => 4, 'only_new' => 1), 'Read', false)) === 1, 'only new needs a start at a time');
	pg_assert_same(array(), ws_flow_records_time_problems(array('page_id' => 4, 'only_new' => 1), 'Read', true));
	pg_assert_same(array(), ws_flow_records_time_problems(array('page_id' => 4, 'only_new' => 0), 'Read', false));
	pg_assert_true(ws_flow_records_starts_at_time(array('nodes' => array(array('kind' => 'schedule')))));
	pg_assert_false(ws_flow_records_starts_at_time(array('nodes' => array(array('kind' => 'manual')))));
	pg_assert_contains('ws_flow_records_time_problems(', workspace_flow_records_test_source('ws_flow_graph_check'));

	// Run, Try, and the window never read through the action row.
	pg_assert_contains('ws_step_list_records_do(', workspace_flow_records_test_source('ws_step_run'));
	pg_assert_contains('ws_step_list_records_try(', workspace_flow_records_test_source('ws_flow_box_try'));
	pg_assert_false(strpos(workspace_flow_records_test_source('ws_flow_records_window'), 'ws_step_action_row') !== false);
	pg_assert_contains("'last_run_at' => 0", workspace_flow_records_test_source('ws_step_action_row'), 'the action row is as it was');
}

// What it gives: the count, the left-out count and the list as JSON, whole
// items only while they fit.
function test_workspace_flow_records_data()
{
	$items = array(
		array('title' => 'A', 'summary' => 's', 'picture' => '', 'link' => 'https://x/a', 'date' => '2026-11-16 09:00'),
		array('title' => 'B', 'summary' => 's', 'picture' => '', 'link' => 'https://x/b', 'date' => '2026-11-16 10:00'),
	);
	$data = ws_flow_records_data($items, 3, 100000);

	pg_assert_same(2, $data['count']);
	pg_assert_same(3, $data['left_out']);
	pg_assert_same($items, json_decode($data['records'], true));
	pg_assert_same(1, count(json_decode(ws_flow_records_data($items, 0, 120)['records'], true)), 'whole items only');
	pg_assert_same(2, ws_flow_records_data($items, 0, 120)['count'], 'the count is every record');
}

// A record's summary is its list's description field, which is often the
// whole post: 50 records with their whole text overran the list's 32 KB
// and the records past it were never sent, as the window had passed them.
// The summary is cut at a word to WS_FLOW_RECORDS_SUMMARY characters.
function test_workspace_flow_records_summary_fits()
{
	pg_assert_same('Short text.', ws_flow_records_summary("  Short \n text.  "));
	pg_assert_same('', ws_flow_records_summary(''));

	$long = ws_flow_records_summary(str_repeat('Çağrı merkezi haberleri ', 400));
	pg_assert_true(mb_strlen($long, 'UTF-8') <= WS_FLOW_RECORDS_SUMMARY + 1, 'cut');
	pg_assert_same('…', mb_substr($long, -1, 1, 'UTF-8'), 'marked as cut');
	pg_assert_false((bool) preg_match('/\s…$/u', $long), 'no space before the mark');
	pg_assert_same(0, strpos(str_repeat('Çağrı merkezi haberleri ', 400), mb_substr($long, 0, -1, 'UTF-8')), 'a word is not split');

	$items = array();

	for ($i = 0; $i < WS_FLOW_RECORDS_MAX; $i++) {
		$items[] = array(
			'title'   => str_repeat('Başlık ', 15),
			'summary' => ws_flow_records_summary(str_repeat('Uzun bir yazının gövdesi ', 500)),
			'picture' => 'https://www.example.com/files/' . str_repeat('p', 40) . $i . '.jpg',
			'link'    => 'https://www.example.com/news/' . str_repeat('l', 50) . $i,
			'date'    => '2026-11-16 09:00',
		);
	}

	pg_assert_same(WS_FLOW_RECORDS_MAX, count(json_decode(ws_flow_records_data($items, 0, WS_FLOW_LOOP_ITEMS_BYTES)['records'], true)), 'every record fits');
	pg_assert_contains('ws_flow_records_summary(', pg_test_function_source('ws_flow_records_items'));
}

// Try draws what it would read as the box's texts: one record a line with
// its date, then the titles left out; nothing when there is none.
function test_workspace_flow_records_try_texts()
{
	pg_assert_same(array(), ws_flow_records_try_texts(array(), array()));

	$texts = ws_flow_records_try_texts(array(array('title' => 'A', 'date' => '2026-11-16 09:00')), array('Old'));

	pg_assert_same(array('records', 'left_out'), array_column($texts, 'key'));
	pg_assert_contains('• A (2026-11-16 09:00)', $texts[0]['text']);
	pg_assert_contains('• Old', $texts[1]['text']);
	pg_assert_contains('ws_flow_records_try_texts(', workspace_flow_records_test_source('ws_step_list_records_try'));
}

// The canvas: the box in the palette's Records group while a list page is
// offered, its form (page and only new) and line, its icon; the lists come
// from ws_flow_js_config().
function test_workspace_flow_records_canvas()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	$icons = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains("list_records: { name: 'fl_kind_list_records', group: 'system', into: true, out: ['done', 'failed'] }", $js);
	pg_assert_contains("['list_records', 'fl_kind_list_records']", $js);
	pg_assert_contains("((item[0] !== 'list_records') || (((FL.steps || {}).list_pages || []).length > 0))", $js, 'offered while a page is');
	pg_assert_contains("if (node.kind === 'list_records') {\n            recordsFields(box, node);", $js);
	pg_assert_contains("config = { page_id: (pages.length === 1) ? pages[0].id : 0, only_new: 0 };", $js);
	pg_assert_contains("t('fl_records_only_new_help')", $js, 'the note under the option');
	pg_assert_contains('list_records: [', $icons, 'its icon');

	$config = workspace_flow_records_test_source('ws_flow_js_config');
	pg_assert_contains("\$steps['list_pages'] = function_exists('ws_flow_records_pages') ? ws_flow_records_pages() : array();", $config);
	pg_assert_contains("\$steps['mail_groups'] = function_exists('ws_flow_mail_groups') ? ws_flow_mail_groups(\$viewer) : array();", $config);
}
