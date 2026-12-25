<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the orders of a deleted calendar event
 * (includes/fn/calendar_event_orders.php): which orders are named, how many
 * the screen lists, and that every delete reads them before the event goes.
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

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_orders.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_orders.php');
}

// A called-off departure: the staff were told to refund its orders, and no
// screen could say any more which orders they were.
function test_calendar_event_orders_of_the_dates_still_to_come()
{
	$window = function ($day) {
		return array(strtotime($day . ' 08:00:00'), strtotime($day . ' 20:00:00'));
	};
	$side = array('shared' => false, 'windows' => array(0 => $window('2030-03-04'), 1 => $window('2030-03-11')));
	$holders = array(
		array('order_id' => 5, 'recurrence_number' => 0),
		array('order_id' => 7, 'recurrence_number' => 1),
		array('order_id' => 7, 'recurrence_number' => 1),
		array('order_id' => 5, 'recurrence_number' => 1),
		array('order_id' => 9, 'recurrence_number' => 4),
	);

	pg_assert_same(array(5, 7), pg_calendar_event_orders_ahead($holders, $side, strtotime('2030-03-01')), 'each order once, none of a removed date');
	pg_assert_same(array(7, 5), pg_calendar_event_orders_ahead($holders, $side, strtotime('2030-03-05')), 'a date that is over needs nothing');
	pg_assert_same(array(), pg_calendar_event_orders_ahead($holders, $side, strtotime('2030-04-01')));
	pg_assert_same(array(3), pg_calendar_event_orders_ahead(array(array('order_id' => 3, 'recurrence_number' => 0)), array('shared' => true) + $side, strtotime('2030-03-05')), 'a shared place is good for every date');
}

function test_calendar_event_orders_list()
{
	pg_assert_same('#1001, #1004', pg_calendar_event_orders_list(array('1001', '1004'), 30));
	pg_assert_same('#1, #2 …', pg_calendar_event_orders_list(array('1', '2', '3'), 2));
	pg_assert_same('', pg_calendar_event_orders_list(array()));
}

function test_calendar_event_orders_are_read_before_every_delete()
{
	foreach (array('edit_calendar_event.php', 'includes/api/resources/calendars.php', 'includes/workspace/changes.php') as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$read = strpos($source, 'pg_calendar_event_orders_reserved(');
		$deleted = strpos($source, 'DELETE FROM calendar_events WHERE');

		pg_assert_true(($read !== false) && ($read < $deleted), $file . ' reads the orders first');
		pg_assert_true(strpos($source, 'pg_calendar_event_orders_kept(', $deleted) !== false, $file . ' keeps them');
	}
}
