<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The order history's Reorder (order_history_reorder.php and
 * includes/fn/order_reorder.php): how a placed order's lines come back into
 * a new cart.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function order_reorder_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

// The lines were written with a raw INSERT that named neither the event date
// nor a recipient for a product that needs one now: the shopper paid for a
// ticket without a place, and a product switched to shipped goods was sold
// with no address asked.
function test_order_reorder_lines_go_in_as_an_add_to_cart()
{
	$source = order_reorder_test_source('order_history_reorder.php');

	pg_assert_same(false, strpos($source, 'INSERT INTO order_items') !== false, 'no raw line insert');
	pg_assert_same(false, strpos($source, 'INSERT INTO ship_tos') !== false, 'no raw recipient insert');
	pg_assert_same(1, preg_match('/add_order_item\([^;]*calendar_event_id[^;]*recurrence_number[^;]*\);/', $source), 'each line keeps its event date');
	pg_assert_contains('order_items.calendar_event_id', order_reorder_test_source('includes/fn/order_reorder.php'), 'the event is read from the old line');
}
