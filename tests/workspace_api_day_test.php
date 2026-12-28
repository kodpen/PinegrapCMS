<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace API's plan items and the owner's day
 * (includes/workspace/api_day.php): the field a refused plan item write
 * names and the tasks the day lists as due.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_kind_files.php');

// A timed item whose end comes before its start on the same day is refused on
// its times: the end time is the field to change, not the end date.
function test_ws_api_plan_item_refused_end_names_the_time_on_one_day()
{
	$timed = array('kind' => 'meeting', 'all_day' => 0, 'start' => '2026-12-07', 'end' => '2026-12-07', 'start_time' => '14:00', 'end_time' => '10:00');

	pg_assert_same('end_time', ws_api_plan_item_refused_field('end', $timed), 'one day, timed: the end time');
	pg_assert_same('end_time', ws_api_plan_item_refused_field('end', array('end' => '') + $timed), 'no end day is the start day');
	pg_assert_same('end_date', ws_api_plan_item_refused_field('end', array('end' => '2026-12-06') + $timed), 'an end day before the start day: the end date');
	pg_assert_same('end_date', ws_api_plan_item_refused_field('end', array('all_day' => 1, 'end' => '2026-12-06') + $timed), 'all day: the end date');
	pg_assert_same('end_date', ws_api_plan_item_refused_field('end', array('kind' => 'leave', 'end' => '2026-12-06') + $timed), 'leave is all day');
	pg_assert_same('end_date', ws_api_plan_item_refused_field('end'), 'without the request: the end date');
	pg_assert_same('start_date', ws_api_plan_item_refused_field('start', $timed), 'the start keeps its name');
}

function test_ws_api_plan_item_refusal_hands_the_request_over()
{
	$fn = new ReflectionFunction('ws_api_plan_item_refused');
	$source = implode('', array_slice(file($fn->getFileName()), $fn->getStartLine() - 1, $fn->getEndLine() - $fn->getStartLine() + 1));

	pg_assert_true(strpos($source, 'ws_api_plan_item_refused_field($result[\'field\'], $data)') !== false, 'the refusal reads the request');
	pg_assert_same(2, $fn->getNumberOfParameters(), 'the routes hand the request over');
}

// A timed item without an end takes an hour, over midnight too; with a later
// end day named it ends that day, at the hour after the start's.
function test_ws_event_end_without_an_end_time_is_an_hour_on()
{
	$end = function ($start_day, $end_day, $start_time, $end_time) {
		$ends_at = ws_event_ends_at($start_day, $end_day, $start_time, $end_time);

		return ($ends_at === false) ? false : date('Y-m-d H:i', $ends_at);
	};

	pg_assert_same('2026-12-22 16:00', $end('2026-12-22', '2026-12-22', '15:00', ''));
	pg_assert_same('2026-12-22 10:00', $end('2026-12-22', '2026-12-22', '09:00', null), 'as it was for the morning');
	pg_assert_same('2026-12-23 00:30', $end('2026-12-22', '2026-12-22', '23:30', ''), 'late in the evening: the next day');
	pg_assert_same('2026-12-23 00:30', $end('2026-12-22', '2026-12-23', '23:30', ''), 'the next day named: the same end');
	pg_assert_same('2026-12-24 16:00', $end('2026-12-22', '2026-12-24', '15:00', ''), 'a later day: that day');
	pg_assert_same('2026-12-21 16:00', $end('2026-12-22', '2026-12-21', '15:00', ''), 'an end day before the start is still before it');
	pg_assert_same('2026-12-23 10:00', $end('2026-12-22', '2026-12-22', '15:00', '10:00'), 'an end before the start is the next day\'s');
	pg_assert_same(false, $end('2026-12-22', '2026-12-22', '25:00', ''), 'a start that is no time');
}

// The three doors hand the check the same dates and people for the same item.
function test_ws_event_doors_hand_over_the_same_item()
{
	$asked = array('kind' => 'visit', 'title' => 'Fair', 'start_date' => '2026-12-22', 'start_time' => '15:00', 'scope' => 'department', 'department_id' => 0, 'people' => array(3), 'contact_id' => 12);

	foreach (array('15:00', '23:30') as $time) {
		$route = ws_api_plan_item_input(array('scope' => 'people', 'start_time' => $time, 'people' => array()) + $asked);
		$kind = ws_ai_wk_plan_data(array('scope' => 'people', 'start_time' => $time, 'people' => array()) + $asked);
		$ends = function ($data) {
			return ws_event_ends_at($data['start'], ($data['end'] !== '') ? $data['end'] : $data['start'], $data['start_time'], $data['end_time']);
		};

		pg_assert_same($ends($route), $ends($kind), 'a start of ' . $time . ' without an end');
		pg_assert_same(array($route['kind'], $route['scope'], $route['contact_id']), array($kind['kind'], $kind['scope'], $kind['contact_id']));
	}
}

// Undated tasks stored as 0000-00-00 sort before every date: asked for
// "due up to today" alone, they took the day's 50 places and the tasks due
// today never came.
function test_ws_api_my_day_due_filters_leave_undated_tasks_out()
{
	$filters = ws_api_my_day_due_filters('2026-12-05');

	pg_assert_same('mine', $filters['scope'] ?? null);
	pg_assert_same('open', $filters['status'] ?? null);
	pg_assert_same('2026-12-05', $filters['to'] ?? null, 'up to today');
	pg_assert_true(!empty($filters['from']) && (ws_date_or_null($filters['from']) !== false), 'a first day ws_tasks_list() reads');
	pg_assert_true(strcmp($filters['from'], '0000-00-00') > 0, 'after the empty date');
	pg_assert_true(strcmp($filters['from'], '1900-01-01') < 0, 'before any real due date');

	$fn = new ReflectionFunction('ws_api_my_day_get_for');
	$source = implode('', array_slice(file($fn->getFileName()), $fn->getStartLine() - 1, $fn->getEndLine() - $fn->getStartLine() + 1));

	pg_assert_true(strpos($source, 'ws_tasks_list($viewer, ws_api_my_day_due_filters($tasks_day))') !== false, 'the day reads its due tasks so');
}
