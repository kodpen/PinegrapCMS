<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What tools/train_memory.php says of a merge train's memory: which files can
 * move a load, the room left of each ceiling and which PR took how much.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once dirname(__DIR__) . '/tools/train_memory.php';

function train_memory_test_loads($page, $api)
{
	return array(
		"a visitor's page" => array('used' => $page, 'ceiling' => 82),
		'a Site API call' => array('used' => $api, 'ceiling' => 145),
	);
}

function test_train_memory_files_that_move_a_load()
{
	foreach (array('pinegrap/functions.php', 'pinegrap/includes/fn/content.php', 'pinegrap/includes/local/tr/s.json') as $path) {
		pg_assert_true(train_memory_touches($path), $path);
	}

	foreach (array('pinegrap/view_order.php', 'pinegrap/includes/local/tr/t.json', 'pinegrap/assets/js/backend.src.js', 'docs/memory/core/x.md', 'tests/includes/a.php') as $path) {
		pg_assert_true(!train_memory_touches($path), $path);
	}
}

function test_train_memory_room_left_of_each_ceiling()
{
	list($lines, $over, $close) = train_memory_lines(train_memory_test_loads(80.5, 144.25), train_memory_test_loads(80.25, 144.25));
	pg_assert_same(array(false, false), array($over, $close), 'half a megabyte or more is room');
	pg_assert_contains('80.50 MB of 82', $lines[0]);
	pg_assert_contains("1.50 left, the train's part +0.25", $lines[0]);

	list($lines, $over, $close) = train_memory_lines(train_memory_test_loads(81.6, 145.0), array());
	pg_assert_same(array(false, true), array($over, $close), 'on the ceiling is not over it');
	pg_assert_contains('close', $lines[0]);
	pg_assert_true(strpos($lines[0], 'train') === false, 'no part is claimed without the base');

	list($lines, $over, $close) = train_memory_lines(train_memory_test_loads(82.01, 140), array());
	pg_assert_same(array(true, false), array($over, $close));
	pg_assert_contains('OVER', $lines[0]);
	pg_assert_true(strpos($lines[1], 'OVER') === false, 'only the load that is over is marked');
}

function test_train_memory_which_pr_took_how_much()
{
	$steps = array(
		array('#1', train_memory_test_loads(80.1, 140.0)),
		array('#2', train_memory_test_loads(80.1, 140.0)),
		array('#3', train_memory_test_loads(80.4, 140.3)),
		array('#4', train_memory_test_loads(79.4, 139.2)),
	);

	pg_assert_same(array(
		'  #3: every load +0.30',
		"  #1: a visitor's page +0.10",
		"  #4: a visitor's page -1.00; a Site API call -1.10",
	), train_memory_costs($steps, train_memory_test_loads(80.0, 140.0)), 'the largest first, one that moved nothing unnamed');
	pg_assert_same(array(), train_memory_costs(array(), train_memory_test_loads(80.0, 140.0)));
}

function test_train_memory_names_and_folder()
{
	pg_assert_same('#12', train_memory_label('abcdef0123456789', '[fix] A title (#5) (#12)'));
	pg_assert_same('abcdef0123 Rebuild the bundles', train_memory_label('abcdef0123456789', 'Rebuild the bundles'));

	pg_assert_same(strlen(TRAIN_MEMORY_CI_PATH), strlen(train_memory_folder('/tmp', 'abc123', strlen(TRAIN_MEMORY_CI_PATH))), "as long as CI's path");
	pg_assert_same(str_repeat('t', 60) . '/pg-memory-abc123', train_memory_folder(str_repeat('t', 60) . '/', 'abc123', 41), 'a long temp folder is not cut');
}
