<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order whose pieces come back in several returns: the refunds
 * add up to what its goods cost, on the order's own lines and on the ERP's
 * refund lines, and a return's lines are named in the language of the page.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept.php');

// A cart of lines (quantity, unit price) with a percentage off and one tax
// rate: the lines as pg_return_refund_estimate() takes them, the discount,
// the order's tax and what its goods cost.
function returns_in_parts_cart($cart, $percent, $rate)
{
	$lines = array();
	$subtotal = 0;

	foreach ($cart as $index => $line) {
		$subtotal += $line[0] * $line[1];
	}

	$discount = (int) round($subtotal * $percent / 100);
	$tax = 0;

	foreach ($cart as $index => $line) {
		$tax_total = (int) round($line[0] * $line[1] * $rate / 100);
		$tax += $tax_total;
		$lines[$index + 1] = array('price' => $line[1], 'quantity' => $line[0], 'tax_total' => $tax_total, 'tax_rate' => $rate, 'donation' => false);
	}

	$tax = (int) round($tax * ($subtotal - $discount) / $subtotal);

	return array($lines, $discount, $tax, $subtotal - $discount + $tax);
}

// Three shirts of 29.99 with 10% off and 8.25% tax came to 87.65; one by one
// they gave back 29.21 three times, 87.63, so 2 cents stayed on the order.
function test_returns_in_parts_add_up_to_what_the_goods_cost()
{
	foreach (array(
		array(array(array(3, 2999)), 10, 8.25),
		array(array(array(3, 2999)), 10, 19),
		array(array(array(2, 2999)), 15, 7),
		array(array(array(5, 4990)), 15, 19),
		array(array(array(2, 1995), array(3, 2495), array(1, 995)), 15, 19),
		array(array(array(2, 5000)), 0, 20),
	) as $case) {
		list($lines, $discount, $tax, $total) = returns_in_parts_cart($case[0], $case[1], $case[2]);
		$earlier = array();
		$given = 0;

		foreach ($lines as $id => $line) {
			for ($piece = 0; $piece < $line['quantity']; $piece++) {
				$amount = pg_return_refund_estimate($lines, array($id => 1), $discount, 1, $tax, $earlier);
				$alone = pg_return_refund_estimate($lines, array($id => 1), $discount, 1, $tax);
				pg_assert_true(abs($amount - $alone) <= 3, 'a piece costs what it costs: ' . $amount . ' for ' . $alone);
				$given += $amount;
				$earlier[$id] = ($earlier[$id] ?? 0) + 1;
			}
		}

		pg_assert_same($total, $given, json_encode($case));

		$all = array_map(function ($line) { return $line['quantity']; }, $lines);
		pg_assert_same($total, pg_return_refund_estimate($lines, $all, $discount, 1, $tax), 'all at once: ' . json_encode($case));
		pg_assert_same(0, pg_return_refund_estimate($lines, $all, $discount, 1, $tax, $earlier), 'nothing is left of it');
	}
}

// An order's tax far from its lines' own (one written by hand) is not taken
// for their rounding, and a credit line given back first takes nothing off
// and adds nothing to the goods that follow.
function test_returns_in_parts_keep_to_the_lines()
{
	$lines = array(1 => array('price' => 10000, 'quantity' => 2, 'tax_total' => 4000));

	pg_assert_same(24000, pg_return_refund_estimate($lines, array(1 => 2), 0, 1, 0));
	pg_assert_same(12000, pg_return_refund_estimate($lines, array(1 => 1), 0, 1, 0, array(1 => 1)));
	pg_assert_same(12000, pg_return_refund_estimate($lines, array(1 => 2), 0, 1, 4000, array(1 => 1)), 'no more than is left');

	$credit = array(
		21 => array('price' => 5000, 'quantity' => 2, 'tax_total' => 2000),
		22 => array('price' => -1500, 'quantity' => 2, 'tax_total' => -600),
	);

	pg_assert_same(8400, pg_return_refund_estimate($credit, array(21 => 2), 0, 1, 1400, array(22 => 2)));
}

// The refund screen reads what the earlier returns of the order gave back in
// every currency, not only in one without decimals.
function test_returns_in_parts_plan_reads_the_earlier_returns()
{
	$plan = pg_test_function_source('pg_return_refund_figures');

	pg_assert_contains('$earlier = pg_return_refunded_quantities($order_id, (int) $return_id);', $plan);
	pg_assert_contains("(int) (\$order['tax'] ?? 0), \$earlier, \$order['prices_include_tax'] ?? 0);", $plan);
	pg_assert_contains('erp_order_refund_rest($source, $chosen)', $plan);
}

// The same with the ERP on and no invoice yet: its refund lines of an order.
function test_returns_in_parts_on_the_erp_lines_of_an_order()
{
	$line = array('id' => 100, 'product_id' => 7, 'description' => 'Shirt', 'quantity' => 3, 'unit_code' => 'C62', 'unit_price' => 2999,
		'discount_amount' => 900, 'tax_rate' => 8.25, 'tax_total' => 668, 'line_total' => 8997);
	$given = 0;

	for ($returned = 0; $returned < 3; $returned++) {
		$source = array('source' => 'order', 'invoice_id' => 0, 'lines' => erp_order_refund_order_lines(array($line), array(array('id' => 100)), array(100 => $returned)));
		$refund = erp_order_refund_rest($source, array(100 => 1));
		pg_assert_same('', $refund['error']);
		pg_assert_same(array(100 => 1.0), array_map('floatval', $refund['quantities']));
		$given += $refund['amount'];
	}

	pg_assert_same(8765, $given);

	$over = erp_order_refund_rest($source, array(100 => 2));
	pg_assert_true($over['error'] !== '', 'more than is left');

	// An invoice's lines carry their earlier returns in figures already.
	$source['source'] = 'invoice';
	pg_assert_same(erp_order_refund_amount($source, array(100 => 1)), erp_order_refund_rest($source, array(100 => 1)));
}

// A piece a return paid back counts beside what the order screen refunded by
// lines, so the refund dialog does not offer it a second time.
function test_returns_in_parts_count_on_the_order_screen()
{
	$source = pg_test_function_source('pg_order_refund_lines_own');

	pg_assert_contains('function pg_order_refund_lines_own(array $read, $return_id = 0)', $source);
	pg_assert_contains('pg_return_refunded_quantities($order_id, (int) $return_id, true)', $source);
	pg_assert_same(array(1 => 2.0, 2 => 1, 3 => 4), erp_order_refund_add_quantities(array(1 => 1.0, 2 => 1), array(1 => 1, 3 => 4)));
}

// The product's name stands beside " x 1" on the page, where the page's own
// translation does not find it: it is translated before the two are joined.
function test_returns_in_parts_lines_speak_the_page()
{
	pg_assert_contains("pg_order_line_apart_name(pg_tr_data_text((string) \$shown['name'])", pg_test_function_source('pg_return_present'));
	pg_assert_contains("pg_order_line_apart_name(pg_tr_data_text((string) \$line['name'])", pg_test_function_source('pg_return_customer_view'));
}
