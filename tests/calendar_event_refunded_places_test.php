<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the units of an event's order lines that refunds took: the
 * order screen's refunds by lines count as the refunded returns do, once,
 * and every screen that asks who holds a place reads the same figure.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_calendar_event_refunded_places_expression()
{
	$returns = '(SELECT returned)';

	pg_assert_same($returns, pg_calendar_event_returned_case(array(), $returns), 'no order noted lines: its refunded returns');
	pg_assert_same('0', pg_calendar_event_returned_case(array(), '0'), 'a site without returns');
	pg_assert_same(
		'(CASE order_items.id WHEN 12 THEN 2 WHEN 15 THEN 0 ELSE (SELECT returned) END)',
		pg_calendar_event_returned_case(array(12 => 2, 15 => 0), $returns),
		'a line of a noted order carries its own figure, returns in it already, so no unit is added twice');
	pg_assert_same('(CASE order_items.id WHEN 7 THEN 0 ELSE 0 END)', pg_calendar_event_returned_case(array('7 OR 1' => '-3'), '0'), 'whole numbers only, never below 0');
}

// The figures of the noted lines: an order may note one line and return
// another, and a unit that both name counts once.
function test_calendar_event_refunded_places_noted_lines()
{
	$rows = array(
		array('id' => '101', 'order_id' => '9'),
		array('id' => '102', 'order_id' => '9'),
		array('id' => '201', 'order_id' => '10'),
	);
	$asked = array();
	$units = pg_calendar_event_noted_lines($rows, function ($order_id) use (&$asked) {
		$asked[] = $order_id;

		return ($order_id === 9) ? array(101 => 2, 999 => 1) : array(201 => 1);
	});

	pg_assert_same(array(101 => 2, 102 => 0, 201 => 1), $units, 'each reservation line, 0 when no refund took any');
	pg_assert_same(array(9, 10), $asked, 'one read an order');
	pg_assert_same(array(), pg_calendar_event_noted_lines(array(), 'pg_event_tickets_refunded_units'), 'none');

	$counted = pg_event_tickets_units_counted(
		array(array('order_item_id' => 101, 'quantity' => 3)),
		array(101 => array('screen' => 2, 'recorded' => 2)));
	pg_assert_same(array(101 => 2), $counted, 'a return recorded for the units the order screen gave back');
}

function test_calendar_event_refunded_places_read_both_ways()
{
	$noted = pg_test_function_source('pg_calendar_event_noted_units');
	pg_assert_contains('order_refunds.notes LIKE', $noted, 'the refunds by lines');
	pg_assert_contains('order_items.calendar_event_id > 0', $noted, 'reservation lines only');
	pg_assert_contains("'pg_event_tickets_refunded_units'", $noted, 'counted as the tickets and the later cancel count them');

	$returned = pg_test_function_source('pg_calendar_event_returned_sql');
	pg_assert_contains('order_returns.refunded_at > 0', $returned, 'only a refunded return gives a place back');
	pg_assert_contains('pg_calendar_event_noted_units($of)', $returned, 'and the refunds by lines');
}

// One reader: a screen that sums the returns by itself names another number
// as soon as an order is refunded by lines.
function test_calendar_event_refunded_places_one_reader()
{
	foreach (array(
		'pg_calendar_event_places_reserved',
		'pg_calendar_event_places_sold',
		'pg_calendar_event_messages_unreserved_sql',
		'pg_calendar_event_reservation_over',
		'pg_calendar_event_notice_holders',
		'pg_reservation_spots_recount',
	) as $reader) {
		$source = pg_test_function_source($reader);
		pg_assert_contains('pg_calendar_event_returned_sql(', $source, $reader . ' reads the shared figure');
		pg_assert_true(strpos($source, 'order_return_items') === false, $reader . ' sums no returns of its own');
	}
}
