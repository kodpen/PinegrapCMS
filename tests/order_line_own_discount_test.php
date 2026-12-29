<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a marketplace order's line keeping the discount the marketplace
 * gave it (includes/fn/order_discount_donation.php): which held amounts are
 * taken, what each reader makes of them, and that an order without them is
 * divided to the cent as it always was.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Three books at 20.00 with 10.00 off, a chair at 90.00 without a discount.
function order_line_own_discount_held()
{
	return array(
		array('price' => 2000, 'quantity' => 3, 'tax' => 0, 'discount' => 333, 'discount_total' => 1000, 'order_item_id' => 21),
		array('price' => 9000, 'quantity' => 1, 'tax' => 0, 'discount' => 0, 'order_item_id' => 22),
	);
}

function order_line_own_discount_rows($tax = array(0, 0))
{
	return array(
		21 => array('id' => 21, 'price' => 2000, 'quantity' => 3, 'tax_total' => $tax[0], 'tax_rate' => $tax[0] ? '20.000' : '0.000', 'donation' => false),
		22 => array('id' => 22, 'price' => 9000, 'quantity' => 1, 'tax_total' => $tax[1], 'tax_rate' => $tax[1] ? '10.000' : '0.000', 'donation' => false),
	);
}

function test_order_line_own_discount_reads_the_held_lines()
{
	$held = order_line_own_discount_held();
	$known = array(21 => array('amount' => 6000, 'discount' => 1000), 22 => array('amount' => 9000, 'discount' => 0));

	pg_assert_same($known, pg_order_line_discounts_held(array($held), 1000), 'each line with its own');
	pg_assert_same($known, pg_order_line_discounts_held(array(array($held[0]), array($held[1])), 1000), 'two packages of one order');
	pg_assert_same(array(), pg_order_line_discounts_held(array($held), 1200), 'the order holds another discount');
	pg_assert_same(array(), pg_order_line_discounts_held(array($held, null), 1200), 'a package that cannot be read');

	$unit = $held;
	unset($unit[0]['discount_total']);
	pg_assert_same(999, pg_order_line_discounts_held(array($unit), 999)[21]['discount'], 'a unit discount times the quantity');

	$unnamed = $held;
	unset($unnamed[1]['order_item_id']);
	pg_assert_same(array(), pg_order_line_discounts_held(array($unnamed), 1000), 'a line that does not name its row');

	$gone = array_merge($held, array(array('price' => 500, 'quantity' => 0, 'dropped' => 2, 'discount' => 0, 'discount_total' => 0, 'order_item_id' => 23)));
	pg_assert_same($known, pg_order_line_discounts_held(array($gone), 1000), 'a line cancelled whole has no row');
}

function test_order_line_own_discount_fits_every_line_or_none()
{
	$held = pg_order_line_discounts_held(array(order_line_own_discount_held()), 1000);
	$lines = array(21 => array('amount' => 6000, 'donation' => false), 22 => array('amount' => 9000, 'donation' => true));
	$own = pg_order_discount_own_lines($lines, $held);

	pg_assert_same(array(1000, 0), array_column($own, 'own_discount'), 'both lines');
	pg_assert_same(array(21 => 1000, 22 => 0), pg_order_discount_shares(1000, $own), 'nothing off the chair');
	pg_assert_same(array(21 => 400, 22 => 600), pg_order_discount_shares(1000, array(21 => array('amount' => 6000), 22 => array('amount' => 9000))), 'without them by value');

	$listed = array(array('order_item_id' => 21) + $lines[21], array('order_item_id' => 22) + $lines[22]);
	pg_assert_same(array(1000, 0), array_column(pg_order_discount_own_lines($listed, $held), 'own_discount'), 'a list naming its rows');

	$edited = $lines;
	$edited[21]['amount'] = 4000;
	pg_assert_same($edited, pg_order_discount_own_lines($edited, $held), 'a quantity changed by hand');

	$added = $lines + array(30 => array('amount' => 100, 'donation' => false));
	pg_assert_same($added, pg_order_discount_own_lines($added, $held), 'a line added by hand');

	$held[21]['discount'] = 6001;
	pg_assert_same($lines, pg_order_discount_own_lines($lines, $held), 'more than the line comes to');
	pg_assert_same($lines, pg_order_discount_own_lines($lines, array()), 'no held lines');
}

function test_order_line_own_discount_in_a_return()
{
	$rows = order_line_own_discount_rows();
	$own = pg_order_discount_own_lines($rows, pg_order_line_discounts_held(array(order_line_own_discount_held()), 1000));

	pg_assert_same(1867, pg_return_refund_estimate($rows, array(21 => 1), 1000, 1, 0), 'divided by value');
	pg_assert_same(1667, pg_return_refund_estimate($own, array(21 => 1), 1000, 1, 0), 'a book of three paid at 50.00');
	pg_assert_same(9000, pg_return_refund_estimate($own, array(22 => 1), 1000, 1, 0), 'the chair was paid whole');
	pg_assert_same(14000, pg_return_refund_estimate($own, array(21 => 3, 22 => 1), 1000, 1, 0), 'all of it');

	$back = 0;
	foreach (array(0, 1, 2) as $earlier) {
		$back += pg_return_refund_estimate($own, array(21 => 1), 1000, 1, 0, array(21 => $earlier));
	}
	pg_assert_same(5000, $back, 'one by one they come to what was paid');

	pg_assert_same(1700, pg_return_refund_estimate($own, array(21 => 1), 1000, 100, 0), 'whole units of a currency without decimals');

	// The line's tax is the one its discount left: 20% of 50.00.
	$taxed = pg_order_discount_own_lines(order_line_own_discount_rows(array(1000, 900)), pg_order_line_discounts_held(array(order_line_own_discount_held()), 1000));
	pg_assert_same(6000, pg_return_refund_estimate($taxed, array(21 => 3), 1000, 1, 1900), 'the tax is not lowered twice');
	pg_assert_same(9900, pg_return_refund_estimate($taxed, array(22 => 1), 1000, 1, 1900), 'the other line');
}

function test_order_line_own_discount_in_the_tax_and_the_invoice()
{
	$held = pg_order_line_discounts_held(array(order_line_own_discount_held()), 1000);
	$lines = array(
		21 => array('amount' => 6000, 'rate' => '20.000', 'tax' => 1000, 'donation' => false),
		22 => array('amount' => 9000, 'rate' => '10.000', 'tax' => 900, 'donation' => false),
	);
	$own = pg_order_discount_own_lines($lines, $held);

	pg_assert_same(1900, pg_order_charged_tax($own, 1000), 'the tax the marketplace charged');
	pg_assert_same(array(21 => 1000, 22 => 900), pg_order_line_charged_taxes($own, 1000, 1900), 'line by line');

	$unrated = array_map(function ($line) { return array('rate' => null) + $line; }, $own);
	pg_assert_same(1900, pg_order_charged_tax($unrated, 1000), 'without a kept rate');
	pg_assert_same(array(21 => 1000, 22 => 900), pg_order_line_charged_taxes($unrated, 1000, 1900), 'line by line without one');

	$items = array(array('id' => 21, 'price' => 2000), array('id' => 22, 'price' => 9000));
	pg_assert_same(array(21 => 1667, 22 => 9000), array_column(pg_shipment_label_paid_items($items, 1000, array(
		21 => array('quantity' => 3) + $own[21], 22 => array('quantity' => 1) + $own[22])), 'price', 'id'), 'the value on the label');

	require_once PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php';
	$row = array('product_id' => 1, 'product_name' => 'P', 'short_description' => 'P', 'product_selection_type' => 'quantity');
	$order = array('id' => 5, 'discount' => 1000, 'tax' => 1900, 'line_discounts' => $held);
	$rows = array(
		$row + array('id' => 21, 'price' => 2000, 'quantity' => 3, 'tax_total' => 1000, 'tax_rate' => '20.000'),
		$row + array('id' => 22, 'price' => 9000, 'quantity' => 1, 'tax_total' => 900, 'tax_rate' => '10.000'),
	);
	$built = erp_order_lines($order, $rows, false);
	pg_assert_same(array(array(1000, 0), array(1000, 900), 15900), array(array_column($built['lines'], 'discount_amount'),
		array_column($built['lines'], 'tax_total'), $built['totals']['grand_total']), 'the invoice: 50.00 at 20% and 90.00 at 10%');
	pg_assert_same(array(400, 600), array_column(erp_order_lines(array('line_discounts' => array()) + $order, $rows, false)['lines'], 'discount_amount'), 'without them by value');

	pg_assert_same(array(21 => 1000, 22 => 0), pg_order_parasut_line_discounts(1000, pg_order_discount_weights($own)), 'the Paraşüt file');

	// Kept in a currency put in base at 2.0000: the shares follow.
	pg_assert_same(array(21 => 2000, 22 => 0), pg_order_discount_shares(2000, array(21 => array('amount' => 12000) + $own[21], 22 => array('amount' => 18000) + $own[22])), 'in the base currency');
}

// What pg_order_discount_shares() was before lines could hold their own.
function order_line_own_discount_before($discount, $lines, $step)
{
	$shares = array_fill_keys(array_keys($lines), 0);
	$amounts = pg_order_discount_amounts($lines);
	$discount = min((int) $discount, array_sum($amounts));

	return ($discount <= 0) ? $shares : array_replace($shares, pg_tax_spread($discount, $amounts, $step));
}

function test_order_line_own_discount_leaves_other_orders_to_the_cent()
{
	mt_srand(22926);
	$apart = array();

	for ($order = 0; $order < 4000; $order++) {
		$step = mt_rand(0, 4) ? 1 : 100;
		$lines = array();

		for ($line = mt_rand(1, 8); $line > 0; $line--) {
			$lines[$line * 7] = array('amount' => mt_rand(0, 500) * $step * mt_rand(1, 9), 'donation' => !mt_rand(0, 6));
		}

		$discount = (int) (mt_rand(0, 12) * array_sum(array_column($lines, 'amount')) / 10 / $step) * $step;
		$read = pg_order_discount_own_lines($lines, pg_order_line_discounts_held(array(), $discount));

		if (($read !== $lines) || (pg_order_discount_shares($discount, $read, $step) !== order_line_own_discount_before($discount, $lines, $step))
			|| (pg_order_discount_weights($read) !== pg_order_discount_amounts($lines))) {
			$apart[] = $order;
		}
	}

	mt_srand();
	pg_assert_same(array(), $apart, 'the same shares on 4000 orders');
}

// Every place that shares a placed order's discount goes through one of these.
function test_order_line_own_discount_is_asked_by_every_reader()
{
	$root = dirname(__DIR__) . '/pinegrap/';
	$asks = array(
		'includes/erp/order_bridge.php', 'includes/erp/profit.php', 'includes/fn/returns_kept.php', 'includes/fn/return_exchange_order.php',
		'includes/fn/ecommerce.php', 'includes/fn/order_list.php', 'includes/fn/order_export.php', 'includes/fn/tax_parts_order.php',
		'includes/fn/tax_report.php', 'includes/fn/tax_oss_report.php', 'includes/fn/shipment_labels.php', 'edit_orders.php',
	);

	foreach ($asks as $file) {
		pg_assert_true(preg_match('/pg_order_(discount_order_lines|line_discounts)\(/', (string) file_get_contents($root . $file)) === 1, $file);
	}
}
