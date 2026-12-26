<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for three counts of the cart (includes/fn/ecommerce.php): a date's
 * places over every line that reserves it, the shipping zone an address is
 * charged by, and a saved line only a pickup place holds.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Two recipients who reserve one date are two lines: each was held alone
// against the places left, so four of three places were sold.
function test_cart_places_are_shared_by_the_lines_of_a_date()
{
	// An event with one product: a piece takes one place.
	$kind = pg_event_ticket_kinds_of(array(), 5)[0];
	$taken = array();
	$pieces = array();
	pg_assert_same(2, pg_event_kind_take($taken, $pieces, '7:1', $kind, 2, 3, null), 'the first recipient');
	pg_assert_same(1, pg_event_kind_take($taken, $pieces, '7:1', $kind, 2, 3, null), 'the second gets what is left');
	pg_assert_same(0, pg_event_kind_take($taken, $pieces, '7:1', $kind, 1, 3, null), 'nothing is left for a third');

	$taken = array();
	pg_assert_same(2, pg_event_kind_take($taken, $pieces, '7:1', $kind, 2, 3, null));
	pg_assert_same(2, pg_event_kind_take($taken, $pieces, '7:2', $kind, 2, 3, null), 'another date has places of its own');
	pg_assert_same(2, pg_event_kind_take($taken, $pieces, '8:1', $kind, 2, 3, null), 'another event too');

	$taken = array();
	pg_assert_same(0, pg_event_kind_take($taken, $pieces, '7:0', $kind, 2, 0, null), 'a full date');
	pg_assert_same(3, pg_event_kind_take($taken, $pieces, '7:0', $kind, 5, '3', null), 'one line over the places is cut as before');
}

function test_cart_places_check_carries_what_was_taken()
{
	$check = pg_test_function_source('check_reservations');
	pg_assert_contains('pg_event_kind_take($taken,', $check);
	pg_assert_contains('pg_stock_notify_event_date($calendar_event,', $check, 'a series that shares its places is counted as one date');
	pg_assert_contains('ORDER BY order_items.id', $check, 'the line added first keeps its places');
}

// The zone charged followed the order of the first product's rows.
function test_cart_zones_keep_the_order_of_the_address()
{
	pg_assert_same(array(3, 9), pg_shipping_zones_shared(array(3, 9), array(array('9', '3'), array('3', '9'))));
	pg_assert_same(array(3, 9), pg_shipping_zones_shared(array(3, 9), array(array('3', '9', '4'))), 'whatever order the products name them in');
	pg_assert_same(array(9), pg_shipping_zones_shared(array(3, 9), array(array('9', '3'), array('9'))), 'a zone every product allows');
	pg_assert_same(array(), pg_shipping_zones_shared(array(3, 9), array(array('3'), array())), 'a product with no zone goes nowhere');
	pg_assert_same(array(), pg_shipping_zones_shared(array(3, 9), array()), 'no product');
	pg_assert_contains('pg_shipping_zones_shared(get_valid_zones_for_destination($country_code, $state_code)', pg_test_function_source('get_valid_zones'));
}

// A saved line is counted with the cart, at the place the cart check will
// count at once it is back.
function test_cart_restore_counts_the_saved_line_with_the_cart()
{
	$cart = array(5 => array('quantity' => 1, 'total' => 4));
	$line = array(5 => array('quantity' => 2, 'total' => 4), 6 => array('quantity' => 1, 'total' => 3));

	pg_assert_same(
		array(5 => array('quantity' => 3, 'total' => 4), 6 => array('quantity' => 1, 'total' => 3)),
		pg_cart_restore_needs($cart, $line)
	);
	pg_assert_same($line, pg_cart_restore_needs(array(), $line), 'an empty cart');

	$source = pg_test_function_source('pg_cart_restore_unavailable');
	pg_assert_contains('pg_cart_restore_location(', $source);
	pg_assert_contains('pg_stock_pickup_cart_location($order_id, $covers)', pg_test_function_source('pg_cart_restore_location'));
	pg_assert_contains('pg_stock_pickup_covers(', pg_test_function_source('pg_cart_restore_covers'));
}
