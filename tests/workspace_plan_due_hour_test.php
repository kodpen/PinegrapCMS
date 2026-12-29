<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the hour of a task on the Work Calendar and the Planning Board:
 * told on its due day as a visit's hour is, kept from a reader who may not
 * see the task.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/schedule.php');

function test_workspace_task_due_hour_stands_on_the_due_day_alone()
{
	$task = array('start_date' => '2027-01-04', 'due_date' => '2027-01-05', 'due_time' => '08:00:00');

	pg_assert_same('08:00', ws_task_due_hour($task, '2027-01-05'));
	pg_assert_same('', ws_task_due_hour($task, '2027-01-04'), 'a day before it is due');
	pg_assert_same('', ws_task_due_hour(array('due_date' => '2027-01-05', 'due_time' => null), '2027-01-05'), 'no hour set');
	pg_assert_same('', ws_task_due_hour(array('due_date' => null, 'due_time' => '08:00:00'), ''), 'no day set');
}

function test_workspace_task_due_hour_is_not_told_of_a_task_out_of_reach()
{
	$told = ws_plan_tasks_told(array(array('id' => 5, 'title' => 'Care', 'minutes' => 60, 'time' => '08:00')), array());

	pg_assert_same('', $told[0]['time']);
}

function test_workspace_task_due_hour_reaches_both_plan_screens()
{
	$calendar = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/calendar.php');
	$board = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/schedule.php');
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains("ws_task_due_hour(\$row, \$runs_from)", $calendar, 'a task of the Work Calendar');
	pg_assert_contains("ws_task_due_hour(array('due_date' => \$copy['due']) + \$row, \$copy['due'])", $calendar, 'a coming copy');
	pg_assert_contains("ws_task_due_hour(\$task, \$date)", $board, 'the Planning Board');
	pg_assert_same(4, substr_count($js, 'taskHour(task) + task.title'), 'the chip of the calendar, its day list, the board\'s task and coming copy');
	pg_assert_contains("coming.title = task.title + ", $js, 'a cut coming copy tells its title on hover');
}
