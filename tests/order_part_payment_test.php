<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order whose bank transfer came only in part
 * (includes/fn/order_part_payment.php): what came in and what is still to be
 * paid, on View Order, in the Payment Received question and on My Account's
 * order page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function order_part_payment_test_order(array $over = array())
{
	return array_merge(array(
		'id' => 5,
		'status' => 'complete',
		'payment_method' => 'Offline Payment',
		'paid_at' => 0,
		'total' => 9764500,
		'refunded_amount' => 0,
		'gift_card_short' => 0,
		'charged_currency' => '',
	), $over);
}

function test_order_part_payment_names_what_came_and_what_is_left()
{
	$order = order_part_payment_test_order();

	pg_assert_same(array('state' => 'waiting', 'received' => 5000000, 'left' => 4764500), pg_order_part_payment($order, 5000000));
	pg_assert_same(null, pg_order_part_payment($order, 0), 'nothing came: only awaiting');
	pg_assert_same(null, pg_order_part_payment($order, 9764500), 'all of it came');
	pg_assert_same(4765500, pg_order_part_payment(order_part_payment_test_order(array('gift_card_short' => 1000)), 5000000)['left'], 'with the part the gift cards left unpaid');
	pg_assert_same(null, pg_order_part_payment(order_part_payment_test_order(array('payment_method' => 'Credit/Debit Card')), 5000000), 'a card payment is not a transfer');
	pg_assert_same(null, pg_order_part_payment(order_part_payment_test_order(array('status' => 'incomplete')), 5000000), 'a cart');
}

function test_order_part_payment_after_payment_received()
{
	$marked = order_part_payment_test_order(array('paid_at' => 1765000000));

	pg_assert_same(array('state' => 'marked', 'received' => 5000000, 'left' => 4764500), pg_order_part_payment($marked, 5000000), 'the invoice still owes');
	pg_assert_same(null, pg_order_part_payment($marked, 0), 'marked without any receipt: as before');
	pg_assert_same(null, pg_order_part_payment(array('refunded_amount' => 4764500) + $marked, 5000000), 'the rest was given back');
	pg_assert_same('', pg_order_part_payment_question($marked, pg_order_part_payment($marked, 5000000)));
	pg_assert_same('', pg_order_part_payment_notice(pg_order_part_payment($marked, 5000000), 'strval'), 'the customer is not asked for it');
	pg_assert_contains('Open on the invoice', pg_order_part_payment_rows($marked, pg_order_part_payment($marked, 5000000)));
}

function test_order_part_payment_of_a_cancelled_order()
{
	$cancelled = order_part_payment_test_order(array('status' => 'cancelled'));
	$part = pg_order_part_payment($cancelled, 5000000);

	pg_assert_same(array('state' => 'cancelled', 'received' => 5000000, 'left' => 0), $part);
	pg_assert_true(strpos(pg_order_part_payment_rows($cancelled, $part), 'Still to be paid') === false, 'nothing more is asked for');
	pg_assert_contains('Received so far', pg_order_part_payment_rows($cancelled, $part));
	pg_assert_same('', pg_order_part_payment_notice($part, 'strval'));
	// "No payment received" would be wrong of it.
	pg_assert_same(null, pg_order_view_states($cancelled + array('part_payment' => $part), array(), '2026-11-22')['payment']);
}

function test_order_part_payment_pill_is_the_counter_sales()
{
	$order = order_part_payment_test_order();
	$part = pg_order_part_payment($order, 5000000);
	$states = pg_order_view_states($order + array('part_payment' => $part), array(), '2026-11-22');
	$counter = pg_order_view_counter_payment(array('erp' => true, 'receipts' => array(array('id' => 1, 'amount' => 5000000)), 'total' => 9764500));

	pg_assert_same(array('Partially paid', 'amber'), $states['payment']);
	pg_assert_same($states['payment'], array(lang($counter['pill'][0]), $counter['pill'][1]), 'one rule, one word');
	pg_assert_same(array('Awaiting bank transfer', 'amber'), pg_order_view_states($order, array(), '2026-11-22')['payment'], 'nothing came yet');

	$account = pg_order_view_states(array('erp_on_account' => 1, 'part_payment' => $part) + $order, array(), '2026-11-22');
	pg_assert_same(array('On account', 'amber'), $account['payment'], 'an order on the account stays on it');

	$marked = array('paid_at' => 1765000000) + $order;
	pg_assert_same(array('Paid', 'teal'), pg_order_view_states($marked + array('part_payment' => pg_order_part_payment($marked, 5000000)), array(), '2026-11-22')['payment']);
}

function test_order_part_payment_texts_name_the_amounts_in_the_orders_currency()
{
	$order = order_part_payment_test_order();
	$part = pg_order_part_payment($order, 5000000);
	$question = pg_order_part_payment_question($order, $part);
	$rows = pg_order_part_payment_rows($order, $part);

	foreach (array($question, $rows) as $text) {
		pg_assert_contains(pg_order_money($order, 5000000), html_entity_decode($text, ENT_QUOTES, 'UTF-8'));
		pg_assert_contains(pg_order_money($order, 4764500), html_entity_decode($text, ENT_QUOTES, 'UTF-8'));
	}

	pg_assert_same('', pg_order_part_payment_question($order, null));
	pg_assert_same('', pg_order_part_payment_rows($order, null));

	$notice = pg_order_part_payment_notice($part, function ($minor) {
		return '[' . $minor . ']';
	});
	pg_assert_contains('Received so far: [5000000]', $notice);
	pg_assert_contains('Still to be paid: [4764500]', $notice);
}

function test_order_part_payment_is_read_by_both_screens()
{
	$panel = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_view_order_screen_content.php');

	pg_assert_contains("\$head_order['part_payment'] = pg_order_part_payment_of(\$row);", $panel);
	pg_assert_contains('pg_order_part_payment_question($head_order,', $panel);
	pg_assert_contains('pg_order_part_payment_rows($head_order,', $panel);
	pg_assert_contains('pg_order_part_payment_notice(pg_order_part_payment_of($row))', $page);
}

// Print Order names the rest beside the status, and its items scroll in a box
// of their own on a phone; paper keeps the whole table.
function test_order_part_payment_on_the_printed_order()
{
	$print = (string) file_get_contents(PG_FUNCTIONS_DIR . '/print_order.php');

	pg_assert_contains('$part_payment = pg_order_part_payment_of($row);', $print);
	pg_assert_contains('@media screen { .print-order-items { overflow-x: auto; } }', $print);
	pg_assert_contains('.print-order-info > tbody > tr > td { display: block;', $print, 'the address columns stand under each other');
	pg_assert_contains('<div class="print-order-items" role="region" tabindex="0"', $print);
}

// The way to record the rest is for who may record a receipt, and only while
// something is open; the receipt that closes the invoice takes it all away.
function test_order_part_payment_record_the_rest()
{
	$url = 'add_erp_receipt.php?direction=collection&invoice_id=7&back_order=5';

	foreach (array(0, 1765000000) as $paid_at) {
		$order = order_part_payment_test_order(array('erp_invoice_id' => 7, 'paid_at' => $paid_at));
		$part = pg_order_part_payment($order, 5000000);

		pg_assert_same($url, pg_order_part_payment_receipt_url($order, $part, true));
		pg_assert_same('', pg_order_part_payment_receipt_url($order, $part, false), 'no right, no link');
		pg_assert_contains('href="' . h($url) . '"', pg_order_part_payment_rows($order, $part, $url));
		pg_assert_true(strpos(pg_order_part_payment_rows($order, $part), 'Record a Receipt') === false);

		$closed = pg_order_part_payment($order, 9764500);
		pg_assert_same(null, $closed, 'closed by a later receipt');
		pg_assert_same('', pg_order_part_payment_rows($order, $closed, pg_order_part_payment_receipt_url($order, $closed, true)));
	}

	$cancelled = order_part_payment_test_order(array('erp_invoice_id' => 7, 'status' => 'cancelled'));
	pg_assert_same('', pg_order_part_payment_receipt_url($cancelled, pg_order_part_payment($cancelled, 5000000), true));
}
