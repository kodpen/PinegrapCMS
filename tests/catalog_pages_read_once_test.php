<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shop's catalog, product and search pages read their groups, addresses
 * and price ranges together: a page of many rows takes as many queries as a
 * page of few, with the same answer.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function catalog_groups_run($groups)
{
	static $answers = array();

	if (!isset($answers[$groups])) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/catalog_groups_run.php') . ' ' . (int) $groups . ' 2>&1');
		$answers[$groups] = json_decode($output, true);
		pg_assert_true(is_array($answers[$groups]), 'the walks ran: ' . substr($output, 0, 500));
	}

	return (array) $answers[$groups];
}

function test_catalog_group_walk_answers_as_group_by_group()
{
	foreach (array(1, 60, 400) as $groups) {
		foreach (catalog_groups_run($groups) as $name => $walk) {
			pg_assert_same($walk['expected'], $walk['list'], $name . ' of ' . $groups . ' groups');
		}
	}

	$many = catalog_groups_run(400);
	pg_assert_true(count($many['menu']['list']) > 200, 'the menu holds many groups');
	pg_assert_same(2, count($many['ring']['list']), 'a ring ends where it began');
	pg_assert_same(array(array('level' => 0)), $many['gone']['list'], 'a group that is gone is one empty entry');
}

function test_catalog_group_walk_queries_do_not_grow()
{
	$few = catalog_groups_run(60);
	$many = catalog_groups_run(400);

	foreach ($few as $name => $walk) {
		pg_assert_same($walk['ran'], $many[$name]['ran'], $name . ': as many queries for 400 groups as for 60');
	}

	pg_assert_true($many['whole']['ran'] <= 8, 'one query a level: ' . $many['whole']['ran']);
}
