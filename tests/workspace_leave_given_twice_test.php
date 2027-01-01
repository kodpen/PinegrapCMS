<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The same leave given twice (includes/workspace/leave_told.php, asked by
 * ws_event_save_check()): one that makes nobody away on a day more is not
 * written, and the line about a removed or shortened leave names only the
 * days the person is no longer away.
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
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_leave_given_twice_test_event($start, $end, $changes = array())
{
	return $changes + array('id' => 1, 'kind' => 'leave', 'scope' => 'people', 'department_id' => 0, 'people' => array(3), 'all_day' => 1,
		'starts_at' => strtotime($start . ((strlen($start) > 10) ? '' : ' 00:00:00')), 'ends_at' => strtotime($end . ((strlen($end) > 10) ? '' : ' 23:59:59')));
}

function workspace_leave_given_twice_test_state($start, $end, $changes = array())
{
	return $changes + array('maker' => 2, 'people' => array(3), 'start' => $start, 'end' => $end, 'title' => 'Leave', 'note' => '');
}

function test_workspace_leave_given_twice_which_days_a_leave_covers()
{
	$day = '2027-01-12';
	$spans = function ($event) {
		return ws_leave_spans(array($event), 3, array(7));
	};

	pg_assert_same(array(array($day, '2027-01-14')), $spans(workspace_leave_given_twice_test_event($day, '2027-01-14')));
	pg_assert_same(array(array($day, $day)), $spans(workspace_leave_given_twice_test_event($day, $day, array('scope' => 'department', 'department_id' => 7))), 'their department\'s');
	pg_assert_same(array(array($day, $day)), $spans(workspace_leave_given_twice_test_event($day, $day, array('scope' => 'company'))), 'the company\'s');
	pg_assert_same(array(), $spans(workspace_leave_given_twice_test_event($day, $day, array('scope' => 'department', 'department_id' => 8))), 'another department\'s');
	pg_assert_same(array(), $spans(workspace_leave_given_twice_test_event($day, $day, array('people' => array(4)))), 'somebody else\'s');
	pg_assert_same(array(), $spans(workspace_leave_given_twice_test_event($day, $day, array('kind' => 'holiday'))), 'a holiday is no leave');
	pg_assert_same(array(), $spans(workspace_leave_given_twice_test_event($day . ' 09:00:00', $day . ' 13:00:00', array('all_day' => 0))), 'half a day covers no day');
	pg_assert_same(array(array('2027-01-13', '2027-01-13')),
		$spans(workspace_leave_given_twice_test_event($day . ' 13:00:00', '2027-01-14 12:00:00', array('all_day' => 0))), 'by the hour: the whole days between');
}

function test_workspace_leave_given_twice_days_left_over()
{
	$all = array(array('2026-12-30', '2027-01-05'));

	pg_assert_same($all, ws_leave_spans_left($all, array()));
	pg_assert_same($all, ws_leave_spans_left($all, array(array('2027-01-06', '2027-01-09'), array('2026-12-01', '2026-12-29'))), 'beside it');
	pg_assert_same(array(), ws_leave_spans_left($all, array(array('2026-12-01', '2027-01-01'), array('2027-01-02', '2027-01-05'))), 'two that meet');
	pg_assert_same(array(array('2026-12-30', '2026-12-31'), array('2027-01-02', '2027-01-05')), ws_leave_spans_left($all, array(array('2027-01-01', '2027-01-01'))), 'one inside, across the year');
	pg_assert_same(array(array('2029-03-27', '2029-06-01')), ws_leave_spans_left(array(array('2027-01-01', '2029-06-01')), array(array('2027-01-01', '2029-03-26'))), 'years long, over the clock change');
}

function test_workspace_leave_given_twice_is_not_written()
{
	$days = array('2027-01-12', '2027-01-14');
	$same = array(3 => array($days));
	$state = workspace_leave_given_twice_test_state($days[0], $days[1]);

	pg_assert_true(ws_leave_adds_nothing(array(3), $days, null, $same), 'the same days again');
	pg_assert_true(ws_leave_adds_nothing(array(3), $days, null, array(3 => array(array('2027-01-10', '2027-01-12'), array('2027-01-13', '2027-01-20')))), 'by two together');
	pg_assert_false(ws_leave_adds_nothing(array(3), $days, null, array(3 => array())), 'not away');
	pg_assert_false(ws_leave_adds_nothing(array(3), array('2027-01-12', '2027-01-15'), null, $same), 'a day more');
	pg_assert_false(ws_leave_adds_nothing(array(3, 4), $days, null, $same + array(4 => array())), 'one of two is not away');
	pg_assert_true(ws_leave_adds_nothing(array(3, 4), $days, null, $same + array(4 => array($days))), 'both are');

	// A leave being changed; $others holds the other ones alone.
	pg_assert_false(ws_leave_adds_nothing(array(3), $days, $state, array(3 => array())), 'not compared with itself');
	pg_assert_false(ws_leave_adds_nothing(array(3), $days, $state, $same), 'one of two that stand: its title may change');
	pg_assert_false(ws_leave_adds_nothing(array(3), array('2027-01-12', '2027-01-13'), $state, $same), 'and it may be made shorter');
	pg_assert_true(ws_leave_adds_nothing(array(3), array('2027-01-20', '2027-01-21'), $state, array(3 => array(array('2027-01-19', '2027-01-22')))), 'moved onto another');
	pg_assert_true(ws_leave_adds_nothing(array(3, 4), $days, $state, $same + array(4 => array($days))), 'given to one more who is away');

	$check = pg_test_function_source('ws_event_save_check');
	pg_assert_true(strpos($check, 'ws_leave_covered_refusal(') > strpos($check, 'ws_can_edit_event('), 'asked after every right');
	pg_assert_true(strpos($check, 'ws_leave_covered_refusal(') > strpos($check, 'ws_can_assign_to('), 'and after who may plan for them');
	$pane = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/settings/workspace_team.save.php');
	$asked = strpos($pane, 'ws_leave_covered_refusal(');
	pg_assert_true(($asked !== false) && ($asked < strpos($pane, 'if ($liveform->check_form_errors()) {')), 'the settings ask before the pane is written, with the drawer open');
	pg_assert_same(1, substr_count(pg_test_function_source('ws_holidays_settings_post'), '->$refuse(h($added[\'error\']))'), 'a name stands in the refusal the settings draw');
}

function test_workspace_leave_given_twice_days_that_became_free()
{
	$had = array('2027-01-12', '2027-01-14');
	$other = array(array('2027-01-14', '2027-01-16'));

	pg_assert_same(null, ws_leave_freed($had, null, array()), 'no other leave: as ever');
	pg_assert_same(null, ws_leave_freed($had, array('2027-01-12', '2027-01-13'), array(array('2027-01-12', '2027-01-13'))), 'the leave itself covers what it kept');
	pg_assert_same(array(array('2027-01-12', '2027-01-13')), ws_leave_freed($had, null, $other), 'removed beside one that overlaps');
	pg_assert_same(array(), ws_leave_freed($had, null, array($had)), 'removed, the other one stands');
	pg_assert_same(array(), ws_leave_freed($had, array('2027-01-12', '2027-01-13'), $other), 'shortened by a day the other covers');
}

function test_workspace_leave_given_twice_line_names_the_free_days()
{
	$before = workspace_leave_given_twice_test_state('2027-01-12', '2027-01-16');
	$line = function ($kind, $after, $free) use ($before) {
		return ws_leave_line($kind, 'Ada', ws_leave_told_of(3, $kind, $before, $after, null, $free))['body'];
	};
	$free = array(array('2027-01-12', '2027-01-12'), array('2027-01-14', '2027-01-15'));
	$said = ws_day_range_label('2027-01-12', '2027-01-12') . ', ' . ws_day_range_label('2027-01-14', '2027-01-15');

	pg_assert_same($said . ' · Leave', $line('leave_removed', null, $free));
	pg_assert_same(ws_day_range_label('2027-01-12', '2027-01-16') . ' · Leave', $line('leave_removed', null, null), 'no other leave: every day');
	pg_assert_same(lang(array('string' => 'No longer away: {var:1}', 'vars' => $said)) . ' · Leave',
		$line('leave_changed', workspace_leave_given_twice_test_state('2027-01-13', '2027-01-13'), $free), 'made shorter');
	pg_assert_same(ws_day_range_label('2027-01-20', '2027-01-21') . ' · ' . lang(array('string' => 'No longer away: {var:1}', 'vars' => $said)) . ' · Leave',
		$line('leave_changed', workspace_leave_given_twice_test_state('2027-01-20', '2027-01-21'), $free), 'moved: its new days too');
	pg_assert_same(ws_day_range_label('2027-01-12', '2027-01-13') . ' · Trip',
		$line('leave_changed', workspace_leave_given_twice_test_state('2027-01-12', '2027-01-13', array('title' => 'Trip')), array()), 'another title, no day free');
}

function test_workspace_leave_given_twice_nothing_free_tells_nothing()
{
	$before = workspace_leave_given_twice_test_state('2027-01-12', '2027-01-16');
	$short = workspace_leave_given_twice_test_state('2027-01-12', '2027-01-13');

	pg_assert_true(ws_leave_untold('leave_removed', $before, null, null, array()));
	pg_assert_true(ws_leave_untold('leave_changed', $before, $short, null, array()));
	pg_assert_false(ws_leave_untold('leave_removed', $before, null, null, null), 'no other leave');
	pg_assert_false(ws_leave_untold('leave_removed', $before, null, null, array(array('2027-01-12', '2027-01-12'))), 'a day is free');
	pg_assert_false(ws_leave_untold('leave_changed', $before, array('title' => 'Trip') + $short, null, array()), 'the title changed');
	pg_assert_false(ws_leave_untold('leave_changed', $before, workspace_leave_given_twice_test_state('2027-01-13', '2027-01-18'), null, array()), 'days were added');
	pg_assert_false(ws_leave_untold('leave_entered', null, $before, null, null), 'a new leave');
}
