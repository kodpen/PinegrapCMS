<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of volunteer check-in and hours
 * (includes/fn/volunteer_hours.php, includes/fn/volunteer_hours_view.php):
 * the poster's signed code, what a scan does, "Did not come" after 30
 * minutes, which hours wait for approval, and hours typed outside a shift.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_hours.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_hours_view.php');

function _volunteer_hours_test_shift()
{
	return array('start' => '2026-12-07 09:00:00', 'end' => '2026-12-07 13:00:00');
}

function test_volunteer_time_add()
{
	pg_assert_same('2026-12-07 08:00:00', pg_volunteer_time_add('2026-12-07 09:00:00', -60));
	pg_assert_same('2026-12-08 00:30:00', pg_volunteer_time_add('2026-12-07 23:30', 60), 'across midnight, seconds added');
	pg_assert_same('2026-03-29 03:30:00', pg_volunteer_time_add('2026-03-29 02:30:00', 60), 'no clock change moves a wall-clock time');
	pg_assert_same('', pg_volunteer_time_add('soon', 60));
}

function test_volunteer_poster_code_is_signed_per_place()
{
	$code = pg_volunteer_poster_code(5, 'Kitchen', 'key');

	pg_assert_same(20, strlen($code));
	pg_assert_true(pg_volunteer_poster_code_valid(5, 'Kitchen', $code, 'key'));
	pg_assert_false(pg_volunteer_poster_code_valid(5, 'Hall', $code, 'key'), 'another place');
	pg_assert_false(pg_volunteer_poster_code_valid(6, 'Kitchen', $code, 'key'), 'another programme');
	pg_assert_false(pg_volunteer_poster_code_valid(5, 'Kitchen', $code, 'other key'), 'another site');
	pg_assert_false(pg_volunteer_poster_code_valid(5, 'Kitchen', array($code), 'key'), 'an array is no code');
	pg_assert_false(pg_volunteer_poster_code_valid(5, 'Kitchen', $code, ''), 'no key, no poster');
}

function test_volunteer_scan_step()
{
	$shift = _volunteer_hours_test_shift();
	$signed = array('state' => 'signed', 'check_in' => null, 'check_out' => null);

	pg_assert_same('early', pg_volunteer_scan_step($signed, $shift, '2026-12-07 07:59:00'), 'more than an hour before the start');
	pg_assert_same('check_in', pg_volunteer_scan_step($signed, $shift, '2026-12-07 08:00:00'), 'an hour before the start');
	pg_assert_same('check_in', pg_volunteer_scan_step($signed, $shift, '2026-12-07 12:59:00'), 'late, still within the shift');
	pg_assert_same('over', pg_volunteer_scan_step($signed, $shift, '2026-12-07 13:00:00'));
	pg_assert_same('check_out', pg_volunteer_scan_step(array('check_in' => '2026-12-07 09:01:00') + $signed, $shift, '2026-12-07 17:00:00'), 'up to four hours after the end');
	pg_assert_same('done', pg_volunteer_scan_step(array('check_in' => '2026-12-07 09:01:00') + $signed, $shift, '2026-12-07 17:01:00'));
	pg_assert_same('done', pg_volunteer_scan_step(array('check_in' => '2026-12-07 09:01:00', 'check_out' => '2026-12-07 12:00:00') + $signed, $shift, '2026-12-07 12:30:00'), 'one button: no second check-out');
	pg_assert_same('none', pg_volunteer_scan_step(array('state' => 'waiting') + $signed, $shift, '2026-12-07 09:00:00'), 'the waitlist does not check in');
}

function test_volunteer_scan_pick_prefers_an_open_check_out()
{
	$morning = array('id' => 1, 'state' => 'signed', 'check_in' => '2026-12-07 09:00:00', 'check_out' => null, 'shift' => _volunteer_hours_test_shift());
	$afternoon = array('id' => 2, 'state' => 'signed', 'check_in' => null, 'check_out' => null, 'shift' => array('start' => '2026-12-07 13:00:00', 'end' => '2026-12-07 16:00:00'));

	$pick = pg_volunteer_scan_pick(array($afternoon, $morning), '2026-12-07 12:55:00');
	pg_assert_same(1, $pick['id']);
	pg_assert_same('check_out', $pick['step']);

	$pick = pg_volunteer_scan_pick(array($afternoon, array('check_out' => '2026-12-07 12:58:00') + $morning), '2026-12-07 12:59:00');
	pg_assert_same(2, $pick['id'], 'after the check-out the next shift checks in');
	pg_assert_same('check_in', $pick['step']);

	pg_assert_same(null, pg_volunteer_scan_pick(array(array('check_in' => null) + $morning), '2026-12-07 14:00:00'), 'an ended shift with no check-in');
}

function test_volunteer_no_show_due_after_thirty_minutes()
{
	$signed = array('state' => 'signed', 'check_in' => null, 'outcome' => '');

	pg_assert_false(pg_volunteer_no_show_due($signed, '2026-12-07 09:00:00', '2026-12-07 09:29:59'));
	pg_assert_true(pg_volunteer_no_show_due($signed, '2026-12-07 09:00:00', '2026-12-07 09:30:00'));
	pg_assert_false(pg_volunteer_no_show_due(array('check_in' => '2026-12-07 09:10:00') + $signed, '2026-12-07 09:00:00', '2026-12-07 10:00:00'), 'checked in');
	pg_assert_false(pg_volunteer_no_show_due(array('outcome' => 'no_show') + $signed, '2026-12-07 09:00:00', '2026-12-07 10:00:00'), 'marked once');
	pg_assert_false(pg_volunteer_no_show_due(array('state' => 'cancelled') + $signed, '2026-12-07 09:00:00', '2026-12-07 10:00:00'), 'a cancelled place');
}

function test_volunteer_hours_waiting()
{
	$shift = _volunteer_hours_test_shift();
	$came = array('state' => 'signed', 'check_in' => '2026-12-07 09:00:00', 'check_out' => null, 'approved_at' => 0);

	pg_assert_false(pg_volunteer_hours_waiting($came, $shift, '2026-12-07 12:00:00'), 'still on the shift');
	pg_assert_true(pg_volunteer_hours_waiting($came, $shift, '2026-12-07 13:00:00'), 'the shift ended');
	pg_assert_true(pg_volunteer_hours_waiting(array('check_out' => '2026-12-07 11:00:00') + $came, $shift, '2026-12-07 11:05:00'), 'checked out early');
	pg_assert_false(pg_volunteer_hours_waiting(array('check_in' => null) + $came, $shift, '2026-12-07 14:00:00'), 'never came');
	pg_assert_false(pg_volunteer_hours_waiting(array('approved_at' => 1700000000) + $came, $shift, '2026-12-07 14:00:00'), 'approved once');
	pg_assert_true(pg_volunteer_hours_waiting(array('state' => 'signed', 'minutes' => 90, 'approved_at' => 0), null, '2026-12-07 14:00:00'), 'outside a shift at once');
}

function test_volunteer_outside_input()
{
	$read = pg_volunteer_outside_input(array('day' => '2026-12-06', 'hours' => '2,5', 'note' => "  Sorted   donations\n"), '2026-12-07');
	pg_assert_same(array('worked_on' => '2026-12-06', 'minutes' => 150, 'note' => 'Sorted donations'), $read['row']);

	pg_assert_same('day', pg_volunteer_outside_input(array('day' => '2026-12-08', 'hours' => '2'), '2026-12-07')['error'], 'not after today');
	pg_assert_same('day', pg_volunteer_outside_input(array('day' => '2026-09-07', 'hours' => '2'), '2026-12-07')['error'], 'older than 90 days');
	pg_assert_same('2026-09-08', pg_volunteer_outside_input(array('day' => '2026-09-08', 'hours' => '2'), '2026-12-07')['row']['worked_on'], '90 days back still counts');
	pg_assert_same('day', pg_volunteer_outside_input(array('day' => '2026-02-30', 'hours' => '2'), '2026-12-07')['error']);
	pg_assert_same('hours', pg_volunteer_outside_input(array('day' => '2026-12-06', 'hours' => '0.1'), '2026-12-07')['error'], 'under a quarter');
	pg_assert_same('hours', pg_volunteer_outside_input(array('day' => '2026-12-06', 'hours' => '25'), '2026-12-07')['error'], 'over a day');
	pg_assert_same('hours', pg_volunteer_outside_input(array('day' => '2026-12-06', 'hours' => '-3'), '2026-12-07')['error']);
	pg_assert_same('hours', pg_volunteer_outside_input(array('day' => '2026-12-06', 'hours' => array('2')), '2026-12-07')['error'], 'an array is no number');
}

function test_volunteer_day_state()
{
	pg_assert_same('rose', pg_volunteer_day_state(array('outcome' => 'no_show', 'check_in' => null, 'check_out' => null))[1]);
	pg_assert_same('teal', pg_volunteer_day_state(array('outcome' => 'came', 'check_in' => '2026-12-07 09:00:00', 'check_out' => null))[1], 'came after "Did not come"');
	pg_assert_same('2026-12-07 12:00:00', pg_volunteer_day_state(array('outcome' => 'came', 'check_in' => '2026-12-07 09:00:00', 'check_out' => '2026-12-07 12:00:00'))[2]);
	pg_assert_same('amber', pg_volunteer_day_state(array('outcome' => '', 'check_in' => null, 'check_out' => null))[1]);
}

function test_volunteer_check_in_page_is_sensitive()
{
	pg_assert_contains("'volunteer_check_in.php'", pg_test_function_source('waf_sensitive_scripts'), 'the scan page on the sensitive allowance');

	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/volunteer_check_in.php');
	pg_assert_contains("header('Cache-Control: no-store, private');", $page);
	pg_assert_true(strpos($page, 'validate_token_field();') < strpos($page, 'pg_volunteer_check_write('), 'every write checks the form token first');
	pg_assert_true(strpos($page, 'pg_volunteer_poster_code_valid(') < strpos($page, 'pg_volunteer_scan_rows('), 'the poster is checked before any shift is read');
	pg_assert_contains('pg_volunteer_session_ids()', $page, 'only the volunteers this browser holds');
}

function test_volunteer_hours_answers_reach_the_page()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_volunteer_hours.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_signup.php');

	pg_assert_true(pg_volunteer_hours_answer_text('hours_added')[1]);
	pg_assert_false(pg_volunteer_hours_answer_text('day')[1]);
	pg_assert_same(null, pg_volunteer_hours_answer_text('signed'), 'a shift action keeps its own text');
	pg_assert_contains("if (\$action === 'hours')", pg_test_function_source('pg_volunteer_self_act'), 'the page\'s posted hours reach the store');
}

function test_volunteer_outside_repeat_of_a_double_press()
{
	$row = array('worked_on' => '2026-12-06', 'minutes' => 150, 'note' => 'Sorted donations');
	$waiting = array('worked_on' => '2026-12-06', 'minutes' => 150, 'note' => 'Sorted donations', 'approved_at' => 0);

	pg_assert_true(pg_volunteer_outside_repeat($row, array($waiting)), 'a second press sends the same hours again');
	pg_assert_false(pg_volunteer_outside_repeat($row, array()), 'the first press');
	pg_assert_false(pg_volunteer_outside_repeat($row, array(array('minutes' => 120) + $waiting)), 'other hours on the day');
	pg_assert_false(pg_volunteer_outside_repeat($row, array(array('worked_on' => '2026-12-05') + $waiting)), 'another day');
	pg_assert_false(pg_volunteer_outside_repeat($row, array(array('note' => 'Drove the van') + $waiting)), 'another note');
	pg_assert_false(pg_volunteer_outside_repeat($row, array(array('approved_at' => 1765000000) + $waiting)), 'hours approved already are no repeat');

	$add = pg_test_function_source('pg_volunteer_outside_add');
	pg_assert_contains('GET_LOCK', $add, 'two presses at once read and write one after the other');
	pg_assert_true(strpos($add, 'pg_volunteer_outside_repeat(') < strpos($add, 'INSERT INTO volunteer_signups'), 'a repeat is caught before the row is written');
}

function test_volunteer_scan_step_after_approval()
{
	$shift = _volunteer_hours_test_shift();
	$approved = array('state' => 'signed', 'check_in' => '2026-12-07 09:01:00', 'check_out' => null, 'approved_at' => 1765098000);

	pg_assert_same('done', pg_volunteer_scan_step($approved, $shift, '2026-12-07 13:30:00'), 'approved hours offer no check-out that can never be written');
	pg_assert_same('check_out', pg_volunteer_scan_step(array('approved_at' => 0) + $approved, $shift, '2026-12-07 13:30:00'));
	pg_assert_contains('volunteer_signups.approved_at', pg_test_function_source('pg_volunteer_scan_rows'), 'the scan reads whether the hours are approved');
}

function test_volunteer_check_out_open_after_five_minutes()
{
	pg_assert_false(pg_volunteer_check_out_open('2026-12-07 09:00:40', '2026-12-07 09:00:41'), 'a double tap right after the check-in');
	pg_assert_false(pg_volunteer_check_out_open('2026-12-07 09:00:40', '2026-12-07 09:05:39'), '4:59 after the check-in');
	pg_assert_true(pg_volunteer_check_out_open('2026-12-07 09:00:40', '2026-12-07 09:05:40'), '5:00 after the check-in');
	pg_assert_false(pg_volunteer_check_out_open(null, '2026-12-07 12:00:00'), 'no check-in');
	pg_assert_false(pg_volunteer_check_out_open('', '2026-12-07 12:00:00'), 'no check-in');
}

function test_volunteer_scan_waits_five_minutes_before_the_check_out()
{
	$signed = array('state' => 'signed', 'check_in' => '2026-12-07 09:00:40', 'check_out' => null, 'approved_at' => 0);
	$shift = _volunteer_hours_test_shift();

	pg_assert_same('checked_in', pg_volunteer_scan_step($signed, $shift, '2026-12-07 09:00:41'), 'a second tap right after "Check in" shows no button');
	pg_assert_same('checked_in', pg_volunteer_scan_step($signed, $shift, '2026-12-07 09:05:39'), '4:59 after the check-in');
	pg_assert_same('check_out', pg_volunteer_scan_step($signed, $shift, '2026-12-07 09:05:40'), '5:00 after the check-in');

	$afternoon = array('id' => 2, 'state' => 'signed', 'check_in' => null, 'check_out' => null, 'shift' => array('start' => '2026-12-07 09:30:00', 'end' => '2026-12-07 12:00:00'));
	$pick = pg_volunteer_scan_pick(array($afternoon, array('id' => 1, 'shift' => $shift) + $signed), '2026-12-07 09:01:00');
	pg_assert_same(1, $pick['id'], 'the fresh check-in stays the pick');
	pg_assert_same('checked_in', $pick['step']);
}

function test_volunteer_day_html_hides_check_out_right_after_check_in()
{
	$programme = array('id' => 1, 'roles' => '[]');
	$row = array('id' => 7, 'name' => 'Ada', 'role' => '', 'outcome' => 'came', 'check_in' => '2026-12-07 09:02:00', 'check_out' => '', 'approved_at' => 0,
		'shift' => array('id' => 3, 'place' => 'Hall') + _volunteer_hours_test_shift());

	$html = pg_volunteer_day_html($programme, array($row), '2026-12-07 09:06:59');
	pg_assert_false(strpos($html, 'submit_check_out') !== false, 'no Check out within five minutes');
	pg_assert_true(strpos($html, '09:02') !== false, 'the pill keeps the check-in time');
	pg_assert_true(strpos(pg_volunteer_day_html($programme, array($row), '2026-12-07 09:07:00'), 'submit_check_out') !== false, 'Check out after five minutes');
}

function test_volunteer_refused_hours_are_drawn_again_once()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_volunteer_hours.php');

	$kept = isset($_SESSION) ? $_SESSION : null;
	$_SESSION = array();
	$form = array('action' => '/volunteer.php', 'hidden' => '');
	$classes = array('quiet' => 'btn', 'fill' => 'btn', 'meta' => 'small');
	$draw = function ($id) use ($form, $classes) {
		return pg_volunteer_page_hours_values($form, $classes, array('p' => $id), 0)['form_html'];
	};
	$empty = $draw(7);
	$answer = pg_volunteer_outside_add(7, array('day' => date('Y-m-d'), 'hours' => '8 h', 'note' => 'Set "tables" & chairs'));
	$other = $draw(8);
	$again = $draw(7);
	$later = $draw(7);

	pg_volunteer_outside_add(7, array('day' => array('x'), 'hours' => str_repeat('9', 300), 'note' => str_repeat('n', 900)));
	$long = $draw(7);
	$_SESSION = ($kept === null) ? array() : $kept;

	pg_assert_same('hours', $answer);
	pg_assert_same(str_replace('vo_hours_7', 'vo_hours_8', str_replace('value="7"', 'value="8"', $empty)), $other, 'another volunteer\'s form shows nothing of it');
	pg_assert_contains('<details class="mb-5" open>', $again, 'the form comes back open');
	pg_assert_contains('name="day" value="' . date('Y-m-d') . '"', $again);
	pg_assert_contains('name="hours" value="8 h"', $again);
	pg_assert_contains('name="note" value="Set &quot;tables&quot; &amp; chairs"', $again);
	pg_assert_same($empty, $later, 'shown once');
	pg_assert_contains('name="day" value=""', $long, 'a list is no value');
	pg_assert_contains('name="hours" value="99999"', $long, 'no longer than its box');
	pg_assert_contains('value="' . str_repeat('n', 255) . '"', $long);
}

function test_volunteer_hours_note_with_a_broken_character_is_kept()
{
	$input = pg_volunteer_outside_input(array('day' => '2026-12-07', 'hours' => '2,5', 'note' => "Set  \xff tables"), '2026-12-07');

	pg_assert_same('Set ? tables', $input['row']['note']);
	pg_assert_same(150, $input['row']['minutes']);
}
