<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product whose stock count a supplier feed writes
 * (includes/erp/stock.php): the units are the supplier's, so they are worth
 * nothing in the shop's stock and weigh nothing in its average cost.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');

function test_erp_stock_supplier_units_are_worth_nothing_to_the_shop()
{
	$row = array('inventory' => '1', 'inventory_quantity' => '40', 'closed_quantity' => 2, 'avg_cost' => '33000');

	pg_assert_same(42 * 33000, erp_stock_worth($row)['total'], 'the shop\'s own units');
	pg_assert_same(array('units' => 0, 'closed_units' => 0, 'sale' => 0, 'closed' => 0, 'total' => 0), erp_stock_worth($row + array('supplier_held' => true)), 'the supplier\'s');
	pg_assert_same(42 * 33000, erp_stock_worth($row + array('supplier_held' => false))['total']);
}

// The quantity each product's next purchase is averaged with.
function erp_stock_supplier_units_basis(array $shop)
{
	$answer = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_stock_supplier_units_run.php') . ' ' . escapeshellarg(json_encode($shop)) . ' 2>&1');
	$units = json_decode((string) $answer, true);
	pg_assert_true(is_array($units), (string) $answer);

	return array_map('floatval', (array) $units);
}

// The average erp_stock_record() works out for a purchase of one.
function erp_stock_supplier_units_average($basis, $average, $price)
{
	return (int) round((($basis * $average) + $price) / ($basis + 1));
}

function test_erp_stock_supplier_units_sold_are_not_averaged()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$move = function ($product, $quantity, $kind = 'purchase', $direction = 'in', $more = array()) {
		return $more + array('product_id' => $product, 'invoice_id' => 1, 'kind' => $kind, 'direction' => $direction, 'quantity' => $quantity);
	};
	$item = function ($order, $product, $quantity, $more = array()) {
		return array('order_id' => $order, 'product_id' => $product, 'quantity' => $quantity) + $more;
	};

	// Two orders for one table each, the first bought at 330: the second one's
	// bill of 400 is about to be entered, 40 stand at the supplier.
	$shop = array(
		'products' => array(array('id' => 7, 'inventory_quantity' => 40)),
		'supplier_feed_items' => array(array('product_id' => 7)),
		'orders' => array(array('id' => 1), array('id' => 2, 'status' => 'exported')),
		'order_items' => array($item(1, 7, 1), $item(2, 7, 1)),
		'erp_invoices' => array(array('id' => 1)),
		'erp_stock_moves' => array($move(7, 1)),
	);
	$basis = erp_stock_supplier_units_basis($shop)[7];
	pg_assert_same(0.0, $basis, 'all that was bought is sold');
	pg_assert_same(40000, erp_stock_supplier_units_average($basis, 33000, 40000), 'the second order is costed at its own bill');
	pg_assert_same(40000, erp_stock_supplier_units_average($basis, 33167, 40000), 'an average stored over the supplier\'s count is set anew by one purchase');

	// The same shop once the product follows no item: the count is its own.
	foreach (array(array('active' => 0), array('dismissed' => 1)) as $left) {
		$own = array('supplier_feed_items' => array(array('product_id' => 7) + $left)) + $shop;
		pg_assert_same(40.0, erp_stock_supplier_units_basis($own)[7]);
	}

	// What is bought and not sold yet still weighs in the average.
	$products = array();
	$followed = array();
	foreach (range(1, 8) as $id) {
		$products[] = array('id' => $id, 'inventory_quantity' => 40);
		$followed[] = array('product_id' => $id);
	}

	pg_assert_same(array(1 => 2.0, 2 => 3.0, 3 => 1.0, 4 => 5.0, 5 => 3.0, 6 => 2.0, 7 => 4.0, 8 => 0.0), erp_stock_supplier_units_basis(array(
		'products' => $products,
		'supplier_feed_items' => $followed,
		'orders' => array(array('id' => 1), array('id' => 2, 'status' => 'cancelled'), array('id' => 3)),
		'order_items' => array(
			$item(1, 1, 3, array('id' => 11)),
			$item(2, 2, 2, array('id' => 12)), $item(1, 2, 2, array('id' => 13, 'saved_for_later' => 1)),
			$item(1, 90, 2, array('id' => 14)),
			$item(3, 5, 4, array('id' => 15)),
			$item(1, 6, 1, array('id' => 16)),
			$item(3, 8, 9, array('id' => 17)),
		),
		'order_item_components' => array(array('order_item_id' => 14, 'product_id' => 3, 'quantity' => 2)),
		'order_refunds' => array(array('order_id' => 3)),
		'given_back' => array(3 => array(15 => array('refunded' => 2, 'returned' => 1))),
		'to_send' => array(3 => array(15 => array('refunded' => 1))),
		'erp_invoices' => array(array('id' => 1), array('id' => 2, 'order_id' => 1)),
		'erp_stock_moves' => array(
			$move(1, 5),
			$move(2, 3),
			$move(3, 5),
			// One bought invoice cancelled, one unit sent back to the supplier.
			$move(4, 6), $move(4, 9, 'purchase', 'in', array('id' => 40)), $move(4, 9, 'cancel', 'out', array('reverses_id' => 40)), $move(4, 1, 'purchase_return', 'out'),
			// Four ordered: one came back, one was refunded before it left.
			$move(5, 5),
			// The order's own invoice says the same sale again.
			$move(6, 3), $move(6, 1, 'sale', 'out', array('invoice_id' => 2)),
			// A typed invoice sold three, one came back, and one more was cancelled.
			$move(7, 6), $move(7, 3, 'sale', 'out'), $move(7, 1, 'sales_return', 'in'), $move(7, 2, 'sale', 'out', array('id' => 70)), $move(7, 2, 'cancel', 'in', array('reverses_id' => 70)),
			$move(8, 1),
		),
	)));
}

// Four ordered, three sent, the fourth refunded by a return before it left.
function test_erp_stock_supplier_units_a_returned_unit_that_never_left_counts_once()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	pg_assert_same(array(5 => 2.0), erp_stock_supplier_units_basis(array(
		'products' => array(array('id' => 5, 'inventory_quantity' => 40)),
		'supplier_feed_items' => array(array('product_id' => 5)),
		'orders' => array(array('id' => 3)),
		'order_items' => array(array('id' => 15, 'order_id' => 3, 'product_id' => 5, 'quantity' => 4)),
		'order_refunds' => array(array('order_id' => 3)),
		'given_back' => array(3 => array(15 => array('refunded' => 0, 'returned' => 1, 'unsent' => 1))),
		'to_send' => array(3 => array(15 => array('refunded' => 1))),
		'erp_invoices' => array(array('id' => 1)),
		'erp_stock_moves' => array(array('product_id' => 5, 'invoice_id' => 1, 'kind' => 'purchase', 'direction' => 'in', 'quantity' => 5)),
	)));
}

function test_erp_stock_supplier_units_are_known_by_the_followed_item()
{
	// One function answers; every reader of the count as the shop's goods asks it.
	foreach (array(
		'erp/stock.php'                  => 'pg_stock_supplier_held(',
		'erp/stock_plan.php'             => 'pg_stock_supplier_held($in_stock)',
		'erp/api_stock_plan.php'         => 'pg_stock_supplier_held($in_stock)',
		'erp/stock_count_value.php'      => "pg_stock_supplier_held_where('c.product_id')",
		'erp/profit_goods_lost.php'      => "pg_stock_supplier_held_where('m.product_id')",
		'dashboard/widgets/widget_9.php' => 'pg_stock_supplier_held_where()',
		'fn/stock_closed_report.php'     => 'pg_stock_supplier_held_where()',
	) as $file => $call) {
		pg_assert_contains($call, pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/' . $file), $file);
	}

	pg_assert_contains("\$rows[\$index]['supplier_held'] = isset(\$held[(int) \$row['product_id']]);", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/stock.php'), 'the stock screen and the accountant\'s pack read it');

	$pack = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/accountant.php');
	pg_assert_contains("\$sheets['stock_supplier'] = array('title' => lang('At the supplier')", $pack, 'the products left out have a sheet');
	pg_assert_contains('erp_stock_supplier_note(count($supplier_rows))', $pack, 'and a line in the Summary');
	pg_assert_contains('href="erp_stock.php?show=supplier">\' . h(erp_stock_supplier_note($supplier_count))', pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_stock.php'), 'the line opens the list');
}

function test_erp_stock_supplier_units_are_not_dead_stock()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_plan.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/api_stock_plan.php');

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/api_stock_plan.php') . pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/stock_plan.php');
	pg_assert_contains("isset(\$ctx['supplier_held'][(int) \$row['product_id']]) ? 0 : \$stock", $source);
	pg_assert_same(array('dead' => false, 'value' => null), erp_stock_plan_dead(0, '2025-01-01', '2024-01-01', '2026-12-24', 90, 33000));
}

// Two orders on one invoice: their goods left with them, so the moves of the
// invoice, which names its orders on the lines alone, take nothing more.
function test_erp_stock_supplier_units_an_invoice_of_several_orders_counts_once()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$shop = array(
		'products' => array(array('id' => 7, 'inventory_quantity' => 40)),
		'supplier_feed_items' => array(array('product_id' => 7)),
		'orders' => array(array('id' => 1), array('id' => 2)),
		'order_items' => array(array('order_id' => 1, 'product_id' => 7, 'quantity' => 2), array('order_id' => 2, 'product_id' => 7, 'quantity' => 1)),
		'erp_invoices' => array(array('id' => 1), array('id' => 2)),
		'erp_invoice_items' => array(array('invoice_id' => 2, 'order_id' => 1), array('invoice_id' => 2, 'order_id' => 2)),
		'erp_stock_moves' => array(
			array('product_id' => 7, 'invoice_id' => 1, 'kind' => 'purchase', 'direction' => 'in', 'quantity' => 10),
			array('product_id' => 7, 'invoice_id' => 2, 'kind' => 'sale', 'direction' => 'out', 'quantity' => 2),
			array('product_id' => 7, 'invoice_id' => 2, 'kind' => 'sale', 'direction' => 'out', 'quantity' => 1),
		),
	);
	pg_assert_same(7.0, erp_stock_supplier_units_basis($shop)[7], 'ten bought, three sold');

	$shop['erp_invoice_items'] = array(array('invoice_id' => 2, 'order_id' => 0));
	pg_assert_same(4.0, erp_stock_supplier_units_basis($shop)[7], 'a typed invoice sold three more');
}
