<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a gift card's money counts when the card is spent: the line of a
 * sold card is no sale, no cost and no profit in Profit and loss
 * (includes/erp/profit.php), in the order's own profit (order_profit.php) and
 * in Profitability (profitability.php), and the order paid with it counts in
 * full. Each shop is worked out by helpers/erp_gift_card_profit_run.php.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profitability.php');

const ERP_GIFT_CARD_TEST_CHAIR = 1;
const ERP_GIFT_CARD_TEST_CARD = 2;

// The figures of a shop selling a chair (cost 60.00) and a gift card; null
// where the run is not possible.
function erp_gift_card_test_shop($tables, $base = 'TRY')
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$shop = $tables + array(
		'base' => $base,
		'products' => array(
			array('id' => ERP_GIFT_CARD_TEST_CHAIR, 'name' => 'CHAIR', 'gift_card' => 0),
			array('id' => ERP_GIFT_CARD_TEST_CARD, 'name' => 'CARD', 'gift_card' => 1),
		),
		'erp_product_costs' => array(array('product_id' => ERP_GIFT_CARD_TEST_CHAIR, 'avg_cost' => 6000)),
	);

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_gift_card_profit_run.php') . ' ' . escapeshellarg(json_encode($shop)) . ' 2>&1', $lines);
	$figures = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($figures), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 400));

	return is_array($figures) ? $figures : null;
}

function erp_gift_card_test_order($id, $changes = array())
{
	return $changes + array('id' => $id, 'order_number' => 100 + $id, 'order_date' => strtotime('2026-03-0' . $id . ' 12:00:00 UTC'), 'total' => 10000);
}

function erp_gift_card_test_item($id, $order_id, $product_id, $changes = array())
{
	return $changes + array('id' => $id, 'order_id' => $order_id, 'product_id' => $product_id, 'price' => 10000);
}

// A card of 100.00 is sold, then pays for a chair of 100.00 that cost 60.00:
// sales 100, cost 60, profit 40, not 200, 60 and 140.
function test_erp_gift_card_sold_and_spent_counts_once()
{
	$figures = erp_gift_card_test_shop(array(
		'orders' => array(erp_gift_card_test_order(1), erp_gift_card_test_order(2, array('total' => 0, 'gift_card_discount' => 10000))),
		'order_items' => array(erp_gift_card_test_item(11, 1, ERP_GIFT_CARD_TEST_CARD), erp_gift_card_test_item(12, 2, ERP_GIFT_CARD_TEST_CHAIR)),
	));

	if ($figures === null) {
		return;
	}

	$all = $figures['all'];
	pg_assert_same(array(10000, 6000, 4000), array($all['revenue'], $all['cogs'], $all['net']), 'profit and loss');
	pg_assert_same(array('1' => 10000), $all['products'], 'the card has no product row');
	pg_assert_same(10000, $all['accounts'], 'nor does its buyer have a sale');
	pg_assert_same(0, $all['uncosted'], 'the card is no line without a cost');
	pg_assert_same(array(1, 10000), $all['orders'], 'the card\'s order is none of the orders counted');
	pg_assert_same(array(1, 10000), $figures['invoices']['orders'], 'nor of those said to be left out');

	pg_assert_same(array(0, 0, 0, 'final', array()), $figures['order'][1], 'the card\'s order');
	pg_assert_same(array(10000, 6000, 4000, 'final', array('item:12')), $figures['order'][2], 'the order the card paid');
	pg_assert_same(array('1' => array(10000, 6000, 4000)), $figures['profitability'], 'profitability');
	pg_assert_same(1, $figures['profitability_orders'], 'the card\'s order is none of its orders');
	pg_assert_same(0, $figures['again'], 'the pass has nothing to compute again');
}

// A card nobody spent is owed, not earned.
function test_erp_gift_card_never_spent_is_no_profit()
{
	$figures = erp_gift_card_test_shop(array(
		'orders' => array(erp_gift_card_test_order(1)),
		'order_items' => array(erp_gift_card_test_item(11, 1, ERP_GIFT_CARD_TEST_CARD)),
	));

	if ($figures === null) {
		return;
	}

	pg_assert_same(array(0, 0, 0), array($figures['all']['revenue'], $figures['all']['cogs'], $figures['all']['net']));
	pg_assert_same(array(0, 0), $figures['all']['orders']);
	pg_assert_same(array(0, 0, 0, 'final', array()), $figures['order'][1]);
	pg_assert_same(array(), $figures['profitability']);
}

// 30.00 of the card is spent: 30.00 counts.
function test_erp_gift_card_spent_in_part()
{
	$figures = erp_gift_card_test_shop(array(
		'orders' => array(erp_gift_card_test_order(1), erp_gift_card_test_order(2, array('total' => 7000, 'gift_card_discount' => 3000)),
			erp_gift_card_test_order(3, array('total' => 0, 'gift_card_discount' => 3000))),
		'order_items' => array(erp_gift_card_test_item(11, 1, ERP_GIFT_CARD_TEST_CARD), erp_gift_card_test_item(12, 2, ERP_GIFT_CARD_TEST_CHAIR),
			erp_gift_card_test_item(13, 3, ERP_GIFT_CARD_TEST_CHAIR, array('price' => 3000))),
	));

	if ($figures === null) {
		return;
	}

	pg_assert_same(array(13000, 12000, 1000), array($figures['all']['revenue'], $figures['all']['cogs'], $figures['all']['net']));
	pg_assert_same(3000, $figures['order'][3][0], 'the part spent counts in full in the order it pays');
}

// The money of a card given back was never a sale, so nothing comes off.
function test_erp_gift_card_refunded()
{
	foreach (array(10000, 4000) as $refunded) {
		$figures = erp_gift_card_test_shop(array(
			'orders' => array(erp_gift_card_test_order(1, array('refunded_amount' => $refunded)), erp_gift_card_test_order(2)),
			'order_items' => array(erp_gift_card_test_item(11, 1, ERP_GIFT_CARD_TEST_CARD), erp_gift_card_test_item(12, 2, ERP_GIFT_CARD_TEST_CHAIR)),
		));

		if ($figures === null) {
			return;
		}

		pg_assert_same(array(10000, 6000, 4000), array($figures['all']['revenue'], $figures['all']['cogs'], $figures['all']['net']), 'refunded ' . $refunded);
		pg_assert_same(array(0, 0, 0, 'final', array()), $figures['order'][1], 'the order refunded ' . $refunded);
	}
}

// A card of 100.00 and a chair of 100.00 with 20% tax, 20.00 off with a code
// and 5.00 shipping: the chair's 90.00 and the shipping are the sale, and half
// of the order given back halves them.
function test_erp_gift_card_beside_goods()
{
	foreach (array(0 => array(9500, 3500), 10150 => array(4750, -1250)) as $refunded => $expected) {
		$figures = erp_gift_card_test_shop(array(
			'orders' => array(erp_gift_card_test_order(1, array('subtotal' => 20000, 'discount' => 2000, 'tax' => 1800, 'shipping' => 500, 'total' => 20300, 'refunded_amount' => $refunded))),
			'order_items' => array(erp_gift_card_test_item(11, 1, ERP_GIFT_CARD_TEST_CARD, array('tax_rate' => 0)),
				erp_gift_card_test_item(12, 1, ERP_GIFT_CARD_TEST_CHAIR, array('tax_rate' => 20, 'tax_total' => 2000))),
		));

		if ($figures === null) {
			return;
		}

		pg_assert_same(array($expected[0], 6000, $expected[1]), array($figures['all']['revenue'], $figures['all']['cogs'], $figures['all']['net']), 'profit and loss, refunded ' . $refunded);
		pg_assert_same(array(1, $expected[0]), $figures['all']['orders'], 'the header figure, refunded ' . $refunded);
		pg_assert_same(array($expected[0], 6000, $expected[1], 'final', array('item:12')), $figures['order'][1], 'the order, refunded ' . $refunded);
		pg_assert_same(array('1' => array($expected[0], 6000, $expected[1])), $figures['profitability'], 'the chair bears it all, refunded ' . $refunded);
	}
}

// A refund that names its line is that line's own, in all three reports.
function test_erp_gift_card_beside_goods_refunded_by_line()
{
	foreach (array('lines:11=1' => 10000, 'lines:12=1' => 0, '' => 5000) as $notes => $revenue) {
		$figures = erp_gift_card_test_shop(array(
			'orders' => array(erp_gift_card_test_order(1, array('total' => 20000, 'refunded_amount' => 10000))),
			'order_items' => array(erp_gift_card_test_item(11, 1, ERP_GIFT_CARD_TEST_CARD), erp_gift_card_test_item(12, 1, ERP_GIFT_CARD_TEST_CHAIR)),
			'order_refunds' => array(array('id' => 1, 'order_id' => 1, 'amount_cents' => 10000, 'notes' => $notes)),
		));

		if ($figures === null) {
			return;
		}

		pg_assert_same($revenue, $figures['all']['revenue'], 'profit and loss, ' . $notes);
		pg_assert_same($revenue, $figures['order'][1][0], 'the order, ' . $notes);
		pg_assert_same($revenue, $figures['profitability']['1'][0] ?? 0, 'profitability, ' . $notes);
		pg_assert_same(0, $figures['again'], 'nothing to compute again');
	}
}

// The two orders invoiced: the same figures from the documents and from the
// orders, though the card's own stock move carries a cost.
function test_erp_gift_card_invoiced()
{
	$figures = erp_gift_card_test_shop(array(
		'orders' => array(erp_gift_card_test_order(1, array('erp_invoice_id' => 51, 'total' => 20000)), erp_gift_card_test_order(2, array('total' => 0, 'gift_card_discount' => 10000, 'erp_invoice_id' => 52))),
		'order_items' => array(erp_gift_card_test_item(11, 1, ERP_GIFT_CARD_TEST_CARD), erp_gift_card_test_item(12, 1, ERP_GIFT_CARD_TEST_CHAIR), erp_gift_card_test_item(13, 2, ERP_GIFT_CARD_TEST_CHAIR)),
		'erp_invoices' => array(array('id' => 51, 'issue_date' => '2026-03-01', 'currency' => 'TRY'), array('id' => 52, 'issue_date' => '2026-03-02', 'currency' => 'TRY')),
		'erp_invoice_items' => array(
			array('id' => 511, 'invoice_id' => 51, 'product_id' => ERP_GIFT_CARD_TEST_CARD, 'line_total' => 10000),
			array('id' => 512, 'invoice_id' => 51, 'product_id' => ERP_GIFT_CARD_TEST_CHAIR, 'line_total' => 10000),
			array('id' => 521, 'invoice_id' => 52, 'product_id' => ERP_GIFT_CARD_TEST_CHAIR, 'line_total' => 10000),
		),
		'erp_stock_moves' => array(
			array('id' => 1, 'invoice_id' => 51, 'line_id' => 511, 'product_id' => ERP_GIFT_CARD_TEST_CARD, 'kind' => 'sale', 'cost_total' => 70),
			array('id' => 2, 'invoice_id' => 51, 'line_id' => 512, 'product_id' => ERP_GIFT_CARD_TEST_CHAIR, 'kind' => 'sale', 'cost_total' => 5500),
			array('id' => 3, 'invoice_id' => 52, 'line_id' => 521, 'product_id' => ERP_GIFT_CARD_TEST_CHAIR, 'kind' => 'sale', 'cost_total' => 5500),
		),
	));

	if ($figures === null) {
		return;
	}

	$invoices = $figures['invoices'];
	pg_assert_same(array(20000, 11000, 9000), array($invoices['revenue'], $invoices['cogs'], $invoices['net']), 'profit and loss');
	pg_assert_same(array(0, 0), $invoices['orders'], 'no order is left out');
	pg_assert_same(array(10000, 5500, 4500, 'final', array('invoice:51')), $figures['order'][1], 'the order with the card');
	pg_assert_same(array('1' => array(20000, 11000, 9000)), $figures['profitability'], 'profitability says the same');
}

// A return document that takes the card back takes nothing off the sales; its
// line may name the card through the invoice line alone.
function test_erp_gift_card_returned_by_document()
{
	$figures = erp_gift_card_test_shop(array(
		'orders' => array(),
		'erp_invoices' => array(array('id' => 51, 'issue_date' => '2026-03-01', 'currency' => 'TRY'),
			array('id' => 53, 'issue_date' => '2026-03-05', 'currency' => 'TRY', 'doc_type' => 'return', 'parent_invoice_id' => 51)),
		'erp_invoice_items' => array(
			array('id' => 511, 'invoice_id' => 51, 'product_id' => ERP_GIFT_CARD_TEST_CARD, 'line_total' => 10000),
			array('id' => 512, 'invoice_id' => 51, 'product_id' => ERP_GIFT_CARD_TEST_CHAIR, 'line_total' => 10000),
			array('id' => 531, 'invoice_id' => 53, 'product_id' => 0, 'line_total' => 10000, 'parent_line_id' => 511),
		),
	));

	if ($figures === null) {
		return;
	}

	pg_assert_same(array(10000, 6000, 4000), array($figures['invoices']['revenue'], $figures['invoices']['cogs'], $figures['invoices']['net']));
}

// A shop in euros that charged the order in dollars (1 USD = 0.90 EUR), and
// whose gift card product has been deleted since: the card issued from the
// line still tells what it was.
function test_erp_gift_card_in_a_shop_abroad()
{
	$usd = array('charged_currency' => 'USD', 'charged_rate' => 0.9);
	$figures = erp_gift_card_test_shop(array(
		'products' => array(array('id' => ERP_GIFT_CARD_TEST_CHAIR, 'name' => 'CHAIR')),
		'orders' => array(erp_gift_card_test_order(1, array('total' => 20000) + $usd), erp_gift_card_test_order(2, array('total' => 0, 'gift_card_discount' => 10000) + $usd)),
		'order_items' => array(erp_gift_card_test_item(11, 1, ERP_GIFT_CARD_TEST_CARD), erp_gift_card_test_item(12, 1, ERP_GIFT_CARD_TEST_CHAIR), erp_gift_card_test_item(13, 2, ERP_GIFT_CARD_TEST_CHAIR)),
		'gift_cards' => array(array('id' => 1, 'order_id' => 1, 'order_item_id' => 11)),
	), 'EUR');

	if ($figures === null) {
		return;
	}

	pg_assert_same(array(18000, 12000, 6000), array($figures['all']['revenue'], $figures['all']['cogs'], $figures['all']['net']), 'profit and loss in euros');
	pg_assert_same(array(2, 18000), $figures['all']['orders'], 'the header figure');
	pg_assert_same(10000, $figures['order'][1][0], 'the order\'s revenue in its own dollars');
	pg_assert_same(18000, $figures['profitability'][1][0], 'profitability in euros');
}

// The fee the payment service took on a card's sale is a cost all the same:
// on the row of no product, never on the goods beside the card.
function test_erp_gift_card_fee_is_on_no_product()
{
	$profit = array('order_id' => 1, 'channel' => 'web', 'state' => 'estimate', 'revenue' => 10000, 'cost_product' => 6000, 'cost_payment' => 600);
	$rows = erp_profitability_split($profit, array(
		array('id' => 11, 'product_id' => ERP_GIFT_CARD_TEST_CARD, 'quantity' => 1, 'weight' => 20000, 'gift_card' => true),
		array('id' => 12, 'product_id' => ERP_GIFT_CARD_TEST_CHAIR, 'quantity' => 1, 'weight' => 10000),
	), array());

	pg_assert_same(array(0, ERP_GIFT_CARD_TEST_CHAIR), array_column($rows, 'product_id'));
	pg_assert_same(array(0, 10000), array_column($rows, 'revenue'));
	pg_assert_same(array(0, 6000), array_column($rows, 'cost_product'));
	pg_assert_same(array(400, 200), array_column($rows, 'cost_payment'));
	pg_assert_same(array(-400, 3800), array_column($rows, 'net'));

	// A card shipped by post alone: its shipping charge is the order's revenue.
	$rows = erp_profitability_split(array('order_id' => 2, 'revenue' => 500), array(array('id' => 13, 'product_id' => ERP_GIFT_CARD_TEST_CARD, 'quantity' => 1, 'weight' => 10000, 'gift_card' => true)), array());
	pg_assert_same(array(array(0, 500)), array_map(function ($row) {
		return array($row['product_id'], $row['net']);
	}, $rows));
}

// Stored profits of orders with a card are taken again once; every other
// order keeps its basis.
function test_erp_gift_card_order_has_a_basis_of_its_own()
{
	$order = array('status' => 'complete', 'total' => 10000);
	$before = erp_order_profit_basis($order);

	pg_assert_same($before, erp_order_profit_basis($order + array('has_gift_card' => false)));
	pg_assert_false($before === erp_order_profit_basis($order + array('has_gift_card' => true)));
	pg_assert_same(2, substr_count(pg_test_function_source('erp_order_profit_run'), 'erp_order_profit_with_gift_cards(erp_order_profit_with_costless(db_items('));
}

// The order's Profit card names no product cost where nothing has one.
function test_erp_gift_card_order_has_no_cost_line()
{
	pg_assert_same(array(), erp_order_profit_card_lines(array('cost_product' => 0), array(), false));
	pg_assert_same(1, count(erp_order_profit_card_lines(array('cost_product' => 0), array())));

	// The fee of the card's sale says what it is; beside goods it is any order's fee.
	$fee = array(array('kind' => 'payment', 'source' => 'gateway', 'amount' => 330));
	pg_assert_same(array(array('kind' => 'payment', 'amount' => 330, 'sources' => array('gateway', 'gift_card'))), erp_order_profit_card_lines(array('cost_payment' => 330), $fee, false));
	pg_assert_same(array('gateway'), erp_order_profit_card_lines(array('cost_payment' => 330), $fee)[1]['sources']);
	pg_assert_true(erp_order_profit_source_label('gift_card') !== '');
}

// An order the card paid, or paid a part of, whose goods come back: a return
// gives the card's part back beside the payment money, in a row of its own
// that orders.refunded_amount does not hold. The sale is undone all the same.
function test_erp_gift_card_part_given_back_is_no_sale()
{
	$back = function ($order_id, $cents, $type) {
		return array('order_id' => $order_id, 'amount_cents' => $cents, 'refund_type' => $type, 'notes' => 'Return request #' . $order_id);
	};

	$figures = erp_gift_card_test_shop(array(
		'orders' => array(
			erp_gift_card_test_order(1, array('total' => 0, 'gift_card_discount' => 12000, 'tax' => 2000)),
			erp_gift_card_test_order(2, array('total' => 7000, 'gift_card_discount' => 3000, 'refunded_amount' => 7000)),
			erp_gift_card_test_order(3, array('total' => 7000, 'gift_card_discount' => 3000, 'refunded_amount' => 1000)),
		),
		'order_items' => array(
			erp_gift_card_test_item(11, 1, ERP_GIFT_CARD_TEST_CHAIR, array('tax_total' => 2000, 'tax_rate' => 20)),
			erp_gift_card_test_item(12, 2, ERP_GIFT_CARD_TEST_CHAIR),
			erp_gift_card_test_item(13, 3, ERP_GIFT_CARD_TEST_CHAIR),
		),
		'order_refunds' => array($back(1, 6000, 'return_gift_card'), $back(2, 7000, 'return_manual'), $back(2, 3000, 'return_gift_card'), array('order_id' => 3, 'amount_cents' => 1000)),
	));

	if ($figures === null) {
		return;
	}

	pg_assert_same(5000, $figures['order'][1][0], 'half of an order the card paid whole');
	pg_assert_same(0, $figures['order'][2][0], 'the payment and the card\'s part, all of it');
	pg_assert_same(9000, $figures['order'][3][0], 'no part of the card went back');
	pg_assert_same(14000, $figures['all']['revenue'], 'profit and loss');
	pg_assert_same(14000, $figures['all']['orders'][1], 'the sum said beside it');
	pg_assert_same(0, $figures['again'], 'the pass has nothing to compute again');
}

// A return invoice and the card's part of its money are the same goods.
function test_erp_gift_card_part_given_back_and_credited_counts_once()
{
	$figures = erp_gift_card_test_shop(array(
		'orders' => array(erp_gift_card_test_order(1, array('total' => 0, 'gift_card_discount' => 20000, 'erp_invoice_id' => 5))),
		'order_items' => array(erp_gift_card_test_item(11, 1, ERP_GIFT_CARD_TEST_CHAIR, array('quantity' => 2))),
		'order_returns' => array(array('id' => 1, 'order_id' => 1, 'received_at' => 0)),
		'order_return_items' => array(array('return_id' => 1, 'order_item_id' => 11, 'quantity' => 1)),
		'order_refunds' => array(array('order_id' => 1, 'amount_cents' => 10000, 'refund_type' => 'return_gift_card', 'notes' => 'Return request #1')),
		'erp_invoices' => array(
			array('id' => 5, 'order_id' => 1, 'issue_date' => '2026-03-01', 'currency' => 'TRY', 'grand_total' => 20000, 'grand_total_base' => 20000),
			array('id' => 6, 'order_id' => 1, 'doc_type' => 'return', 'parent_invoice_id' => 5, 'issue_date' => '2026-03-05', 'currency' => 'TRY', 'grand_total' => 10000, 'grand_total_base' => 10000),
		),
		'erp_invoice_items' => array(
			array('id' => 51, 'invoice_id' => 5, 'product_id' => ERP_GIFT_CARD_TEST_CHAIR, 'quantity' => 2, 'line_total' => 20000),
			array('id' => 61, 'invoice_id' => 6, 'product_id' => ERP_GIFT_CARD_TEST_CHAIR, 'quantity' => 1, 'line_total' => 10000, 'parent_line_id' => 51),
		),
	));

	if ($figures === null) {
		return;
	}

	pg_assert_same(10000, $figures['order'][1][0]);
}

// An order discount is taken off the goods and never off a donation, so the
// donation's row holds what was given, as in Profit and loss.
function test_erp_profitability_order_discount_leaves_a_donation_whole()
{
	$products = array(
		array('id' => 1, 'name' => 'CHAIR'),
		array('id' => 3, 'name' => 'DONATION', 'selection_type' => 'donation'),
		array('id' => 4, 'name' => 'LAMP'),
	);
	$figures = erp_gift_card_test_shop(array(
		'config_text' => array('order_discount_donation_since' => '1700000000'),
		'products' => $products,
		'orders' => array(erp_gift_card_test_order(1, array('subtotal' => 32000, 'discount' => 3000, 'tax' => 1800, 'total' => 30800))),
		'order_items' => array(
			erp_gift_card_test_item(11, 1, 1, array('tax_total' => 2000, 'tax_rate' => 20)),
			erp_gift_card_test_item(12, 1, 3, array('price' => 2000, 'tax_rate' => 0)),
			erp_gift_card_test_item(13, 1, 4, array('price' => 20000, 'tax_rate' => 0)),
		),
	));

	if ($figures === null) {
		return;
	}

	pg_assert_same(array('4' => 18000, '1' => 9000, '3' => 2000), $figures['all']['products'], 'profit and loss');
	pg_assert_same(array('4' => 18000, '1' => 9000, '3' => 2000), array_map(function ($row) {
		return $row[0];
	}, $figures['profitability']), 'profitability');
}

// A marketplace names the line its discount is for: 20.00 off the lamp alone.
function test_erp_profitability_discount_of_a_marketplace_line_is_its_own()
{
	$worth = array(
		array('id' => 21, 'product_id' => 1, 'quantity' => 1.0, 'weight' => 10000),
		array('id' => 22, 'product_id' => 4, 'quantity' => 2.0, 'weight' => 12000, 'worth' => 10000),
	);

	pg_assert_same(array($worth[0] + array('worth' => 10000), array_replace($worth[1], array('worth' => 8000))),
		erp_profitability_lines_discounted($worth, array(21 => 10000, 22 => 10000), array(21 => 0, 22 => 2000)));
	pg_assert_same(array($worth[0] + array('worth' => 0)),
		erp_profitability_lines_discounted(array($worth[0]), array(21 => 0), array(21 => 0)), 'a line priced at nothing');
}

// Two chairs at 120.00 with 20.00 of tax inside each, and a card of 100.00; one
// chair and the card are refunded together by their lines, 220.00. The chair's
// part of it is its price, not the price with the tax added once more.
function test_erp_gift_card_and_goods_refunded_where_prices_hold_their_tax()
{
	$figures = erp_gift_card_test_shop(array(
		'marked' => true,
		'orders' => array(erp_gift_card_test_order(1, array('total' => 34000, 'tax' => 4000, 'prices_include_tax' => 1, 'refunded_amount' => 22000))),
		'order_items' => array(
			erp_gift_card_test_item(11, 1, ERP_GIFT_CARD_TEST_CHAIR, array('price' => 12000, 'quantity' => 2, 'tax_total' => 4000, 'tax_rate' => 20)),
			erp_gift_card_test_item(12, 1, ERP_GIFT_CARD_TEST_CARD, array('tax_rate' => 0)),
		),
		'order_refunds' => array(array('order_id' => 1, 'amount_cents' => 22000, 'notes' => 'lines:11=1,12=1')),
	));

	if ($figures === null) {
		return;
	}

	pg_assert_same(10000, $figures['all']['revenue'], 'profit and loss');
	pg_assert_same(10000, $figures['order'][1][0], 'the order\'s own profit');
}
