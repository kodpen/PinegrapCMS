<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of the volunteer shift board
 * (includes/fn/volunteer_board.php): the week's Monday, the Add shift form
 * read and cleaned, the weekly series, "Copy last week", a role's colour,
 * the days and places of the board and who is told when a shift goes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_board.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/volunteer_board_view.php');

function _volunteer_board_test_roles()
{
	return array('r1' => array('name' => 'Driver'), 'r2' => array('name' => 'Packer'));
}

function test_volunteer_week_monday()
{
	// 2026-12-07 is a Monday.
	pg_assert_same('2026-12-07', pg_volunteer_week_monday('2026-12-07'));
	pg_assert_same('2026-12-07', pg_volunteer_week_monday('2026-12-13'), 'a Sunday belongs to the week before it');
	pg_assert_same('2026-12-28', pg_volunteer_week_monday('2027-01-01'), 'across the year');
	pg_assert_same(null, pg_volunteer_week_monday('2026-02-30'));
	pg_assert_same(null, pg_volunteer_week_monday('soon'));
	pg_assert_same('2026-12-14', pg_volunteer_add_days('2026-12-07', 7));
	pg_assert_same('2026-03-30', pg_volunteer_add_days('2026-03-23', 7), 'no clock change moves a wall-clock day');
}

function test_volunteer_shift_input_reads_the_add_shift_form()
{
	$read = pg_volunteer_shift_input(array(
		'place'    => '  Warehouse  ',
		'date'     => '2026-12-07',
		'start_at' => '09:00',
		'end_at'   => '13:30',
		'count'    => array('r1' => '2', 'r2' => '0', 'r9' => '4'),
		'note'     => ' Bring gloves ',
		'repeat'   => '1',
		'weeks'    => '40',
	), _volunteer_board_test_roles());

	pg_assert_same(array(), $read['errors']);
	pg_assert_same(array('place' => 'Warehouse', 'start' => '2026-12-07 09:00:00', 'end' => '2026-12-07 13:30:00', 'roles' => array('r1' => 2), 'note' => 'Bring gloves'), $read['shift'], 'a role of another programme and a zero go');
	pg_assert_same(PG_VOLUNTEER_SERIES_WEEKS, $read['weeks'], 'held to its top');
	pg_assert_same(1, pg_volunteer_shift_input(array('date' => '2026-12-07', 'start_at' => '09:00', 'end_at' => '10:00', 'count' => array('r1' => '1'), 'weeks' => '5'), _volunteer_board_test_roles())['weeks'], 'without Repeat weekly one shift');
}

function test_volunteer_shift_input_ends_past_midnight_and_refuses_gaps()
{
	$night = pg_volunteer_shift_input(array('place' => 'Shelter', 'date' => '2026-12-31', 'start_at' => '22:00', 'end_at' => '06:00', 'count' => array('r2' => '1')), _volunteer_board_test_roles());

	pg_assert_same('2027-01-01 06:00:00', $night['shift']['end'], 'an end before the start is the next day');
	pg_assert_same(array(), $night['errors']);

	$bad = pg_volunteer_shift_input(array('place' => '', 'date' => '2026-13-01', 'start_at' => '25:00', 'end_at' => '', 'count' => array('r1' => '0')), _volunteer_board_test_roles());

	pg_assert_same(3, count($bad['errors']), 'the place, the date and times, the places of the roles');
	pg_assert_same(1, count(pg_volunteer_shift_input(array('place' => 'A', 'date' => '2026-12-07', 'start_at' => '09:00', 'end_at' => '09:00', 'count' => array('r1' => '1')), _volunteer_board_test_roles())['errors']), 'a shift of no length');
	pg_assert_same(99, pg_volunteer_shift_input(array('count' => array('r1' => '500')), _volunteer_board_test_roles())['shift']['roles']['r1']);
}

function test_volunteer_series_spans_a_week_apart()
{
	pg_assert_same(array(
		array('2026-12-31 22:00:00', '2027-01-01 06:00:00'),
		array('2027-01-07 22:00:00', '2027-01-08 06:00:00'),
		array('2027-01-14 22:00:00', '2027-01-15 06:00:00'),
	), pg_volunteer_series_spans('2026-12-31 22:00:00', '2027-01-01 06:00:00', 3));
	pg_assert_same(1, count(pg_volunteer_series_spans('2026-12-07 09:00:00', '2026-12-07 10:00:00', 0)));
}

function test_volunteer_copy_last_week_skips_what_is_there()
{
	$last = array(
		array('id' => 1, 'place' => 'Warehouse', 'start' => '2026-11-30 09:00:00', 'end' => '2026-11-30 13:00:00', 'roles' => array('r1' => 2), 'note' => 'Gloves', 'series_id' => 1),
		array('id' => 2, 'place' => 'Shop', 'start' => '2026-12-06 22:00:00', 'end' => '2026-12-07 02:00:00', 'roles' => array('r2' => 1), 'note' => '', 'series_id' => 0),
	);
	$this_week = array(
		array('id' => 9, 'place' => 'Warehouse', 'start' => '2026-12-07 09:00:00', 'end' => '2026-12-07 13:00:00', 'roles' => array('r1' => 3)),
	);

	pg_assert_same(array(
		array('place' => 'Shop', 'start' => '2026-12-13 22:00:00', 'end' => '2026-12-14 02:00:00', 'roles' => array('r2' => 1), 'note' => ''),
	), pg_volunteer_week_copy($last, $this_week), 'the same place and times this week is not copied again');
	pg_assert_same(2, count(pg_volunteer_week_copy($last, array())));
}

function test_volunteer_role_tone()
{
	$shift = array('start' => '2026-12-07 09:00:00', 'end' => '2026-12-07 13:00:00');

	pg_assert_same('full', pg_volunteer_role_tone(3, 3, $shift, '2026-12-06 09:00:00'));
	pg_assert_same('full', pg_volunteer_role_tone(4, 3, $shift, '2026-12-06 09:00:00'));
	pg_assert_same('short', pg_volunteer_role_tone(1, 3, $shift, '2026-12-01 09:00:00'), 'short, a week away');
	pg_assert_same('near', pg_volunteer_role_tone(1, 3, $shift, '2026-12-05 09:00:00'), 'short and within the call days');
	pg_assert_same('short', pg_volunteer_role_tone(1, 3, $shift, '2026-12-05 09:00:00', 1), 'the programme\'s own call days');
	pg_assert_same('short', pg_volunteer_role_tone(1, 3, $shift, '2026-12-07 10:00:00'), 'once started it is no longer near');
}

function test_volunteer_board_days_and_places()
{
	$shifts = array(
		array('id' => 3, 'place' => 'Shop', 'start' => '2026-12-08 14:00:00'),
		array('id' => 1, 'place' => 'Warehouse', 'start' => '2026-12-08 09:00:00'),
		array('id' => 2, 'place' => 'Shop', 'start' => '2026-12-08 09:00:00'),
		array('id' => 4, 'place' => 'Shop', 'start' => '2026-12-13 23:00:00'),
		array('id' => 5, 'place' => 'Shop', 'start' => '2026-12-14 09:00:00'),
	);
	$days = pg_volunteer_board_days($shifts, '2026-12-07');

	pg_assert_same(array('2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11', '2026-12-12', '2026-12-13'), array_keys($days));
	pg_assert_same(array(2, 1, 3), array_column($days['2026-12-08'], 'id'), 'by start, then place');
	pg_assert_same(array(4), array_column($days['2026-12-13'], 'id'), 'next week\'s shift stays out');
	pg_assert_same(array(2, 3), array_column(pg_volunteer_board_days($shifts, '2026-12-07', 'Shop')['2026-12-08'], 'id'));
	pg_assert_same(array('Shop', 'Warehouse'), pg_volunteer_board_places($shifts));
}

function test_volunteer_shift_people_told()
{
	$signups = array(
		array('volunteer_id' => 4, 'state' => 'signed', 'name' => 'Ann', 'email_address' => 'ann@example.test'),
		array('volunteer_id' => 5, 'state' => 'cancelled', 'name' => 'Eve', 'email_address' => 'eve@example.test'),
		array('volunteer_id' => 6, 'state' => 'waiting', 'name' => 'Cat', 'email_address' => 'cat@example.test'),
		array('volunteer_id' => 4, 'state' => 'signed', 'name' => 'Ann', 'email_address' => 'ann@example.test'),
		array('volunteer_id' => 7, 'state' => 'signed', 'name' => 'Bob', 'email_address' => ''),
		array('volunteer_id' => 8, 'state' => 'waiting', 'name' => 'Dan', 'email_address' => null),
		array('volunteer_id' => 7, 'state' => 'signed', 'name' => 'Bob', 'email_address' => ''),
		array('volunteer_id' => 9, 'state' => 'cancelled', 'name' => 'Fay', 'email_address' => ''),
	);

	pg_assert_same(array(4, 6), pg_volunteer_shift_people_told($signups), 'only those an e-mail reaches are told');
	pg_assert_same(array('Bob', 'Dan'), pg_volunteer_shift_people_missed($signups), 'the others are named once, so somebody can phone them');
}

function test_volunteer_shift_remove_says_who_is_not_told()
{
	$ann = array('volunteer_id' => 4, 'state' => 'signed', 'name' => 'Ann', 'email_address' => 'ann@example.test');
	$bob = array('volunteer_id' => 7, 'state' => 'signed', 'name' => 'Bob', 'email_address' => '');

	pg_assert_same(lang('The shift is removed. Nobody signed up for it.'), pg_volunteer_shift_remove_words(array()));
	pg_assert_same(lang(array('string' => 'The shift is removed. {var:1} volunteers who signed up or wait are told by e-mail.', 'vars' => array(1))), pg_volunteer_shift_remove_words(array($ann)));
	pg_assert_same(
		lang(array('string' => 'The shift is removed. {var:1} volunteers who signed up or wait are told by e-mail.', 'vars' => array(1))) . ' ' . lang(array('string' => 'No e-mail address, please tell them yourself: {var:1}.', 'vars' => array('Bob'))),
		pg_volunteer_shift_remove_words(array($ann, $bob))
	);
}

function test_volunteer_shift_call_skips_a_removed_role()
{
	$programme = array('roles' => array('r1' => array('name' => 'Driver', 'skills' => array('Driving'))), 'call_days' => 3, 'call_channels' => array('email'));
	$shift = array('id' => 7, 'start' => '2026-12-03 09:00:00', 'end' => '2026-12-03 12:00:00', 'roles' => array('r1' => 1, 'r9' => 2), 'filled' => array(), 'signups' => array());
	$person = function ($id, array $skills) {
		return array('id' => $id, 'state' => 'active', 'skills' => $skills, 'trainings' => array(), 'documents' => array(), 'hours' => array(), 'shifts' => array(), 'calls' => true, 'called' => false, 'email_address' => 'v' . $id . '@example.test');
	};
	$people = array(1 => $person(1, array('Driving')), 2 => $person(2, array()));

	pg_assert_same(array(1), pg_volunteer_shift_call_ids($programme, $shift, $people, '2026-12-01 10:00:00'), 'a role the programme no longer has calls nobody: nobody could take its place');
}

function test_volunteer_shift_call_asks_nobody_for_a_paused_programme()
{
	// A paused programme takes no sign-ups: a call would ask volunteers for
	// a place their page never offers.
	$programme = array('state' => 'paused', 'roles' => array('r1' => array('name' => 'Driver')), 'call_days' => 3, 'call_channels' => array('email'));
	$shift = array('id' => 7, 'start' => '2026-12-03 09:00:00', 'end' => '2026-12-03 12:00:00', 'roles' => array('r1' => 1), 'filled' => array(), 'signups' => array());
	$people = array(1 => array('id' => 1, 'state' => 'active', 'skills' => array(), 'trainings' => array(), 'documents' => array(), 'hours' => array(), 'shifts' => array(), 'calls' => true, 'called' => false, 'email_address' => 'ann@example.test'));

	pg_assert_same(array(), pg_volunteer_shift_call_ids($programme, $shift, $people, '2026-12-01 10:00:00'), 'nobody is called while the programme is paused');
	pg_assert_same(array(1), pg_volunteer_shift_call_ids(array('state' => 'open') + $programme, $shift, $people, '2026-12-01 10:00:00'), 'an open programme calls who fits');
}

function test_volunteer_shift_call_asks_only_whom_a_channel_reaches()
{
	$programme = array('state' => 'open', 'roles' => array('r1' => array('name' => 'Sorting')), 'call_days' => 3, 'call_channels' => array('email'));
	$shift = array('id' => 7, 'start' => '2026-12-03 09:00:00', 'end' => '2026-12-03 12:00:00', 'roles' => array('r1' => 3), 'filled' => array(), 'signups' => array());
	$base = array('state' => 'active', 'skills' => array(), 'trainings' => array(), 'documents' => array(), 'hours' => array(), 'shifts' => array(), 'calls' => true, 'called' => false, 'home_country' => 'GB');
	$people = array(
		1 => array('id' => 1, 'email_address' => 'ann@example.test', 'mobile_phone' => '') + $base,
		2 => array('id' => 2, 'email_address' => '', 'mobile_phone' => '+447700900123') + $base,
		3 => array('id' => 3, 'email_address' => null, 'mobile_phone' => null) + $base,
	);

	pg_assert_same(array(1), pg_volunteer_shift_call_ids($programme, $shift, $people, '2026-12-01 10:00:00'), 'calls by e-mail ask who has an address: the others are neither counted nor marked called');
	pg_assert_same(array(1, 2), pg_volunteer_shift_call_ids($programme, $shift, $people, '2026-12-01 10:00:00', array('channels' => array('email', 'sms'), 'provider' => 'twilio')), 'with SMS the mobile number counts too');
	pg_assert_same(array(1), pg_volunteer_shift_call_ids($programme, $shift, $people, '2026-12-01 10:00:00', array('channels' => array('email', 'sms'), 'provider' => 'netgsm')), 'a number the provider does not text does not');
}

function test_volunteer_board_place_filter_stays_while_chosen()
{
	$programme = array('id' => 4);

	pg_assert_same('', pg_volunteer_board_places_html($programme, array('Depot'), '2026-12-07', ''), 'one place and no filter: no control');

	// A place chosen in a week with two places, then a week where only the
	// other place has shifts: the board hides every shift, so the control
	// stays with All places and the chosen place to leave the filter.
	$html = pg_volunteer_board_places_html($programme, array('Depot'), '2026-12-14', 'Kitchen');
	pg_assert_true(strpos($html, 'week=2026-12-14"') !== false, 'All places links to the week without a place');
	pg_assert_true(strpos($html, 'place=Kitchen') !== false, 'the chosen place stays in the control');
	pg_assert_true(strpos($html, 'place=Depot') !== false, 'the week\'s own place is offered');
}

function test_volunteer_shift_times_keep_their_wall_clock()
{
	// 01:30 does not exist in London on 2026-03-29: a round trip through a
	// timestamp read it as 02:30. The stored wall-clock time is shown as is.
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/London');
	$shift = array('start' => '2026-03-29 01:30:00', 'end' => '2026-03-29 05:00:00', 'place' => 'Depot');
	$when = pg_volunteer_shift_when($shift);
	$clock = pg_volunteer_shift_clock($shift);
	date_default_timezone_set($zone);

	pg_assert_same('01:30–05:00', $clock);
	pg_assert_true(strpos($when, '01:30–05:00 · Depot') !== false, $when);
	pg_assert_same('22:00–06:00', pg_volunteer_shift_clock(array('start' => '2026-12-07 22:00:00', 'end' => '2026-12-08 06:00:00')), 'a shift crossing midnight');
}

function test_volunteer_call_hint_names_a_paused_programme()
{
	pg_assert_same(lang('The programme is paused: it takes no sign-ups, so nobody is called.'), pg_volunteer_call_hint(0, true, true, true));
	pg_assert_same(lang('Calls are off: choose a channel under Set-up, Calls and reminders.'), pg_volunteer_call_hint(0, false, true, true), 'no channel is said first');
}
