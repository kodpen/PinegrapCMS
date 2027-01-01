<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a return paid of an exchange order on the books of the
 * accounting sync (includes/fn/accounting_sync_exchange.php): the refund of
 * the returned goods beside the exchange order's sale, the clearing account,
 * a lost answer, a cancellation, a restore and a second exchange. The orders
 * are sent to books in memory by tests/helpers/accounting_exchange_run.php,
 * once as Xero and once as QuickBooks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/accounting_sync_log.php');

function accounting_exchange_sent($service, array $steps)
{
	$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/accounting_exchange_run.php') . ' ' . escapeshellarg($service) . ' '
		. escapeshellarg((string) json_encode($steps)) . ' 2>&1');
	$out = json_decode($text, true);
	pg_assert_true(is_array($out), $service . ' is sent to: ' . mb_substr($text, 0, 900));

	return is_array($out) ? $out : array();
}

function accounting_exchange_line($id, $quantity, $net, $rate, $tax)
{
	return array('order_item_id' => $id, 'product_id' => 0, 'description' => 'Cup', 'quantity' => $quantity, 'unit_price' => intdiv($net, $quantity),
		'line_total' => $net, 'discount_amount' => 0, 'tax_rate' => $rate, 'tax_total' => $tax);
}

/**
 * Order 1: three cups for 100.00 + 20.00 at 20 % and a book for 50.00 + 5.00
 * at 10 %, 175.00 by card. Two cups and the book come back (135.00, tax
 * 18.33) for order 2 of $total at no tax.
 */
function accounting_exchange_shop($total, $paid, $more = array())
{
	return array(
		array('order', 1, array('total' => 17500, 'payment_method' => 'Credit/Debit Card', 'order_date' => 1000, 'paid_at' => 1000),
			array(accounting_exchange_line(11, 3, 10000, 20, 2000), accounting_exchange_line(12, 1, 5000, 10, 500))),
		array('paid', 1),
		array('run'),
		array('order', 2, $more + array('total' => $total, 'order_date' => 2000, 'paid_at' => 2000, 'follows_order_id' => 1, 'follows_kind' => 'exchange', 'return_paid' => $paid),
			array(accounting_exchange_line(21, 1, $total, 0, 0))),
		array('return', 5, 1, array(11 => 2, 12 => 1), 2),
		array('paid', 2),
	);
}

// The clearing account holds what the payment service took and gave back.
function test_books_exchange_refund_beside_the_sale()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$out = accounting_exchange_sent($service, array_merge(accounting_exchange_shop(13500, 13500), array(array('run'), array('books'), array('run'), array('books'), array('rates'))));
		$books = $out[0];
		pg_assert_same(17500, $books['clearing'], $service . ': no money moved with the exchange');
		pg_assert_same(3, count($books['records']), $service . ': two sales and one refund');
		$refund = $books['records'][2];
		pg_assert_same(array(13500, 1833), array($refund['total'], $refund['tax']), $service . ': the returned lines\' total and tax');
		pg_assert_same(($service === 'xero') ? array('TWENTY' => 8000, 'TEN' => 5500) : array('TAX' => 11667), $refund['lines'], $service . ': at the rates of the first order');
		pg_assert_same('Goods returned from order N1, exchanged in order N2', $refund['text'], $service . ': says what it is');
		pg_assert_same(667, $books['tax'], $service . ': only the cup kept leaves tax');
		pg_assert_same($books, $out[1], $service . ': nothing is sent twice');
		pg_assert_same(array(1), $out[2], $service . ': the first order\'s rates are asked for');
	}
}

// The difference paid by hand goes to the bank with its sale, and the refund comes out of there.
function test_books_exchange_refund_same_account()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$out = accounting_exchange_sent($service, array_merge(accounting_exchange_shop(20000, 13500, array('payment_method' => 'Offline Payment')), array(array('run'), array('books'))));
		pg_assert_same(array(17500, 6500), array($out[0]['clearing'], $out[0]['bank']), $service . ': the bank has the difference alone');
	}
}

// Order 2 takes a part and the rest goes back as money: together the lines, to the cent.
function test_books_exchange_refund_and_money_beside_it()
{
	foreach (array('xero', 'quickbooks') as $service) {
		foreach (array(1, 3333, 7001, 13499) as $paid) {
			$out = accounting_exchange_sent($service, array_merge(accounting_exchange_shop($paid, $paid), array(
				array('refund', 9, 1, 13500 - $paid, 'return', 'Return request #5', '1970-01-01 00:33:20'), array('run'), array('books'))));
			$records = array_slice($out[0]['records'], 2);
			pg_assert_same(2, count($records), $service . ' ' . $paid . ': two refunds');
			pg_assert_same(13500, array_sum(array_column($records, 'total')), $service . ' ' . $paid . ': the lines\' total');
			pg_assert_same(1833, array_sum(array_column($records, 'tax')), $service . ' ' . $paid . ': the lines\' tax');
			pg_assert_same(17500 - 13500 + $paid, $out[0]['clearing'], $service . ' ' . $paid . ': what the payment service kept');
		}
	}
}

// Nothing paid by the return, or an order that follows none: no refund.
function test_books_exchange_nothing_paid()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$out = accounting_exchange_sent($service, array_merge(accounting_exchange_shop(13500, 0), array(array('run'), array('books'), array('changed', 2), array('run'), array('books'))));
		pg_assert_same(2, count($out[0]['records']), $service . ': the two sales');
		pg_assert_same($out[0], $out[1], $service . ': a cancellation has nothing to take back');
	}
}

// The answer to each write is lost once; the row is sent again.
function test_books_exchange_lost_answers()
{
	$cancel = array(array('set', 'orders', 2, array('status' => 'cancelled', 'cancelled_at' => 3000)), array('changed', 2));

	foreach (array('xero' => array('CreditNotes', 'Payments', 'CreditNotes undo', 'Payments undo'), 'quickbooks' => array('refundreceipt', 'refundreceipt undo')) as $service => $calls) {
		foreach ($calls as $call) {
			$out = accounting_exchange_sent($service, array_merge(accounting_exchange_shop(13500, 13500), (strpos($call, 'undo') === false)
				? array(array('lose', $call, ($call === 'Payments') ? 2 : 1), array('run'), array('run'), array('run'), array('books'))
				: array_merge(array(array('run')), $cancel, array(array('lose', $call), array('run'), array('run'), array('run'), array('books')))));
			pg_assert_true($out[0]['lost'], $service . ', ' . $call . ' lost: it was');
			pg_assert_same(17500, $out[0]['clearing'], $service . ', ' . $call . ' lost: the account is right');
			pg_assert_same(3, count($out[0]['records']), $service . ', ' . $call . ' lost: one refund');
			pg_assert_same(array('sent '), array_values(array_unique($out[0]['rows'])), $service . ', ' . $call . ' lost: every row is sent');
		}

		// Cancelled before the lost answer is asked for again.
		$out = accounting_exchange_sent($service, array_merge(accounting_exchange_shop(13500, 13500), array(array('lose', $calls[0]), array('run')), $cancel, array(array('run'), array('books'))));
		pg_assert_same(3, count($out[0]['records']), $service . ': the refund made unseen is not left behind');
		pg_assert_same(array('Refund of order N2', 17500), array($out[0]['records'][2]['text'], $out[0]['clearing']), $service . ': the sale is given back');
	}
}

// Cancelled: the refund is taken back with the sale; the return is refunded in
// money, and restored where it was not.
function test_books_exchange_cancelled_and_restored()
{
	$cancel = array(array('set', 'orders', 2, array('status' => 'cancelled', 'cancelled_at' => 3000)), array('changed', 2));

	foreach (array('xero', 'quickbooks') as $service) {
		$out = accounting_exchange_sent($service, array_merge(accounting_exchange_shop(20000, 13500, array('payment_method' => 'Credit/Debit Card')),
			array(array('run'), array('books')), $cancel, array(array('refund', 8, 2, 6500, 'refund', '', '1970-01-01 00:50:00'), array('run'), array('books'),
			array('refund', 9, 1, 13500, 'return', 'Return request #5', '1970-01-01 01:00:00'), array('run'), array('books'))));
		pg_assert_same(24000, $out[0]['clearing'], $service . ': the card and the difference');
		pg_assert_same(array(17500, 2500), array($out[1]['clearing'], $out[1]['tax']), $service . ': as if there had been no exchange');
		pg_assert_same(array(4000, 667), array($out[2]['clearing'], $out[2]['tax']), $service . ': the return credited once');

		$out = accounting_exchange_sent($service, array_merge(accounting_exchange_shop(13500, 13500), array(array('run'), array('books')), $cancel, array(array('run'), array('books'),
			array('set', 'orders', 2, array('status' => 'complete', 'cancelled_at' => 0)), array('changed', 2), array('run'), array('books')),
			$cancel, array(array('run'), array('books'))));
		pg_assert_same(17500, $out[1]['clearing'], $service . ': cancelled, the first sale\'s money');
		pg_assert_same(2500, $out[1]['tax'], $service . ': and its tax');
		pg_assert_same($out[0]['records'], $out[2]['records'], $service . ': restored, the books are as before');
		pg_assert_same($out[1]['records'], $out[3]['records'], $service . ': cancelled again');

		// Cancelled before anything was sent.
		$out = accounting_exchange_sent($service, array_merge(accounting_exchange_shop(13500, 13500), $cancel, array(array('run'), array('books'))));
		pg_assert_same(array(17500, 2500, 3), array($out[0]['clearing'], $out[0]['tax'], count($out[0]['records'])), $service . ': the sale and what gives it back');
	}
}

// Given back by hand beyond the money while it stood: that part stays the return's.
function test_books_exchange_cancelled_part_held()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$out = accounting_exchange_sent($service, array_merge(accounting_exchange_shop(20000, 13500, array('payment_method' => 'Credit/Debit Card')), array(
			array('refund', 8, 2, 9500, 'manual', '', '1970-01-01 00:40:00'),
			array('set', 'orders', 2, array('status' => 'cancelled', 'cancelled_at' => 3000, 'refunded_amount' => 9500)), array('changed', 2), array('run'), array('books'),
			array('refund', 9, 1, 10500, 'return', 'Return request #5', '1970-01-01 01:00:00'), array('run'), array('books'))));
		pg_assert_same(17500 + 6500 - 9500, $out[0]['clearing'], $service . ': what is really there');
		pg_assert_same(array(4000, 667), array($out[1]['clearing'], $out[1]['tax']), $service . ': the return credited once');
	}
}

// Order 2's own goods come back for order 3; and a return exchanged again after a cancellation.
function test_books_exchange_chain()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$third = array(array('order', 3, array('total' => 13500, 'order_date' => 4000, 'paid_at' => 4000, 'follows_kind' => 'exchange', 'return_paid' => 13500, 'follows_order_id' => 2),
			array(accounting_exchange_line(31, 1, 12273, 10, 1227))));
		$out = accounting_exchange_sent($service, array_merge(accounting_exchange_shop(13500, 13500), $third, array(array('return', 6, 2, array(21 => 1), 3), array('paid', 3), array('run'), array('books'))));
		pg_assert_same(array(17500, 667 + 1227, 5), array($out[0]['clearing'], $out[0]['tax'], count($out[0]['records'])), $service . ': a chain of two');

		$third[0][2]['follows_order_id'] = 1;
		$third[0][2]['return_paid'] = 10167;
		$third[0][2]['total'] = 10167;
		$third[0][3] = array(accounting_exchange_line(31, 1, 10167, 0, 0));
		$out = accounting_exchange_sent($service, array_merge(accounting_exchange_shop(10167, 10167), array(
			array('refund', 9, 1, 3333, 'return', 'Return request #5', '1970-01-01 00:40:00'), array('run'),
			array('set', 'orders', 2, array('status' => 'cancelled', 'cancelled_at' => 3000)), array('changed', 2), array('run')), $third, array(
			array('set', 'order_returns', 5, array('exchange_order_id' => 3)), array('paid', 3), array('run'), array('books'))));
		pg_assert_same(array(17500 - 3333, 667), array($out[0]['clearing'], $out[0]['tax']), $service . ': exchanged again, the return is still credited once');
	}
}

// The first order was paid before the connection: the exchange's money is still right.
function test_books_exchange_connected_after_the_first_order()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$steps = array_values(array_filter(accounting_exchange_shop(20000, 13500, array('payment_method' => 'Credit/Debit Card')), function ($step) { return $step !== array('paid', 1); }));
		$out = accounting_exchange_sent($service, array_merge($steps, array(array('run'), array('books'))));
		pg_assert_same(6500, $out[0]['clearing'], $service . ': the difference alone');
	}
}

/**
 * Order 1: a set for 100.00 + 20.00 at 20 % and a book for 50.00 + 5.00 at
 * 10 %. The set came back in return 5 without some of its parts.
 */
function accounting_exchange_kept_shop($exchange = 0)
{
	return array(
		array('order', 1, array('total' => 17500, 'payment_method' => 'Credit/Debit Card', 'order_date' => 1000, 'paid_at' => 1000),
			array(accounting_exchange_line(11, 1, 10000, 20, 2000), accounting_exchange_line(12, 1, 5000, 10, 500))),
		array('paid', 1),
		array('run'),
		array('return', 5, 1, array(11 => 1), $exchange),
	);
}

function accounting_exchange_follower($id, $paid)
{
	return array('order', $id, array('total' => $paid, 'order_date' => $id * 1000, 'paid_at' => $id * 1000, 'follows_order_id' => 1, 'follows_kind' => 'exchange', 'return_paid' => $paid),
		array(accounting_exchange_line($id * 10 + 1, 1, $paid, 0, 0)));
}

// A kept part that comes back later goes at its own line's rate, not at the whole order's.
function test_books_exchange_kept_part_at_its_own_rate()
{
	foreach (array('xero', 'quickbooks') as $service) {
		// The part alone, then the part with the book beside it.
		foreach (array(array(array(), 3000, 500, array('TWENTY' => 3000)), array(array(12 => 1), 8500, 1000, array('TWENTY' => 3000, 'TEN' => 5500))) as $case) {
			list($beside, $paid, $tax, $rates) = $case;
			$out = accounting_exchange_sent($service, array_merge(accounting_exchange_kept_shop(), array(accounting_exchange_follower(2, $paid),
				array('later', 6, 1, array(11 => 3000), 2, $beside), array('paid', 2), array('run'), array('books'))));
			$refund = $out[0]['records'][2];
			pg_assert_same(array($paid, $tax), array($refund['total'], $refund['tax']), $service . ' ' . $paid . ': the total and the tax of what came back');

			if ($service === 'xero') {
				pg_assert_same($rates, $refund['lines'], $paid . ': each at its own rate');
			}
		}

		// A part of it for an order, the rest as money.
		$out = accounting_exchange_sent($service, array_merge(accounting_exchange_kept_shop(), array(accounting_exchange_follower(2, 1001),
			array('later', 6, 1, array(11 => 3000), 2), array('paid', 2),
			array('refund', 9, 1, 1999, 'return', 'Return request #6', '1970-01-01 00:40:00'), array('run'), array('books'))));
		pg_assert_same(500, array_sum(array_column(array_slice($out[0]['records'], 2), 'tax')), $service . ': together the part\'s tax');
	}
}

// The set without its parts and the parts one after another make the line's tax, to the cent.
function test_books_exchange_kept_parts_make_the_line()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$out = accounting_exchange_sent($service, array_merge(accounting_exchange_kept_shop(2), array(
			accounting_exchange_follower(2, 5333), array('paid', 2),
			accounting_exchange_follower(3, 3333), array('later', 6, 1, array(11 => 3333), 3), array('paid', 3),
			accounting_exchange_follower(4, 3334), array('later', 7, 1, array(11 => 3334), 4), array('paid', 4),
			array('run'), array('books'))));
		pg_assert_same(500, $out[0]['tax'], $service . ': only the book\'s tax is left');
	}
}

/**
 * Order 1: a cup for 33.33 + 6.67 at 20 %, a book for 20.05 + 2.01 at 10 %
 * and, with $shipping, 10.00 + 2.00 of shipping at 20 %.
 */
function accounting_named_shop($shipping = false)
{
	$lines = array(accounting_exchange_line(11, 1, 3333, 20, 667), accounting_exchange_line(12, 1, 2005, 10, 201));

	if ($shipping) {
		$lines[] = accounting_exchange_line(0, 1, 1000, 20, 200);
	}

	return array(array('order', 1, array('total' => $shipping ? 7406 : 6206, 'payment_method' => 'Credit/Debit Card', 'order_date' => 1000, 'paid_at' => 1000), $lines),
		array('paid', 1), array('run'));
}

// The refunds the books were given, each its total and its tax.
function accounting_named_refunds(array $books)
{
	return array_map(function ($record) { return array($record['total'], $record['tax']); }, array_slice($books['records'], 1));
}

// A refund that names its lines goes at their own rate and tax: a return's, and a refund by lines.
function test_books_named_lines_refund_at_their_own_tax()
{
	foreach (array('xero', 'quickbooks') as $service) {
		foreach (array('return' => 'Return request #5', 'refund' => 'lines:12=1') as $type => $notes) {
			$out = accounting_exchange_sent($service, array_merge(accounting_named_shop(), array(array('return', 5, 1, ($type === 'return') ? array(12 => 1) : array(), 0),
				array('refund', 9, 1, 2206, $type, $notes, '1970-01-01 00:40:00'), array('run'), array('books'))));
			pg_assert_same(array(array(2206, 201)), accounting_named_refunds($out[0]), $service . ', ' . $type . ': the book\'s total and tax');
			pg_assert_same(array(4000, 667), array($out[0]['clearing'], $out[0]['tax']), $service . ', ' . $type . ': the cup is left');

			if ($service === 'xero') {
				pg_assert_same(array('TEN' => 2206), $out[0]['records'][1]['lines'], $type . ': all of it at 10 %');
			}
		}
	}
}

// The Tax Report takes the same tax off for the same refunds.
function test_books_named_lines_refund_as_the_tax_report()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_report.php');

	$sale = array('step' => 1, 'paid' => 7406, 'charges' => 1200, 'entries' => array(array('line' => 11, 'charge' => false, 'tax' => 667), array('line' => 12, 'charge' => false, 'tax' => 201),
		array('line' => null, 'charge' => true, 'tax' => 200)), 'lines' => array(11 => array('taxable' => 3333, 'tax' => 667, 'quantity' => 1), 12 => array('taxable' => 2005, 'tax' => 201, 'quantity' => 1)));

	// The book whole, a part of its money, and its money with the shipping's.
	foreach (array(2206, 1000, 3406, 2806) as $amount) {
		$tax = array_sum(pg_tax_report_back($sale, array(array('amount' => $amount, 'created_at' => '1970-01-01 00:40:00', 'lines' => array(12 => 1))), ''));

		foreach (array('xero', 'quickbooks') as $service) {
			$out = accounting_exchange_sent($service, array_merge(accounting_named_shop(true), array(array('refund', 9, 1, $amount, 'refund', 'lines:12=1', '1970-01-01 00:40:00'), array('run'), array('books'))));
			pg_assert_same(array(array($amount, $tax)), accounting_named_refunds($out[0]), $service . ' ' . $amount . ': one tax in the books and in the report');
		}
	}
}

// Money that names no lines is shared over the whole order.
function test_books_amount_refund_over_the_whole_order()
{
	foreach (array('', 'Paid back from a till', 'lines:-1=1', 'lines:99=1') as $notes) {
		$out = accounting_exchange_sent('xero', array_merge(accounting_named_shop(), array(array('refund', 9, 1, 2206, 'refund', $notes, '1970-01-01 00:40:00'), array('run'), array('books'))));
		pg_assert_same(array(array(2206, 308)), accounting_named_refunds($out[0]), 'xero, "' . $notes . '": by the whole order\'s rates');
		pg_assert_same(array('TWENTY' => 1422, 'TEN' => 784), $out[0]['records'][1]['lines'], 'xero, "' . $notes . '": over both');
	}
}

// Two refunds of an order come to its lines, whichever way each was given and however often a row is read again.
function test_books_named_lines_refunds_make_the_lines()
{
	$ways = array(
		'two returns' => array(array('return', 5, 1, array(12 => 1), 0), array('refund', 8, 1, 2206, 'return', 'Return request #5', '1970-01-01 00:40:00'), array('run'),
			array('return', 6, 1, array(11 => 1), 0), array('refund', 9, 1, 4000, 'return', 'Return request #6', '1970-01-01 00:50:00')),
		'a return and a refund by lines' => array(array('return', 5, 1, array(12 => 1), 0), array('refund', 8, 1, 2206, 'return', 'Return request #5', '1970-01-01 00:40:00'),
			array('refund', 9, 1, 4000, 'refund', 'Reward points taken back: 3 lines:11=1', '1970-01-01 00:50:00')),
		'one return paid twice' => array(array('return', 5, 1, array(11 => 1, 12 => 1), 0), array('refund', 8, 1, 1001, 'return', 'Return request #5', '1970-01-01 00:40:00'), array('run'),
			array('refund', 9, 1, 5205, 'return_credit', 'Return request #5', '1970-01-01 00:50:00')),
	);

	foreach (array('xero', 'quickbooks') as $service) {
		foreach ($ways as $name => $steps) {
			$out = accounting_exchange_sent($service, array_merge(accounting_named_shop(), $steps, array(array('run'), array('books'))));
			$refunds = accounting_named_refunds($out[0]);
			pg_assert_same(array(2, 6206, 868), array(count($refunds), array_sum(array_column($refunds, 0)), array_sum(array_column($refunds, 1))), $service . ', ' . $name . ': the order\'s total and tax');
		}
	}
}

// Three units given back one by one, each a rounded third: nothing strays to another rate.
function test_books_named_lines_refund_unit_by_unit()
{
	$steps = array(array('order', 1, array('total' => 5500 + 10001, 'payment_method' => 'Credit/Debit Card', 'order_date' => 1000, 'paid_at' => 1000),
		array(accounting_exchange_line(11, 1, 4583, 20, 917), accounting_exchange_line(12, 3, 9092, 10, 909))), array('paid', 1));

	foreach (array(3334, 3334, 3333) as $turn => $amount) {
		$steps[] = array('refund', 7 + $turn, 1, $amount, 'refund', 'lines:12=1', '1970-01-01 00:4' . $turn . ':00');
	}

	$out = accounting_exchange_sent('xero', array_merge($steps, array(array('run'), array('books'))));
	pg_assert_same(array(array(3334, 303), array(3334, 303), array(3333, 303)), accounting_named_refunds($out[0]), 'a third of the tax each');
	pg_assert_same(array(array('TEN' => 3334), array('TEN' => 3334), array('TEN' => 3333)), array_column(array_slice($out[0]['records'], 1), 'lines'), 'at the line\'s own rate');
}

// An exchange order refunded by its lines and then cancelled: what gives its sale back is the rest of it.
function test_books_named_lines_refund_of_a_cancelled_exchange_order()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$steps = accounting_exchange_shop(20000, 13500, array('payment_method' => 'Credit/Debit Card'));
		$steps[3][3] = array(accounting_exchange_line(21, 1, 11250, 20, 2250), accounting_exchange_line(22, 1, 5909, 10, 591));
		$out = accounting_exchange_sent($service, array_merge($steps, array(array('refund', 8, 2, 6500, 'refund', 'lines:22=1', '1970-01-01 00:40:00'), array('run'), array('books'),
			array('set', 'orders', 2, array('status' => 'cancelled', 'cancelled_at' => 3000)), array('changed', 2), array('run'), array('books'))));
		pg_assert_same(667 + 2250, $out[0]['tax'], $service . ': the cup kept and the line kept');
		pg_assert_same(array(17500, 2500), array($out[1]['clearing'], $out[1]['tax']), $service . ': as if there had been no exchange');
	}
}

// A return refunded beside another return that paid an exchange order.
function test_books_named_lines_refund_beside_an_exchange()
{
	foreach (array('xero', 'quickbooks') as $service) {
		$steps = accounting_exchange_shop(8000, 8000);
		$steps[4] = array('return', 5, 1, array(11 => 2), 2);
		$out = accounting_exchange_sent($service, array_merge($steps, array(array('return', 6, 1, array(12 => 1), 0),
			array('refund', 9, 1, 5500, 'return', 'Return request #6', '1970-01-01 00:40:00'), array('run'), array('books'))));
		$refunds = array_slice($out[0]['records'], 2);
		pg_assert_same(array(array(8000, 1333), array(5500, 500)), array_map(function ($record) { return array($record['total'], $record['tax']); }, $refunds), $service . ': each return its own goods');
	}
}

function test_books_exchange_log_label()
{
	$item = pg_accounting_sync_log_item(array('id' => 1, 'kind' => 'refund', 'local_table' => 'orders', 'local_id' => 2, 'order_id' => 2, 'number' => '1002', 'status' => 'sent'));
	pg_assert_same(array(lang('Refund of exchanged goods'), 'view_order.php?id=2'), array($item['kind_label'], $item['link']), 'named as what it is, on the exchange order');
	$item = pg_accounting_sync_log_item(array('id' => 1, 'kind' => 'refund', 'local_table' => 'order_refunds', 'local_id' => 7, 'order_id' => 2, 'number' => '1002', 'status' => 'sent'));
	pg_assert_same(lang('Refund'), $item['kind_label'], 'money given back keeps its name');
}

// The same call, for a cancellation and a restore, has the parts the buyer
// kept of the return worked out anew, with no books connected or with them.
function test_books_exchange_kept_parts_follow_the_exchange_order()
{
	$out = accounting_exchange_sent('xero', array_merge(accounting_exchange_shop(13500, 13500), array(array('changed', 2), array('changed', 2), array('kept_anew'))));

	pg_assert_same(array(2, 2), end($out));
}
