<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A business with several branches: a branch open past midnight takes
 * bookings across it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/bookings.php');

// The local starts of a day, as "D HH:MM", for a 90 minute service every
// 30 minutes.
function three_branches_test_starts($day, $staff, $busy = array(), $policy = array())
{
	$zone = new DateTimeZone('Europe/Istanbul');
	$starts = pg_booking_slots(array('length_minutes' => 90), $staff, $day, $busy,
		(new DateTime('2027-01-04 09:00:00', $zone))->getTimestamp(), $policy + array('zone' => 'Europe/Istanbul', 'step_minutes' => 30));

	return array_map(function ($start) use ($zone) {
		return (new DateTime('@' . $start))->setTimezone($zone)->format('D H:i');
	}, $starts);
}

function test_booking_past_midnight_runs_into_the_next_day()
{
	// Friday 21:00 to 02:00, typed as until midnight and from midnight on.
	$hours = array('5' => array(array('21:00', '24:00')), '6' => array(array('00:00', '02:00')));

	pg_assert_same(array('Fri 21:00', 'Fri 21:30', 'Fri 22:00', 'Fri 22:30', 'Fri 23:00', 'Fri 23:30'),
		three_branches_test_starts('2027-01-08', array('hours' => $hours)), 'a service that ends after midnight is offered while the next day opens at midnight');
	pg_assert_same(array('Sat 00:00', 'Sat 00:30'),
		three_branches_test_starts('2027-01-09', array('hours' => $hours)), 'the hours after midnight stay the next day\'s own');
}

function test_booking_past_midnight_stops_where_the_next_day_is_closed()
{
	$hours = array('5' => array(array('21:00', '24:00')), '6' => array(array('00:00', '02:00')));
	$until_midnight = array('Fri 21:00', 'Fri 21:30', 'Fri 22:00', 'Fri 22:30');

	pg_assert_same($until_midnight, three_branches_test_starts('2027-01-08', array('hours' => array('5' => $hours['5'], '6' => array(array('00:30', '02:00'))))), 'a gap at midnight ends the hours');
	pg_assert_same($until_midnight, three_branches_test_starts('2027-01-08', array('hours' => $hours, 'exceptions' => array('2027-01-09' => array()))), 'a day off');
	pg_assert_same($until_midnight, three_branches_test_starts('2027-01-08', array('hours' => $hours), array(), array('holidays' => array('2027-01-09'))), 'a holiday');
	pg_assert_same(array('Fri 21:00', 'Fri 21:30', 'Fri 22:00', 'Fri 22:30', 'Fri 23:00'),
		three_branches_test_starts('2027-01-08', array('hours' => $hours, 'exceptions' => array('2027-01-09' => array(array('00:00', '00:30'))))), 'special hours of the next day bound it');

	$zone = new DateTimeZone('Europe/Istanbul');
	$taken = array(array((new DateTime('2027-01-09 00:00:00', $zone))->getTimestamp(), (new DateTime('2027-01-09 01:30:00', $zone))->getTimestamp()));
	pg_assert_same($until_midnight, three_branches_test_starts('2027-01-08', array('hours' => $hours), $taken), 'a booking after midnight');
}
