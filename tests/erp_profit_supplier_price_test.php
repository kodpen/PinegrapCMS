<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that Profit and loss (erp_profit_report(), includes/erp/profit.php)
 * costs goods without a stock move and without an average at the buy price a
 * supplier feed gives today, as the order's Profit card does, and counts those
 * lines apart. The shop is run by tests/helpers/erp_gift_card_profit_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');

/**
 * A shop in lira whose dollar is 0.5 to the lira, so USD 41.00 is 82.00. Every
 * line sells at 200.00, in March on the invoice of its own product.
 *
 * Products: 1 has a move, 2 an average and a feed price, 3 a feed price alone,
 * 4 neither, 5 a price in a currency without a rate, 6 a dismissed item, 7 a
 * price of 0, 8 a set that kept what it held, 9 a set that kept nothing, 10 a
 * service with a feed price. Both sets hold product 3 and have a price too.
 *
 * @param array $changes  tables to replace
 * @param int   $copies   the documents so many times over
 * @return array|null  null where the run is not possible
 */
function erp_profit_supplier_price_test_run($changes = array(), $copies = 1)
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$shop = array(
		'base' => 'TRY',
		'marked' => true,
		'copies' => $copies,
		'periods' => array('march' => array('2026-03-01', '2026-03-31'), 'with_orders' => array('2026-03-01', '2026-03-31', true)),
		'products' => array(),
		'product_bundle_items' => array(array('bundle_id' => 8, 'product_id' => 3), array('bundle_id' => 9, 'product_id' => 3)),
		'currencies' => array(array('code' => 'USD', 'exchange_rate' => 0.5), array('code' => 'SEK', 'exchange_rate' => 0)),
		'supplier_feed_items' => array(),
		'erp_product_costs' => array(array('product_id' => 2, 'avg_cost' => 5000)),
		'erp_accounts' => array(array('id' => 1, 'title' => 'Ada')),
		'erp_invoices' => array(), 'erp_invoice_items' => array(),
		'erp_stock_moves' => array(array('id' => 1, 'line_id' => 11, 'product_id' => 1, 'kind' => 'sale', 'cost_total' => 3000, 'unit_cost' => 3000)),
		'erp_invoice_item_components' => array(array('id' => 1, 'line_id' => 81, 'product_id' => 3, 'quantity' => 1)),
		'orders' => array(), 'order_items' => array(),
	);

	foreach (range(1, 10) as $id) {
		$shop['products'][] = array('id' => $id, 'name' => 'P' . $id, 'bundle' => in_array($id, array(8, 9), true) ? 1 : 0)
			+ (($id === 10) ? array('shippable' => 0, 'inventory' => 0) : array());
		$shop['erp_invoices'][] = array('id' => $id, 'issue_date' => '2026-03-05', 'account_id' => 1, 'currency' => 'TRY', 'grand_total' => 20000, 'grand_total_base' => 20000);
		$shop['erp_invoice_items'][] = array('id' => $id * 10 + 1, 'invoice_id' => $id, 'product_id' => $id, 'line_total' => 20000);
	}

	foreach (array(1, 2, 3, 5, 6, 7, 8, 9, 10) as $id) {
		$shop['supplier_feed_items'][] = array('id' => $id, 'product_id' => $id, 'buy_price' => ($id === 7) ? 0 : 4100,
			'currency' => ($id === 5) ? 'SEK' : 'USD', 'dismissed' => ($id === 6) ? 1 : 0, 'changed_at' => 100);
	}

	// A newer item of the third product that it does not follow.
	$shop['supplier_feed_items'][] = array('id' => 30, 'product_id' => 3, 'buy_price' => 9900, 'currency' => 'USD', 'active' => 0, 'changed_at' => 900);

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_gift_card_profit_run.php') . ' '
		. escapeshellarg((string) json_encode($changes + $shop)) . ' 2>&1', $lines);
	$runs = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($runs), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 400));

	return is_array($runs) ? $runs : null;
}

// Product id => cost, estimated lines, lines at the feed's price, lines without a cost.
function erp_profit_supplier_price_test_products($report)
{
	$products = array();

	foreach ($report['products'] as $product) {
		$products[(int) $product['product_id']] = array((int) $product['cost'], (int) $product['estimated'], (int) $product['supplier'], (int) $product['uncosted']);
	}

	ksort($products);

	return $products;
}

function test_erp_profit_takes_the_feed_price_after_the_move_and_the_average()
{
	$runs = erp_profit_supplier_price_test_run();

	if ($runs === null) {
		return;
	}

	$report = $runs['march']['report'];
	$none = array(0, 0, 0, 1);

	pg_assert_same(array(
		1 => array(3000, 0, 0, 0),
		2 => array(5000, 1, 0, 0),
		3 => array(8200, 1, 1, 0),
		4 => $none,
		5 => $none,
		6 => $none,
		7 => $none,
		8 => $none,
		9 => $none,
		10 => array(8200, 1, 1, 0),
	), erp_profit_supplier_price_test_products($report));

	pg_assert_same(array(3, 2, 6, 0), array($report['estimated_lines'], $report['supplier_cost_lines'], $report['uncosted_lines'], $report['zero_cost_lines']));
	pg_assert_same(array(24400, 21400), array($report['totals']['cogs'], $report['totals']['cogs_estimated']));
	pg_assert_same(array(3, 2, 6), array($runs['march']['api']['estimated_lines'], $runs['march']['api']['supplier_cost_lines'], $runs['march']['api']['uncosted_lines']), 'the API');
}

// An average that comes later wins by itself: the report stores nothing.
function test_erp_profit_average_wins_over_the_feed_price_once_it_exists()
{
	$runs = erp_profit_supplier_price_test_run(array('erp_product_costs' => array(array('product_id' => 2, 'avg_cost' => 5000), array('product_id' => 3, 'avg_cost' => 7000))));

	if ($runs === null) {
		return;
	}

	$products = erp_profit_supplier_price_test_products($runs['march']['report']);
	pg_assert_same(array(7000, 1, 0, 0), $products[3]);
	pg_assert_same(array(7000, 1, 0, 0), $products[8], 'the set that holds it has a cost now');
	pg_assert_same(1, $runs['march']['report']['supplier_cost_lines'], 'the service alone');
}

function test_erp_profit_sale_and_its_return_at_the_feed_price_cancel_out()
{
	$line = array('product_id' => 3, 'quantity' => 2, 'line_total' => 40000);
	$document = array('issue_date' => '2026-03-05', 'account_id' => 1, 'currency' => 'TRY', 'grand_total' => 40000, 'grand_total_base' => 40000);
	$runs = erp_profit_supplier_price_test_run(array(
		'erp_invoices' => array(array('id' => 1) + $document, array('id' => 2, 'doc_type' => 'return', 'parent_invoice_id' => 1) + $document),
		'erp_invoice_items' => array(array('id' => 11, 'invoice_id' => 1) + $line, array('id' => 21, 'invoice_id' => 2, 'parent_line_id' => 11, 'product_id' => 0) + $line),
		'erp_stock_moves' => array(), 'erp_invoice_item_components' => array(),
	));

	if ($runs === null) {
		return;
	}

	$totals = $runs['march']['report']['totals'];
	pg_assert_same(array(0, 0, 0), array($totals['cogs'], $totals['cogs_estimated'], $totals['gross']));
	pg_assert_same(array(2, 2, 0), array($runs['march']['report']['estimated_lines'], $runs['march']['report']['supplier_cost_lines'], $runs['march']['report']['uncosted_lines']));
}

// The same order on its Profit card and in the report: one cost.
function test_erp_profit_and_the_order_cost_a_feed_line_the_same()
{
	$runs = erp_profit_supplier_price_test_run(array(
		'erp_invoices' => array(), 'erp_invoice_items' => array(), 'erp_stock_moves' => array(), 'erp_invoice_item_components' => array(),
		'orders' => array(array('id' => 1, 'order_number' => 101, 'order_date' => strtotime('2026-03-05 12:00:00 UTC'), 'subtotal' => 60000, 'total' => 60000)),
		'order_items' => array(array('id' => 1, 'order_id' => 1, 'product_id' => 3, 'quantity' => 3, 'price' => 20000)),
	));

	if ($runs === null) {
		return;
	}

	$report = $runs['with_orders']['report'];
	pg_assert_same(array(24600, 1, 1, 0), array($report['totals']['cogs'], $report['estimated_lines'], $report['supplier_cost_lines'], $report['uncosted_lines']));
	pg_assert_same(24600, (int) $runs['order_costs'][0]['cost_product']);
	pg_assert_same('estimate', $runs['order_costs'][0]['state']);
}

function test_erp_profit_reads_the_feed_once_for_all_lines()
{
	$order = array('id' => 1, 'order_number' => 101, 'order_date' => strtotime('2026-03-05 12:00:00 UTC'), 'subtotal' => 20000, 'total' => 20000);
	$runs = erp_profit_supplier_price_test_run(array('orders' => array($order),
		'order_items' => array(array('id' => 1, 'order_id' => 1, 'product_id' => 3, 'price' => 20000), array('id' => 2, 'order_id' => 1, 'product_id' => 5, 'price' => 0))), 40);

	if ($runs === null) {
		return;
	}

	pg_assert_same(81, $runs['with_orders']['report']['supplier_cost_lines'], 'two lines in each of the forty copies, and the order\'s');
	pg_assert_same(array(1, 1), array($runs['march']['feed_reads'], $runs['with_orders']['feed_reads']));
}

function test_erp_profit_says_how_many_lines_are_at_a_supplier_price()
{
	pg_assert_false(strpos(erp_profit_month_note(50.0, 2), 'supplier') !== false);
	$note = erp_profit_month_note(50.0, 2, 7);
	pg_assert_contains(erp_profit_month_note(50.0, 2) . '; ', $note, 'what was said stays');
	pg_assert_contains(lang(array('string' => '{var:1} line(s) costed at a supplier\'s list price', 'vars' => 7)), $note);

	$report = array('from' => '2026-03-01', 'to' => '2026-03-31', 'totals' => array('cogs_estimated' => 900) + erp_profit_finish(erp_profit_blank()), 'orders' => array(),
		'goods_lost' => array('returns' => array('rows' => 0), 'not_back' => array('rows' => 0), 'counts' => array('rows' => 0), 'picks' => array('rows' => 0)),
		'goods_sent_again' => array('orders' => array()), 'expenses' => array(), 'exchange_rows' => 0, 'rounding_rows' => 0);
	$words = function ($lines) use ($report) {
		return implode('|', array_column(erp_profit_summary_rows(array('supplier_cost_lines' => $lines) + $report, 0), 0));
	};
	$label = lang('Of the cost of goods, estimated at today\'s average cost or a supplier\'s list price');
	pg_assert_contains($label, $words(1));
	pg_assert_false(strpos($words(0), $label) !== false);
}
