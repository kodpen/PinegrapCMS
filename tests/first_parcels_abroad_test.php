<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of a shop's first orders abroad: what a carrier label declares to
 * customs for goods sold with an order discount.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The customs value is what the buyer paid: an order discount is taken off
// the lines by their amounts, over every line of the order, so a parcel to
// one of two recipients carries its own part only.
function test_first_parcels_abroad_label_value_is_what_was_paid()
{
	$lines = array(
		11 => array('amount' => 6000, 'quantity' => 2, 'donation' => false),
		12 => array('amount' => 4000, 'quantity' => 1, 'donation' => false),
		13 => array('amount' => 5000, 'quantity' => 1, 'donation' => true),
	);
	$items = array(array('id' => '11', 'price' => '3000', 'quantity' => '1', 'product_name' => 'Mug'), array('id' => '12', 'price' => '4000', 'quantity' => '1'));

	$paid = pg_shipment_label_paid_items($items, 2000, $lines);
	pg_assert_same(2400, $paid[0]['price'], 'a fifth off each unit, one of two units in the parcel');
	pg_assert_same('Mug', $paid[0]['product_name'], 'the rest of the line stays');
	pg_assert_same(3200, $paid[1]['price'], 'a fifth off');

	pg_assert_same($items, pg_shipment_label_paid_items($items, 0, $lines), 'no discount: nothing changes');
	pg_assert_same($items, pg_shipment_label_paid_items($items, 10000, $lines), 'nothing was paid: goods still have a value, the price is declared');
}

// The label's lines and its total are read from the discounted prices, on an
// outbound label and on a return label alike.
function test_first_parcels_abroad_both_labels_take_the_discount_off()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/shipment_labels.php');

	foreach (array('pg_shipment_label_create_locked', 'pg_shipment_label_return_open') as $name) {
		$start = strpos($source, 'function ' . $name . '(');
		pg_assert_true($start !== false, $name . ' exists');
		$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
		pg_assert_true(strpos($body, 'pg_shipment_label_items_as_paid(') !== false, $name . ' declares what was paid');
	}
}
