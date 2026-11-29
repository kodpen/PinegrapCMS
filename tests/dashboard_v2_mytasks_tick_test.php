<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for ticking a task on the new dashboard's My Tasks card
 * (includes/dashboard/v2/cards/mytasks.php, assets/js/pg_dash_cards_team.js):
 * the "Today N/M done" line follows the tick, and the cards that count the
 * same tasks are asked again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/layout.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/team.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/mytasks.php');

// The day's figures: open tasks due today, plus those already done today.
function test_dashboard_v2_mytasks_today_counts()
{
	$tasks = array(
		array('due_date' => '2026-11-29'),
		array('due_date' => '2026-11-28'),
		array('due_date' => '2026-11-29'),
		array('due_date' => ''),
	);

	pg_assert_same(array('done' => 1, 'due' => 3), pg_dashboard_v2_mytasks_today($tasks, 1, '2026-11-29'), 'two open today and one done make 1 of 3');
	pg_assert_same(array('done' => 0, 'due' => 0), pg_dashboard_v2_mytasks_today(array(), 0, '2026-11-29'), 'nothing today');
}

/**
 * Runs pg_dash_cards_team.js in Node with the script after it and returns
 * what it prints as JSON, or null without Node.
 */
function dashboard_v2_mytasks_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgdashtasks');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "var window = {};\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_team.js')
		. "\nvar D = window.pgDash;\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// A tick of a task due today moves the day's line both ways; another task
// leaves it; the line reads as the server wrote it.
function test_dashboard_v2_mytasks_tick_moves_today()
{
	$result = dashboard_v2_mytasks_node(<<<'JS'
var data = {today: {done: 1, due: 3, text: 'Today {var:1}/{var:2} done'}};
var a = D.mytasksToday(data, {today: true}, true);
var b = D.mytasksToday(data, {today: true}, false);
var c = D.mytasksToday(data, {today: false}, true);
var d = D.mytasksToday({today: {done: 0, due: 1, text: '{var:1}/{var:2}'}}, {today: true}, false);
process.stdout.write(JSON.stringify({a: a, b: b, c: c, d: d, none: D.mytasksToday({}, {today: true}, true)}));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same('Today 2/3 done', $result['a'], 'ticking a task due today counts it done');
	pg_assert_same('Today 1/3 done', $result['b'], 'taking the tick back counts it open again');
	pg_assert_same(null, $result['c'], 'a task due another day leaves the line');
	pg_assert_same('0/1', $result['d'], 'the count never goes below zero');
	pg_assert_same(null, $result['none'], 'no figures, no change');
}

// The cards that count the same tasks are asked again after a tick.
function test_dashboard_v2_mytasks_tick_reloads_counting_cards()
{
	$result = dashboard_v2_mytasks_node('process.stdout.write(JSON.stringify(D.mytasksCounting));');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('week', 'goals', 'team', 'queue'), $result, 'My Week, Goals, Team Pulse and Next up follow the tick');
}

// The card sends the day's figures and marks the rows due today.
function test_dashboard_v2_mytasks_sends_today()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/mytasks.php');

	pg_assert_true(strpos($source, "'today'  => (\$task['due_date'] === \$today)") !== false, 'each row says whether it is due today');
	pg_assert_true(strpos($source, "pg_dashboard_v2_mytasks_today(\$tasks, \$done_today, \$today)") !== false, 'the day\'s figures go to the script');
}
