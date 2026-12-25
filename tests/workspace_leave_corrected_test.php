<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a leave on the Workspace plan (includes/workspace/schedule.php,
 * leave_told.php): who changes and removes it, who hears of it, and days in
 * a row read as a range in the assignment warnings.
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

// The people: 1 the settings holder, 2 the lead of department 7, 3 a
// colleague in it, 4 somebody of another department, 5 the lead of a
// department in the archive, which gives them no department and nobody.
function workspace_leave_corrected_test_right($viewer_id, $event)
{
	$led = array(2 => array(3, 6), 5 => array());
	$departments = array(2 => array(7), 5 => array());

	return ws_event_edit_right(array('id' => $viewer_id, 'member' => true, 'settings' => ($viewer_id === 1)),
		$event + array('created_by' => 9, 'kind' => 'leave', 'scope' => 'people', 'department_id' => 0),
		$event['people'] ?? array(), $led[$viewer_id] ?? array(), $departments[$viewer_id] ?? array());
}

function test_workspace_leave_right_of_every_person_over_every_item()
{
	// item => the rights of 1, 2, 3, 4 and 5
	$pairs = array(
		'the colleague\'s leave'               => array(array('people' => array(3)), array('full', 'leave', 'leave', '', '')),
		'the colleague\'s leave, by the lead'  => array(array('people' => array(3), 'created_by' => 2), array('full', 'full', 'leave', '', '')),
		'the colleague\'s leave, by them'      => array(array('people' => array(3), 'created_by' => 3), array('full', 'leave', 'full', '', '')),
		'a leave of two of the department'     => array(array('people' => array(3, 6)), array('full', 'leave', '', '', '')),
		'a leave of the lead and a colleague'  => array(array('people' => array(2, 3)), array('full', 'leave', '', '', '')),
		'a leave across departments'           => array(array('people' => array(3, 4)), array('full', '', '', '', '')),
		'the lead\'s own leave'                => array(array('people' => array(2)), array('full', 'leave', '', '', '')),
		'the other department\'s person\'s'    => array(array('people' => array(4)), array('full', '', '', 'leave', '')),
		'the archived lead\'s own'             => array(array('people' => array(5)), array('full', '', '', '', 'leave')),
		'a leave that names nobody'            => array(array('people' => array()), array('full', '', '', '', '')),
		'a meeting about the colleague'        => array(array('people' => array(3), 'kind' => 'meeting'), array('full', '', '', '', '')),
		'a visit about the colleague'          => array(array('people' => array(3), 'kind' => 'visit'), array('full', '', '', '', '')),
		'another item about the colleague'     => array(array('people' => array(3), 'kind' => 'other'), array('full', '', '', '', '')),
		'a holiday naming the colleague'       => array(array('people' => array(3), 'kind' => 'holiday'), array('full', '', '', '', '')),
		'the department\'s leave'              => array(array('scope' => 'department', 'department_id' => 7), array('full', 'full', '', '', '')),
		'the department\'s meeting'            => array(array('scope' => 'department', 'department_id' => 7, 'kind' => 'meeting'), array('full', 'full', '', '', '')),
		'the archived department\'s leave'     => array(array('scope' => 'department', 'department_id' => 8), array('full', '', '', '', '')),
		'the company\'s leave'                 => array(array('scope' => 'company'), array('full', '', '', '', '')),
	);

	foreach ($pairs as $name => $pair) {
		foreach ($pair[1] as $index => $right) {
			pg_assert_same($right, workspace_leave_corrected_test_right($index + 1, $pair[0]), $name . ', person ' . ($index + 1));
		}
	}

	pg_assert_same('', ws_event_edit_right(array('id' => 3, 'member' => false, 'settings' => false),
		array('created_by' => 9, 'kind' => 'leave', 'scope' => 'people', 'department_id' => 0), array(3), array(), array()), 'nobody off the team');
}

function test_workspace_leave_stays_a_leave_of_the_same_people()
{
	pg_assert_true(ws_leave_kept('leave', 'people', array(3 => 3), array(3)));
	pg_assert_true(ws_leave_kept('leave', 'people', array(6, 3), array('3', '6')), 'in any order');
	pg_assert_false(ws_leave_kept('leave', 'people', array(6), array(3)), 'somebody else\'s');
	pg_assert_false(ws_leave_kept('leave', 'people', array(3, 6), array(3)), 'one more');
	pg_assert_false(ws_leave_kept('meeting', 'people', array(3), array(3)), 'no leave any more');
	pg_assert_false(ws_leave_kept('leave', 'department', array(), array(3)), 'the whole department');
	pg_assert_false(ws_leave_kept('leave', 'people', array(2), array()), 'about nobody left on the team');

	$check = pg_test_function_source('ws_event_save_check');
	pg_assert_true(strpos($check, 'ws_leave_kept(') > strpos($check, 'ws_can_edit_event('), 'asked by the check every writer makes');
}

function workspace_leave_corrected_test_state($changes = array())
{
	return $changes + array('maker' => 2, 'people' => array(3), 'start' => '2026-12-23', 'end' => '2027-01-12', 'title' => 'Leave', 'note' => '');
}

function test_workspace_leave_news_goes_to_the_other_one()
{
	$leave = workspace_leave_corrected_test_state();
	$moved = workspace_leave_corrected_test_state(array('end' => '2027-01-05'));
	$own = workspace_leave_corrected_test_state(array('maker' => 3));

	pg_assert_same(array(3 => 'leave_entered'), ws_leave_news(2, null, $leave), 'entered by the lead');
	pg_assert_same(array(), ws_leave_news(3, null, $own), 'entered for oneself');
	pg_assert_same(array(3 => 'leave_changed'), ws_leave_news(2, $leave, $moved), 'moved by the lead');
	pg_assert_same(array(3 => 'leave_changed'), ws_leave_news(2, $own, workspace_leave_corrected_test_state(array('maker' => 3, 'end' => '2027-01-20'))), 'their own, made longer by the lead');
	pg_assert_same(array(2 => 'leave_changed'), ws_leave_news(3, $leave, $moved), 'moved by the person');
	pg_assert_same(array(3 => 'leave_removed'), ws_leave_news(2, $leave, null), 'removed by the lead');
	pg_assert_same(array(2 => 'leave_removed'), ws_leave_news(3, $leave, null), 'removed by the person');
	pg_assert_same(array(), ws_leave_news(3, $own, null), 'their own, removed by them');
	pg_assert_same(array(3 => 'leave_changed'), ws_leave_news(1, $leave, $moved), 'moved by somebody else: the person');
	pg_assert_same(array(6 => 'leave_entered', 3 => 'leave_removed'), ws_leave_news(2, $leave, workspace_leave_corrected_test_state(array('people' => array(6)))), 'given to another by its maker');
	pg_assert_same(array(), ws_leave_news(2, $leave, $leave), 'saved without a change by the lead');
	pg_assert_same(array(), ws_leave_news(3, $leave, $leave), 'saved without a change by the person');
	pg_assert_same(array(), ws_leave_news(2, null, null), 'a meeting');
	pg_assert_same(null, ws_leave_state(array('kind' => 'meeting', 'scope' => 'people'), array(3)));
	pg_assert_same(null, ws_leave_state(array('kind' => 'leave', 'scope' => 'department'), array()));
}

function test_workspace_leave_line_says_the_days()
{
	$before = workspace_leave_corrected_test_state();
	$after = workspace_leave_corrected_test_state(array('end' => '2027-01-05'));
	$old = ws_day_label('2026-12-23') . ' – ' . ws_day_label('2027-01-12');
	$new = ws_day_label('2026-12-23') . ' – ' . ws_day_label('2027-01-05');

	$told = ws_leave_told_of(3, 'leave_changed', $before, $after);
	pg_assert_same(array('title' => lang(array('string' => '{var:1} changed your leave', 'vars' => 'Ada')),
		'body' => lang(array('string' => '{var:1} (was {var:2})', 'vars' => array($new, $old))) . ' · Leave'), ws_leave_line('leave_changed', 'Ada', $told));

	$told = ws_leave_told_of(2, 'leave_removed', $before, null);
	pg_assert_same(array('title' => lang(array('string' => '{var:1} removed the leave you entered for them', 'vars' => 'Ada')),
		'body' => $old . ' · Leave'), ws_leave_line('leave_removed', 'Ada', $told));

	pg_assert_same('', ws_leave_line('leave_entered', 'Ada', array())['body'], 'nothing beside the line');
}

function test_workspace_leave_days_in_a_row_read_as_a_range()
{
	$leave = ws_days('2026-12-23', '2027-01-12');

	pg_assert_same(21, count($leave));
	pg_assert_same(array(array('2026-12-23', '2027-01-12')), ws_day_ranges($leave), 'across the year');
	pg_assert_same(array(array('2026-12-24', '2026-12-24'), array('2026-12-26', '2026-12-27')), ws_day_ranges(array('2026-12-27', '2026-12-24', '2026-12-26', '2026-12-26')));
	pg_assert_same(array(array('2026-03-28', '2026-03-30')), ws_day_ranges(array('2026-03-28', '2026-03-29', '2026-03-30')), 'over the clock change');
	pg_assert_same(array(), ws_day_ranges(array()));

	pg_assert_same(ws_day_label('2026-12-23') . ' – ' . ws_day_label('2027-01-12'), ws_days_told($leave));
	pg_assert_same(ws_day_label('2026-12-23') . ', ' . ws_day_label('2026-12-25'), ws_days_told(array('2026-12-23', '2026-12-25')), 'one day apart');

	$range = ws_day_label('2026-12-21') . ' – ' . ws_day_label('2026-12-23');
	pg_assert_same($range . ' ' . lang(array('string' => '{var:1}%', 'vars' => 125)), ws_day_loads_told(array('2026-12-21' => 125, '2026-12-22' => 125, '2026-12-23' => 125)));
	pg_assert_same($range . ' ' . lang(array('string' => '{var:1}–{var:2}%', 'vars' => array(110, 140))) . ', ' . ws_day_label('2026-12-28') . ' ' . lang(array('string' => '{var:1}%', 'vars' => 120)),
		ws_day_loads_told(array('2026-12-21' => 125, '2026-12-22' => 140, '2026-12-23' => 110, '2026-12-28' => 120)));

	$check = pg_test_function_source('ws_assignment_check');
	pg_assert_same(false, strpos($check, 'ws_day_label('), 'no list of single days in the warnings');
}

function test_workspace_leave_lines_are_drawn_and_counted()
{
	$describe = pg_test_function_source('ws_inbox_describe');
	$places = ws_notice_tool_kinds();

	foreach (ws_leave_kinds() as $kind) {
		pg_assert_contains("case '" . $kind . "':", $describe, $kind . ' has its words');
		pg_assert_same('calendar', $places[$kind] ?? null, $kind . ' counts on the Work Calendar');
	}
}
