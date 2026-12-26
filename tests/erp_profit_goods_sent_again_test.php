<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the goods sent again in the profit and loss report
 * (includes/erp/profit_goods_sent_again.php): what the orders made at no
 * price took out of the stock is counted once, in a line of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');

function erp_profit_sent_again_test_time($day)
{
	return strtotime($day . ' 12:00:00 UTC');
}

// A shop selling a chair that costs 60.00: ten sold in March for 100.00 each
// with an invoice, two of them sent again in April. Worked out by
// helpers/erp_gift_card_profit_run.php; null where the run is not possible.
function erp_profit_sent_again_test_shop($order = array(), $tables = array(), $line = array())
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite') || !class_exists('ZipArchive')) {
		return null;
	}

	$shop = $tables + array(
		'base' => 'EUR',
		'sent_again' => true,
		'lost' => array('2026-01-01', '2026-12-31'),
		'products' => array(array('id' => 1, 'name' => 'CHAIR'), array('id' => 2, 'name' => 'NEW'), array('id' => 3, 'name' => 'SET', 'bundle' => 1), array('id' => 4, 'name' => 'CUSHION')),
		'erp_product_costs' => array(array('product_id' => 1, 'avg_cost' => 6000), array('product_id' => 4, 'avg_cost' => 500)),
	);
	$sold = array('id' => 1, 'order_number' => 101, 'order_date' => erp_profit_sent_again_test_time('2026-03-05'), 'total' => 100000, 'erp_invoice_id' => 21);
	$again = $order + array('id' => 2, 'order_number' => 102, 'order_date' => erp_profit_sent_again_test_time('2026-04-10'), 'total' => 0, 'follows_order_id' => 1, 'follows_kind' => 'resend_broken');
	$shop['orders'] = array_merge(array($sold, $again), $shop['more_orders'] ?? array());
	$shop['order_items'] = array_merge(array(
		array('id' => 11, 'order_id' => 1, 'product_id' => 1, 'quantity' => 10, 'price' => 10000, 'stock_taken' => 10),
		$line + array('id' => 12, 'order_id' => 2, 'product_id' => 1, 'quantity' => 2, 'price' => 0, 'stock_taken' => 2),
	), $shop['more_items'] ?? array());
	$shop['erp_invoices'] = array_merge(array(array('id' => 21, 'issue_date' => '2026-03-06', 'currency' => 'EUR', 'grand_total' => 100000, 'grand_total_base' => 100000)), $shop['erp_invoices'] ?? array());
	$shop['erp_invoice_items'] = array_merge(array(array('id' => 31, 'invoice_id' => 21, 'product_id' => 1, 'quantity' => 10, 'line_total' => 100000)), $shop['erp_invoice_items'] ?? array());

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_gift_card_profit_run.php') . ' ' . escapeshellarg(json_encode($shop)) . ' 2>&1', $lines);
	$figures = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($figures), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));

	return is_array($figures) ? $figures : null;
}

// revenue, cost of goods sold, goods lost, goods sent again, gross and net of
// the year, the same with and without the orders that have no invoice.
function erp_profit_sent_again_test_same($expected, $figures, $what)
{
	foreach (array('invoices' => 'without', 'all' => 'with') as $name => $switch) {
		$totals = $figures['lost'][$name]['totals'];
		$read = array();

		foreach (array('revenue', 'cogs', 'goods_lost', 'goods_sent_again', 'gross', 'net') as $key) {
			$read[] = $totals[$key] ?? null;
		}

		pg_assert_same($expected, $read, $what . ', ' . $switch . ' the orders that have no invoice');
		pg_assert_same($totals['net'], array_sum(array_column($figures['lost'][$name]['months'], 'net')), $what . ': the months add up');
	}
}

function test_erp_profit_sent_again_is_counted_once_beside_the_sale()
{
	$figures = erp_profit_sent_again_test_shop();

	if ($figures === null) {
		return;
	}

	erp_profit_sent_again_test_same(array(100000, 60000, 0, 12000, 28000, 28000), $figures, 'ten sold, two sent again');

	$report = $figures['lost']['all'];
	pg_assert_same(array(0, 12000, -12000), array($report['months']['2026-03']['goods_sent_again'], $report['months']['2026-04']['goods_sent_again'], $report['months']['2026-04']['net']), 'in the month the goods left');
	pg_assert_same(array(array('id' => 2, 'number' => '102', 'amount' => 12000, 'uncosted' => 0)), $report['sent']['orders']);
	pg_assert_same(0, $report['orders']['count'], 'it is no order that waits to be counted');
	pg_assert_same(array(1 => 60000), $report['products'], 'By product says what was sold');

	// Every reader names it.
	pg_assert_same(array(12000, 12000), array($figures['api']['totals']['goods_sent_again'], $figures['api']['months'][3]['goods_sent_again']));
	pg_assert_same(array(array('order_id' => 2, 'order_number' => '102', 'cost' => 12000)), $figures['api']['goods_sent_again_orders']);
	pg_assert_same(1, $figures['api']['goods_sent_again_orders_count']);
	pg_assert_contains('Goods sent again', $figures['workbook']);
	pg_assert_contains('Goods sent again', $figures['workbook_months']);

	// The order's own profit is its cost; the first one's is what it was.
	pg_assert_same(array(0, 12000, -12000), array_slice($figures['order'][2], 0, 3));
	pg_assert_same(array(100000, 60000, 40000), array_slice($figures['order'][1], 0, 3));
}

// The stock move says the month; the site has locations.
function test_erp_profit_sent_again_takes_the_month_of_the_stock_move()
{
	$tables = array(
		'stock_locations' => array(array('id' => 1)),
		'stock_moves' => array(
			array('product_id' => 1, 'delta' => -1, 'reason' => 'checkout', 'ref' => '102', 'created_at' => erp_profit_sent_again_test_time('2026-04-10')),
			array('product_id' => 1, 'delta' => -1, 'reason' => 'checkout', 'ref' => '102', 'created_at' => erp_profit_sent_again_test_time('2026-05-20')),
			array('product_id' => 1, 'delta' => -9, 'reason' => 'checkout', 'ref' => '999', 'created_at' => erp_profit_sent_again_test_time('2026-06-20')),
		),
	);
	$figures = erp_profit_sent_again_test_shop(array(), $tables);

	if ($figures === null) {
		return;
	}

	$months = $figures['lost']['all']['months'];
	pg_assert_same(array(6000, 6000, 0), array($months['2026-04']['goods_sent_again'], $months['2026-05']['goods_sent_again'], $months['2026-06']['goods_sent_again']), 'a unit that waited left later');

	// A period that ends between the sale and the sending, and one after it.
	$figures = erp_profit_sent_again_test_shop(array(), $tables + array('lost' => array('2026-03-01', '2026-03-31')));
	erp_profit_sent_again_test_same(array(100000, 60000, 0, 0, 40000, 40000), $figures, 'March alone');
	$figures = erp_profit_sent_again_test_shop(array(), $tables + array('lost' => array('2026-05-01', '2026-05-31')));
	erp_profit_sent_again_test_same(array(0, 0, 0, 6000, -6000, -6000), $figures, 'May alone, the order being of April');
}

function test_erp_profit_sent_again_is_left_to_an_invoice_of_its_own()
{
	$invoice = array('id' => 22, 'issue_date' => '2026-05-02', 'currency' => 'EUR', 'grand_total' => 0, 'grand_total_base' => 0);
	$line = array('erp_invoice_items' => array(array('id' => 32, 'invoice_id' => 22, 'product_id' => 1, 'quantity' => 2, 'line_total' => 0)));
	$figures = erp_profit_sent_again_test_shop(array('erp_invoice_id' => 22), $line + array('erp_invoices' => array($invoice)));

	if ($figures === null) {
		return;
	}

	erp_profit_sent_again_test_same(array(100000, 72000, 0, 0, 28000, 28000), $figures, 'invoiced by hand');
	pg_assert_same(array(), $figures['lost']['all']['sent']['orders']);

	// A draft and a cancelled invoice carry no cost.
	foreach (array('draft', 'cancelled') as $status) {
		$figures = erp_profit_sent_again_test_shop(array('erp_invoice_id' => 22), $line + array('erp_invoices' => array(array('status' => $status) + $invoice)));
		erp_profit_sent_again_test_same(array(100000, 60000, 0, 12000, 28000, 28000), $figures, 'an invoice that is ' . $status);
	}
}

function test_erp_profit_sent_again_without_a_known_cost()
{
	$figures = erp_profit_sent_again_test_shop(array(), array(), array('product_id' => 2));

	if ($figures === null) {
		return;
	}

	erp_profit_sent_again_test_same(array(100000, 60000, 0, 0, 40000, 40000), $figures, 'no cost known');
	pg_assert_same(array(1, 1), array($figures['lost']['invoices']['uncosted'], $figures['lost']['all']['uncosted']), 'the report says so, once');
	pg_assert_same(1, count($figures['lost']['all']['sent']['orders']), 'and the order is named');

	// A chair that waits for stock: nothing left yet.
	$figures = erp_profit_sent_again_test_shop(array(), array(), array('stock_taken' => 0));
	erp_profit_sent_again_test_same(array(100000, 60000, 0, 0, 40000, 40000), $figures, 'nothing taken');
	pg_assert_same(array(), $figures['lost']['all']['sent']['orders']);
}

// The products of a shop that keeps no stock of its lamps (35.00 each).
function erp_profit_sent_again_test_lamps()
{
	return array(
		'products' => array(
			array('id' => 1, 'name' => 'CHAIR'), array('id' => 2, 'name' => 'NEW', 'inventory' => 0), array('id' => 3, 'name' => 'SET', 'bundle' => 1, 'inventory' => 0),
			array('id' => 5, 'name' => 'LAMP', 'inventory' => 0), array('id' => 6, 'name' => 'FITTING', 'inventory' => 0, 'shippable' => 0),
		),
		'erp_product_costs' => array(array('product_id' => 1, 'avg_cost' => 6000), array('product_id' => 5, 'avg_cost' => 3500)),
	);
}

// Two chairs left the stock and three lamps no stock is kept of went with them.
function test_erp_profit_sent_again_of_a_product_whose_stock_is_not_tracked()
{
	$lamps = erp_profit_sent_again_test_lamps();
	$more = array('more_items' => array(array('id' => 13, 'order_id' => 2, 'product_id' => 5, 'quantity' => 3, 'price' => 0, 'stock_taken' => 0)));
	$moved = array(
		'stock_locations' => array(array('id' => 1)),
		'stock_moves' => array(array('product_id' => 1, 'delta' => -2, 'reason' => 'checkout', 'ref' => '102', 'created_at' => erp_profit_sent_again_test_time('2026-05-20'))),
	);
	$figures = erp_profit_sent_again_test_shop(array(), $lamps + $more + $moved);

	if ($figures === null) {
		return;
	}

	erp_profit_sent_again_test_same(array(100000, 60000, 0, 22500, 17500, 17500), $figures, 'two chairs and three lamps');
	$months = $figures['lost']['all']['months'];
	pg_assert_same(array(10500, 12000), array($months['2026-04']['goods_sent_again'], $months['2026-05']['goods_sent_again']), 'the lamps in the month of the order, the chairs in that of their move');
	pg_assert_same(array(0, 22500, -22500), array_slice($figures['order'][2], 0, 3), 'the order says the same');

	// A return of a lamp that had not left, recorded without money.
	$back = array(
		'order_returns' => array(array('id' => 5, 'order_id' => 2, 'status' => 'refunded', 'received_at' => erp_profit_sent_again_test_time('2026-05-10'), 'refunded_at' => erp_profit_sent_again_test_time('2026-05-11'))),
		'order_return_items' => array(array('id' => 7, 'return_id' => 5, 'order_item_id' => 13, 'quantity' => 1)),
	);
	$figures = erp_profit_sent_again_test_shop(array(), $lamps + $more + $back);
	erp_profit_sent_again_test_same(array(100000, 60000, 0, 19000, 21000, 21000), $figures, 'one lamp taken back');
	pg_assert_same(array(0, 19000, -19000), array_slice($figures['order'][2], 0, 3), 'the order says the same');

	// Cancelled: the lamps are no sale's any more, as with an ordinary order.
	erp_profit_sent_again_test_same(array(100000, 60000, 0, 0, 40000, 40000),
		erp_profit_sent_again_test_shop(array('status' => 'cancelled'), $lamps + $more, array('stock_taken' => 0, 'stock_returned' => 2)), 'cancelled');

	// An invoice by hand takes both over.
	$invoice = array(
		'erp_invoices' => array(array('id' => 22, 'issue_date' => '2026-05-02', 'currency' => 'EUR', 'grand_total' => 0, 'grand_total_base' => 0)),
		'erp_invoice_items' => array(array('id' => 32, 'invoice_id' => 22, 'product_id' => 1, 'quantity' => 2), array('id' => 33, 'invoice_id' => 22, 'product_id' => 5, 'quantity' => 3)),
	);
	erp_profit_sent_again_test_same(array(100000, 82500, 0, 0, 17500, 17500), erp_profit_sent_again_test_shop(array('erp_invoice_id' => 22), $lamps + $more + $invoice), 'invoiced by hand');
}

function test_erp_profit_sent_again_untracked_without_a_known_cost()
{
	$lamps = erp_profit_sent_again_test_lamps();
	$figures = erp_profit_sent_again_test_shop(array(), $lamps, array('product_id' => 2, 'stock_taken' => 0));

	if ($figures === null) {
		return;
	}

	erp_profit_sent_again_test_same(array(100000, 60000, 0, 0, 40000, 40000), $figures, 'no cost known');
	pg_assert_same(array(1, 1), array($figures['lost']['invoices']['uncosted'], $figures['lost']['all']['uncosted']));
	pg_assert_same(array(array('id' => 2, 'number' => '102', 'amount' => 0, 'uncosted' => 1)), $figures['lost']['all']['sent']['orders']);

	// A service costs nothing and a gift card is no goods: neither is missing a cost.
	$lamps['products'][] = array('id' => 7, 'name' => 'CARD', 'inventory' => 0, 'shippable' => 0, 'gift_card' => 1);

	foreach (array(6 => 1, 7 => 0) as $product_id => $counted) {
		$figures = erp_profit_sent_again_test_shop(array(), $lamps, array('product_id' => $product_id, 'stock_taken' => 0));
		pg_assert_same(array(0, 0, $counted), array($figures['lost']['all']['uncosted'], $figures['lost']['all']['totals']['goods_sent_again'], $figures['lost']['all']['sent']['zero_cost']), 'product ' . $product_id);
	}
}

// A set of two chairs from the stock and a lamp no stock is kept of.
function test_erp_profit_sent_again_of_a_set_with_an_untracked_part()
{
	$parts = array('order_item_components' => array(
		array('id' => 41, 'order_id' => 2, 'order_item_id' => 12, 'product_id' => 1, 'quantity' => 2, 'stock_taken' => 6),
		array('id' => 42, 'order_id' => 2, 'order_item_id' => 12, 'product_id' => 5, 'quantity' => 1, 'stock_taken' => 0),
	));
	$figures = erp_profit_sent_again_test_shop(array(), erp_profit_sent_again_test_lamps() + $parts, array('product_id' => 3, 'quantity' => 3, 'stock_taken' => null));

	if ($figures !== null) {
		erp_profit_sent_again_test_same(array(100000, 60000, 0, 46500, -6500, -6500), $figures, 'three sets');
		pg_assert_same(array(0, 46500, -46500), array_slice($figures['order'][2], 0, 3), 'the order says the same');
	}
}

// A set costs what its parts do: two chairs and a cushion each.
function test_erp_profit_sent_again_of_a_set()
{
	$set = array('product_id' => 3, 'quantity' => 1, 'stock_taken' => null);
	$parts = array(
		array('id' => 41, 'order_id' => 2, 'order_item_id' => 12, 'product_id' => 1, 'quantity' => 2, 'stock_taken' => 2),
		array('id' => 42, 'order_id' => 2, 'order_item_id' => 12, 'product_id' => 4, 'quantity' => 1, 'stock_taken' => 1),
	);
	$figures = erp_profit_sent_again_test_shop(array(), array('order_item_components' => $parts), $set);

	if ($figures === null) {
		return;
	}

	erp_profit_sent_again_test_same(array(100000, 60000, 0, 12500, 27500, 27500), $figures, 'a set');

	// The set comes back: one chair is broken, the rest is for sale again.
	$back = array(
		'order_returns' => array(array('id' => 5, 'order_id' => 2, 'received_at' => erp_profit_sent_again_test_time('2026-05-10'))),
		'order_return_items' => array(array('id' => 7, 'return_id' => 5, 'order_item_id' => 12, 'quantity' => 1, 'fit_quantity' => 0)),
		'order_return_item_parts' => array(
			array('return_id' => 5, 'return_item_id' => 7, 'product_id' => 1, 'quantity' => 2, 'fit_quantity' => 1),
			array('return_id' => 5, 'return_item_id' => 7, 'product_id' => 4, 'quantity' => 1, 'fit_quantity' => 1),
		),
	);
	$figures = erp_profit_sent_again_test_shop(array(), $back + array('order_item_components' => $parts), $set);
	erp_profit_sent_again_test_same(array(100000, 60000, 0, 6000, 34000, 34000), $figures, 'a set back in parts');
	pg_assert_same(-6500, $figures['lost']['all']['months']['2026-05']['goods_sent_again'], 'in the month they were received');
}

// The books keep the cost: the order's currency says nothing of it.
function test_erp_profit_sent_again_in_another_currency()
{
	$figures = erp_profit_sent_again_test_shop(array('charged_currency' => 'USD', 'charged_rate' => 0.5));

	if ($figures !== null) {
		erp_profit_sent_again_test_same(array(100000, 60000, 0, 12000, 28000, 28000), $figures, 'an order in dollars');
	}
}

function test_erp_profit_sent_again_given_back_lost_and_cancelled()
{
	$back = function ($fit, $quantity = 2) {
		return array(
			'order_returns' => array(array('id' => 5, 'order_id' => 2, 'received_at' => erp_profit_sent_again_test_time('2026-05-10'))),
			'order_return_items' => array(array('id' => 7, 'return_id' => 5, 'order_item_id' => 12, 'quantity' => $quantity, 'fit_quantity' => $fit)),
		);
	};
	$figures = erp_profit_sent_again_test_shop(array(), $back(2));

	if ($figures === null) {
		return;
	}

	erp_profit_sent_again_test_same(array(100000, 60000, 0, 0, 40000, 40000), $figures, 'both back for sale');
	pg_assert_same(array(12000, -12000), array($figures['lost']['all']['months']['2026-04']['goods_sent_again'], $figures['lost']['all']['months']['2026-05']['goods_sent_again']));

	// One of them is thrown away: its cost stays here and is no loss beside it.
	erp_profit_sent_again_test_same(array(100000, 60000, 0, 6000, 34000, 34000), erp_profit_sent_again_test_shop(array(), $back(1)), 'one back for sale, one not');
	erp_profit_sent_again_test_same(array(100000, 60000, 0, 12000, 28000, 28000), erp_profit_sent_again_test_shop(array(), $back(null)), 'nobody has said how they are');

	// Refunded without the goods, a return that never got them.
	$never = $back(null);
	$never['order_returns'][0] = array('received_at' => 0, 'refunded_at' => erp_profit_sent_again_test_time('2026-05-10'), 'status' => 'refunded') + $never['order_returns'][0];
	erp_profit_sent_again_test_same(array(100000, 60000, 0, 12000, 28000, 28000), erp_profit_sent_again_test_shop(array(), $never), 'never sent back');

	// Cancelled with the goods put back, and cancelled once they were gone.
	erp_profit_sent_again_test_same(array(100000, 60000, 0, 0, 40000, 40000),
		erp_profit_sent_again_test_shop(array('status' => 'cancelled'), array(), array('stock_taken' => 0, 'stock_returned' => 2)), 'cancelled, the goods are back');
	erp_profit_sent_again_test_same(array(100000, 60000, 0, 12000, 28000, 28000), erp_profit_sent_again_test_shop(array('status' => 'cancelled')), 'cancelled, the goods are gone');
}

// An exchange is a sale, and counts as one.
function test_erp_profit_sent_again_is_no_exchange()
{
	$figures = erp_profit_sent_again_test_shop(array('follows_kind' => 'exchange', 'total' => 20000), array(), array('price' => 10000));

	if ($figures === null) {
		return;
	}

	$totals = $figures['lost']['all']['totals'];
	pg_assert_same(array(120000, 72000, 0), array($totals['revenue'], $totals['cogs'], $totals['goods_sent_again']));
	pg_assert_same(1, $figures['lost']['invoices']['orders']['count']);
}

function test_erp_profit_sent_again_units_left_last_come_back_first()
{
	$move = function ($at, $delta) { return array('at' => $at, 'delta' => $delta); };

	pg_assert_same(array(array('at' => 7, 'units' => 2)), erp_profit_goods_sent_again_left(2, array(), 7), 'no move: the day of the order');
	pg_assert_same(array(array('at' => 30, 'units' => 2)), erp_profit_goods_sent_again_left(2, array($move(10, -2), $move(20, 2), $move(30, -2)), 7), 'cancelled and restored');
	pg_assert_same(array(array('at' => 10, 'units' => 2)), erp_profit_goods_sent_again_left(2, array($move(10, -2), $move(20, -1), $move(30, 1)), 7));
	pg_assert_same(array(array('at' => 10, 'units' => 1), array('at' => 7, 'units' => 1)), erp_profit_goods_sent_again_left(2, array($move(10, -1)), 7), 'the units no move tells of');
	pg_assert_same(array(array('at' => 10, 'units' => 1)), erp_profit_goods_sent_again_left(1, array($move(10, -3)), 7), 'never more than the lines hold');
	pg_assert_same(array(), erp_profit_goods_sent_again_left(0, array($move(10, -2)), 7));
}

// A yen has no smaller coin, and a long list ends in one row.
function test_erp_profit_sent_again_rounds_and_cuts_the_list()
{
	$orders = $taken = array();

	for ($id = 1; $id <= 52; $id++) {
		$orders[$id] = array('id' => $id, 'order_number' => (string) (100 + $id), 'order_date' => 1000);
		$taken[$id] = array(1 => array('units' => 1, 'cost' => 33333));
	}

	$sent = erp_profit_goods_sent_again_fold($orders, $taken, array(), array(), 0, 2000, 'JPY');
	pg_assert_same(array(52 * 33300, 33300), array($sent['total'], $sent['orders'][0]['amount']));

	$parts = erp_profit_goods_sent_again_parts($sent);
	pg_assert_same(array(51, 0, 66600), array(count($parts), $parts[50]['id'], $parts[50]['amount']));
	pg_assert_same($sent['total'], array_sum(array_column($parts, 'amount')), 'the rows add up to the line');
}
