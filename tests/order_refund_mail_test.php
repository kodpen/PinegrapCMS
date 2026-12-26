<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The e-mail that tells a buyer a part of a paid order was refunded on View
 * Order: when it goes, what it names, and that the money comes first.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_mail.php');

/**
 * The refund branch of view_order.php.
 *
 * @return string
 */
function order_refund_mail_test_handler()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');
	$start = strpos($source, "submitted the refund modal");
	$end = ($start === false) ? false : strpos($source, "get_field_value('submit_mark_paid') == 'paid'", $start);

	pg_assert_true(($start !== false) && ($end !== false), 'the refund handler is found');

	return substr($source, $start, $end - $start);
}

function test_order_refund_mail_goes_after_the_money_and_the_cancellation()
{
	$handler = order_refund_mail_test_handler();
	$asked = strpos($handler, 'pg_order_refund_mail_asked(');
	$money = strpos($handler, 'pg_order_refund_send($order_id');
	$followed = strpos($handler, 'pg_order_refund_follow($refund_done');

	pg_assert_true(($asked !== false) && ($asked < $money), 'a sentence too long is refused before anything else');
	pg_assert_true($money < $followed, 'the money and its record, then what follows');

	$booking = pg_test_function_source('pg_order_refund_send_locked');
	pg_assert_true(strpos($booking, 'pg_refund_attempt_start(') < strpos($booking, "pg_payment_call(\$plan['driver'], 'refund'"), 'the attempt, then the service');
	pg_assert_true(strpos($booking, "pg_payment_call(\$plan['driver'], 'refund'") < strpos($booking, 'pg_order_refund_book('), 'the money, then its record');
	$booking .= pg_test_function_source('pg_order_refund_book');
	pg_assert_same(false, strpos($booking, 'process_order_cancellation('), 'nothing is cancelled under the refund lock');

	$follow = pg_test_function_source('pg_order_refund_follow');
	$cancelled = strpos($follow, 'process_order_cancellation(');
	$sent = strpos($follow, 'pg_order_refund_mail_send(');
	pg_assert_true(($cancelled !== false) && ($sent > $cancelled), 'the cancellation, then the e-mail');
	pg_assert_same(1, substr_count($follow, 'pg_order_refund_mail_send('), 'sent once');
	pg_assert_contains("pg_order_refund_mail_due(\$mail['send'], is_array(\$cancelled) ? \$cancelled['status'] : null, pg_order_refund_cancel_mails())", $follow);
}

function test_order_refund_mail_is_one_a_refund()
{
	pg_assert_same(true, pg_order_refund_mail_due(true, null, true), 'a part refund');
	pg_assert_same(false, pg_order_refund_mail_due(false, null, true), 'the box was not ticked');
	pg_assert_same(false, pg_order_refund_mail_due(true, 'success', true), 'the cancellation wrote');
	pg_assert_same(false, pg_order_refund_mail_due(true, 'already', true), 'another request cancelled it and wrote');
	pg_assert_same(true, pg_order_refund_mail_due(true, 'busy', true), 'the order was not cancelled');
	pg_assert_same(true, pg_order_refund_mail_due(true, 'success', false), 'the site sends no cancellation e-mail');
	pg_assert_same(false, pg_order_refund_mail_due(false, 'success', false), 'not asked for');
}

function test_order_refund_mail_reads_the_dialog()
{
	pg_assert_same(array('send' => true, 'message' => 'The ham ran out.', 'error' => ''), pg_order_refund_mail_asked('1', "  The ham\r\n ran out. "), 'one line');
	pg_assert_same(array('send' => false, 'message' => '', 'error' => ''), pg_order_refund_mail_asked(null, str_repeat('a', 999)), 'the box is off, the sentence is not read');
	pg_assert_same(array('send' => false, 'message' => '', 'error' => ''), pg_order_refund_mail_asked(array('1'), 'x'), 'an array is no tick');
	pg_assert_same(array('send' => true, 'message' => '', 'error' => ''), pg_order_refund_mail_asked('1', array('x')), 'an array is no sentence');
	pg_assert_same('', pg_order_refund_mail_asked('1', str_repeat('ğ', PG_ORDER_REFUND_MESSAGE_MAX))['error'], 'counted in characters');

	$long = pg_order_refund_mail_asked('1', str_repeat('ğ', PG_ORDER_REFUND_MESSAGE_MAX + 1));
	pg_assert_true($long['error'] !== '', 'one more is refused');
	pg_assert_same(PG_ORDER_REFUND_MESSAGE_MAX + 1, mb_strlen($long['message'], 'UTF-8'), 'and never cut');
}

function test_order_refund_mail_needs_an_address()
{
	pg_assert_true(pg_order_refund_mail_refusal(array('type' => 'online'), '') !== '', 'no address');
	pg_assert_true(pg_order_refund_mail_refusal(array('type' => 'local'), '') !== '', 'a walk-in counter sale');
	pg_assert_true(pg_order_refund_mail_refusal(array('type' => 'marketplace'), 'relay@example.com') !== '', 'the marketplace tells its buyer');

	$fields = pg_order_refund_mail_fields('', pg_order_refund_mail_refusal(array('type' => 'online'), ''));
	pg_assert_same(false, strpos($fields, 'refund_tell_buyer'), 'the box is not offered');
	pg_assert_contains(h(lang('The order has no e-mail address, so the buyer cannot be told by e-mail.')), $fields, 'the reason stands there');
}

function test_order_refund_mail_names_lines_and_charges()
{
	$lines = array(
		array('id' => 12, 'product_id' => 5, 'description' => 'Smoked ham'),
		array('id' => 13, 'product_id' => 6, 'description' => 'Cheese'),
		array('id' => -1, 'product_id' => 0, 'description' => 'Shipping'),
	);

	pg_assert_same(array(
		array('name' => 'Smoked ham', 'quantity' => 2.0, 'charge' => false),
		array('name' => 'Shipping', 'quantity' => 0, 'charge' => true),
	), pg_order_refund_mail_lines($lines, array(12 => 2, 13 => 0, -1 => 1)));
	pg_assert_same(array(), pg_order_refund_mail_lines($lines, array()));
}

function test_order_refund_mail_body()
{
	$data = array(
		'customer' => 'Ada <b>', 'order_number' => '1042', 'amount' => '€12.50', 'method' => 'Credit/Debit Card',
		'message' => 'Out of stock <script>', 'from_name' => 'Shop & Co',
		'lines' => array(array('name' => 'Ham <i>', 'quantity' => 2.0, 'charge' => false), array('name' => 'Shipping', 'quantity' => 0, 'charge' => true)),
	);
	$body = pg_order_refund_mail_body($data);

	foreach (array('Ada &lt;b&gt;', '1042', '€12.50', 'Credit/Debit Card', 'Out of stock &lt;script&gt;', 'Ham &lt;i&gt; × 2</li>', '<li>' . h(lang('Shipping')) . '</li>', 'Shop &amp; Co') as $text) {
		pg_assert_contains($text, $body, $text);
	}

	$amount = pg_order_refund_mail_body(array('lines' => array(), 'message' => '', 'method' => '') + $data);
	pg_assert_same(false, strpos($amount, '<ul'), 'an amount names no line');
	pg_assert_same(false, strpos($amount, h(lang('Message from the shop'))), 'no sentence, no heading');
	pg_assert_contains('€12.50', $amount);
}

function test_order_refund_mail_method_is_never_a_card()
{
	pg_assert_same(lang('Credit/Debit Card'), pg_order_refund_mail_method(array('payment_method' => 'Credit/Debit Card', 'card_type' => 'Visa', 'card_number' => '************4242')));
	pg_assert_same('iDEAL', pg_order_refund_mail_method(array('payment_method' => 'Credit/Debit Card', 'card_type' => 'iDEAL')));
	pg_assert_same('', pg_order_refund_mail_method(array()));
}

function test_order_refund_mail_dialog_keeps_what_was_typed()
{
	$first = pg_order_refund_mail_fields('ada@example.com', '');
	pg_assert_contains('aria-describedby="refund_tell_buyer_line" checked>', $first, 'ticked at first');
	pg_assert_contains('ada@example.com', $first);

	$again = pg_order_refund_mail_fields('ada@example.com', '', false, '</textarea><b>', true);
	pg_assert_contains('aria-describedby="refund_tell_buyer_line">', $again, 'switched off');
	pg_assert_contains('&lt;/textarea&gt;&lt;b&gt;</textarea>', $again, 'escaped');
	pg_assert_contains('is-invalid', $again);
}

// The language is held while the e-mail is worded, let go before it is sent.
function test_order_refund_mail_speaks_the_orders_language()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_mail.php');
	$source = substr($source, (int) strpos($source, 'function pg_order_refund_mail_send('));
	$held = strpos($source, 'pg_order_mail_lang($order, function () use (');

	foreach (array("'Your refund for order #{var:1}'", 'pg_order_refund_mail_body(', 'pg_order_money($order, (int) $cents)', 'pg_order_refund_mail_method($order)') as $inside) {
		pg_assert_true(($held !== false) && (strpos($source, $inside) > $held) && (strpos($source, $inside) < strpos($source, 'email(array(')), $inside);
	}
}
