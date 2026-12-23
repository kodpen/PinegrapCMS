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
	pg_assert_same(1, preg_match('/add_order_item\([^;]*calendar_event_id[^;]*recurrence_number/', $source), 'each line keeps its event date');
	pg_assert_contains('order_items.calendar_event_id', order_reorder_test_source('includes/fn/order_reorder.php'), 'the event is read from the old line');
}

// A line whose product is gone, switched off or sold out does not come back;
// one on back order does.
function test_order_reorder_line_sold()
{
	$line = array('product_id' => '5', 'enabled' => '1', 'inventory' => '1', 'inventory_quantity' => '3', 'backorder' => '0');

	pg_assert_same(true, pg_order_reorder_line_sold($line), 'in stock');
	pg_assert_same(false, pg_order_reorder_line_sold(array('product_id' => null) + $line), 'product gone');
	pg_assert_same(false, pg_order_reorder_line_sold(array('enabled' => '0') + $line), 'switched off');
	pg_assert_same(false, pg_order_reorder_line_sold(array('inventory_quantity' => '0') + $line), 'sold out');
	pg_assert_same(true, pg_order_reorder_line_sold(array('inventory_quantity' => '0', 'backorder' => '1') + $line), 'back order');
	pg_assert_same(true, pg_order_reorder_line_sold(array('inventory_quantity' => '0', 'inventory' => '0') + $line), 'stock not kept');
}

function test_order_reorder_left_message()
{
	pg_assert_same('', pg_order_reorder_left_message(array()), 'nothing left out');

	$text = pg_order_reorder_left_message(array(
		array('short_description' => 'Green Chair', 'product_name' => '20G'),
		array('short_description' => null, 'product_name' => 'OLD-1'),
		array('short_description' => 'Green Chair', 'product_name' => '20G'),
	));

	pg_assert_contains('Green Chair, OLD-1', $text, 'each product once, a gone one by its name');
}

// Variants of one set can share a name: the one left out is told apart by its
// code, the others of that name are in the cart.
function test_order_reorder_left_message_tells_variants_apart()
{
	$text = pg_order_reorder_left_message(array(
		array('short_description' => 'Cotton Tee', 'product_name' => 'TEE-RED-S', 'same_name' => '4'),
		array('short_description' => 'Cotton Tee', 'product_name' => 'TEE-RED-M', 'same_name' => '4'),
		array('short_description' => 'Mug', 'product_name' => 'MUG', 'same_name' => '1'),
	));

	pg_assert_contains('Cotton Tee (TEE-RED-S), Cotton Tee (TEE-RED-M), Mug', $text);
	pg_assert_false(strpos($text, 'Mug (') !== false, 'a name of its own needs no code');
	pg_assert_contains('AS same_name', order_reorder_test_source('includes/fn/order_reorder.php'), 'the lines are read with it');
}

// Before, an order none of whose products could be bought opened an empty
// order over the cart the shopper had, under "it appears below".
function test_order_reorder_nothing_to_order_keeps_the_cart()
{
	$source = order_reorder_test_source('order_history_reorder.php');
	$refusal = strpos($source, 'if (!$lines) {');

	pg_assert_true($refusal !== false, 'an empty reorder is refused');
	pg_assert_true($refusal < strpos($source, 'INSERT INTO orders'), 'before the new order is written');
	pg_assert_contains("\$_SESSION['ecommerce']['order_id'] = \$previous_order_id;", $source, 'and the cart rules leaving nothing give the cart back');
}

// Two presses of Reorder make one cart; a later one, one of another order or
// one after another cart was opened makes its own.
function test_order_reorder_repeated()
{
	$last = array('from' => 12, 'cart' => 40, 'at' => 1000);

	pg_assert_same(true, pg_order_reorder_repeated($last, 12, '40', 1001), 'second press');
	pg_assert_same(false, pg_order_reorder_repeated($last, 12, 40, 1060), 'a minute later');
	pg_assert_same(false, pg_order_reorder_repeated($last, 13, 40, 1001), 'another order');
	pg_assert_same(false, pg_order_reorder_repeated($last, 12, 41, 1001), 'another cart');
	pg_assert_same(false, pg_order_reorder_repeated(null, 12, 40, 1001), 'first press');
	pg_assert_contains('pg_order_reorder_repeated(', order_reorder_test_source('order_history_reorder.php'), 'the endpoint asks it');
}
