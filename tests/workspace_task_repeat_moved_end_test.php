<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the last day of a repeating task whose newest copy is moved with
 * the copies after it: ws_recurrence_moved_rule() and
 * ws_recurrence_moved_end() in includes/workspace/recurrence.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/recurrence.php');

// The rule a series is saved with after its newest copy moved, and the dates
// of the copies still to come, before and after the move.
function workspace_task_repeat_moved_end_run($series, $from, $to, $stands_for = '')
{
	$series += array('id' => 9, 'status' => 'active', 'last_task_id' => 7, 'interval_count' => 1, 'weekdays' => 0, 'anchor_date' => $from);
	$before = array('id' => 7, 'start_date' => null, 'due_date' => $from, 'recurrence_date' => $stands_for);
	$rule = ws_recurrence_moved_rule($series, $before, array('due_date' => $to) + $before, true);
	$moved = array('frequency' => $rule['frequency'], 'interval_count' => $rule['interval'], 'weekdays' => ws_recurrence_days_mask($rule['weekdays']), 'anchor_date' => $to);
	$dates = function ($rule, $date, $end) {
		$out = array();
		$k = 0;

		while (($end !== '') && (count($out) < 60) && (($date = ws_recurrence_next($rule, $date, $k)) <= $end)) {
			$out[] = $date;
		}

		return $out;
	};

	return array(
		'end'    => $rule['end_date'],
		'before' => $dates($series, ($stands_for !== '') ? $stands_for : $from, (string) $series['end_date']),
		'after'  => $dates($moved, $to, (string) $rule['end_date']),
	);
}

function test_workspace_task_repeat_moved_end_keeps_as_many_copies()
{
	$saturday = ws_recurrence_days_mask(array(6));
	$cases = array(
		// name => series, from, to, end, copies left
		'every Saturday to a Sunday'   => array(array('frequency' => 'weekly', 'weekdays' => $saturday, 'end_date' => '2027-02-06'), '2027-01-16', '2027-01-17', '2027-02-07', 3),
		'the last one but one'         => array(array('frequency' => 'weekly', 'weekdays' => $saturday, 'end_date' => '2027-01-23'), '2027-01-16', '2027-01-17', '2027-01-24', 1),
		'back again'                   => array(array('frequency' => 'weekly', 'end_date' => '2027-01-24'), '2027-01-17', '2027-01-16', '2027-01-23', 1),
		'a week back gives no more'    => array(array('frequency' => 'weekly', 'end_date' => '2027-02-06'), '2027-01-23', '2027-01-16', '2027-01-30', 2),
		'every day'                    => array(array('frequency' => 'daily', 'end_date' => '2027-01-20'), '2027-01-16', '2027-01-18', '2027-01-22', 4),
		'every month'                  => array(array('frequency' => 'monthly', 'end_date' => '2027-04-16'), '2027-01-16', '2027-01-20', '2027-04-20', 3),
		'31 January a day back'        => array(array('frequency' => 'monthly', 'end_date' => '2027-04-30'), '2027-01-31', '2027-01-30', '2027-04-30', 3),
		'a February cut from the 31st' => array(array('frequency' => 'monthly', 'end_date' => '2027-03-31', 'anchor_date' => '2027-01-31'), '2027-02-28', '2027-03-01', '2027-04-01', 1),
		'every year'                   => array(array('frequency' => 'yearly', 'end_date' => '2029-05-02'), '2027-05-02', '2027-05-03', '2029-05-03', 2),
	);

	foreach ($cases as $name => $case) {
		$out = workspace_task_repeat_moved_end_run($case[0], $case[1], $case[2]);

		pg_assert_same($case[3], $out['end'], $name . ': the last day');
		pg_assert_same($case[4], count($out['before']), $name . ': copies before');
		pg_assert_same($case[4], count($out['after']), $name . ': copies after');
	}
}

function test_workspace_task_repeat_moved_end_counts_from_the_day_the_copy_stands_for()
{
	// Due on Monday for a Saturday: taken to the Sunday, one day on from the rule's day.
	$out = workspace_task_repeat_moved_end_run(array('frequency' => 'weekly', 'weekdays' => ws_recurrence_days_mask(array(6)), 'end_date' => '2027-02-06', 'anchor_date' => '2027-01-16'), '2027-02-01', '2027-01-31', '2027-01-30');

	pg_assert_same('2027-02-07', $out['end'], 'the last Sunday');
	pg_assert_same(1, count($out['after']), 'the last copy stays');
}

function test_workspace_task_repeat_moved_end_left_alone()
{
	$days = ws_recurrence_days_mask(array(3, 6));

	pg_assert_same('2027-02-06', workspace_task_repeat_moved_end_run(array('frequency' => 'weekly', 'weekdays' => $days, 'end_date' => '2027-02-06'), '2027-01-20', '2027-01-21')['end'], 'days chosen by name do not move');
	pg_assert_same('', workspace_task_repeat_moved_end_run(array('frequency' => 'weekly', 'end_date' => null), '2027-01-16', '2027-01-17')['end'], 'no end');
	pg_assert_same('', workspace_task_repeat_moved_end_run(array('frequency' => 'weekly', 'end_date' => '0000-00-00'), '2027-01-16', '2027-01-17')['end'], 'an empty end');
}
