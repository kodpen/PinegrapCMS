<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Workspace workload plan (includes/workspace/schedule.php):
 * what a day of the plan grid means for a new assignment and for the
 * conflicts list, how a task's estimate is spread over its window, and who
 * is offered as a lighter colleague.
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

function workspace_workload_plan_test_cell($overrides = array())
{
	return $overrides + array(
		'date'     => '2026-12-09',
		'workday'  => true,
		'holiday'  => false,
		'leave'    => false,
		'capacity' => 480,
		'minutes'  => 0,
		'load'     => 0,
		'tasks'    => array(),
		'events'   => array(),
	);
}

function test_workspace_workload_holiday_without_the_new_work_is_no_clash()
{
	$cell = workspace_workload_plan_test_cell(array('holiday' => true, 'capacity' => 0));

	pg_assert_same('', ws_assignment_day_verdict($cell), 'a holiday the work skips is like a weekend');
}

function test_workspace_workload_holiday_with_the_new_work_is_a_day_off()
{
	$cell = workspace_workload_plan_test_cell(array('holiday' => true, 'capacity' => 0, 'minutes' => 60, 'load' => 999,
		'tasks' => array(array('id' => 0, 'minutes' => 60, 'new' => true))));

	pg_assert_same('off', ws_assignment_day_verdict($cell), 'work landing on a holiday is a warning, not leave');
}

function test_workspace_workload_leave_stays_a_clash()
{
	$cell = workspace_workload_plan_test_cell(array('leave' => true, 'capacity' => 0));

	pg_assert_same('leave', ws_assignment_day_verdict($cell), 'leave in the window is still a hard stop');
}

function test_workspace_workload_day_verdicts_off_over_ok()
{
	pg_assert_same('off', ws_assignment_day_verdict(workspace_workload_plan_test_cell(array('workday' => false, 'capacity' => 0, 'minutes' => 60, 'load' => 999))), 'off');
	pg_assert_same('over', ws_assignment_day_verdict(workspace_workload_plan_test_cell(array('minutes' => 600, 'load' => 125))), 'over');
	pg_assert_same('', ws_assignment_day_verdict(workspace_workload_plan_test_cell(array('minutes' => 400, 'load' => 83))), 'full is no warning');
}

function test_workspace_workload_meeting_while_away_is_a_leave_conflict()
{
	$cell = workspace_workload_plan_test_cell(array('leave' => true, 'capacity' => 0, 'minutes' => 60, 'load' => 999,
		'events' => array(array('kind' => 'meeting', 'minutes' => 60))));

	pg_assert_same('leave', ws_conflict_type($cell), 'a meeting on a leave day is work while away, never 999%');
	pg_assert_same('leave', ws_conflict_type(array('holiday' => true) + $cell), 'the same on a holiday');
}

function test_workspace_workload_conflict_types()
{
	pg_assert_same('', ws_conflict_type(workspace_workload_plan_test_cell(array('leave' => true, 'capacity' => 0))), 'leave with nothing on it');
	pg_assert_same('leave', ws_conflict_type(workspace_workload_plan_test_cell(array('leave' => true, 'capacity' => 0, 'minutes' => 60, 'load' => 999,
		'tasks' => array(array('id' => 4, 'minutes' => 60))))), 'a task while away');
	pg_assert_same('capacity', ws_conflict_type(workspace_workload_plan_test_cell(array('minutes' => 600, 'load' => 125))), 'over the day');
	pg_assert_same('', ws_conflict_type(workspace_workload_plan_test_cell(array('minutes' => 480, 'load' => 100))), 'a full day');
}

function workspace_workload_plan_test_event($kind, $from, $to, $overrides = array())
{
	return $overrides + array(
		'id'            => 1,
		'kind'          => $kind,
		'scope'         => 'people',
		'department_id' => 0,
		'people'        => array(7),
		'title'         => $kind,
		'starts_at'     => strtotime($from . ' 00:00:00'),
		'ends_at'       => strtotime($to . ' 23:59:59'),
		'all_day'       => 1,
	);
}

function test_workspace_workload_off_days_take_leave_and_holidays_only()
{
	$events = array(
		workspace_workload_plan_test_event('leave', '2026-12-14', '2026-12-15'),
		workspace_workload_plan_test_event('holiday', '2026-12-17', '2026-12-17', array('id' => 2, 'scope' => 'department', 'department_id' => 3, 'people' => array())),
		workspace_workload_plan_test_event('holiday', '2026-12-18', '2026-12-18', array('id' => 3, 'scope' => 'department', 'department_id' => 9, 'people' => array())),
		workspace_workload_plan_test_event('meeting', '2026-12-16', '2026-12-16', array('id' => 4)),
		workspace_workload_plan_test_event('leave', '2026-12-10', '2026-12-30', array('id' => 5, 'people' => array(8))),
	);

	pg_assert_same(array('2026-12-14' => true, '2026-12-15' => true, '2026-12-17' => true),
		ws_plan_off_days($events, 7, array(3), '2026-12-12', '2026-12-20'), 'own leave and own department holiday');
	pg_assert_same(array('2026-12-15' => true), ws_plan_off_days($events, 7, array(3), '2026-12-15', '2026-12-16'), 'bounded by the range');
}

function test_workspace_workload_spread_skips_days_off_outside_the_view()
{
	// Fri 11 Dec to Tue 15 Dec; Mon 14 is a holiday. Seen through the week of
	// 7 Dec, Monday is out of view and must still be left out of the share.
	$off = array('2026-12-14' => true);

	pg_assert_same(array('2026-12-11', '2026-12-15'), ws_task_spread(array('2026-12-11', '2026-12-15'), 31, $off), 'weekend and holiday left out');
	pg_assert_same(array('2026-12-13'), ws_task_spread(array('2026-12-12', '2026-12-13'), 31, $off), 'no working day: the due day');
	pg_assert_same(array('2026-12-14'), ws_task_spread(array('2026-12-14', '2026-12-14'), 31, $off), 'due on the holiday itself');
}

function test_workspace_workload_pool_keeps_the_people_the_viewer_may_assign()
{
	$can = function ($user_id) {
		return in_array($user_id, array(4, 5), true);
	};

	pg_assert_same(array(4, 5), ws_assignment_pool(array(3, 4, 5, 6, 4, 9), array(3), array(3, 4, 5, 6), $can),
		'one person outside the led departments does not empty the list');
	pg_assert_same(array(), ws_assignment_pool(array(6), array(3), array(3, 6), $can), 'nobody assignable');
}
