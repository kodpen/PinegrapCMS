<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the mail that tells a buyer their awaited payment was received
 * (includes/fn/order_paid_mail.php).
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
require_once(__DIR__ . '/helpers/php_run.php');

function order_paid_mail_test_order(array $over = array())
{
	return array_merge(array(
		'id' => 9,
		'status' => 'complete',
		'type' => '',
		'user_id' => 4,
		'total' => 125050,
		'paid_at' => 1765000000,
		'gift_card_short' => 0,
	), $over);
}

function test_order_paid_mail_amount_of_the_recorded_payment()
{
	$order = order_paid_mail_test_order();

	pg_assert_same(125050, pg_order_paid_mail_amount($order));
	pg_assert_same(125050, pg_order_paid_mail_amount(array('status' => 'exported') + $order), 'sent on to another system');
	pg_assert_same(0, pg_order_paid_mail_amount(array('paid_at' => 0) + $order), 'taken back, or rolled back with its receipt');
	pg_assert_same(0, pg_order_paid_mail_amount(array('total' => 0) + $order), 'nothing to pay');
	pg_assert_same(0, pg_order_paid_mail_amount(array('status' => 'cancelled') + $order), 'cancelled');
	pg_assert_same(0, pg_order_paid_mail_amount(array('status' => 'incomplete') + $order), 'a cart');
	pg_assert_same(0, pg_order_paid_mail_amount(array('type' => 'marketplace') + $order), 'the marketplace tells its buyer');
	pg_assert_same(0, pg_order_paid_mail_amount(array()), 'no such order');
}

function test_order_paid_mail_amount_waits_for_the_whole_order()
{
	$order = order_paid_mail_test_order();

	pg_assert_same(0, pg_order_paid_mail_amount(array('gift_card_short' => 700) + $order), 'the gift card part is still unpaid');
	pg_assert_same(700, pg_order_paid_mail_amount($order, 700), 'the gift card part came last');
	pg_assert_same(700, pg_order_paid_mail_amount(array('total' => 0, 'paid_at' => 0) + $order, 700), 'the cards were to pay it all');
	pg_assert_same(0, pg_order_paid_mail_amount(array('paid_at' => 0) + $order, 700), 'the transfer is still awaited');
}

// A window asks before the payment is recorded; what it says of the e-mail is
// what the sending will decide.
function test_order_paid_mail_notice_before_the_record()
{
	// No id: the address is read from the row, not from the database.
	$order = array('id' => 0, 'paid_at' => 0, 'payment_method' => 'Offline Payment', 'billing_email_address' => 'ada@example.test') + order_paid_mail_test_order();
	$sender = 'shop@example.test';

	pg_assert_same('email', pg_order_paid_mail_notice($order, 'payment', $sender));
	pg_assert_same('none', pg_order_paid_mail_notice(array('billing_email_address' => '') + $order, 'payment', $sender), 'no address');
	pg_assert_same('none', pg_order_paid_mail_notice($order, 'payment', ''), 'the site has no sender address');
	pg_assert_same('marketplace', pg_order_paid_mail_notice(array('type' => 'marketplace') + $order, 'payment', $sender));
	pg_assert_same('still_awaiting', pg_order_paid_mail_notice(array('gift_card_short' => 700) + $order, 'gift_card_short', $sender), 'the transfer is still to come');
	pg_assert_same('email', pg_order_paid_mail_notice(array('gift_card_short' => 700, 'total' => 0) + $order, 'gift_card_short', $sender), 'the gift cards were to pay it all');

	$send = pg_test_function_source('pg_order_paid_mail_send');
	pg_assert_contains('pg_order_paid_mail_to($order)', $send, 'the sending asks the same address');
	pg_assert_contains('pg_order_mail_address((int) $order[\'id\'])', pg_test_function_source('pg_order_paid_mail_to'), 'a stored order\'s address may be its contact\'s');
}

// Goods credited on a return invoice before the payment were not paid for:
// the buyer handed over the rest.
function test_order_paid_mail_names_what_was_paid_after_a_credit()
{
	$order = array('goods_credited' => 30000) + order_paid_mail_test_order();

	pg_assert_same(95050, pg_order_paid_mail_amount($order));
	pg_assert_same(0, pg_order_paid_mail_amount(array('goods_credited' => 125050) + $order), 'all of it credited: no payment came');
	pg_assert_same(700, pg_order_paid_mail_amount($order, 700), 'the gift cards\' part is its own payment');

	pg_assert_same(30000, pg_order_paid_mail_credited(30000, 0, 0));
	pg_assert_same(10000, pg_order_paid_mail_credited(30000, 20000, 0), 'the part given back as money had been paid');
	pg_assert_same(5000, pg_order_paid_mail_credited(30000, 0, 25000), 'the part that paid another order stays paid');
	pg_assert_same(0, pg_order_paid_mail_credited(10000, 25000, 0));

	foreach (array('pg_order_paid_mail_send', 'pg_order_paid_mail_notice') as $function) {
		$source = pg_test_function_source($function);
		$asked = strpos($source, "['goods_credited'] = pg_order_paid_mail_credited_of(");
		pg_assert_true(($asked !== false) && ($asked < strpos($source, 'pg_order_paid_mail_amount($order')), $function);
	}
}

// The sentence the windows add, in a request of a site that can send.
function test_order_paid_mail_line_only_when_one_goes()
{
	$seen = pg_test_php_run(<<<'PHP'
define('SOFTWARE_LANGUAGE', 'en');
define('EMAIL_ADDRESS', 'shop@example.test');
require_once($pg_dir . '/functions.php');

$order = array('status' => 'complete', 'type' => '', 'total' => 125050, 'paid_at' => 0, 'gift_card_short' => 0,
	'payment_method' => 'Offline Payment', 'transaction_id' => '', 'billing_email_address' => 'ada@example.test');

echo json_encode(array(
	pg_order_paid_mail_line($order),
	pg_order_paid_mail_line(array('billing_email_address' => '') + $order),
	pg_order_paid_mail_line(array('type' => 'marketplace') + $order),
	pg_order_paid_mail_line(array('paid_at' => 1765000000) + $order),
));
PHP
	);

	pg_assert_same(array(' The buyer is told by e-mail.', '', '', ''), $seen);
}

// Both screens that ask before one order's payment is recorded add it.
function test_order_paid_mail_line_is_in_the_windows()
{
	pg_assert_contains('h(pg_order_paid_mail_line($head_order))', pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php'), 'View Order');
	pg_assert_contains('. pg_order_paid_mail_line($payment_row);', pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_submitted_form.php'), 'a submitted form\'s fee');
}

function test_order_paid_mail_body_names_the_order_the_amount_and_the_link()
{
	$data = array('customer' => 'Ada <b>', 'order_number' => '1004', 'amount' => '$1,250.50', 'order_url' => 'https://shop.test/order?id=9&x=1', 'from_name' => 'Shop & Co');
	$body = pg_order_paid_mail_body($data);

	pg_assert_contains('The payment of your order #1004 has been received.', $body);
	pg_assert_contains('$1,250.50', $body);
	pg_assert_contains('Hello Ada &lt;b&gt;,', $body);
	pg_assert_contains('Shop &amp; Co', $body);
	pg_assert_contains('href="https://shop.test/order?id=9&amp;x=1"', $body);
	pg_assert_contains('View your order', $body);

	$plain = pg_order_paid_mail_body(array('order_url' => '', 'customer' => '') + $data);
	pg_assert_true(strpos($plain, '<a ') === false, 'no link where nobody could open the order');
	pg_assert_contains('Hello,', $plain);
}

// The mail is asked for only after the write that recorded the payment, so
// a second click, which leaves before it, sends nothing.
function test_order_paid_mail_is_asked_for_by_the_call_that_recorded_the_payment()
{
	$mark = pg_test_function_source('pg_order_mark_paid');
	pg_assert_same(1, substr_count($mark, 'pg_order_paid_mail($order_id);'));
	pg_assert_true(strpos($mark, 'pg_order_paid_mail(') > strpos($mark, 'pg_order_paid_steps('), 'after the steps of a paid order');

	$short = pg_test_function_source('pg_order_gift_card_short_paid');
	pg_assert_same(1, substr_count($short, 'pg_order_paid_mail($order_id, $amount);'));
	pg_assert_true(strpos($short, 'pg_order_paid_mail(') > strpos($short, 'pg_order_gift_card_short_paid_runs_steps('), 'only once the whole order is paid');
}

function test_order_paid_mail_speaks_the_orders_language()
{
	$source = pg_test_function_source('pg_order_paid_mail_send');
	$held = strpos($source, 'pg_order_mail_lang($order,');

	pg_assert_true(($held !== false) && ($held < strpos($source, "'The payment of your order")) && ($held < strpos($source, 'pg_order_money(')));
	pg_assert_true(strpos($source, '$sent = (bool) email(') > strpos($source, 'pg_order_paid_mail_body('), 'sent after the language is let go');
}

// The buyer who paid at the till waited for no word of it: recording the
// money later sends none.
function test_order_paid_mail_is_silent_for_a_sale_paid_at_the_till()
{
	$send = pg_test_function_source('pg_order_paid_mail_send');
	$silent = strpos($send, "if ((int) (\$order['paid_at'] ?? 0) > 0) {\n                return false;");

	pg_assert_true($silent !== false, 'a stamped counter sale ends there');
	pg_assert_true(strpos($send, 'pg_order_is_counter_sale($order)') < $silent, 'only a counter sale');
	pg_assert_true($silent < strpos($send, 'pg_order_paid_mail_amount('), 'before the amount is worked out');
}

// The receipt of an order that waits for its payment keeps the member number
// back; the mail that says the payment came is where the buyer reads it.
function test_order_paid_mail_body_names_the_membership_the_payment_opened()
{
	if (!defined('MEMBER_ID_LABEL')) {
		define('MEMBER_ID_LABEL', 'Member ID');
	}

	$data = array('customer' => 'Ada', 'order_number' => '1004', 'amount' => '€222.00', 'order_url' => '', 'from_name' => 'Shop');
	$member = array('name' => 'Desk <b>', 'note' => array('number' => 'M<1', 'where' => 'page', 'url' => 'https://shop.test/m?a=1&b=2'));
	$body = pg_order_paid_mail_body(array('memberships' => array($member)) + $data);

	pg_assert_contains('Desk &lt;b&gt;', $body);
	pg_assert_contains(h(MEMBER_ID_LABEL) . ': <strong>M&lt;1</strong>', $body);
	pg_assert_contains('<a href="https://shop.test/m?a=1&amp;b=2">' . h(lang('Open your membership')) . '</a>', $body);

	pg_assert_true(strpos(pg_order_paid_mail_body($data), h(MEMBER_ID_LABEL)) === false, 'an order that sold none says nothing of it');
}

function test_order_paid_mail_memberships_are_read_as_the_buyers_copy()
{
	$source = pg_test_function_source('pg_order_paid_mail_memberships');
	$asked = strpos($source, "pg_order_receipt_audience('customer')");
	$back = strpos($source, 'pg_order_receipt_audience($audience)');

	pg_assert_true(($asked !== false) && ($asked < strpos($source, 'pg_order_receipt_notes(')) && (strpos($source, 'finally') < $back), 'the reader is put back');
	pg_assert_contains('pg_order_paid_mail_memberships($order, $to)', pg_test_function_source('pg_order_paid_mail_send'));
}

function test_order_paid_mail_writes_the_number_to_the_accounts_own_address_alone()
{
	$note = array('number' => 'M1', 'where' => 'account', 'url' => 'https://shop.test/m');
	$hidden = array('number' => '') + $note;

	pg_assert_same($note, pg_order_paid_mail_member_note($note, 0, '', 'ada@example.test'), 'a guest');
	pg_assert_same($note, pg_order_paid_mail_member_note($note, 7, 'Ada@example.test', 'ada@example.test '), 'the account\'s address');
	pg_assert_same($hidden, pg_order_paid_mail_member_note($note, 7, 'ada@example.test', 'new@example.test'), 'another address of the customer');
}
