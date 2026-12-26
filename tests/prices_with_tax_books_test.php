<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the books of an order whose prices hold their tax
 * (orders.prices_include_tax): its ERP invoice, the parts given back of it,
 * the Order Report, the sales report of the API, a goal, the best sellers, the
 * One-Stop Shop Report and the profit read one sale alike, under either rule,
 * by the order's own mark; and a line's unit price rounded to the hundredth
 * leaves the line's amount whole on a document and in what is sent out.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync.php');

// name => currency, its rate to the books' euro, discount, shipping, surcharge,
// gift card, lines (unit price, pieces, rate, donation). Whether a discount
// spares a donation is asked of the database: such an order is read in the
// run of its own only.
function prices_with_tax_books_test_orders($donations = false)
{
	return ($donations ? array('a donation beside it' => array('', 0, 777, 0, 0, 0, array(array(1999, 3, 20), array(5000, 1, 0, true), array(333, 7, 20)))) : array()) + array(
		'one line'                 => array('', 0, 0, 0, 0, 0, array(array(12900, 1, 20))),
		'no even unit price'       => array('', 0, 0, 0, 0, 0, array(array(10000, 1, 19), array(9990, 2, 20), array(1000, 3, 19))),
		'many small pieces'        => array('', 0, 0, 0, 0, 0, array(array(10, 100, 19))),
		'two rates and a discount' => array('', 0, 1000, 0, 0, 0, array(array(12900, 1, 19), array(499, 3, 7))),
		'charges and a gift card'  => array('', 0, 500, 990, 150, 2000, array(array(3995, 1, 20), array(1250, 2, 10))),
		'an untaxed buyer'         => array('', 0, 300, 700, 0, 0, array(array(10084, 1, 0), array(840, 3, 0))),
		'everything discounted'    => array('', 0, 5997, 0, 0, 0, array(array(1999, 3, 20))),
		'yen'                      => array('JPY', 0.0061, 30000, 0, 0, 0, array(array(199900, 1, 10), array(98000, 3, 8))),
		'dinar'                    => array('KWD', 2.95, 100, 0, 0, 0, array(array(3333, 3, 5))),
		'dollar'                   => array('USD', 0.9137, 250, 0, 0, 0, array(array(4999, 2, 20), array(1099, 1, 10))),
	);
}

// The order as the checkout places it: its row and its lines.
function prices_with_tax_books_test_placed($order, $include, $id = 1)
{
	list($currency, $rate, $discount, $shipping, $surcharge, $gift_card, $rows) = $order;
	$step = pg_currency_minor_step(($currency !== '') ? $currency : 'EUR');
	$amounts = array();

	foreach ($rows as $index => $row) {
		$amounts[$index + 1] = array('amount' => $row[0] * $row[1], 'rate' => $row[2], 'tax' => 0, 'donation' => !empty($row[3]));
	}

	foreach (pg_order_line_taxes($amounts, $step, $include) as $index => $tax) {
		$amounts[$index]['tax'] = $tax;
	}

	$subtotal = array_sum(array_column($amounts, 'amount'));
	$tax = pg_order_charged_tax($amounts, $discount, $step, $include);
	$placed = array(
		'id' => $id, 'order_number' => 100 + $id, 'status' => 'complete', 'order_date' => strtotime('2026-03-10 12:00:00 UTC'), 'billing_country' => 'DE',
		'subtotal' => $subtotal, 'discount' => $discount, 'tax' => $tax, 'shipping' => $shipping, 'surcharge' => $surcharge, 'gift_card_discount' => $gift_card,
		'total' => $subtotal - $discount + pg_order_tax_added($include, $tax) + $shipping + $surcharge - $gift_card,
		'charged_currency' => $currency, 'charged_rate' => $rate, 'prices_include_tax' => $include,
	);
	$items = array();

	foreach ($rows as $index => $row) {
		$items[] = array(
			'id' => $id * 100 + $index + 1, 'order_id' => $id, 'product_id' => $id * 100 + $index + 1, 'product_name' => 'Item', 'price' => $row[0], 'quantity' => $row[1],
			'tax_total' => $amounts[$index + 1]['tax'], 'tax_rate' => number_format($row[2], 3, '.', ''), 'tax_country' => 'DE',
		);
	}

	return array($placed, $items, $rows, $step);
}

// The invoice's lines as erp_order_lines() makes them.
function prices_with_tax_books_test_invoice($placed, $items, $rows, $charges_taxed = false)
{
	foreach ($items as $index => $item) {
		$items[$index] += array('short_description' => '', 'product_tax_rate' => null, 'product_selection_type' => empty($rows[$index][3]) ? '' : 'donation');
	}

	// A row without an id asks the database for nothing.
	return erp_order_lines(array('id' => 0) + $placed, $items, $charges_taxed);
}

// The invoice comes to what was paid, line by line, under either rule.
function test_prices_with_tax_books_invoice_is_what_was_paid()
{
	foreach (prices_with_tax_books_test_orders() as $name => $order) {
		foreach (array(0, 1) as $include) {
			foreach (array(false, true) as $charges_taxed) {
				$say = $name . ', rule ' . $include . ($charges_taxed ? ', taxed charges' : '');
				list($placed, $items, $rows, $step) = prices_with_tax_books_test_placed($order, $include);
				$built = prices_with_tax_books_test_invoice($placed, $items, $rows, $charges_taxed);
				$totals = $built['totals'];
				$goods = array_slice($built['lines'], 0, count($items));

				pg_assert_same($placed['total'] + $placed['gift_card_discount'], $totals['grand_total'], $say . ': the total');
				pg_assert_same($totals['grand_total'], $totals['subtotal'] - $totals['discount_total'] + $totals['tax_total'], $say . ': the figures add up');
				pg_assert_same($placed['tax'], (int) array_sum(array_column($goods, 'tax_total')), $say . ': the goods hold the order\'s tax');
				pg_assert_same($placed['subtotal'] - $placed['discount'] - ($include ? $placed['tax'] : 0),
					array_sum(array_column($goods, 'line_total')) - array_sum(array_column($goods, 'discount_amount')), $say . ': the goods without tax');

				foreach ($goods as $index => $line) {
					$paid = $line['line_total'] - $line['discount_amount'] + $line['tax_total'];
					pg_assert_true(($line['discount_amount'] >= 0) && ($line['line_total'] >= $line['discount_amount']), $say . ': no line below zero');
					pg_assert_same(0, $paid % $step, $say . ': whole units');
					pg_assert_true(!$include || ($paid <= $items[$index]['price'] * $items[$index]['quantity']), $say . ': no line above its price');
				}
			}
		}
	}
}

// A price without its tax that is no whole hundredth: the line keeps its
// amount, and its unit price is the nearest hundredth.
function test_prices_with_tax_books_unit_prices()
{
	foreach (array(
		array(12900, 1, 20, 10750, 10750),
		array(9990, 1, 20, 8325, 8325),
		array(10000, 1, 19, 8403, 8403),
		array(1000, 3, 19, 840, 2521),
		array(10, 100, 19, 8, 840),
	) as $case) {
		list($placed, $items, $rows) = prices_with_tax_books_test_placed(array('', 0, 0, 0, 0, 0, array(array($case[0], $case[1], $case[2]))), 1);
		$line = prices_with_tax_books_test_invoice($placed, $items, $rows)['lines'][0];

		pg_assert_same(array($case[3], $case[4]), array($line['unit_price'], $line['line_total']), $case[0] . ' at ' . $case[2]);
		pg_assert_same($case[0] * $case[1], $line['line_total'] + $line['tax_total']);
	}
}

// The mark decides, also for a line written without its rate.
function test_prices_with_tax_books_rate_worked_out()
{
	list($placed, $items, $rows) = prices_with_tax_books_test_placed(array('', 0, 0, 0, 0, 0, array(array(11900, 1, 19))), 1);
	$items[0]['tax_rate'] = null;
	pg_assert_same(19.0, (float) prices_with_tax_books_test_invoice($placed, $items, $rows)['lines'][0]['tax_rate']);
	pg_assert_same(array(19.0), pg_accounting_sync_order_line_rates(array($items[0] + array('prices_include_tax' => 1))), 'the accounting services ask for the same rate');
}

// A line sent to a service that multiplies the two comes to the line's amount.
function test_prices_with_tax_books_line_for_a_service_that_multiplies()
{
	foreach (prices_with_tax_books_test_orders() as $name => $order) {
		list($placed, $items, $rows) = prices_with_tax_books_test_placed($order, 1);

		foreach (prices_with_tax_books_test_invoice($placed, $items, $rows)['lines'] as $line) {
			$sent = erp_line_at_its_price($line);
			pg_assert_same($line['line_total'] - $line['discount_amount'], $sent['unit_price'] * $line['quantity'] - $sent['discount_amount'], $name);
			pg_assert_same($line['quantity'], $sent['quantity'], $name . ': the pieces stay');
			pg_assert_true($sent['discount_amount'] >= $line['discount_amount'], $name);
		}
	}

	$line = array('quantity' => '2.5000', 'unit_price' => 333, 'line_total' => 833, 'discount_amount' => 0, 'discount_rate' => 10);
	pg_assert_same($line, erp_line_at_its_price($line), 'a line that is its product stays as it is');
	$line = array('quantity' => 3, 'unit_price' => -840, 'line_total' => -2521, 'discount_amount' => 0);
	pg_assert_same($line, erp_line_at_its_price($line), 'a line below zero is refused as before');
}

// An invoice's lines as erp_returnable_lines() reads them, with what the
// pieces so far gave back.
function prices_with_tax_books_test_returnable($lines, $pieces, $step, $include)
{
	$out = array();

	foreach ($lines as $index => $line) {
		$out[] = array('id' => $index + 1, 'returned_qty' => $pieces[$index][0], 'remaining_qty' => $line['quantity'] - $pieces[$index][0],
			'returned_line_total' => $pieces[$index][1], 'returned_discount' => $pieces[$index][2], 'returned_tax' => $pieces[$index][3], 'money_step' => $step) + $line
			+ ($include ? array('tax_inside' => 1) : array());
	}

	return $out;
}

// Piece by piece the credit notes add up to the invoice in every figure, and a
// piece of a line without a discount gives back its price.
function test_prices_with_tax_books_returns_add_up()
{
	foreach (prices_with_tax_books_test_orders() as $name => $order) {
		foreach (array(0, 1) as $include) {
			$say = $name . ', rule ' . $include;
			list($placed, $items, $rows, $step) = prices_with_tax_books_test_placed($order, $include);
			$built = prices_with_tax_books_test_invoice($placed, $items, $rows, true);
			$pieces = array_fill(0, count($built['lines']), array(0, 0, 0, 0));
			$given = 0;

			foreach ($built['lines'] as $index => $line) {
				for ($count = 0; $count < $line['quantity']; $count++) {
					$return = erp_return_build(prices_with_tax_books_test_returnable($built['lines'], $pieces, $step, $include), array($index + 1 => 1));
					$piece = $return['lines'][0];
					$paid = $return['totals']['grand_total'];
					$given += $paid;

					pg_assert_same('', $return['error'], $say);
					pg_assert_same($piece['line_total'] - $piece['discount_amount'] + $piece['tax_total'], $paid, $say);
					pg_assert_true(($piece['tax_total'] >= 0) && ($piece['discount_amount'] >= 0) && ($piece['line_total'] >= $piece['discount_amount']), $say . ': nothing below zero');

					if ($include && isset($items[$index]) && ($placed['discount'] === 0)) {
						pg_assert_same($items[$index]['price'], $paid, $say . ': the price paid');
					}

					$pieces[$index] = array($pieces[$index][0] + 1, $pieces[$index][1] + $piece['line_total'], $pieces[$index][2] + $piece['discount_amount'], $pieces[$index][3] + $piece['tax_total']);
				}

				pg_assert_same(array($line['line_total'], $line['discount_amount'], $line['tax_total']), array_slice($pieces[$index], 1), $say . ': the pieces are the line');
			}

			pg_assert_same($built['totals']['grand_total'], $given, $say . ': everything back');
		}
	}
}

// The refund by lines on the order's own lines and on its invoice is the
// amount an order without an ERP gives back.
function test_prices_with_tax_books_refund_of_pieces()
{
	foreach (prices_with_tax_books_test_orders() as $name => $order) {
		list($placed, $items, $rows, $step) = prices_with_tax_books_test_placed($order, 1);
		$built = prices_with_tax_books_test_invoice($placed, $items, $rows);
		$given = 0;
		$noted = array();

		foreach ($items as $index => $item) {
			for ($count = 0; $count < $item['quantity']; $count++) {
				$source = array('source' => 'order', 'step' => $step, 'lines' => erp_order_refund_order_lines($built['lines'], $items, $noted, $step));
				$one = erp_order_refund_amount($source, array($item['id'] => 1));
				pg_assert_same($one['amount'], erp_order_refund_rest($source, array($item['id'] => 1))['amount'], $name . ': the return and the refund agree');
				pg_assert_same(0, $one['amount'] % $step, $name . ': whole units');
				$given += $one['amount'];
				$noted[$item['id']] = $count + 1;
			}
		}

		pg_assert_same($placed['subtotal'] - $placed['discount'], $given, $name . ': what was paid');

		// On the invoice, two pieces a refund noted and no return wrote yet.
		if ($items[0]['quantity'] > 2) {
			$invoice = prices_with_tax_books_test_returnable($built['lines'], array_fill(0, count($built['lines']), array(0, 0, 0, 0)), $step, 1);
			$rest = erp_order_refund_amount(array('lines' => erp_order_refund_invoice_lines($invoice, array(1 => 2), $step), 'step' => $step), array(1 => $items[0]['quantity'] - 2));
			$two = erp_order_refund_amount(array('lines' => $invoice, 'step' => $step), array(1 => 2));
			$line = $built['lines'][0];
			pg_assert_same($line['line_total'] - $line['discount_amount'] + $line['tax_total'], $two['amount'] + $rest['amount'], $name . ': the noted pieces count');
		}
	}
}

// One sale in every place, under either rule and both in one report.
function test_prices_with_tax_books_reports_tell_one_story()
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return;
	}

	$orders = prices_with_tax_books_test_orders(true);
	$runs = array('all, both rules' => array());

	foreach ($orders as $name => $order) {
		foreach (array(0, 1) as $include) {
			$runs[$name . ', rule ' . $include] = array(array($order, $include));
			$runs['all, both rules'][] = array($order, $include);
		}
	}

	foreach ($runs as $say => $run) {
		$shop = array('orders' => array(), 'order_items' => array(), 'products' => array(), 'products_groups_xref' => array());
		$want = array('goods' => 0, 'listed' => 0, 'tax' => 0, 'total' => 0, 'gross' => 0, 'charges' => 0, 'gift_card' => 0);
		$slack = 0;

		foreach ($run as $number => $pair) {
			list($placed, $items, $rows) = prices_with_tax_books_test_placed($pair[0], $pair[1], $number + 1);
			$foreign = ($placed['charged_currency'] !== '');
			$rate = $foreign ? $placed['charged_rate'] : 1;
			$slack += $foreign ? count($items) + 2 : 0;
			$taxes = array_sum(array_column($items, 'tax_total'));
			$shop['orders'][] = $placed;

			foreach ($items as $index => $item) {
				$shop['order_items'][] = $item;
				$shop['products'][] = array('id' => $item['product_id'], 'name' => 'P' . $item['product_id'], 'selection_type' => empty($rows[$index][3]) ? '' : 'donation');
				$shop['products_groups_xref'][] = array('product' => $item['product_id'], 'product_group' => 5);
			}

			foreach (array(
				'goods' => $placed['subtotal'] - $placed['discount'] - ($pair[1] ? $placed['tax'] : 0),
				'listed' => $placed['subtotal'] - ($pair[1] ? $taxes : 0),
				'gross' => $placed['subtotal'] + ($pair[1] ? 0 : $taxes),
				'tax' => $placed['tax'],
				'total' => $placed['total'],
				'charges' => $placed['shipping'] + $placed['surcharge'],
				'gift_card' => $placed['gift_card_discount'],
			) as $key => $amount) {
				$want[$key] += $amount * (($key === 'gross') ? 1 : $rate);
			}
		}

		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/prices_with_tax_books_run.php') . ' ' . escapeshellarg(json_encode($shop)) . ' 2>&1', $lines);
		$figures = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($figures), $say . ': the run answers: ' . mb_substr(implode(' ', $lines), 0, 400));

		if (!is_array($figures)) {
			return;
		}

		$near = function ($expected, $figure, $what) use ($say, $slack) {
			pg_assert_true(abs($expected - $figure) <= $slack + 0.001, $say . ': ' . $what . ', wanted ' . $expected . ', got ' . $figure);
		};

		$report = $figures['report'];
		$near($want['goods'], $report['net_sales'], 'the Order Report\'s net sales');
		$near($want['tax'], $report['tax'], 'the Order Report\'s tax');
		$near($want['total'], $report['total'], 'the Order Report\'s total');
		$near($report['total'], $report['subtotal'] - $report['discount'] + $report['tax'] + $report['shipping'] + $report['surcharge'] - $report['gift_card_discount'], 'its columns make its total');
		$near($report['subtotal'], $figures['api']['subtotal'], 'the API\'s subtotal');
		$near($want['goods'], $figures['api']['net_sales'], 'the API\'s net sales');
		$near($want['goods'], $figures['profit']['goods'], 'the goods of Profit and loss');
		$near($want['total'] + $want['gift_card'] - $want['tax'], $figures['revenue'], 'the orders\' own revenue');
		$near($want['listed'], $figures['goal'], 'a goal on a product group');
		$near($want['listed'], $figures['best'], 'the best sellers');
		pg_assert_same($want['gross'], $figures['commission_base'], $say . ': what a marketplace counts from');
		$near($want['goods'], array_sum(array_column($figures['oss'], 0)), 'the One-Stop Shop Report\'s taxable amount');
		$near($want['tax'], array_sum(array_column($figures['oss'], 1)), 'its tax');
	}
}

// Every read of the books takes the order's mark, none the setting.
function test_prices_with_tax_books_never_ask_the_setting()
{
	foreach (array('includes/erp/order_bridge.php', 'includes/erp/returns.php', 'includes/erp/order_refund.php', 'includes/erp/order_profit.php', 'includes/erp/profitability.php',
		'includes/fn/order_report.php', 'includes/fn/tax_oss_report.php', 'includes/api/resources/reports.php', 'includes/dashboard/v2/cards/goals.php', 'edit_orders.php', 'view_order_report.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_false(strpos($source, 'pg_prices_include_tax(') !== false, $file);
	}

	pg_assert_same('orders.subtotal', pg_line_amount_without_tax_sql('orders.subtotal', 'orders.tax', 'orders', false), 'before the column every order has its tax on top');
	pg_assert_contains("!empty(\$row['prices_include_tax'])", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_orders.php'), 'the Paraşüt workbook takes the tax out of such an order\'s prices');
}
