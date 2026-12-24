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

function test_order_paid_mail_links_an_order_of_an_account_only()
{
	pg_assert_true(pg_order_paid_mail_linked(order_paid_mail_test_order(), true));
	pg_assert_false(pg_order_paid_mail_linked(order_paid_mail_test_order(), false), 'its account was deleted');
	pg_assert_false(pg_order_paid_mail_linked(order_paid_mail_test_order(array('user_id' => 0)), true), 'bought without an account');
	pg_assert_false(pg_order_paid_mail_linked(order_paid_mail_test_order(array('type' => 'local')), true), 'the user is the cashier');
	pg_assert_contains('pg_order_mail_button_drawn(', pg_test_function_source('pg_order_paid_mail_account'), 'the receipt mail\'s rule where it is installed');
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
	pg_assert_true(strpos($source, 'return (bool) email(') > strpos($source, 'pg_order_paid_mail_body('), 'sent after the language is let go');
}
