<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a line of the Planning Board's Clashes list names
 * (ws_conflicts(), includes/workspace/schedule.php): the plan items that fill
 * the day with their hour, beside the tasks.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/schedule.php');

function test_workspace_clashes_name_the_plan_items_of_the_day()
{
	$item = function ($id, $kind, $title, $time) {
		return array('id' => $id, 'kind' => $kind, 'title' => $title, 'time' => $time, 'minutes' => 480, 'meeting_url' => '');
	};

	pg_assert_same(array(
		array('title' => 'Night at the factory', 'time' => ''),
		array('title' => 'Day at the hospital', 'time' => '07:00'),
	), ws_conflict_events(array('events' => array(
		$item(1, 'visit', 'Night at the factory', ''),
		$item(2, 'visit', 'Day at the hospital', '07:00'),
	))), 'both sites, in the order of the day');

	pg_assert_same(array(array('title' => 'Day at the hospital', 'time' => '07:00')), ws_conflict_events(array('events' => array(
		$item(3, 'leave', 'Ill', ''),
		$item(4, 'holiday', 'New Year', ''),
		$item(2, 'visit', 'Day at the hospital', '07:00'),
	))), 'the absence is told by the line\'s "Away"');

	pg_assert_same(array(), ws_conflict_events(array('events' => array())), 'a day of tasks alone');
}

function test_workspace_clashes_list_draws_them()
{
	pg_assert_same(2, substr_count(pg_test_function_source('ws_conflicts'), "'events'  => ws_conflict_events(\$cell),"), 'on a line of either type');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$list = substr($js, (int) strpos($js, 'function showConflicts('), 3500);

	pg_assert_contains("return (event.time ? window.PGWsDates.clock(event.time) + ' ' : '') + event.title;", $list, 'the hour on the site\'s clock');
	pg_assert_contains('.concat(item.tasks.map(function (task) { return task.title; }))', $list, 'the tasks after them');
}
