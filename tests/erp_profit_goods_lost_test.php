<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the goods lost in the profit and loss report
 * (includes/erp/profit.php): goods thrown away or missing lower the gross
 * and the net profit.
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

function test_erp_profit_goods_lost_lower_the_profit()
{
	$figures = erp_profit_finish(array('sales' => 100000, 'cogs' => 40000, 'goods_lost' => 2500, 'expenses' => 10000) + erp_profit_blank());

	pg_assert_same(57500, $figures['gross'], 'the gross profit falls by the goods lost');
	pg_assert_same(47500, $figures['net'], 'so does the net profit');

	// More was found by a count than was lost.
	$found = erp_profit_finish(array('sales' => 100000, 'goods_lost' => -1000) + erp_profit_blank());
	pg_assert_same(101000, $found['gross'], 'a surplus raises it');
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_goods_report.php');

// The report of a shop selling a chair that costs 60.00, worked out by
// helpers/erp_gift_card_profit_run.php; null where the run is not possible.
function erp_profit_goods_lost_test_shop($tables)
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$shop = $tables + array(
		'base' => 'EUR',
		'lost' => array('2026-01-01', '2026-12-31'),
		'products' => array(array('id' => 1, 'name' => 'CHAIR'), array('id' => 2, 'name' => 'NEW')),
		'erp_product_costs' => array(array('product_id' => 1, 'avg_cost' => 6000)),
	);

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_gift_card_profit_run.php') . ' ' . escapeshellarg(json_encode($shop)) . ' 2>&1', $lines);
	$figures = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($figures), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 400));

	return is_array($figures) ? $figures : null;
}

function erp_profit_goods_lost_test_time($day)
{
	return strtotime($day . ' 12:00:00 UTC');
}

// An order of three chairs in March, two of them back in April, not fit.
function erp_profit_goods_lost_test_order($order = array())
{
	return array(
		'orders' => array($order + array('id' => 1, 'order_number' => 101, 'order_date' => erp_profit_goods_lost_test_time('2026-03-05'), 'total' => 30000)),
		'order_items' => array(array('id' => 11, 'order_id' => 1, 'product_id' => 1, 'quantity' => 3, 'price' => 10000)),
		'order_returns' => array(array('id' => 5, 'order_id' => 1, 'received_at' => erp_profit_goods_lost_test_time('2026-04-10'))),
		'order_return_items' => array(array('id' => 7, 'return_id' => 5, 'order_item_id' => 11, 'quantity' => 2, 'fit_quantity' => 0)),
	);
}

function test_erp_profit_goods_lost_of_a_return()
{
	$figures = erp_profit_goods_lost_test_shop(erp_profit_goods_lost_test_order());

	if ($figures === null) {
		return;
	}

	// The order is not in the report: nothing else says what the two cost.
	$report = $figures['lost']['invoices'];
	pg_assert_same(12000, $report['totals']['goods_lost']);
	pg_assert_same(array(-12000, -12000), array($report['totals']['gross'], $report['totals']['net']));
	pg_assert_same(array(0, 12000, -12000), array($report['months']['2026-03']['goods_lost'], $report['months']['2026-04']['goods_lost'], $report['months']['2026-04']['net']), 'in the month the goods were received');
	pg_assert_same($figures['returns_screen'], $report['parts']['returns']['unfit'], 'what Returns shows of the same days');
	pg_assert_same($figures['returns_screen'], $report['parts']['returns']['amount'] + $report['parts']['returns']['held'], 'the part and what is left out of it');

	// The order counts, with the cost of all three: two of them are not
	// counted again.
	$all = $figures['lost']['all'];
	pg_assert_same(array(18000, 0, 12000), array($all['totals']['cogs'], $all['totals']['goods_lost'], $all['parts']['returns']['held']));
	pg_assert_same($figures['returns_screen'], $all['parts']['returns']['unfit'], 'Returns reads the same either way');
}

function test_erp_profit_goods_lost_after_a_return_invoice()
{
	$invoice = array('id' => 21, 'issue_date' => '2026-03-06', 'currency' => 'EUR', 'grand_total' => 30000, 'grand_total_base' => 30000);
	$sold = array('id' => 31, 'invoice_id' => 21, 'product_id' => 1, 'quantity' => 3, 'line_total' => 30000);
	$shop = erp_profit_goods_lost_test_order(array('erp_invoice_id' => 21));

	$figures = erp_profit_goods_lost_test_shop($shop + array('erp_invoices' => array($invoice), 'erp_invoice_items' => array($sold)));

	if ($figures === null) {
		return;
	}

	pg_assert_same(array(18000, 0), array($figures['lost']['invoices']['totals']['cogs'], $figures['lost']['invoices']['totals']['goods_lost']), 'the invoice still holds the cost');

	// A return invoice of one of the two takes its cost back, and it is lost.
	$figures = erp_profit_goods_lost_test_shop($shop + array(
		'erp_invoices' => array($invoice, array('id' => 22, 'doc_type' => 'return', 'parent_invoice_id' => 21, 'issue_date' => '2026-04-12', 'currency' => 'EUR', 'grand_total' => 10000, 'grand_total_base' => 10000)),
		'erp_invoice_items' => array($sold, array('id' => 32, 'invoice_id' => 22, 'product_id' => 1, 'quantity' => 1, 'line_total' => 10000, 'parent_line_id' => 31)),
	));
	$report = $figures['lost']['invoices'];
	pg_assert_same(array(12000, 6000, 6000), array($report['totals']['cogs'], $report['totals']['goods_lost'], $report['parts']['returns']['held']));
	pg_assert_same(20000 - 18000, $report['totals']['net'], 'three chairs bought, two paid for');
}

// Orders 1 and 2 on one invoice, a chair of order 2 returned on it: the two
// chairs order 1 lost keep their cost in the invoice.
function test_erp_profit_goods_lost_on_an_invoice_of_several_orders()
{
	$shop = erp_profit_goods_lost_test_order(array('erp_invoice_id' => 21));
	$shop['orders'][] = array('id' => 2, 'order_number' => 102, 'erp_invoice_id' => 21) + $shop['orders'][0];
	$shop['order_items'][] = array('id' => 12, 'order_id' => 2) + $shop['order_items'][0];
	$given_back = function ($order_id) use ($shop) {
		$sold = array('id' => 31, 'invoice_id' => 21, 'product_id' => 1, 'quantity' => 3, 'line_total' => 30000, 'order_id' => 1);

		return erp_profit_goods_lost_test_shop($shop + array(
			'line_orders' => 1,
			'erp_invoices' => array(
				array('id' => 21, 'issue_date' => '2026-03-06', 'currency' => 'EUR', 'grand_total' => 60000, 'grand_total_base' => 60000),
				array('id' => 22, 'doc_type' => 'return', 'parent_invoice_id' => 21, 'issue_date' => '2026-04-12', 'currency' => 'EUR', 'grand_total' => 10000, 'grand_total_base' => 10000),
			),
			'erp_invoice_items' => array($sold, array('id' => 32, 'order_id' => 2) + $sold,
				array('id' => 33, 'invoice_id' => 22, 'product_id' => 1, 'quantity' => 1, 'line_total' => 10000, 'parent_line_id' => 30 + $order_id, 'order_id' => $order_id)),
		));
	};

	$figures = $given_back(2);

	if ($figures === null) {
		return;
	}

	$report = $figures['lost']['invoices'];
	pg_assert_same(array(30000, 0, 12000), array($report['totals']['cogs'], $report['totals']['goods_lost'], $report['parts']['returns']['held']), 'the return is of the other order');

	$report = $given_back(1)['lost']['invoices'];
	pg_assert_same(array(30000, 6000, 6000), array($report['totals']['cogs'], $report['totals']['goods_lost'], $report['parts']['returns']['held']), 'its own return takes the cost of one back');
}

function test_erp_profit_goods_lost_of_counts_and_short_picks()
{
	$may = erp_profit_goods_lost_test_time('2026-05-02');
	$figures = erp_profit_goods_lost_test_shop(array(
		'erp_stock_counts' => array(
			array('id' => 1, 'applied_at' => $may),
			array('id' => 2, 'applied_at' => erp_profit_goods_lost_test_time('2026-06-02')),
			array('id' => 3, 'status' => 'open', 'applied_at' => 0),
			array('id' => 4, 'status' => 'cancelled', 'applied_at' => $may),
			array('id' => 5, 'applied_at' => erp_profit_goods_lost_test_time('2025-12-31')),
		),
		'erp_stock_count_items' => array(
			array('count_id' => 1, 'product_id' => 1, 'counted' => 7, 'system_before' => 10),
			array('count_id' => 1, 'product_id' => 2, 'counted' => 1, 'system_before' => 4),
			array('count_id' => 2, 'product_id' => 1, 'counted' => 8, 'system_before' => 7),
			array('count_id' => 3, 'product_id' => 1, 'counted' => 0, 'system_before' => 0),
			array('count_id' => 4, 'product_id' => 1, 'counted' => 0, 'system_before' => 9),
			array('count_id' => 5, 'product_id' => 1, 'counted' => 0, 'system_before' => 9),
		),
		'stock_moves' => array_map(function ($reason) use ($may) {
			return array('product_id' => 1, 'delta' => -1, 'reason' => $reason, 'created_at' => $may);
		}, array('panel', 'bulk_edit', 'import', 'checkout', 'local_sale', 'cancel', 'return', 'barcode', 'api', 'transfer', 'count', 'marketplace', 'erp', 'workspace', 'supplier_feed')),
	));

	if ($figures === null) {
		return;
	}

	$report = $figures['lost']['invoices'];
	pg_assert_same(array(18000 + 6000, -6000, 0), array($report['months']['2026-05']['goods_lost'], $report['months']['2026-06']['goods_lost'], $report['months']['2026-01']['goods_lost']), 'what a count found lowers its month');
	pg_assert_same(array('amount' => 12000, 'rows' => 2, 'id' => 0), $report['parts']['counts']);
	pg_assert_same(array('amount' => 6000, 'rows' => 1), $report['parts']['picks'], 'a shelf counted at a short pick, and no other reason');
	pg_assert_same(1, $report['uncosted'], 'the product without a cost is named with the lines of the report');

	pg_assert_same(18000, $figures['api']['totals']['goods_lost']);
	pg_assert_same(-6000, $figures['api']['months'][5]['goods_lost']);
	pg_assert_same(array('returns' => 0, 'returns_in_cogs' => 0, 'without_goods' => 0, 'without_goods_in_cogs' => 0, 'stock_counts' => 12000, 'short_picks' => 6000), $figures['api']['goods_lost_parts']);
	pg_assert_contains('Goods lost', $figures['workbook']);
	pg_assert_contains('Goods lost', $figures['workbook_months']);
}

// A yen has no smaller coin: a part and what is left out of it are whole.
function test_erp_profit_goods_lost_in_a_currency_without_decimals()
{
	$line = array('return_id' => 1, 'order_id' => 9, 'received_at' => 0, 'product_id' => 1, 'units' => 3, 'cost' => 33333, 'lost' => 100000);
	$held = erp_profit_goods_lost_held(array($line), array('sales' => array(9 => 4), 'taken' => array(4 => array(1 => 1))));
	$lost = erp_profit_goods_lost_fold($held, array(), array(array('delta' => -1, 'created_at' => 0, 'avg_cost' => 33333)), 'JPY');

	pg_assert_same(array(100000, 66700, 33300), array($lost['returns']['unfit'], $lost['returns']['held'], $lost['returns']['amount']));
	pg_assert_same(33300, $lost['picks']['amount']);
}

// Two returns of one sale: the units its return invoice took back cover the
// older one first, and only once.
function test_erp_profit_goods_lost_covers_the_oldest_first()
{
	$line = array('order_id' => 9, 'received_at' => 0, 'product_id' => 1, 'units' => 2, 'cost' => 100, 'lost' => 200);
	$held = erp_profit_goods_lost_held(array(array('return_id' => 1) + $line, array('return_id' => 2) + $line, array('return_id' => 3, 'order_id' => 8) + $line),
		array('sales' => array(9 => 4), 'taken' => array(4 => array(1 => 3))));

	pg_assert_same(array(0, 1, 0), array_column($held, 'held'), 'a sale outside the report holds nothing');

	$held = erp_profit_goods_lost_held(array(array('received_at' => 20) + $line, array('received_at' => 10) + $line), array('sales' => array(9 => 4), 'taken' => array(4 => array(1 => 2))));
	pg_assert_same(array(2, 0), array_column($held, 'held'), 'older by the day received, wherever the line stands');
}

// Refunded without the goods: every unit is lost, in the month of the refund,
// and never beside the cost of the sale that is still in the report.
function test_erp_profit_goods_lost_refunded_without_the_goods()
{
	$refunded = array('id' => 5, 'order_id' => 1, 'status' => 'refunded', 'received_at' => 0, 'refunded_at' => erp_profit_goods_lost_test_time('2026-04-10'));
	$shop = array('order_returns' => array($refunded), 'order_return_items' => array(array('id' => 7, 'return_id' => 5, 'order_item_id' => 11, 'quantity' => 2)))
		+ erp_profit_goods_lost_test_order();
	$figures = erp_profit_goods_lost_test_shop($shop);

	if ($figures === null) {
		return;
	}

	$report = $figures['lost']['invoices'];
	pg_assert_same(array(12000, 12000), array($report['totals']['goods_lost'], $report['months']['2026-04']['goods_lost']));
	pg_assert_same(array('amount' => 12000, 'rows' => 1, 'unfit' => 12000, 'held' => 0), $report['parts']['not_back']);
	pg_assert_same(array(0, 0), array($report['parts']['returns']['rows'], $figures['returns_screen']), 'nothing came back');

	$all = $figures['lost']['all'];
	pg_assert_same(array(18000, 0, 12000), array($all['totals']['cogs'], $all['totals']['goods_lost'], $all['parts']['not_back']['held']), 'the sale holds the cost');

	// Still approved: no money went back yet, so nothing is lost yet.
	$shop['order_returns'] = array(array('status' => 'approved', 'refunded_at' => 0) + $refunded);
	pg_assert_same(0, erp_profit_goods_lost_test_shop($shop)['lost']['invoices']['totals']['goods_lost']);
}

// The return invoice credits a part of the chair (9 wet bags of a pallet of 66, 0.5 of a
// piece): that part of its cost leaves the cost of goods and is lost, the rest stays there.
function test_erp_profit_goods_lost_of_a_part_of_a_unit()
{
	$refunded = array('id' => 5, 'order_id' => 1, 'status' => 'refunded', 'received_at' => 0, 'refunded_at' => erp_profit_goods_lost_test_time('2026-04-10'));
	$invoice = array('id' => 21, 'issue_date' => '2026-03-06', 'currency' => 'EUR', 'grand_total' => 30000, 'grand_total_base' => 30000);
	$sold = array('id' => 31, 'invoice_id' => 21, 'product_id' => 1, 'quantity' => 3, 'line_total' => 30000);

	foreach (array(array('0.1500', 900), array('0.5000', 3000)) as $case) {
		list($quantity, $lost) = $case;
		$credit = (int) round(10000 * (float) $quantity);
		$figures = erp_profit_goods_lost_test_shop(array(
			'order_returns' => array($refunded),
			'order_return_items' => array(array('id' => 7, 'return_id' => 5, 'order_item_id' => 11, 'quantity' => 1)),
			'erp_invoices' => array($invoice, array('id' => 22, 'doc_type' => 'return', 'parent_invoice_id' => 21, 'issue_date' => '2026-04-12', 'currency' => 'EUR', 'grand_total' => $credit, 'grand_total_base' => $credit)),
			'erp_invoice_items' => array($sold, array('id' => 32, 'invoice_id' => 22, 'product_id' => 1, 'quantity' => $quantity, 'line_total' => $credit, 'parent_line_id' => 31)),
		) + erp_profit_goods_lost_test_order(array('erp_invoice_id' => 21)));

		if ($figures === null) {
			return;
		}

		$report = $figures['lost']['invoices'];
		pg_assert_same(array(18000 - $lost, $lost, 6000 - $lost), array($report['totals']['cogs'], $report['totals']['goods_lost'], $report['parts']['not_back']['held']), $quantity . ' of a unit');
	}
}

// One of three chairs never left: no cost of goods holds it and nobody lost it.
function test_erp_profit_goods_lost_of_units_that_never_left()
{
	$shop = array('unsent' => true) + erp_profit_goods_lost_test_order(array('refunded_amount' => 10000));
	$shop['order_items'][0] += array('shipped_quantity' => 2, 'show_shipped_quantity' => 1);
	$day = erp_profit_goods_lost_test_time('2026-04-10');

	foreach (array('not_back' => 0, 'returns' => $day) as $part => $received_at) {
		$shop['order_returns'] = array(array('id' => 5, 'order_id' => 1, 'status' => 'refunded', 'received_at' => $received_at, 'refunded_at' => $day));

		// All of the return never left; then one of its two units.
		foreach (array(array(1, null, 0, 0), array(2, $received_at ? 0 : null, 1, 6000)) as $case) {
			list($quantity, $fit, $lost_units, $lost) = $case;
			$shop['order_return_items'] = array(array('id' => 7, 'return_id' => 5, 'order_item_id' => 11, 'quantity' => $quantity, 'fit_quantity' => $fit, 'unsent_quantity' => 1));
			$figures = erp_profit_goods_lost_test_shop($shop);

			if ($figures === null) {
				return;
			}

			$name = $part . ', ' . $quantity . ' returned';
			$all = $figures['lost']['all'];
			pg_assert_same(array(12000, 0), array($all['totals']['cogs'], $all['totals']['goods_lost'] - ($received_at ? 6000 * $lost_units : 0)), $name . ': the cost of the two sent');
			pg_assert_same(($part === 'not_back') ? $lost : 0, $figures['lost']['invoices']['parts']['not_back']['unfit'], $name . ': lost without the goods');
		}
	}
}

// Two returns of one sale: the return invoice took the older one's unit back.
// A period that starts after it reads the later unit as a longer one does.
function test_erp_profit_goods_lost_knows_the_returns_before_the_period()
{
	$shop = array(
		'orders' => array(array('id' => 1, 'order_number' => 101, 'order_date' => erp_profit_goods_lost_test_time('2026-01-02'), 'total' => 30000, 'erp_invoice_id' => 21)),
		'order_items' => array(array('id' => 11, 'order_id' => 1, 'product_id' => 1, 'quantity' => 3, 'price' => 10000)),
		'order_returns' => array(
			array('id' => 5, 'order_id' => 1, 'received_at' => erp_profit_goods_lost_test_time('2026-01-10')),
			array('id' => 6, 'order_id' => 1, 'received_at' => erp_profit_goods_lost_test_time('2026-02-10')),
		),
		'order_return_items' => array(
			array('id' => 7, 'return_id' => 5, 'order_item_id' => 11, 'quantity' => 1, 'fit_quantity' => 0),
			array('id' => 8, 'return_id' => 6, 'order_item_id' => 11, 'quantity' => 1, 'fit_quantity' => 0),
		),
		'erp_invoices' => array(
			array('id' => 21, 'issue_date' => '2026-01-03', 'currency' => 'EUR', 'grand_total' => 30000, 'grand_total_base' => 30000),
			array('id' => 22, 'doc_type' => 'return', 'parent_invoice_id' => 21, 'issue_date' => '2026-01-12', 'currency' => 'EUR', 'grand_total' => 10000, 'grand_total_base' => 10000),
		),
		'erp_invoice_items' => array(
			array('id' => 31, 'invoice_id' => 21, 'product_id' => 1, 'quantity' => 3, 'line_total' => 30000),
			array('id' => 32, 'invoice_id' => 22, 'product_id' => 1, 'quantity' => 1, 'line_total' => 10000, 'parent_line_id' => 31),
		),
	);

	foreach (array('2026-01-01' => 6000, '2026-02-01' => 0) as $from => $lost) {
		$figures = erp_profit_goods_lost_test_shop(array('lost' => array($from, '2026-02-28')) + $shop);

		if ($figures === null) {
			return;
		}

		$report = $figures['lost']['invoices'];
		pg_assert_same(array($lost, 0), array($report['totals']['goods_lost'], $report['months']['2026-02']['goods_lost']), 'from ' . $from);
		pg_assert_same(6000, $report['parts']['returns']['held'], 'the later unit stays in the cost of goods, from ' . $from);
		pg_assert_same($figures['returns_screen'], $report['parts']['returns']['unfit'], 'Returns of the same days, from ' . $from);
	}
}
