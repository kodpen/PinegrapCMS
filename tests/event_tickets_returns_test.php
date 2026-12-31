<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tickets of a refunded return (includes/fn/event_tickets.php):
 * which tickets of a returned line become void and in what order, only the
 * refund step voids, the void write, the places given back by the returned
 * units, the re-void after a restore, the refund's call, and the units an
 * order screen refund by lines gave back, each counted once beside returns.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function event_tickets_returns_test_ticket($id, $unit, $state, $used_at = 0)
{
	return array('id' => $id, 'unit' => $unit, 'state' => $state, 'used_at' => $used_at);
}

function test_event_tickets_return_pick_by_quantity_highest_unit_first()
{
	$tickets = array(
		event_tickets_returns_test_ticket(11, 1, 'valid'),
		event_tickets_returns_test_ticket(12, 2, 'valid'),
		event_tickets_returns_test_ticket(13, 3, 'valid'),
	);

	pg_assert_same(array(13), pg_event_tickets_return_pick($tickets, 1), 'one returned: the highest unit');
	pg_assert_same(array(13, 12), pg_event_tickets_return_pick($tickets, 2), 'two returned: the two highest units');
	pg_assert_same(array(), pg_event_tickets_return_pick($tickets, 0), 'nothing returned, nothing void');
	pg_assert_same(array(), pg_event_tickets_return_pick(array(), 2), 'no tickets, nothing void');
}

function test_event_tickets_return_pick_unchecked_first()
{
	$tickets = array(
		event_tickets_returns_test_ticket(11, 1, 'valid'),
		event_tickets_returns_test_ticket(12, 2, 'valid'),
		event_tickets_returns_test_ticket(13, 3, 'used', 1700000000),
	);

	pg_assert_same(array(12), pg_event_tickets_return_pick($tickets, 1), 'a checked-in ticket is passed over');
	pg_assert_same(array(12, 11), pg_event_tickets_return_pick($tickets, 2), 'both unchecked ones before it');
	pg_assert_same(array(12, 11, 13), pg_event_tickets_return_pick($tickets, 3), 'the checked-in one only when nothing else is left');

	$all_used = array(
		event_tickets_returns_test_ticket(21, 1, 'used', 1700000000),
		event_tickets_returns_test_ticket(22, 2, 'used', 1700000100),
	);

	pg_assert_same(array(22), pg_event_tickets_return_pick($all_used, 1), 'all checked in: the highest unit');
}

function test_event_tickets_return_pick_skips_void_and_caps()
{
	$tickets = array(
		event_tickets_returns_test_ticket(11, 1, 'valid'),
		event_tickets_returns_test_ticket(12, 2, 'void'),
		event_tickets_returns_test_ticket(13, 3, 'valid'),
	);

	pg_assert_same(array(13), pg_event_tickets_return_pick($tickets, 1), 'a ticket an earlier return voided is not counted');
	pg_assert_same(array(13, 11), pg_event_tickets_return_pick($tickets, 5), 'more returned than tickets: all that are left');
}

function test_event_tickets_return_only_the_refund_voids()
{
	pg_assert_true(pg_event_tickets_return_voids('refunded'), 'the refund voids');

	foreach (array('requested', 'approved', 'shipped', 'received', 'rejected', 'closed', '') as $step) {
		pg_assert_false(pg_event_tickets_return_voids($step), 'the ' . ($step === '' ? 'empty' : $step) . ' step leaves the tickets');
	}

	// A return put back to received (a refused refund) is not a move that
	// gives tickets back: only a cancel's restore does, and it keeps a
	// refunded unit void (pg_event_tickets_returns_reapply()).
	pg_assert_same('void', pg_event_ticket_state_after('return', 'valid', 0), 'a return voids a valid ticket');
	pg_assert_same('void', pg_event_ticket_state_after('return', 'used', 1700000000), 'and a checked-in one');
	pg_assert_same('void', pg_event_ticket_state_after('reopen', 'void', 0), 'a reopened return gives nothing back');
}

function test_event_tickets_lines_refunded_writes()
{
	$GLOBALS['event_tickets_returns_test_sql'] = array();

	$query = function ($sql, array $params) {
		$GLOBALS['event_tickets_returns_test_sql'][] = array('sql' => $sql, 'params' => $params);

		return count($params) - 1;
	};

	$read = function ($order_id, $order_item_id) {
		$lines = array(
			501 => array(
				event_tickets_returns_test_ticket(11, 1, 'used', 1700000000),
				event_tickets_returns_test_ticket(12, 2, 'valid'),
				event_tickets_returns_test_ticket(13, 3, 'valid'),
			),
			502 => array(),
		);

		return ($order_id === 9001) ? ($lines[$order_item_id] ?? array()) : array();
	};

	pg_assert_same(2, pg_event_tickets_lines_refunded(9001, array(501 => 2, 502 => 1, 503 => 0), $query, $read), 'two tickets voided');
	pg_assert_same(1, count($GLOBALS['event_tickets_returns_test_sql']), 'one statement, for the line with tickets');

	$write = $GLOBALS['event_tickets_returns_test_sql'][0];
	pg_assert_contains("SET state = 'void'", $write['sql'], 'tickets become void');
	pg_assert_contains("(state <> 'void')", $write['sql'], 'only those not void already');
	pg_assert_same(array(9001, 13, 12), $write['params'], 'the order and the two unchecked tickets');

	$GLOBALS['event_tickets_returns_test_sql'] = array();
	pg_assert_same(0, pg_event_tickets_lines_refunded(0, array(501 => 1), $query, $read), 'no order, nothing');
	pg_assert_same(array(), $GLOBALS['event_tickets_returns_test_sql'], 'and no statement');
}

function test_event_tickets_return_place_lines()
{
	$lines = array(
		array('order_item_id' => 501, 'calendar_event_id' => 12, 'quantity' => 4, 'reservations' => 1, 'limit_reservations' => 1, 'recurrence' => 0, 'separate_reservations' => 0, 'recurrence_number' => 0),
		array('order_item_id' => 502, 'calendar_event_id' => 13, 'quantity' => 2, 'reservations' => 1, 'limit_reservations' => 1, 'recurrence' => 0, 'separate_reservations' => 0, 'recurrence_number' => 0),
		array('order_item_id' => 503, 'calendar_event_id' => 14, 'quantity' => 2, 'reservations' => 1, 'limit_reservations' => 1, 'recurrence' => 0, 'separate_reservations' => 0, 'recurrence_number' => 0),
	);

	$returned = pg_event_tickets_return_place_lines($lines, array(501 => 1, 502 => 5));

	pg_assert_same(2, count($returned), 'only the returned lines');
	pg_assert_same(1, $returned[0]['quantity'], 'the units returned');
	pg_assert_same(2, $returned[1]['quantity'], 'never more than the line');

	$places = pg_order_event_places($returned, true, true);
	pg_assert_same(array(array(12, 0, 1), array(13, 0, 2)), $places, 'the places given back');
	pg_assert_same(array(), pg_order_event_places($returned, false, true), 'nothing with tickets off');
}

function test_event_tickets_refund_and_restore_call_it()
{
	$returns = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
	$tickets = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/event_tickets.php');

	pg_assert_same(1, substr_count($returns, 'pg_event_tickets_return_refunded($return[\'order_id\'], $returned_quantities, array(\'id\' => (int) $return[\'id\'], \'amount\' => (int) $amount))'), 'the refund voids the returned tickets');
	pg_assert_same(1, substr_count($tickets, '- pg_event_tickets_returns_reapply($order_id)'), 'a restore keeps refunded units void');
}

function test_event_tickets_places_left_after_refunded_returns()
{
	$lines = array(
		array('order_item_id' => 501, 'calendar_event_id' => 12, 'quantity' => 4, 'reservations' => 1, 'limit_reservations' => 1, 'recurrence' => 0, 'separate_reservations' => 0, 'recurrence_number' => 0),
		array('order_item_id' => 502, 'calendar_event_id' => 13, 'quantity' => 2, 'reservations' => 1, 'limit_reservations' => 1, 'recurrence' => 0, 'separate_reservations' => 0, 'recurrence_number' => 0),
	);

	$left = pg_event_tickets_places_left($lines, array(501 => 1, 502 => 3));

	pg_assert_same(3, $left[0]['quantity'], 'a cancel or restore moves only the places the return left');
	pg_assert_same(0, $left[1]['quantity'], 'a line returned whole moves none, never below 0');
	pg_assert_same(array(array(12, 0, 3)), pg_order_event_places($left, true, true), 'so only the remaining places move');
	pg_assert_same($lines, pg_event_tickets_places_left($lines, array()), 'no refunded return, the whole line');

	$ecommerce = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$spots = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/reservation_spots.php');
	pg_assert_contains('pg_order_event_places_ticketed_lines(pg_event_tickets_places_left($lines, $refunded), $units)', $spots, 'the restore takes refunded returns off');
	pg_assert_contains('foreach (pg_order_event_places_restore_takes($order_id, (array) $units) as $take)', $ecommerce, 'from the lines its question reads too');
	pg_assert_contains('$lines = pg_reservation_lines_to_open($asked, pg_event_tickets_refunded_units($order_id));', $ecommerce, 'and so does the cancel');
}

function event_tickets_returns_test_lines()
{
	return array(
		array('order_item_id' => 501, 'quantity' => 3),
		array('order_item_id' => 502, 'quantity' => 1),
	);
}

function test_event_tickets_units_noted_by_a_refund_by_lines_count_once()
{
	$lines = event_tickets_returns_test_lines();
	$noted = pg_credit_points_screen_noted(array('Reward points taken back: 40 lines:501=1,-1=1', 'lines@77:9=1 points-lines:502=1'));

	$counts = array();
	foreach ($noted as $id => $units) {
		$counts[$id]['screen'] = $units;
	}

	pg_assert_same(array(501 => 1, 502 => 1), pg_event_tickets_units_counted($lines, $counts), 'the lines noted, on an order without and with an invoice');

	$counts[501]['recorded'] = 1;
	pg_assert_same(array(501 => 1, 502 => 1), pg_event_tickets_units_counted($lines, $counts), 'a return recorded for the same unit does not count it twice');

	$counts[501]['paid'] = 1;
	$counts[502]['paid'] = 1;
	pg_assert_same(array(501 => 2, 502 => 1), pg_event_tickets_units_counted($lines, $counts), 'a return that gave money is another unit, never past the line');
	pg_assert_same(array(), pg_event_tickets_units_counted($lines, array()), 'an amount without lines counts nothing');
}

function test_event_tickets_refund_opens_each_unit_once()
{
	$lines = event_tickets_returns_test_lines();

	// The refund by lines is noted before its places move: its own units are
	// in the count already.
	$screen = pg_event_tickets_refund_units($lines, array(501 => array('screen' => 1)), array(501 => 1), null);
	pg_assert_same(array(array(501 => 1), array()), $screen, 'the first refund by lines');

	$screen = pg_event_tickets_refund_units($lines, array(501 => array('screen' => 2)), array(501 => 1), null);
	pg_assert_same(array(array(501 => 1), array(501 => 1)), $screen, 'the second frees the next unit');

	$return = pg_event_tickets_refund_units($lines, array(501 => array('screen' => 1)), array(501 => 1), array('id' => 4, 'amount' => 0));
	pg_assert_same(array(array(), array(501 => 1)), $return, 'a return recorded for the unit the order screen refunded frees nothing');

	$return = pg_event_tickets_refund_units($lines, array(501 => array('screen' => 1)), array(501 => 2), array('id' => 4, 'amount' => 1000));
	pg_assert_same(array(array(501 => 2), array(501 => 1)), $return, 'a return that gave money frees its own units');

	$screen = pg_event_tickets_refund_units($lines, array(501 => array('recorded' => 1, 'screen' => 1)), array(501 => 1), null);
	pg_assert_same(array(array(), array(501 => 1)), $screen, 'nor does the order screen after such a return');

	$return = pg_event_tickets_refund_units($lines, array(502 => array('screen' => 1)), array(502 => 1), array('id' => 4, 'amount' => 1000));
	pg_assert_same(array(array(), array(502 => 1)), $return, 'a line already free whole');
}

function test_event_tickets_order_screen_refund_calls_it()
{
	$view = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_refund.php');
	$noted = strpos($view, 'INSERT INTO order_refunds');
	$call = strpos($view, 'pg_event_tickets_return_refunded($order_id, $points_lines)');

	pg_assert_true(($noted !== false) && ($call !== false) && ($call > $noted), 'after the refund is noted');
	pg_assert_true($call < strpos($view, "lang('The full amount was refunded.')"), 'before the cancellation of an order refunded in full, which frees only the rest');

	$units = pg_test_function_source('pg_event_tickets_refunded_units');
	pg_assert_contains('pg_credit_points_lines_counted($order_id)', $units, 'a later cancel reads the noted lines too');
}

function test_event_tickets_return_pick_the_named_ones()
{
	$tickets = array(
		event_tickets_returns_test_ticket(11, 1, 'valid'),
		event_tickets_returns_test_ticket(12, 2, 'used', 1700000000),
		event_tickets_returns_test_ticket(13, 3, 'valid'),
		event_tickets_returns_test_ticket(14, 4, 'valid'),
	);

	pg_assert_same(array(11), pg_event_tickets_return_pick($tickets, 1, array(1)), 'the ticket the return names, not the highest unit');
	pg_assert_same(array(12), pg_event_tickets_return_pick($tickets, 1, array(2)), 'a checked-in one when it is named');
	pg_assert_same(array(11, 14), pg_event_tickets_return_pick($tickets, 2, array(1)), 'what is not named: unchecked first, highest unit first');
	pg_assert_same(array(13, 11), pg_event_tickets_return_pick($tickets, 2, array(), array(4)), 'one another return names comes last');
	pg_assert_same(array(13, 11, 12, 14), pg_event_tickets_return_pick($tickets, 9, array(), array(4)), 'and only when no other is left');
	pg_assert_same(array(14), pg_event_tickets_return_pick($tickets, 1, array(9)), 'a name without a ticket leaves the usual pick');

	$tickets[0]['state'] = 'void';
	pg_assert_same(array(14), pg_event_tickets_return_pick($tickets, 1, array(1)), 'a named one that is void already: the usual pick');
}

function test_event_tickets_named_by_an_orders_returns()
{
	$rows = array(
		array('return_id' => 1, 'status' => 'refunded', 'shipped_at' => 0, 'received_at' => 5, 'refunded_at' => 9, 'order_item_id' => 501, 'pieces' => '4'),
		array('return_id' => 2, 'status' => 'requested', 'shipped_at' => 0, 'received_at' => 0, 'refunded_at' => 0, 'order_item_id' => 501, 'pieces' => '1'),
		array('return_id' => 3, 'status' => 'received', 'shipped_at' => 0, 'received_at' => 7, 'refunded_at' => 0, 'order_item_id' => 501, 'pieces' => '2,3'),
		array('return_id' => 4, 'status' => 'rejected', 'shipped_at' => 0, 'received_at' => 0, 'refunded_at' => 0, 'order_item_id' => 501, 'pieces' => '5'),
		array('return_id' => 5, 'status' => 'received', 'shipped_at' => 0, 'received_at' => 8, 'refunded_at' => 0, 'order_item_id' => 502, 'pieces' => null),
	);

	pg_assert_same(array(501 => array('own' => array(), 'refunded' => array(4), 'open' => array(2, 3, 1))), pg_event_tickets_named_of($rows, 0), 'received goods before the others, a rejected return names nothing');
	pg_assert_same(array(501 => array('own' => array(2, 3), 'refunded' => array(4), 'open' => array(1))), pg_event_tickets_named_of($rows, 3), 'the return being refunded');
}

function test_event_tickets_lines_refunded_take_the_named_ones()
{
	$GLOBALS['event_tickets_returns_test_sql'] = array();

	$query = function ($sql, array $params) {
		$GLOBALS['event_tickets_returns_test_sql'][] = $params;

		return count($params) - 1;
	};
	$read = function () {
		return array(event_tickets_returns_test_ticket(11, 1, 'valid'), event_tickets_returns_test_ticket(12, 2, 'valid'), event_tickets_returns_test_ticket(13, 3, 'valid'));
	};

	pg_event_tickets_lines_refunded(9001, array(501 => 1), $query, $read, array(501 => array(1)));
	pg_event_tickets_lines_refunded(9001, array(501 => 1), $query, $read, array(), array(501 => array(3)));
	pg_assert_same(array(array(9001, 11), array(9001, 12)), $GLOBALS['event_tickets_returns_test_sql'], 'the named one, and never first the one another return names');
}

// The order screen gave one unit back and took the highest ticket; a return
// recorded for that unit then names another: one unit stays one ticket.
function test_event_tickets_return_swaps_the_ticket_the_order_screen_took()
{
	$tickets = array(
		event_tickets_returns_test_ticket(11, 1, 'valid'),
		event_tickets_returns_test_ticket(12, 2, 'used', 1700000000),
		event_tickets_returns_test_ticket(13, 3, 'void'),
	);

	pg_assert_same(array(array(11), array(13)), pg_event_tickets_return_swap($tickets, array(1), array()), 'the named one ends, the unnamed one comes back');
	pg_assert_same(array(array(), array()), pg_event_tickets_return_swap($tickets, array(1), array(3)), 'one a refunded return names stays void');
	pg_assert_same(array(array(), array()), pg_event_tickets_return_swap($tickets, array(3), array()), 'the named one is void already');
	pg_assert_same(array(array(12), array(13)), pg_event_tickets_return_swap($tickets, array(1, 2), array()), 'never more ended than given back');
	pg_assert_same(array(array(), array()), pg_event_tickets_return_swap($tickets, array(), array()), 'nothing named, nothing moves');
}

function test_event_tickets_reapply_order_after_a_restore()
{
	$named = array(501 => array('own' => array(), 'refunded' => array(2), 'open' => array(1)));

	pg_assert_same(array(array(501 => array(2)), array(501 => array(1))), pg_event_tickets_reapply_names($named, array(501 => array('paid' => 1))), 'the refunded return\'s ticket; the open one\'s is kept');
	pg_assert_same(array(array(501 => array(2, 1)), array(501 => array())), pg_event_tickets_reapply_names($named, array(501 => array('paid' => 1, 'screen' => 1))), 'the order screen took the open return\'s ticket');
}
