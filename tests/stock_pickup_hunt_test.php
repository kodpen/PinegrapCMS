<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults the bug hunt of pickup at a location fixed
 * (includes/fn/stock_pickup.php and the place its callers print).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Units other checkouts hold at the location are not free for this cart:
// the cart check takes them off (check_inventory()), so the offer must too,
// or a pickup is offered whose lines the submit then cuts.
function test_stock_pickup_hunt_covers_counts_holds()
{
	$needs = array(10 => array('quantity' => 2, 'total' => 9));
	$rows = array(10 => array(7 => 5, 3 => 2));

	pg_assert_true(pg_stock_pickup_covers($needs, $rows, 3, 7), 'nothing held: the shop holds exactly two');
	pg_assert_true(pg_stock_pickup_covers($needs, $rows, 3, 7, array()), 'an empty hold list changes nothing');
	pg_assert_true(!pg_stock_pickup_covers($needs, $rows, 3, 7, array(10 => 1)), 'one of the two held by another cart: not covered');
	pg_assert_true(pg_stock_pickup_covers($needs, $rows, 7, 7, array(10 => 3)), 'five less three held still covers two');
	pg_assert_true(pg_stock_pickup_covers($needs, $rows, 3, 7, array(11 => 4)), 'a hold of another product does not count');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/stock_pickup.php');
	pg_assert_true(strpos($source, 'pg_stock_hold_held_for(array_keys($needs), $location_id, $order_id)') !== false, 'the filter reads the holds at each location for the cart');
}
