<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how far a run of the Site keeper goes and where the next one
 * takes over (includes/workspace/site_keeper_goes_on.php): its turns, what a
 * cut run is done with, the lists and the first message that say it, and a
 * duty that is cut at the same place again. The lists over days are in
 * site_keeper_context_test.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_goes_on.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_summary.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_allowance.php');
require_once(__DIR__ . '/helpers/function_text.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(__DIR__ . '/helpers/php_run.php');

function test_site_keeper_goes_on_turns_are_the_keepers_alone()
{
	pg_assert_same(40, WS_KEEPER_TURNS);
	pg_assert_same(12, WS_ASSIST_STEPS_SINGLE, 'everybody else\'s');
	pg_assert_same(40, ws_keeper_turns(array('actor_id' => PG_SITE_KEEPER_ID)));
	pg_assert_same(40, ws_keeper_turns(array('actor_id' => 7, 'trial' => 1, 'node_id' => '~k3', 'config' => '{"rehearses":{"text":"x"}}')), 'a rehearsal goes as far as the run');
	pg_assert_same(0, ws_keeper_turns(array('actor_id' => 7, 'trial' => 1, 'node_id' => 'job', 'config' => '{}')));
	pg_assert_same(0, ws_keeper_turns(null));
	pg_assert_contains('ws_keeper_turns($job) ?: max(2, min(WS_ASSIST_STEPS_SINGLE,', pg_test_function_source('ws_assist_turns'));
}

function test_site_keeper_goes_on_what_a_cut_run_is_done_with()
{
	pg_assert_same(array('done' => array('order:1', 'order:2'), 'open' => array('order:3')), ws_keeper_run_done(array('opened' => array('order:1', 'order:2', 'order:3'), 'last' => array('order:3'))));
	pg_assert_same(array('done' => array('order:1', 'order:2'), 'open' => array('order:3')), ws_keeper_run_done(array('opened' => array('order:1', 'order:2', 'order:3'), 'last' => array('order:1', 'order:2', 'order:3'))), 'one turn opened all: the list moves on');
	pg_assert_same(array('done' => array('order:1'), 'open' => array()), ws_keeper_run_done(array('opened' => array('order:1'), 'last' => array('order:1'))));
	pg_assert_same(array('done' => array('order:1', 'order:2'), 'open' => array()), ws_keeper_run_done(array('opened' => array('order:1', 'order:2'))), 'an application agent\'s, whose turns are not counted');
	pg_assert_same(array('done' => array(), 'open' => array()), ws_keeper_run_done(array()));
	pg_assert_same(array('done' => array('order:1'), 'open' => array('order:2', 'order:3')), ws_keeper_run_done(array('opened' => array('order:1', 'order:2', 'order:3'), 'last' => array('order:3'), 'shut' => array('order:2', 'order:3'))), 'opened while it could propose nothing');
	pg_assert_same(array('done' => array(), 'open' => array('order:1')), ws_keeper_run_done(array('opened' => array('order:1'), 'shut' => array('order:1'))));
}

function test_site_keeper_goes_on_the_first_message()
{
	pg_assert_same('', ws_keeper_pass_said(array('runs' => 0, 'done' => array(), 'open' => array())));

	$said = ws_keeper_pass_said(array('runs' => 2, 'done' => array('order:1', 'product:7', 'order:2'), 'open' => array('order:3')));
	pg_assert_contains("list was begun: 3 records:\norder: 1, 2\nproduct: 7\n", $said);
	pg_assert_contains('It had just opened <#order:3>', $said);
	pg_assert_contains('opened_before', $said);
	pg_assert_same(false, strpos(ws_keeper_pass_said(array('runs' => 1, 'done' => array('order:1'), 'open' => array()), true), 'opened_before'), 'an application agent reads lists the site does not mark');

	$long = ws_keeper_pass_said(array('runs' => 100, 'done' => array_map(function ($id) { return 'order:' . $id; }, range(10001, 15000)), 'open' => array()));
	pg_assert_contains('5000 records, the last ones:', $long);
	pg_assert_same(false, strpos($long, '14800,'), 'the numbers of the newest alone');
	pg_assert_true(strlen($long) < 2500, 'however long the list is');
}

function test_site_keeper_goes_on_marks_the_rows_of_a_list()
{
	$done = array('order:1', 'comment:4');
	$list = array('kind' => 'orders', 'read' => array('data' => array(array('tag' => '<#order:1>', 'total' => 5), array('tag' => '<#order:2>'))));
	$marked = ws_keeper_rows_marked($list, $done);
	pg_assert_same(array(array('opened_before' => true, 'tag' => '<#order:1>', 'total' => 5), array('tag' => '<#order:2>')), $marked['result']['read']['data']);
	pg_assert_same(false, $marked['all']);
	pg_assert_same(true, ws_keeper_rows_marked(array('kind' => 'comments', 'read' => array('data' => array(array('id' => 4)))), $done)['all'], 'a comment has no tag');
	pg_assert_same(true, ws_keeper_rows_marked(array('results' => array(array('tag' => '<#order:1>'))), $done)['result']['results'][0]['opened_before']);

	foreach (array(array('error' => 'no'), array('read' => array('data' => array('tag' => '<#order:1>'))), array('read' => array('data' => array())), null) as $other) {
		pg_assert_same(array('result' => $other, 'all' => false), ws_keeper_rows_marked($other, $done), 'no list is given back as it came');
	}
}

function test_site_keeper_goes_on_passes_pages_over()
{
	$asked = array();
	$state = array('seen' => array('x'));
	$read = function ($args) use (&$asked, &$state) {
		$at = (int) ($args['cursor'] ?? 1);
		$asked[] = $at;
		$state['seen'][] = 'page ' . $at;

		return array('kind' => 'comments', 'read' => array('has_more' => $at < 4, 'next_cursor' => ($at < 4) ? (string) ($at + 1) : null, 'data' => array(array('id' => $at))));
	};
	$result = ws_keeper_list_read_on(array('kind' => 'comments'), $state, array('comment:1', 'comment:2'), $read);
	pg_assert_same(array(1, 2, 3), $asked);
	pg_assert_same(3, $result['read']['data'][0]['id']);
	pg_assert_contains('2 rows', $result['passed_over']);
	pg_assert_same(array('x', 'page 3'), $state['seen'], 'a page the model is not given was not read');

	$asked = array();
	ws_keeper_list_read_on(array('kind' => 'comments'), $state, array(), $read);
	pg_assert_same(array(1), $asked, 'a run that begins the list');

	$asked = array();
	$end = ws_keeper_list_read_on(array('kind' => 'comments'), $state, array('comment:1', 'comment:2', 'comment:3', 'comment:4'), $read);
	pg_assert_same(array(1, 2, 3, 4), $asked);
	pg_assert_same(true, $end['read']['data'][0]['opened_before'], 'the end of a list that is through');

	$search = function () {
		return array('results' => array(array('tag' => '<#order:1>')), 'count' => 95);
	};
	pg_assert_contains('read_site', ws_keeper_list_read_on(array('query' => 'a'), $state, array('order:1'), $search)['passed_over'], 'a search has no next page');
	pg_assert_same($search(), ws_keeper_list_read_on(array('query' => 'a'), $state, array(), $search));
}

// Two runs in a row cut at the same place are named in the mail, with the
// ceiling that cut the last one.
function test_site_keeper_goes_on_names_a_duty_that_does_not_move_on()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$out = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir); require $pg_dir . "/../tests/helpers/sqlite.php";' . "\n" . <<<'PHP'
$pdo = pg_test_sqlite();
$pdo->exec("CREATE TABLE ws_assist_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, node_id TEXT, actor_id INTEGER, status TEXT, trial INTEGER, log TEXT, config TEXT, started_at INTEGER, run_id INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE ws_flow_runs (id INTEGER, start_key TEXT, context TEXT)"); $pdo->exec("INSERT INTO ws_flow_runs VALUES (5, 'manual:a', '{\"by_hand\":5,\"told\":\"Look at order 7\"}')");
function db_items($sql) { return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function ws_assist_log_lines($text) { return array_filter(array(json_decode($text, true)), 'is_array'); }
require $pg_dir . '/includes/workspace/site_keeper_goes_on.php';
$ran = function ($duty, $why, $opened, $set = array()) use ($pdo) {
	$row = $set + array('node_id' => 'd_' . $duty, 'actor_id' => 900, 'status' => 'done', 'trial' => 0, 'log' => $why ? json_encode(array('kind' => 'stopped', 'values' => $why)) : '', 'config' => json_encode(array('keeper' => array('opened' => $opened))), 'started_at' => 5000, 'run_id' => 0);
	$pdo->prepare('INSERT INTO ws_assist_jobs (' . implode(',', array_keys($row)) . ') VALUES (?, ?, ?, ?, ?, ?, ?, ?)')->execute(array_values($row));
};
$turns = array('why' => 'steps', 'ceiling' => 40, 'looked' => 1);
$ran('same', array('why' => 'ceiling', 'of' => 'calls'), array('order:1', 'order:2')); $ran('same', $turns, array('order:9', 'order:2'));
$ran('on', $turns, array('order:1')); $ran('on', $turns, array('order:2'));
$ran('none', $turns, array()); $ran('none', $turns, array());
$ran('since', $turns, array()); $ran('since', $turns, array()); $ran('since', null, array());
$ran('share', array('why' => 'share'), array()); $ran('share', array('why' => 'share'), array());
$ran('once', $turns, array()); $ran('once', $turns, array(), array('trial' => 1));
$ran('order', $turns, array()); $ran('order', $turns, array(), array('run_id' => 5));
$ran('person', $turns, array(), array('actor_id' => 7)); $ran('person', $turns, array(), array('actor_id' => 7));
$told = function ($words, $shut = array()) { return array('config' => json_encode(array('keeper_run' => array('words' => $words), 'keeper' => array('opened' => array('order:2'), 'shut' => $shut)))); };
$ran('words', $turns, array(), $told('one')); $ran('words', $turns, array(), $told('two'));
$ran('undone', $turns, array(), array('config' => json_encode(array('keeper' => array('opened' => array('order:2'), 'undone' => 1))))); $ran('undone', $turns, array('order:2'));
$ran('looked', $turns, array(), $told('one', array('order:2'))); $ran('looked', $turns, array(), $told('one'));
$ran('told', $turns, array(), $told('one')); $ran('told', $turns, array(), $told('one'));
echo json_encode(ws_keeper_cut_twice(900, 6000));
PHP
	);
	ksort($out);
	pg_assert_same(array('none', 'same', 'told'), array_keys($out), json_encode($out));
	pg_assert_same('steps', $out['same']['why'], 'the last one\'s ceiling');

	$row = array('runs' => 1, 'ended' => 1, 'changes' => 0, 'waits' => 0, 'refused' => 0, 'tokens' => 0, 'reasons' => array('ceiling:records' => 1), 'flow_id' => 0);
	$figures = ws_keeper_stuck_into(array('same' => $row, 'none' => array('ended' => 0) + $row), $out);
	pg_assert_same(false, isset($figures['none']['stuck']), 'it did not run in the summary\'s time');
	$lines = ws_keeper_summary_parts(array('same' => $figures['same']), array('same' => 'Watch'), array('used' => 0, 'expected' => 0))[0]['lines'];
	pg_assert_same(lang(array('string' => 'Its last two runs were cut at the same place. {var:1} It wants a narrower job.', 'vars' => lang('The job used up its turns.'))), $lines[1]);
	pg_assert_contains(rtrim(lang('It stopped at its ceiling of opened records.'), '.'), $lines[2], 'the ceiling is named, not always the tokens');
}

function test_site_keeper_goes_on_a_run_out_of_turns_fails_by_the_same_rule()
{
	pg_assert_contains("in_array((string) \$why, array('ceiling', 'steps'), true) && ws_keeper_cut_failed(\$job_id)", pg_test_function_source('ws_keeper_run_failed'));
}
