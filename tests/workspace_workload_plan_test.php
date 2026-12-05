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
