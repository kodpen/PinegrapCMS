<?php
/**
 * Pinegrap CMS — goods lost and goods sent again at a supplier feed's price.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_goods_report.php');

function erp_profit_feed_price_test_time($day)
{
	return strtotime($day . ' 12:00:00 UTC');
}

/**
 * A shop in lira whose dollar is 0.5 to the lira: product 1 was never bought
 * with a purchase invoice and its feed says USD 41.00, so 82.00. Three are
 * sold in March for 200.00 each, on an invoice. Product 3 is a set of two of
 * product 1, product 4 has neither an average nor a feed.
 *
 * @param array $changes tables to add or replace
 * @return array|null null where the run is not possible
 */
function erp_profit_feed_price_test_shop($changes = array())
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite') || !class_exists('ZipArchive')) {
		return null;
	}

	$shop = $changes + array(
		'base' => 'TRY',
		'sent_again' => true,
		'lost' => array('2026-01-01', '2026-12-31'),
		'products' => array(array('id' => 1, 'name' => 'FED'), array('id' => 3, 'name' => 'SET', 'bundle' => 1), array('id' => 4, 'name' => 'NEW')),
		'product_bundle_items' => array(array('bundle_id' => 3, 'product_id' => 1, 'quantity' => 2)),
		'currencies' => array(array('code' => 'USD', 'exchange_rate' => 0.5)),
		'supplier_feed_items' => array(array('id' => 1, 'product_id' => 1, 'buy_price' => 4100, 'currency' => 'USD', 'changed_at' => 100)),
		'orders' => array(array('id' => 1, 'order_number' => 101, 'order_date' => erp_profit_feed_price_test_time('2026-03-05'), 'total' => 60000, 'erp_invoice_id' => 21)),
		'order_items' => array(array('id' => 11, 'order_id' => 1, 'product_id' => 1, 'quantity' => 3, 'price' => 20000, 'stock_taken' => 3)),
		'erp_invoices' => array(array('id' => 21, 'issue_date' => '2026-03-06', 'currency' => 'TRY', 'grand_total' => 60000, 'grand_total_base' => 60000)),
		'erp_invoice_items' => array(array('id' => 31, 'invoice_id' => 21, 'product_id' => 1, 'quantity' => 3, 'line_total' => 60000)),
	);

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_gift_card_profit_run.php') . ' ' . escapeshellarg(json_encode($shop)) . ' 2>&1', $lines);
	$figures = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($figures), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 500));

	return is_array($figures) ? $figures : null;
}

// Cost of goods sold, goods lost, goods sent again, the lines without a cost,
// the estimated ones, those at a supplier's price, and how often the feeds
// were read.
function erp_profit_feed_price_test_read($figures)
{
	$report = $figures['lost']['invoices'];

	return array((int) $report['totals']['cogs'], (int) $report['totals']['goods_lost'], (int) $report['totals']['goods_sent_again'],
		$report['uncosted'], $report['estimated_lines'], $report['supplier_lines'], $report['feed_reads']);
}

// One of the three back in April, not fit for sale; the return invoice of it.
function erp_profit_feed_price_test_return($invoiced = true, $return = array())
{
	$shop = array(
		'order_returns' => array($return + array('id' => 5, 'order_id' => 1, 'received_at' => erp_profit_feed_price_test_time('2026-04-10'))),
		'order_return_items' => array(array('id' => 7, 'return_id' => 5, 'order_item_id' => 11, 'quantity' => 1, 'fit_quantity' => $return ? null : 0)),
	);

	return $shop + (!$invoiced ? array() : array(
		'erp_invoices' => array(
			array('id' => 21, 'issue_date' => '2026-03-06', 'currency' => 'TRY', 'grand_total' => 60000, 'grand_total_base' => 60000),
			array('id' => 22, 'doc_type' => 'return', 'parent_invoice_id' => 21, 'issue_date' => '2026-04-12', 'currency' => 'TRY', 'grand_total' => 20000, 'grand_total_base' => 20000),
		),
		'erp_invoice_items' => array(
			array('id' => 31, 'invoice_id' => 21, 'product_id' => 1, 'quantity' => 3, 'line_total' => 60000),
			array('id' => 32, 'invoice_id' => 22, 'product_id' => 1, 'quantity' => 1, 'line_total' => 20000, 'parent_line_id' => 31),
		),
	));
}

function test_erp_profit_feed_price_of_an_unfit_return_is_counted_once()
{
	$figures = erp_profit_feed_price_test_shop(erp_profit_feed_price_test_return());

	if ($figures === null) {
		return;
	}

	// Three went out at 82.00; the return invoice takes one out of the cost of
	// goods sold and the lost one is in the goods lost: 246.00 in all.
	pg_assert_same(array(16400, 8200, 0, 0, 3, 3, 1), erp_profit_feed_price_test_read($figures));
	pg_assert_same(40000 - 24600, $figures['lost']['invoices']['totals']['net'], 'paid for two, three gone');
	pg_assert_same(array(8200, 0, 1, 0, 0, 0), $figures['returns_goods'], 'Returns shows the same');
	pg_assert_same($figures['lost']['all']['supplier_lines'], $figures['api']['supplier_cost_lines'], 'the API counts the line');
	pg_assert_same(8200, $figures['api']['totals']['goods_lost']);
	pg_assert_contains('supplier\'s list price', html_entity_decode($figures['workbook'], ENT_QUOTES), 'the workbook says so');

	// Without a return invoice the sale holds the cost of all three.
	$figures = erp_profit_feed_price_test_shop(erp_profit_feed_price_test_return(false));
	pg_assert_same(array(24600, 0, 0, 0, 1, 1, 1), erp_profit_feed_price_test_read($figures), 'the sale still holds it');
	pg_assert_same(8200, $figures['lost']['invoices']['parts']['returns']['held']);
}

function test_erp_profit_feed_price_of_a_refund_without_the_goods()
{
	$never = array('received_at' => 0, 'refunded_at' => erp_profit_feed_price_test_time('2026-04-10'), 'status' => 'refunded');
	$figures = erp_profit_feed_price_test_shop(erp_profit_feed_price_test_return(true, $never));

	if ($figures === null) {
		return;
	}

	pg_assert_same(array(16400, 8200, 0, 0, 3, 3, 1), erp_profit_feed_price_test_read($figures));
	pg_assert_same(array(0, 0, 0, 8200, 0, 1), $figures['returns_goods']);
}

// The free order that follows the first, its one line changed by $line.
function erp_profit_feed_price_test_again($line = array())
{
	return array(
		'orders' => array(
			array('id' => 1, 'order_number' => 101, 'order_date' => erp_profit_feed_price_test_time('2026-03-05'), 'total' => 60000, 'erp_invoice_id' => 21),
			array('id' => 2, 'order_number' => 102, 'order_date' => erp_profit_feed_price_test_time('2026-04-10'), 'total' => 0, 'follows_order_id' => 1, 'follows_kind' => 'resend_broken'),
		),
		'order_items' => array(
			array('id' => 11, 'order_id' => 1, 'product_id' => 1, 'quantity' => 3, 'price' => 20000, 'stock_taken' => 3),
			$line + array('id' => 12, 'order_id' => 2, 'product_id' => 1, 'quantity' => 1, 'price' => 0, 'stock_taken' => 1),
		),
	);
}

function test_erp_profit_feed_price_of_goods_sent_again()
{
	$figures = erp_profit_feed_price_test_shop(erp_profit_feed_price_test_again());

	if ($figures === null) {
		return;
	}

	pg_assert_same(array(24600, 0, 8200, 0, 2, 2, 1), erp_profit_feed_price_test_read($figures));
	pg_assert_same(60000 - 32800, $figures['lost']['invoices']['totals']['net']);
}

// The sale of a set of theirs counts as without a cost: so do its parts.
function test_erp_profit_feed_price_is_not_for_the_part_of_a_set()
{
	$parts = array('order_item_components' => array(array('id' => 41, 'order_id' => 2, 'order_item_id' => 12, 'product_id' => 1, 'quantity' => 2, 'stock_taken' => 2)));
	$again = erp_profit_feed_price_test_again(array('product_id' => 3, 'stock_taken' => null));
	$figures = erp_profit_feed_price_test_shop($again + $parts);

	if ($figures === null) {
		return;
	}

	pg_assert_same(array(24600, 0, 0, 1, 1, 1, 1), erp_profit_feed_price_test_read($figures), 'sent again');

	// The same set sold, back and not fit for sale.
	$back = array(
		'order_returns' => array(array('id' => 5, 'order_id' => 2, 'received_at' => erp_profit_feed_price_test_time('2026-05-10'))),
		'order_return_items' => array(array('id' => 7, 'return_id' => 5, 'order_item_id' => 12, 'quantity' => 1, 'fit_quantity' => 0)),
	);
	$again['orders'][1] = array('follows_order_id' => 0, 'follows_kind' => '', 'total' => 50000) + $again['orders'][1];
	$figures = erp_profit_feed_price_test_shop($again + $parts + $back);
	pg_assert_same(array(24600, 0, 0, 1, 1, 1, 1), erp_profit_feed_price_test_read($figures), 'lost');
	pg_assert_same(array(0, 2, 0, 0, 0, 0), $figures['returns_goods'], 'and on Returns');
}

// What a feed's product holds there is the supplier's.
function test_erp_profit_feed_price_is_not_for_counts_and_short_picks()
{
	$may = erp_profit_feed_price_test_time('2026-05-02');
	$figures = erp_profit_feed_price_test_shop(array(
		'erp_stock_counts' => array(array('id' => 1, 'applied_at' => $may)),
		'erp_stock_count_items' => array(array('count_id' => 1, 'product_id' => 1, 'counted' => 7, 'system_before' => 10)),
	));

	if ($figures === null) {
		return;
	}

	pg_assert_same(array(24600, 0, 0, 1, 1, 1, 1), erp_profit_feed_price_test_read($figures), 'a count has no cost');

	$figures = erp_profit_feed_price_test_shop(array('stock_moves' => array(array('product_id' => 1, 'delta' => -1, 'reason' => 'barcode', 'created_at' => $may))));
	pg_assert_same(array(24600, 0, 0, 0, 1, 1, 1), erp_profit_feed_price_test_read($figures), 'a short pick');
}

function test_erp_profit_feed_price_of_a_lost_line()
{
	$line = array('product_id' => 1, 'units' => 3, 'cost' => 0, 'lost' => 0);

	pg_assert_same(array('cost' => 8200, 'lost' => 24600, 'supplier' => true, 'product_id' => 1, 'units' => 3), pg_return_goods_line_fed($line, array(1 => 82000000), 1));
	pg_assert_same($line, pg_return_goods_line_fed($line, array(2 => 82000000), 1), 'no feed has it');
	pg_assert_same($line + array('part' => true), pg_return_goods_line_fed($line + array('part' => true), array(1 => 82000000), 1), 'a part of a set');
	pg_assert_same(array('cost' => 50, 'lost' => 150) + $line, pg_return_goods_line_fed(array('cost' => 50, 'lost' => 150) + $line, array(1 => 82000000), 1), 'it has an average');
}
