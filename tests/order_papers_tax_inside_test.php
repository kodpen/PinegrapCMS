<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a placed order's papers where the order's prices hold their tax
 * (orders.prices_include_tax): the tax is said as included and added to no
 * total on the receipt, its mail and plain text, My Account's order pages, the
 * printed pages and View Order; the export tells such orders apart; and a
 * return gives back a line's share of what was paid, in shops of several
 * countries. An order without the mark reads and gives back what it did.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_export.php');

function order_papers_tax_inside_test_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// The words follow the mark; the amount is the paper's own, HTML or text.
function test_order_papers_tax_inside_words()
{
	pg_assert_same('€21,10', pg_order_tax_words(0, 2110, '€21,10'), 'added: the amount alone');
	pg_assert_same('€21,10', pg_order_tax_words(null, '2110', '€21,10'), 'an order from before the column');
	pg_assert_same('€21,10 included', pg_order_tax_words('1', '2110', '€21,10'));
	pg_assert_same('<span>¥36</span> included', pg_order_tax_words(1, 3600, '<span>¥36</span>'), 'the paper\'s own HTML stays');
	pg_assert_same('€0,00', pg_order_tax_words(1, 0, '€0,00'), 'a buyer who paid no tax: nothing is inside');
	pg_assert_same('<span style="white-space: nowrap">€21,10 included</span>', pg_order_tax_words_html(1, 2110, '€21,10'), 'one line in a narrow column');
	pg_assert_same('€21,10', pg_order_tax_words_html(0, 2110, '€21,10'), 'added: as before');
}

// Orders by country: currency step, discount, lines (unit price, pieces, rate).
function order_papers_tax_inside_test_orders()
{
	return array(
		'Germany'            => array(1, 0, array(array(11900, 1, 19))),
		'Germany, discount'  => array(1, 1000, array(array(12900, 1, 19), array(499, 3, 7))),
		'United States'      => array(1, 777, array(array(1999, 3, 8.25))),
		'Japan'              => array(100, 30000, array(array(199900, 1, 10), array(98000, 3, 8))),
		'Japan, no discount' => array(100, 0, array(array(36700, 3, 10))),
		'Türkiye'            => array(1, 10000, array(array(549900, 1, 20), array(12345, 7, 10))),
		'Kuwait, untaxed'    => array(1, 500, array(array(3333, 3, 0))),
	);
}

// The lines as pg_return_refund_estimate() takes them, with the order's tax.
function order_papers_tax_inside_test_lines($order, $include)
{
	list($step, $discount, $rows) = $order;
	$amounts = array();
	$subtotal = 0;

	foreach ($rows as $index => $row) {
		$amounts[$index + 1] = array('amount' => $row[0] * $row[1], 'rate' => $row[2], 'tax' => 0);
		$subtotal += $row[0] * $row[1];
	}

	$lines = array();

	foreach (pg_order_line_taxes($amounts, $step, $include) as $id => $tax) {
		$amounts[$id]['tax'] = $tax;
		$row = $rows[$id - 1];
		$lines[$id] = array('price' => $row[0], 'quantity' => $row[1], 'tax_total' => $tax, 'tax_rate' => $row[2], 'donation' => false);
	}

	return array($lines, pg_order_charged_tax($amounts, $discount, $step, $include), $subtotal - $discount);
}

// Piece by piece or all at once, the refunds come to what was paid: the goods
// less the discount, with the tax inside and never on top.
function test_order_papers_tax_inside_returns_add_up_to_what_was_paid()
{
	foreach (order_papers_tax_inside_test_orders() as $name => $order) {
		list($step, $discount) = $order;

		foreach (array(0, 1) as $include) {
			list($lines, $tax, $paid) = order_papers_tax_inside_test_lines($order, $include);
			$paid += pg_order_tax_added($include, $tax);
			$all = array_map(function ($line) { return $line['quantity']; }, $lines);
			$earlier = array();
			$given = 0;

			foreach ($lines as $id => $line) {
				for ($piece = 0; $piece < $line['quantity']; $piece++) {
					$amount = pg_return_refund_estimate($lines, array($id => 1), $discount, $step, $tax, $earlier, $include);
					pg_assert_same(0, $amount % $step, $name . ': whole units');
					pg_assert_true(!$include || ($amount <= $line['price']), $name . ': no piece gives back more than its price');
					$given += $amount;
					$earlier[$id] = ($earlier[$id] ?? 0) + 1;
				}
			}

			pg_assert_same($paid, $given, $name . ', piece by piece, rule ' . $include);
			pg_assert_same($paid, pg_return_refund_estimate($lines, $all, $discount, $step, $tax, array(), $include), $name . ', all at once, rule ' . $include);
		}
	}
}

function test_order_papers_tax_inside_return_of_one_piece()
{
	$lines = array(1 => array('price' => 11900, 'quantity' => 2, 'tax_total' => 3800, 'tax_rate' => '19'));

	pg_assert_same(13800, pg_return_refund_estimate($lines, array(1 => 1), 0, 1, 3800), 'on top, as before');
	pg_assert_same(11900, pg_return_refund_estimate($lines, array(1 => 1), 0, 1, 3800, array(), 1), 'inside: the price paid');
	pg_assert_same(11900, pg_return_refund_estimate($lines, array(1 => 1), 0, 1, null, array(), 1), 'the order\'s tax not known');
	pg_assert_contains('pg_return_refunded_quantities((int) $order[\'id\'], (int) $return[\'id\']), $order[\'prices_include_tax\'] ?? 0)',
		order_papers_tax_inside_test_source('includes/fn/returns.php'), 'the plan hands the order\'s own mark');
}

// Every paper asks the order for its rule; none asks the setting, and no
// total takes the tax without asking.
function test_order_papers_tax_inside_papers_ask_the_order()
{
	foreach (array(
		'get_order_receipt.php' => 4,
		'get_order_receipt_in_plain_text.php' => 2,
		'get_view_order_screen_content.php' => 4,
	) as $file => $totals) {
		$source = order_papers_tax_inside_test_source($file);

		pg_assert_same(1, substr_count($source, 'pg_order_include_tax($order_id)'), $file . ' reads the order\'s mark once');
		pg_assert_same($totals, substr_count($source, '$include_tax ? 0 : '), $file . ': every total asks it');
		pg_assert_same(0, preg_match('/\+=? *\$(grand_tax|tax|payment_period\[\'tax\'\]);/', $source), $file . ': no tax is added unasked');
	}

	foreach (array('view_order.php', 'print_order.php', 'order_invoice_print.php', 'includes/fn/widgets.php') as $file) {
		pg_assert_same(1, substr_count(order_papers_tax_inside_test_source($file), 'pg_order_tax_words('), $file);
	}

	foreach (array('get_order_receipt.php', 'get_order_receipt_in_plain_text.php', 'get_view_order_screen_content.php', 'view_order.php', 'print_order.php',
		'order_invoice_print.php', 'includes/fn/order_export.php', 'includes/fn/order_list.php', 'includes/fn/returns.php') as $file) {
		pg_assert_false(strpos(order_papers_tax_inside_test_source($file), 'pg_prices_include_tax('), $file . ' never asks the setting');
	}
}

// The file says which orders hold their tax only once one of them does, in a
// column after all others.
function test_order_papers_tax_inside_export_names_the_rule()
{
	$look = array('currency' => false, 'billing' => array('Colour'));

	pg_assert_same('order_note', array_slice(pg_order_export_order_headings($look), -1)[0], 'no order holds its tax: the file is as before');
	pg_assert_same(array('order_note', 'prices_include_tax'), array_slice(pg_order_export_order_headings($look + array('include_tax' => true)), -2));

	$source = order_papers_tax_inside_test_source('includes/fn/order_export.php');
	pg_assert_same(1, substr_count($source, "!empty(\$look['include_tax']) ? array(\$order['prices_include_tax'] ? 'yes' : 'no') : array()"), 'its cell');
	// A line's tax after the discount is worked out by the order's rule.
	pg_assert_contains("\$order['prices_include_tax'] ?? 0)", $source);
	pg_assert_contains("\$order['prices_include_tax'] ?? 0)", order_papers_tax_inside_test_source('includes/fn/order_list.php'));
}
