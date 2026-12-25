<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that labour, a service or a digital product without a cost counts with
 * a cost of 0 and no mark (includes/erp/profit_costless.php) in Profit and
 * loss, in an order's own profit and in Profitability, that one with a cost is
 * costed as any other, and that goods without a cost keep their mark. The shops
 * are worked out by helpers/erp_order_profit_cost_later_run.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profitability.php');

// A repair shop: a screen (1) with a cost of 20.00, labour (2), a battery
// without a cost (3), a kit of screen and labour (4), a gift of money (5).
function erp_service_cost_test_runs($items, $steps = array('run'), $shop = array())
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$rows = array();

	foreach ($items as $index => $item) {
		$rows[] = (is_array($item) ? $item : array('product_id' => $item)) + array('id' => 11 + $index, 'order_id' => 1, 'price' => 5000);
	}

	$service = array('shippable' => 0, 'inventory' => 0);
	$shop += array(
		'base' => 'USD',
		'products' => array(array('id' => 1, 'name' => 'screen'), array('id' => 2, 'name' => 'labour') + $service, array('id' => 3, 'name' => 'battery'),
			array('id' => 4, 'name' => 'kit', 'bundle' => 1) + $service, array('id' => 5, 'name' => 'gift', 'selection_type' => 'donation') + $service),
		'product_bundle_items' => array(array('bundle_id' => 4, 'product_id' => 1), array('bundle_id' => 4, 'product_id' => 2)),
		'erp_product_costs' => array(array('product_id' => 1, 'avg_cost' => 2000, 'updated_at' => 1000)),
		'orders' => array(array('id' => 1, 'order_number' => 101, 'order_date' => strtotime('2026-03-05 12:00:00 UTC'), 'total' => 5000 * count($items))),
		'order_items' => $rows,
	);
	$shop['steps'] = $steps;

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_order_profit_cost_later_run.php') . ' '
		. escapeshellarg((string) json_encode($shop)) . ' 2>&1', $lines);
	$runs = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($runs), 'the runs answer: ' . mb_substr(implode(' ', $lines), 0, 400));

	return is_array($runs) ? $runs : null;
}

function erp_service_cost_test_cost($product_id, $cost)
{
	return 'INSERT OR REPLACE INTO erp_product_costs (product_id, avg_cost, last_cost, updated_at) VALUES (' . $product_id . ', ' . $cost . ', 0, NOW)';
}

// The rule: what neither ships nor tracks stock, and a gift of money.
function test_erp_service_without_cost_rule()
{
	$service = array('selection_type' => 'quantity', 'shippable' => '0', 'inventory' => '0', 'bundle' => '0', 'gift_card' => '0');

	pg_assert_same('service', erp_profit_costless_kind($service));
	pg_assert_same('donation', erp_profit_costless_kind(array('selection_type' => 'donation', 'shippable' => '1') + $service));
	pg_assert_same('', erp_profit_costless_kind(array('shippable' => '1') + $service), 'goods that ship');
	pg_assert_same('', erp_profit_costless_kind(array('inventory' => '1') + $service), 'goods sold over the counter from a counted stock');
	pg_assert_same('', erp_profit_costless_kind(array('bundle' => '1') + $service), 'a bundle is asked by its parts');
	pg_assert_same('', erp_profit_costless_kind(array('gift_card' => '1') + $service), 'a gift card has its own rule');
	pg_assert_same('', erp_profit_costless_kind(null), 'a product deleted since tells nothing');
}

// A repair: a screen with a cost and labour without one.
function test_erp_service_without_cost_beside_goods()
{
	$runs = erp_service_cost_test_runs(array(1, 2), array('run', 'run'));

	if ($runs === null) {
		return;
	}

	pg_assert_same(array('cost' => 2000, 'net' => 8000, 'state' => 'final', 'sources' => array('average')), $runs[0]['orders'][1], 'the order');
	pg_assert_same(array(2000, 8000, 0), $runs[0]['report'], 'profit and loss');
	pg_assert_same(1, $runs[0]['zero_cost'], 'the line is named once');
	pg_assert_same(array(2000, 8000), $runs[0]['profitability']);
	pg_assert_same(array(0, 0), array($runs[0]['incomplete'][1], $runs[0]['incomplete'][2]));
	pg_assert_same(array('1|web' => 2000), $runs[0]['break_even'], 'no break-even price for what has no cost');
	pg_assert_same(0, $runs[1]['done'], 'worked out once');
}

// Goods without a cost keep their mark, and the labour beside them has none.
function test_erp_service_without_cost_beside_unknown_goods()
{
	$runs = erp_service_cost_test_runs(array(1, 2, 3));

	if ($runs === null) {
		return;
	}

	pg_assert_same('incomplete', $runs[0]['orders'][1]['state']);
	pg_assert_same(array(2000, 13000, 1), $runs[0]['report']);
	pg_assert_same(1, $runs[0]['zero_cost']);
	pg_assert_same(array(0, 0, 1), array($runs[0]['incomplete'][1], $runs[0]['incomplete'][2], $runs[0]['incomplete'][3]), 'the battery alone');
}

// A donation is not a service: it is not in the note's count. A line typed
// without a product has no cost and no mark, a deleted product keeps its mark.
function test_erp_service_without_cost_count_is_of_services()
{
	$runs = erp_service_cost_test_runs(array(5, 0));

	if ($runs === null) {
		return;
	}

	pg_assert_same(array(0, 0), array($runs[0]['report'][2], $runs[0]['zero_cost']));

	$deleted = erp_service_cost_test_runs(array(99));
	pg_assert_same(array('incomplete', 1, 0), array($deleted[0]['orders'][1]['state'], $deleted[0]['report'][2], $deleted[0]['zero_cost']));
}

// Labour with a cost is costed as any other line, whenever the cost comes.
function test_erp_service_with_a_cost_is_costed()
{
	$runs = erp_service_cost_test_runs(array(1, 2), array('run', erp_service_cost_test_cost(2, 700), 'run', 'run', erp_service_cost_test_cost(2, 900), 'run'));

	if ($runs === null) {
		return;
	}

	pg_assert_same(array('final', 2700), array($runs[1]['orders'][1]['state'], $runs[1]['orders'][1]['cost']), 'the order takes it on the next run');
	pg_assert_same(array(array(2700, 7300, 0), 0), array($runs[1]['report'], $runs[1]['zero_cost']));
	pg_assert_same(0, $runs[2]['done'], 'once');
	pg_assert_same(2700, $runs[3]['orders'][1]['cost'], 'a later cost does not rewrite it');
}

// A kit of a screen and labour: the labour counts 0, the kit is the screen's.
function test_erp_service_without_cost_in_a_bundle()
{
	$parts = array('order_item_components' => array(array('id' => 1, 'order_id' => 1, 'order_item_id' => 11, 'product_id' => 1, 'unit_cost' => 1800),
		array('id' => 2, 'order_id' => 1, 'order_item_id' => 11, 'product_id' => 2, 'unit_cost' => 0)));
	$runs = erp_service_cost_test_runs(array(4), array('run', 'run', erp_service_cost_test_cost(2, 700), 'run', 'run'), $parts);

	if ($runs === null) {
		return;
	}

	pg_assert_same(array('cost' => 1800, 'net' => 3200, 'state' => 'final', 'sources' => array('bundle')), $runs[0]['orders'][1]);
	pg_assert_same(array(array(2000, 3000, 0), 1), array($runs[0]['report'], $runs[0]['zero_cost']), 'the report costs it at today\'s average and names the part');
	pg_assert_same(0, $runs[1]['done']);
	pg_assert_same(2500, $runs[2]['orders'][1]['cost'], 'the labour got a cost, beside the screen\'s own of the sale');
	pg_assert_same(0, $runs[3]['done']);

	// Labour alone in a kit costs nothing; a battery in it leaves it unknown.
	$labour = erp_service_cost_test_runs(array(4), array('run'), array('product_bundle_items' => array(array('bundle_id' => 4, 'product_id' => 2)),
		'order_item_components' => array(array('id' => 2, 'order_id' => 1, 'order_item_id' => 11, 'product_id' => 2))));
	pg_assert_same(array('final', array(0, 5000, 0), 1), array($labour[0]['orders'][1]['state'], $labour[0]['report'], $labour[0]['zero_cost']));

	$battery = erp_service_cost_test_runs(array(4), array('run'), array('product_bundle_items' => array(array('bundle_id' => 4, 'product_id' => 2), array('bundle_id' => 4, 'product_id' => 3)),
		'order_item_components' => array(array('id' => 2, 'order_id' => 1, 'order_item_id' => 11, 'product_id' => 2), array('id' => 3, 'order_id' => 1, 'order_item_id' => 11, 'product_id' => 3))));
	pg_assert_same(array('incomplete', 1), array($battery[0]['orders'][1]['state'], $battery[0]['report'][2]));
}

// The switches are the product's of today: an order worked out before is taken
// again once when they change, and once for the rule itself.
function test_erp_service_switch_changed_after_the_sale()
{
	$runs = erp_service_cost_test_runs(array(3), array('run', 'UPDATE products SET shippable = 0, inventory = 0 WHERE id = 3', 'run', 'run',
		'UPDATE products SET inventory = 1 WHERE id = 3', 'run', 'run'));

	if ($runs === null) {
		return;
	}

	pg_assert_same(array('incomplete', 'final', 'final', 'incomplete', 'incomplete'), array_map(function ($run) {
		return $run['orders'][1]['state'];
	}, $runs));
	pg_assert_same(array(1, 1, 0, 1, 0), array_column($runs, 'done'));
	pg_assert_same(array(1, 0, 0, 1, 1), array_map(function ($run) {
		return $run['report'][2];
	}, $runs), 'profit and loss at once');
}

// An invoice's sale moves hold 0 for labour; a return takes the same line back.
function test_erp_service_without_cost_on_an_invoice_and_its_return()
{
	$invoice = array('direction' => 'sales', 'currency' => 'USD', 'grand_total' => 15000, 'grand_total_base' => 15000, 'issue_date' => '2026-03-05');
	$runs = erp_service_cost_test_runs(array(), array('run'), array(
		'orders' => array(), 'order_items' => array(),
		'erp_invoices' => array(array('id' => 1) + $invoice, array('id' => 2, 'doc_type' => 'return', 'parent_invoice_id' => 1, 'grand_total' => 5000, 'grand_total_base' => 5000) + $invoice),
		'erp_invoice_items' => array(
			array('id' => 21, 'invoice_id' => 1, 'line_no' => 1, 'product_id' => 1, 'line_total' => 5000),
			array('id' => 22, 'invoice_id' => 1, 'line_no' => 2, 'product_id' => 2, 'line_total' => 5000),
			array('id' => 23, 'invoice_id' => 1, 'line_no' => 3, 'product_id' => 4, 'line_total' => 5000),
			array('id' => 24, 'invoice_id' => 2, 'line_no' => 1, 'product_id' => 0, 'parent_line_id' => 22, 'line_total' => 5000)),
		'erp_invoice_item_components' => array(array('line_id' => 23, 'product_id' => 1), array('line_id' => 23, 'product_id' => 2)),
		'erp_stock_moves' => array(
			array('invoice_id' => 1, 'line_id' => 21, 'product_id' => 1, 'kind' => 'sale', 'cost_total' => 1700),
			array('invoice_id' => 1, 'line_id' => 22, 'product_id' => 2, 'kind' => 'sale', 'cost_total' => 0),
			array('invoice_id' => 1, 'line_id' => 23, 'product_id' => 1, 'kind' => 'sale', 'cost_total' => 1700),
			array('invoice_id' => 1, 'line_id' => 23, 'product_id' => 2, 'kind' => 'sale', 'cost_total' => 0)),
	));

	if ($runs !== null) {
		// The kit's screen keeps the cost its own move recorded.
		pg_assert_same(array(array(3400, 6600, 0), 3), array($runs[0]['report'], $runs[0]['zero_cost']));
	}
}

// An order its invoice costed as a whole waits for no line's cost.
function test_erp_service_cost_later_leaves_an_invoiced_order()
{
	$runs = erp_service_cost_test_runs(array(1), array('run', erp_service_cost_test_cost(1, 2600), 'run'), array(
		'orders' => array(array('id' => 1, 'order_number' => 101, 'order_date' => strtotime('2026-03-05 12:00:00 UTC'), 'total' => 5000, 'erp_invoice_id' => 1)),
		'erp_stock_moves' => array(array('invoice_id' => 1, 'line_id' => 21, 'product_id' => 1, 'kind' => 'sale', 'cost_total' => 1700)),
	));

	if ($runs !== null) {
		pg_assert_same(array(array('invoice'), 0, 1700), array($runs[0]['orders'][1]['sources'], $runs[1]['done'], $runs[1]['orders'][1]['cost']));
	}
}

// An order in another currency, and one whose rate is not known.
function test_erp_service_without_cost_in_another_currency()
{
	$order = array('id' => 1, 'order_number' => 101, 'order_date' => strtotime('2026-03-05 12:00:00 UTC'), 'total' => 10000, 'charged_currency' => 'EUR');
	$runs = erp_service_cost_test_runs(array(1, 2), array('run'), array('orders' => array($order + array('charged_rate' => 1.25))));

	if ($runs === null) {
		return;
	}

	pg_assert_same(array('final', 1600), array($runs[0]['orders'][1]['state'], $runs[0]['orders'][1]['cost']), '20.00 in euros');
	pg_assert_same(array(2000, 10500, 0), $runs[0]['report']);

	$unknown = erp_service_cost_test_runs(array(2), array('run'), array('orders' => array($order)));
	pg_assert_same(array('incomplete', 1), array($unknown[0]['orders'][1]['state'], $unknown[0]['incomplete'][2]), 'the revenue is what is not known');
}

// Labour in an order paid with a gift card bought in it: the card is no line.
function test_erp_service_without_cost_with_a_gift_card()
{
	$runs = erp_service_cost_test_runs(array(6, 2), array('run'), array('products' => array(array('id' => 2, 'name' => 'labour', 'shippable' => 0, 'inventory' => 0),
		array('id' => 6, 'name' => 'card', 'gift_card' => 1, 'shippable' => 0, 'inventory' => 0))));

	if ($runs !== null) {
		pg_assert_same(array('final', array(0, 5000, 0), 1), array($runs[0]['orders'][1]['state'], $runs[0]['report'], $runs[0]['zero_cost']));
	}
}

// An order without a service keeps the basis it was saved with, byte for byte.
function test_erp_service_basis_leaves_other_orders_alone()
{
	$order = array('status' => 'complete', 'total' => 12000, 'gift_card_discount' => 0, 'tax' => 2000, 'refunded_amount' => 0, 'shipping' => 500,
		'payment_method' => 'Credit/Debit Card', 'erp_invoice_id' => 0);

	pg_assert_same(md5('complete|12000|0|2000|0|500|Credit/Debit Card|0'), erp_order_profit_basis($order + array('has_donation' => false, 'has_service' => false)));
	pg_assert_same(md5('complete|12000|0|2000|0|500|Credit/Debit Card|0|donation'), erp_order_profit_basis($order + array('has_donation' => true, 'has_service' => false)));
	pg_assert_same(md5('complete|12000|0|2000|0|500|Credit/Debit Card|0|service'), erp_order_profit_basis($order + array('has_service' => true)));
}

// The screen, the workbook and the API say it from the report's one count.
function test_erp_service_note_everywhere()
{
	pg_assert_contains("(int) \$report['zero_cost_lines'] > 0", (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_profit.php'));
	pg_assert_contains("(int) \$report['zero_cost_lines'] > 0", pg_test_function_source('erp_profit_workbook'));

	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_reports.php');
	pg_assert_contains("'zero_cost_lines' => (int) \$report['zero_cost_lines'],", $api);
	pg_assert_contains("'zero_cost_lines' => 'integer',", $api);
}
