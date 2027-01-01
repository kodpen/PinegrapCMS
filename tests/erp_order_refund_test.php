<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the card refund of an order that has no invoice yet
 * (includes/erp/order_refund.php): the order's own lines, built the way the
 * invoice would be, go through erp_return_build() with the taxes given back
 * so far at 0, so a line given back whole takes the tax the order charged on
 * it and "Everything" comes to the order's total.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');

// A cart at 20% VAT with an order discount, as the checkout writes it: the
// order_items rows (tax_total the whole line, the rate on the line) and the
// order's header figures (submit_order.php: the discount taken off the tax
// once, by its share of the subtotal).
function pg_test_erp_order_refund_cart($cart, $discount)
{
	$items = array();
	$subtotal = 0;
	$tax = 0;

	foreach ($cart as $index => $entry) {
		list($quantity, $price) = $entry;
		$line_total = $price * $quantity;
		$line_tax = erp_apply_rate($line_total, 20);
		$items[] = array(
			'id' => 100 + $index,
			'product_id' => 10 + $index,
			'product_name' => 'Item ' . $index,
			'short_description' => '',
			'quantity' => $quantity,
			'price' => $price,
			'tax_total' => $line_tax,
			'tax_rate' => '20.000',
			'product_tax_rate' => '20.000',
		);
		$subtotal += $line_total;
		$tax += $line_tax;
	}

	if ($discount > 0) {
		$tax -= (int) round($tax * ($discount / $subtotal));
	}

	$order = array(
		'order_date' => strtotime('2026-10-21'),
		'discount' => $discount,
		'tax' => $tax,
		'shipping' => 0,
		'surcharge' => 0,
		'installment_charges' => 0,
		'gift_card_discount' => 0,
		'total' => $subtotal - $discount + $tax,
	);

	return array($order, $items);
}

// The refund source of an order without an invoice, as
// erp_order_refund_lines() builds it from the rows.
function pg_test_erp_order_refund_source($order, $items)
{
	$built = erp_order_lines($order, $items);

	return array('source' => 'order', 'invoice_id' => 0, 'invoice_number' => '',
		'lines' => erp_order_refund_order_lines($built['lines'], $items));
}

// Everything chosen: every line at its full quantity.
function pg_test_erp_order_refund_everything($source)
{
	$quantities = array();

	foreach ($source['lines'] as $line) {
		$quantities[(int) $line['id']] = (int) $line['quantity'];
	}

	return erp_order_refund_amount($source, $quantities);
}

// The two discounted carts of the report: the invoice the order would get
// meets the order's total, and so does the refund of everything - 113.06 and
// 229.90, not a kurus short. Each line's tax was tied to the order's header;
// taken again on the sum of the lines it came to 113.05 and 229.89, the card
// got a kurus less and the order was never marked cancelled.
function test_erp_order_refund_of_everything_meets_the_order()
{
	foreach (array(
		array(array(array(2, 2215), array(3, 1421), array(1, 3083)), 2355, 11306),
		array(array(array(3, 5803), array(2, 2053), array(1, 5093)), 7450, 22990),
	) as $case) {
		list($cart, $discount, $total) = $case;
		list($order, $items) = pg_test_erp_order_refund_cart($cart, $discount);
		pg_assert_same($total, $order['total']);
		pg_assert_same($total, erp_order_lines($order, $items)['totals']['grand_total']);

		$refund = pg_test_erp_order_refund_everything(pg_test_erp_order_refund_source($order, $items));
		pg_assert_same('', $refund['error']);
		pg_assert_same($total, $refund['amount']);
		pg_assert_true($refund['is_full']);
		pg_assert_same($total, array_sum($refund['lines']));
	}
}

// The shipping of 39.99 with the tax inside it: the line carries 33.33 and
// 6.66 (erp_split_gross()), and given back it is 39.99 again, not the 40.00
// that 20% on 33.33 comes to. The line is the shipping line erp_order_lines()
// builds, keyed -1 as the dialog keys it.
function test_erp_order_refund_of_the_shipping_line_gives_back_what_was_charged()
{
	$shipping = array(
		'product_id' => 0,
		'description' => 'Shipping',
		'quantity' => 1,
		'unit_code' => 'C62',
		'unit_price' => 3333,
		'discount_amount' => 0,
		'tax_rate' => 20.0,
		'tax_total' => 666,
		'line_total' => 3333,
	);

	$lines = erp_order_refund_order_lines(array($shipping), array());
	pg_assert_same(-1, $lines[0]['id']);

	$refund = erp_order_refund_amount(array('source' => 'order', 'invoice_id' => 0, 'invoice_number' => '', 'lines' => $lines), array(-1 => 1));
	pg_assert_same(3999, $refund['amount']);
}

// A piece of a line gives back no more tax than the line carries, and the
// pieces together give back exactly the line's tax: 2 x 5.00 charged 0.50 of
// tax (the header's figure), one back is 0.50 at most, not the 1.00 that 20%
// on 5.00 comes to, and the second takes what is left.
function test_erp_order_refund_of_a_piece_is_bounded_by_the_line_tax()
{
	list($order, $items) = pg_test_erp_order_refund_cart(array(array(2, 500)), 0);
	$items[0]['tax_total'] = 50;
	$order['tax'] = 50;
	$order['total'] = 1050;

	$source = pg_test_erp_order_refund_source($order, $items);
	pg_assert_same(50, $source['lines'][0]['tax_total']);
	pg_assert_same(0, $source['lines'][0]['returned_tax']);

	$one = erp_order_refund_amount($source, array(100 => 1));
	pg_assert_same(550, $one['amount']);
	pg_assert_false($one['is_full']);

	$both = erp_order_refund_amount($source, array(100 => 2));
	pg_assert_same(1050, $both['amount']);
	pg_assert_true($both['is_full']);
}

// An order with a credit line (a product priced below zero) and 7.00 off: 2 x
// 50.00 and 2 x -15.00 come to 75.60, and so does the refund of everything;
// half of each line is half of it, and so are the goods alone, which bring
// their share of the credit. The credit line's net and VAT were taken down to
// zero and everything came to 108.00.
function test_erp_order_refund_of_an_order_with_a_credit_line()
{
	list($order, $items) = pg_test_erp_order_refund_cart(array(array(2, 5000), array(2, -1500)), 700);
	pg_assert_same(7560, $order['total']);
	pg_assert_same(7560, erp_order_lines($order, $items)['totals']['grand_total']);

	$source = pg_test_erp_order_refund_source($order, $items);
	$refund = pg_test_erp_order_refund_everything($source);
	pg_assert_same('', $refund['error']);
	pg_assert_same(7560, $refund['amount']);
	pg_assert_same(array(100 => 10800, 101 => -3240), $refund['lines']);

	pg_assert_same(3780, erp_order_refund_amount($source, array(100 => 1, 101 => 1))['amount']);
	pg_assert_same(3780, erp_order_refund_amount($source, array(100 => 1))['amount']);

	$goods = erp_order_refund_amount($source, array(100 => 2));
	pg_assert_same(7560, $goods['amount']);
	pg_assert_same(array(100 => 10800, 101 => -3240), $goods['lines']);

	// Each line priced alone, for the dialog's first answer: the credit line
	// at its own figure, below zero.
	pg_assert_same(array(1 => 5400, 2 => 10800), erp_order_refund_line_prices($source['lines'][0]));
	pg_assert_same(array(1 => -1620, 2 => -3240), erp_order_refund_line_prices($source['lines'][1]));
}

// The dialog marks a credit row, and its Everything button leaves it at 0:
// the server then brings the credit back whole with the last of the goods.
// Set to its whole-number maximum after a partial return, it was a credit
// quantity out of step with the goods, and the refund was refused.
function test_erp_order_refund_dialog_leaves_the_credit_row_to_the_goods()
{
	if (!defined('BASE_CURRENCY_SYMBOL')) {
		define('BASE_CURRENCY_SYMBOL', '$');
	}

	list($order, $items) = pg_test_erp_order_refund_cart(array(array(2, 5000), array(2, -1500)), 0);
	$html = erp_order_refund_dialog(pg_test_erp_order_refund_source($order, $items), 7, 0, 8400);

	pg_assert_contains('data-refund-line="100" min="0"', $html);
	pg_assert_contains('data-refund-line="101" data-refund-credit="1"', $html);
	pg_assert_true(strpos($html, 'data-refund-line="100" data-refund-credit') === false);
	pg_assert_contains('input.hasAttribute("data-refund-credit") ? 0 : input.max', $html);
}

// A refund by lines notes the lines it gave back on its order_refunds row,
// beside the reward points marker, and the notes are read back summed.
function test_erp_order_refund_lines_note_round_trip()
{
	pg_assert_same('lines:101=1,-1=1', erp_order_refund_lines_note(array(101 => 1, 102 => 0, -1 => 1.0)));
	pg_assert_same('lines:7=1.5', erp_order_refund_lines_note(array(7 => '1.5')));
	pg_assert_same('', erp_order_refund_lines_note(array()));
	pg_assert_same('', erp_order_refund_lines_note(array(5 => 0)));

	pg_assert_same(array(101 => 3.0, -1 => 1.0, 102 => 0.5), erp_order_refund_lines_noted(array(
		'Reward points taken back: 40 lines:101=1,-1=1',
		'lines:101=2,102=0.5',
		'Reward points taken back: 10',
		'',
		null,
		'note about the outlines:9=9',
	)));
	pg_assert_same(array(), erp_order_refund_lines_noted(array()));
	pg_assert_same(array(), erp_order_refund_lines_noted(array('Reward points taken back: 40 points-lines:101=2,102=1')), 'the reward points marker of an invoiced order is no refund line');
	pg_assert_same(40, pg_credit_points_marked(array('Reward points taken back: 40 lines:101=1')));
}

// The same line cannot be given back twice: what earlier refunds noted is
// returned, the rest remains, and asking for more is refused.
function test_erp_order_refund_noted_lines_are_not_refunded_again()
{
	list($order, $items) = pg_test_erp_order_refund_cart(array(array(1, 10000), array(3, 10000)), 0);
	$built = erp_order_lines($order, $items);
	$lines = erp_order_refund_order_lines($built['lines'], $items, array(100 => 1, 101 => 1, 999 => 4));
	$source = array('source' => 'order', 'invoice_id' => 0, 'invoice_number' => '', 'lines' => $lines);

	pg_assert_same(0.0, (float) $lines[0]['remaining_qty']);
	pg_assert_same(1.0, (float) $lines[0]['returned_qty']);
	pg_assert_same(2.0, (float) $lines[1]['remaining_qty']);
	pg_assert_false(isset($lines[1]['returned_tax']));

	$again = erp_order_refund_amount($source, array(100 => 1));
	pg_assert_true($again['error'] !== '');

	$rest = erp_order_refund_amount($source, array(101 => 2));
	pg_assert_same('', $rest['error']);
	pg_assert_same(24000, $rest['amount']);
	pg_assert_false($rest['is_full']);

	// More noted than sold stops at what was sold.
	$over = erp_order_refund_order_lines($built['lines'], $items, array(101 => 9));
	pg_assert_same(0.0, (float) $over[1]['remaining_qty']);

	// Nothing noted: as before, every line whole with its taxes at 0.
	$fresh = erp_order_refund_order_lines($built['lines'], $items);
	pg_assert_same(3.0, (float) $fresh[1]['remaining_qty']);
	pg_assert_same(0, $fresh[1]['returned_tax']);
}

// An invoice's lines as erp_returnable_lines() hands them back: invoice line
// ids from 501, and what return invoices that stand gave back of each
// ($returned: line id => quantity), its figures in proportion.
function pg_test_erp_order_refund_invoice_lines($built_lines, $returned = array())
{
	$lines = array();

	foreach (array_values($built_lines) as $index => $line) {
		$line['id'] = 501 + $index;
		$given = isset($returned[$line['id']]) ? (float) $returned[$line['id']] : 0.0;
		$share = ((float) $line['quantity'] > 0) ? $given / (float) $line['quantity'] : 0;
		$line['returned_qty'] = $given;
		$line['returned_line_total'] = (int) round((int) $line['line_total'] * $share);
		$line['returned_discount'] = (int) round((int) ($line['discount_amount'] ?? 0) * $share);
		$line['returned_tax'] = (int) round((int) $line['tax_total'] * $share);
		$line['remaining_qty'] = (float) $line['quantity'] - $given;
		$lines[] = $line;
	}

	return $lines;
}

// A refund by lines of an invoiced order notes the invoice's lines under that
// invoice; the order's own lines and the reward points marker are read apart.
function test_erp_order_refund_invoice_lines_note_round_trip()
{
	pg_assert_same('lines@77:501=1,503=0.5', erp_order_refund_lines_note(array(501 => 1, 502 => 0, 503 => '0.5'), 77));
	pg_assert_same('', erp_order_refund_lines_note(array(501 => 0), 77));

	$notes = array(
		'Reward points taken back: 40 lines@77:501=1 points-lines:101=1',
		'lines@77:501=1,502=2',
		'lines@78:501=5',
		'lines:101=1,-1=1',
		'points-lines:501=9',
	);
	pg_assert_same(array(501 => 2.0, 502 => 2.0), erp_order_refund_lines_noted($notes, 77), 'only this invoice\'s lines');
	pg_assert_same(array(101 => 1.0, -1 => 1.0), erp_order_refund_lines_noted($notes), 'the order\'s own lines leave the invoice\'s out');
	pg_assert_same(array(), erp_order_refund_lines_noted(array('points-lines:501=9 Reward points taken back: 10'), 77), 'the points marker is no refund line');
	pg_assert_same(array(101 => 1), pg_credit_points_screen_noted(array('lines@77:501=1 points-lines:101=1')), 'the points count reads its own marker only');
}

// Refunded, the return invoice not saved yet: a second request for the same
// line is refused, as it is once the return stands.
function test_erp_order_refund_invoice_noted_line_is_not_refunded_again()
{
	list($order, $items) = pg_test_erp_order_refund_cart(array(array(1, 10000), array(3, 10000)), 0);
	$built = erp_order_lines($order, $items);
	$lines = erp_order_refund_invoice_lines(pg_test_erp_order_refund_invoice_lines($built['lines']), array(501 => 1));
	$source = array('source' => 'invoice', 'invoice_id' => 77, 'invoice_number' => 'PGF1', 'lines' => $lines);

	pg_assert_same(0.0, (float) $lines[0]['remaining_qty']);
	pg_assert_same('You cannot return more than was sold.', erp_order_refund_amount($source, array(501 => 1))['error']);

	// The return saved: both say the same piece, which is counted once.
	$both = erp_order_refund_invoice_lines(pg_test_erp_order_refund_invoice_lines($built['lines'], array(501 => 1)), array(501 => 1));
	pg_assert_same(1.0, (float) $both[0]['returned_qty']);
	pg_assert_same(3.0, (float) $both[1]['remaining_qty']);
}

// A cancelled return gives its quantity back to the invoice; the money of
// the noted refund went to the card all the same, so the line stays given back.
function test_erp_order_refund_invoice_noted_line_outlives_a_cancelled_return()
{
	list($order, $items) = pg_test_erp_order_refund_cart(array(array(2, 10000)), 0);
	$built = erp_order_lines($order, $items);
	// The return of both pieces cancelled: the invoice reads nothing returned.
	$lines = erp_order_refund_invoice_lines(pg_test_erp_order_refund_invoice_lines($built['lines'], array()), array(501 => 2));

	pg_assert_same(2.0, (float) $lines[0]['returned_qty']);
	pg_assert_same(0.0, (float) $lines[0]['remaining_qty']);
	pg_assert_true(erp_order_refund_amount(array('source' => 'invoice', 'invoice_id' => 77, 'invoice_number' => 'PGF1', 'lines' => $lines), array(501 => 1))['error'] !== '');
}

// A piece noted: the rest is given back at the line's rate, never with the
// whole line's figures; the larger count wins whichever side holds it.
function test_erp_order_refund_invoice_partial_quantities()
{
	list($order, $items) = pg_test_erp_order_refund_cart(array(array(3, 10000)), 0);
	$built = erp_order_lines($order, $items);

	$noted = erp_order_refund_invoice_lines(pg_test_erp_order_refund_invoice_lines($built['lines']), array(501 => 1));
	pg_assert_same(2.0, (float) $noted[0]['remaining_qty']);
	pg_assert_false(isset($noted[0]['returned_tax']), 'the taxes given back are not known for the noted piece');
	$source = array('source' => 'invoice', 'invoice_id' => 77, 'invoice_number' => 'PGF1', 'lines' => $noted);
	pg_assert_same(24000, erp_order_refund_amount($source, array(501 => 2))['amount']);
	pg_assert_true(erp_order_refund_amount($source, array(501 => 3))['error'] !== '');

	// The returns took more than the notes say: they stand, with their figures.
	$returned = erp_order_refund_invoice_lines(pg_test_erp_order_refund_invoice_lines($built['lines'], array(501 => 2)), array(501 => 1));
	pg_assert_same(2.0, (float) $returned[0]['returned_qty']);
	pg_assert_same(1.0, (float) $returned[0]['remaining_qty']);
	pg_assert_same(4000, $returned[0]['returned_tax']);

	// More noted than sold stops at what was sold.
	$over = erp_order_refund_invoice_lines(pg_test_erp_order_refund_invoice_lines($built['lines']), array(501 => 9));
	pg_assert_same(0.0, (float) $over[0]['remaining_qty']);
}

// Shipping (-1) and the surcharge (-2) of an order without an invoice are
// noted like any line and are not given back twice.
function test_erp_order_refund_noted_shipping_and_surcharge()
{
	$charge = function ($description, $net, $tax) {
		return array('product_id' => 0, 'description' => $description, 'quantity' => 1, 'unit_code' => 'C62',
			'unit_price' => $net, 'discount_amount' => 0, 'tax_rate' => 20.0, 'tax_total' => $tax, 'line_total' => $net);
	};
	$built = array($charge('Shipping', 3333, 666), $charge('Surcharge', 1000, 200));

	pg_assert_same('lines:-1=1,-2=1', erp_order_refund_lines_note(array(-1 => 1, -2 => 1)));

	$lines = erp_order_refund_order_lines($built, array(), erp_order_refund_lines_noted(array('lines:-1=1')));
	$source = array('source' => 'order', 'invoice_id' => 0, 'invoice_number' => '', 'lines' => $lines);
	pg_assert_same(-1, $lines[0]['id']);
	pg_assert_same(-2, $lines[1]['id']);
	pg_assert_true(erp_order_refund_amount($source, array(-1 => 1))['error'] !== '', 'shipping given back already');
	pg_assert_same(1200, erp_order_refund_amount($source, array(-2 => 1))['amount'], 'the surcharge is left');

	$both = erp_order_refund_order_lines($built, array(), erp_order_refund_lines_noted(array('lines:-1=1', 'lines:-2=1')));
	pg_assert_same(0.0, (float) $both[1]['remaining_qty']);
}

// One note may carry all three markers; each reader takes its own only.
function test_erp_order_refund_three_markers_in_one_note()
{
	$note = 'Reward points taken back: 10 lines:101=1,-1=1 lines@77:501=2 points-lines:102=3';

	pg_assert_same(array(101 => 1.0, -1 => 1.0), erp_order_refund_lines_noted(array($note)), 'lines: alone');
	pg_assert_same(array(501 => 2.0), erp_order_refund_lines_noted(array($note), 77), 'lines@77: alone');
	pg_assert_same(array(), erp_order_refund_lines_noted(array($note), 78), 'another invoice');
	pg_assert_same(array(102 => 3), pg_credit_points_screen_noted(array($note)), 'points-lines: alone');
	pg_assert_same(array(101 => 1), pg_credit_points_screen_noted(array('lines@77:501=2 lines:101=1')), 'without points-lines the order lines, never lines@');
	pg_assert_same(array(77, 9), erp_order_refund_noted_invoices(array($note, 'lines@9:1=1 lines@77:3=1', 'points-lines:5=1')), 'each invoice once');
}

// An invoice's lines stand for the order's lines when they line up: as many,
// each the same product, goods first and the charges after them.
function test_erp_order_refund_align()
{
	$order_lines = array(array('id' => 100, 'product_id' => 10), array('id' => 101, 'product_id' => 11), array('id' => -1, 'product_id' => 0));

	pg_assert_same(array(501 => 100, 502 => 101, 503 => -1), erp_order_refund_align(array(
		array('id' => '501', 'product_id' => '10'), array('id' => '502', 'product_id' => '11'), array('id' => '503', 'product_id' => '0')), $order_lines));
	pg_assert_same(null, erp_order_refund_align(array(array('id' => 501, 'product_id' => 10), array('id' => 502, 'product_id' => 11)), $order_lines), 'a line short');
	pg_assert_same(null, erp_order_refund_align(array(
		array('id' => 501, 'product_id' => 11), array('id' => 502, 'product_id' => 10), array('id' => 503, 'product_id' => 0)), $order_lines), 'written by hand in another order');
}

// The order and its first invoice (77, lines 501-503), cancelled after a
// refund of one of line 100's piece noted on it.
function pg_test_erp_order_refund_reinvoiced()
{
	list($order, $items) = pg_test_erp_order_refund_cart(array(array(1, 10000), array(3, 10000)), 0);
	$built = erp_order_lines($order, $items);
	$order_lines = erp_order_refund_order_lines($built['lines'], $items);
	$first = array(array('id' => 501, 'product_id' => 10), array('id' => 502, 'product_id' => 11));

	return array($built, $items, $order_lines, $first);
}

// The invoice cancelled: the order's own lines again, and the refund noted on
// the cancelled invoice still counts on its order line.
function test_erp_order_refund_noted_on_a_cancelled_invoice_counts_on_the_order()
{
	list($built, $items, $order_lines, $first) = pg_test_erp_order_refund_reinvoiced();
	$notes = array('lines@77:501=1,502=1', 'lines:101=1');

	$noted = erp_order_refund_noted_lines($notes, $order_lines, array(77 => $first));
	pg_assert_same(array(101 => 2.0, 100 => 1.0), $noted);

	$lines = erp_order_refund_order_lines($built['lines'], $items, $noted);
	$source = array('source' => 'order', 'invoice_id' => 0, 'invoice_number' => '', 'lines' => $lines);
	pg_assert_true(erp_order_refund_amount($source, array(100 => 1))['error'] !== '', 'line 100 was given back on the cancelled invoice');
	pg_assert_same(1.0, (float) $lines[1]['remaining_qty']);

	// A cancelled invoice that does not line up with the order counts nothing.
	pg_assert_same(array(101 => 1.0), erp_order_refund_noted_lines($notes, $order_lines, array(77 => array(array('id' => 501, 'product_id' => 10)))));
}

// Invoiced again (88, lines 601-602): what was noted on the cancelled
// invoice and on the order's own lines lands on the new invoice's lines.
function test_erp_order_refund_noted_on_a_cancelled_invoice_counts_on_the_new_one()
{
	list($built, $items, $order_lines, $first) = pg_test_erp_order_refund_reinvoiced();
	$second = pg_test_erp_order_refund_invoice_lines($built['lines']);
	foreach ($second as $index => $line) {
		$second[$index]['id'] = 601 + $index;
	}
	$notes = array('lines@77:501=1', 'lines:101=1', 'lines@88:602=1');

	$noted = erp_order_refund_noted_lines($notes, $order_lines, array(77 => $first, 88 => $second), 88, $second);
	pg_assert_same(array(602 => 2.0, 601 => 1.0), $noted);

	$lines = erp_order_refund_invoice_lines($second, $noted);
	$source = array('source' => 'invoice', 'invoice_id' => 88, 'invoice_number' => 'PGF2', 'lines' => $lines);
	pg_assert_true(erp_order_refund_amount($source, array(601 => 1))['error'] !== '', 'not refunded a second time on the new invoice');
	pg_assert_same(1.0, (float) $lines[1]['remaining_qty']);

	// The new invoice does not line up: only its own notes count.
	pg_assert_same(array(602 => 1.0), erp_order_refund_noted_lines($notes, $order_lines, array(77 => $first), 88, array(array('id' => 601, 'product_id' => 99))));
}

// The return screen takes back a part of a unit (0.38 kg of 2). The dialog
// cut what was left to whole numbers: 1.62 could be refunded as 1 only, and
// a line with 0.62 left not at all, not even with Everything.
function test_erp_order_refund_dialog_offers_the_fraction_left_on_a_line()
{
	if (!defined('BASE_CURRENCY_SYMBOL')) {
		define('BASE_CURRENCY_SYMBOL', '$');
	}

	list($order, $items) = pg_test_erp_order_refund_cart(array(array(2, 5000), array(3, 1000)), 0);
	$built = erp_order_lines($order, $items);
	$lines = erp_order_refund_order_lines($built['lines'], $items, array(100 => 0.38));
	$source = array('source' => 'order', 'invoice_id' => 0, 'invoice_number' => '', 'lines' => $lines);

	$prices = erp_order_refund_line_prices($lines[0]);
	$rest = erp_order_refund_amount($source, array(100 => '1.62'));
	pg_assert_same('', $rest['error']);
	pg_assert_same(9720, $rest['amount']);
	pg_assert_same($rest['amount'], $prices['1.62'] ?? null, 'the whole rest has its price');
	pg_assert_same(6000, $prices[1]);

	$html = erp_order_refund_dialog($source, 7, 0, 15600);
	pg_assert_contains('data-refund-line="100" min="0" max="1.62" step="any"', $html);
	pg_assert_contains('<input type="text" class="form-control form-control-sm text-end" name="refund_qty[100]"', $html, 'a number box would drop a typed comma');
	pg_assert_contains('data-refund-line="101" min="0" max="3" step="1"', $html, 'a line of whole pieces keeps whole steps');
	pg_assert_contains(h(erp_quantity_text(1.62)) . '</td>', $html, 'what is left, in the panel\'s format');

	$half = erp_order_refund_order_lines($built['lines'], $items, array(100 => 1.38));
	pg_assert_same(array('0.62' => 3720), erp_order_refund_line_prices($half[0]), 'less than one piece left');
}

// The accountant chooses the lines and issues nothing: the window promises
// the return invoice only to who can save it.
function test_erp_order_refund_dialog_tells_the_accountant_who_issues()
{
	if (!defined('BASE_CURRENCY_SYMBOL')) {
		define('BASE_CURRENCY_SYMBOL', '$');
	}

	list($order, $items) = pg_test_erp_order_refund_cart(array(array(2, 1000)), 0);
	$source = pg_test_erp_order_refund_source($order, $items);

	$writer = erp_order_refund_dialog($source, 7, 0, 2000);
	$reader = erp_order_refund_dialog($source, 7, 0, 2000, '', false, false);

	pg_assert_contains('document card', $writer);
	pg_assert_contains('someone who uses the ERP must issue a return invoice', $reader);
	pg_assert_contains('name="refund_qty[100]"', $reader, 'the lines are still chosen');
	pg_assert_false(strpos($reader, 'document card'));

	$screen = file_get_contents(dirname(__DIR__) . '/pinegrap/view_order.php');
	pg_assert_same(3, substr_count($screen, 'pg_return_erp_hand_off($user)'), 'the window, the refund and the settled attempt ask who issues');
}
