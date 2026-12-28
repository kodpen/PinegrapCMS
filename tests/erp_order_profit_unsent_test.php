<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order's profit when a line was given back before it was sent
 * (includes/erp/order_profit.php): the goods never left, so their cost comes
 * off with the money.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profitability.php');

// A table (11) and two parasols (12); the parasols' supplier has run out.
function erp_profit_unsent_input($changes = array())
{
	return $changes + array(
		'order' => array('id' => 1, 'status' => 'complete', 'total' => 90000, 'refunded_amount' => 40000, 'unsent' => array(12 => 2)),
		'items' => array(
			array('id' => 11, 'product_id' => 1, 'quantity' => 1, 'price' => 50000, 'tax_total' => 0),
			array('id' => 12, 'product_id' => 2, 'quantity' => 2, 'price' => 20000, 'tax_total' => 0),
		),
		'averages' => array(1 => 30000, 2 => 10000),
	);
}

function erp_profit_unsent_rows($costs)
{
	return array_column($costs, 'amount', 'ref');
}

function test_erp_order_profit_unsent_takes_the_cost_off()
{
	$result = erp_order_profit_compute(erp_profit_unsent_input());
	pg_assert_same(array('item:11' => 30000, 'item:12' => 20000, 'unsent:12' => -20000), erp_profit_unsent_rows($result['costs']));
	pg_assert_same(30000, $result['profit']['cost_product'], 'the table alone');
	pg_assert_same(20000, $result['profit']['net']);

	// One of the two; the line's kept row stays whole at every pass.
	$input = erp_profit_unsent_input(array('kept' => array('item:12' => 20000, 'unsent:12' => -20000), 'kept_sources' => array('item:12' => 'supplier')));
	$input['order']['unsent'] = array(12 => 1);
	$result = erp_order_profit_compute($input);
	pg_assert_same(array('item:11' => 30000, 'item:12' => 20000, 'unsent:12' => -10000), erp_profit_unsent_rows($result['costs']));
}

function test_erp_order_profit_unsent_line_needs_no_cost()
{
	$input = erp_profit_unsent_input(array('averages' => array(1 => 30000)));
	pg_assert_same('final', erp_order_profit_compute($input)['profit']['state'], 'nothing is missing for goods that never left');

	$input['order']['unsent'] = array(12 => 1);
	pg_assert_same('incomplete', erp_order_profit_compute($input)['profit']['state'], 'the other parasol has no cost');
}

function test_erp_order_profit_unsent_on_an_invoiced_order()
{
	$input = erp_profit_unsent_input(array('invoice_moves' => array(
		array('product_id' => 1, 'quantity' => 1, 'cost_total' => 31000),
		array('product_id' => 2, 'quantity' => 2, 'cost_total' => 18000),
	)));
	$input['order']['erp_invoice_id'] = 77;
	$result = erp_order_profit_compute($input);
	pg_assert_same(array('invoice:77' => 49000, 'unsent:12' => -18000), erp_profit_unsent_rows($result['costs']));
	pg_assert_same(31000, $result['profit']['cost_product']);

	// A set of a table and two parasols: its parts are what the moves hold.
	$input['items'] = array(array('id' => 13, 'product_id' => 9, 'quantity' => 1, 'price' => 90000, 'tax_total' => 0));
	$input['components'] = array(13 => array(array('product_id' => 1, 'quantity' => 1, 'unit_cost' => 0), array('product_id' => 2, 'quantity' => 2, 'unit_cost' => 0)));
	$input['order']['unsent'] = array(13 => 1);
	pg_assert_same(0, erp_order_profit_compute($input)['profit']['cost_product']);
}

function test_erp_order_profit_unsent_is_part_of_the_basis()
{
	$order = array('status' => 'complete', 'total' => '90000', 'refunded_amount' => '40000');
	$before = erp_order_profit_basis($order);

	pg_assert_same($before, erp_order_profit_basis($order + array('unsent' => array())), 'an order without one is not worked out again');
	pg_assert_true($before !== erp_order_profit_basis($order + array('unsent' => array(12 => 2))), 'one computed before is');
	pg_assert_true(erp_order_profit_basis($order + array('unsent' => array(12 => 1))) !== erp_order_profit_basis($order + array('unsent' => array(12 => 2))));
}

function test_erp_order_profit_unsent_is_read_for_refunded_orders_alone()
{
	$asked = null;
	$orders = erp_order_profit_with_unsent(array(array('id' => '1', 'refunded_amount' => '0'), array('id' => '2', 'refunded_amount' => '500')), function ($ids) use (&$asked) {
		$asked = $ids;

		return array(2 => array(21 => array('ordered' => 3, 'refunded' => 1, 'sent' => 2), 22 => array('ordered' => 1, 'refunded' => 0, 'sent' => 1)));
	});

	pg_assert_same(array(2), $asked);
	pg_assert_same(array(), $orders[0]['unsent']);
	pg_assert_same(array(21 => 1), $orders[1]['unsent']);
	pg_assert_same(2, substr_count(pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php'), 'erp_order_profit_with_unsent(erp_order_profit_with_charge_tax('), 'both reads of the pass');
}

function test_erp_order_profit_unsent_reaches_the_products_report()
{
	$costs = erp_profitability_unsent_costs(array(11 => 30000, 12 => 20000), array(12 => -20000, 14 => -500));
	pg_assert_same(array(11 => 30000, 12 => 0), $costs, 'the line it belongs to, and no other');
}

function test_erp_order_profit_unsent_line_is_no_sale_in_the_products_report()
{
	$lines = array(
		array('id' => 11, 'product_id' => 1, 'quantity' => 1.0, 'weight' => 50000),
		array('id' => 12, 'product_id' => 2, 'quantity' => 2.0, 'weight' => 40000),
	);

	$rows = erp_profitability_split(array('order_id' => 1, 'channel' => 'web', 'state' => 'final', 'revenue' => 50000, 'cost_product' => 30000, 'net' => 20000),
		erp_profitability_sold_lines($lines, array(12 => 2)), array(11 => 30000, 12 => 0));
	pg_assert_same(array(1 => 20000), array_column($rows, 'net', 'product_id'), 'the table earned it all, the parasol was not sold');

	$one = erp_profitability_sold_lines($lines, array(12 => 1));
	pg_assert_same(array(1.0, 1.0), array_column($one, 'quantity'));
	pg_assert_same(array(50000, 20000), array_column($one, 'weight'));

	pg_assert_same($lines, erp_profitability_sold_lines($lines, array()), 'any other order');
	$none = erp_profitability_sold_lines($lines, array(11 => 1, 12 => 2));
	pg_assert_same(array(50000, 40000), array_column($none, 'weight'), 'nothing left: the lines carry the fees');
	pg_assert_same(array(0.0, 0.0), array_column($none, 'quantity'), 'and no unit was sold');

	foreach (array('/includes/erp/profitability.php', '/includes/fn/product_insights.php') as $file) {
		pg_assert_contains("erp_profitability_item_costs(\$orders, \$lines);\n        \$lines = erp_profitability_orders_sold_lines(\$lines);", pg_test_read_source(PG_FUNCTIONS_DIR . $file), $file);
	}
}
