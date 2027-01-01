<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the parts of a cancelled order's money that cards paid
 * (includes/fn/order_cancel_parts.php): the cancel box, the notice after the
 * cancel and the cancellation e-mail all read pg_order_cancel_parts().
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_cancel_parts.php');

// One applied card with the gift_cards row it names (card_id null: deleted).
function order_cancel_parts_card($amount, array $card = array())
{
	return $card + array('amount' => $amount, 'givex' => 0, 'card_id' => 7, 'user_id' => 0, 'expiration_date' => '0000-00-00', 'expires_at' => 0);
}

function order_cancel_parts_strings(array $lines)
{
	return array_map(function ($line) {
		return $line['string'];
	}, $lines);
}

function order_cancel_parts_money($cents)
{
	return 'EUR ' . number_format($cents / 100, 2, '.', '');
}

function test_order_cancel_parts_tells_the_kinds_apart()
{
	$parts = pg_order_cancel_parts(
		array('payment' => 4000, 'gift_card' => 4950),
		array(order_cancel_parts_card('3000'), order_cancel_parts_card('1950', array('user_id' => 12))),
		0, '2026-12-23', 1793000000);

	pg_assert_same(array('payment' => 4000, 'refunded' => 0, 'gift_card' => 3000, 'store_credit' => 1950, 'cards' => 4950, 'closed' => 0, 'provider' => 0, 'rest' => 0), $parts);
}

// A return gives card money back first from the last cards, as the site log
// line names them (pg_order_gift_card_refund_line()).
function test_order_cancel_parts_takes_what_a_return_gave_back_off()
{
	$parts = pg_order_cancel_parts(
		array('payment' => 0, 'gift_card' => 3500),
		array(order_cancel_parts_card(3000), order_cancel_parts_card(1950, array('user_id' => 12))),
		2000, '2026-12-23', 1793000000);

	pg_assert_same(3000, $parts['gift_card'], 'the first card whole');
	pg_assert_same(500, $parts['store_credit'], 'the last one trimmed');
	pg_assert_same(3450, $parts['refunded'], 'the payment refunded and the card part given back');
}

function test_order_cancel_parts_cards_that_cannot_take_it()
{
	$now = 1793000000;
	$parts = pg_order_cancel_parts(
		array('payment' => 0, 'gift_card' => 15000),
		array(
			order_cancel_parts_card(1000, array('card_id' => null, 'user_id' => null, 'expiration_date' => null, 'expires_at' => null)),
			order_cancel_parts_card(2000, array('expiration_date' => '2026-12-22')),
			order_cancel_parts_card(3000, array('expiration_date' => '2026-12-23')),
			order_cancel_parts_card(4000, array('user_id' => 12, 'expires_at' => $now)),
			order_cancel_parts_card(5000, array('givex' => 1, 'card_id' => null)),
		),
		0, '2026-12-23', $now);

	pg_assert_same(11000, $parts['gift_card'], 'a deleted, an expired and a provider\'s card are gift cards');
	pg_assert_same(4000, $parts['store_credit'], 'expired store credit stays store credit');
	pg_assert_same(7000, $parts['closed'], 'deleted, past its day, ended; not on its last day');
	pg_assert_same(5000, $parts['provider'], 'the provider\'s card is not a deleted one');
}

function test_order_cancel_parts_lines_of_the_box_and_the_notice()
{
	$none = pg_order_cancel_parts(array('payment' => 9000, 'gift_card' => 0), array(), 0, '2026-12-23', 1793000000);
	pg_assert_same(array(), pg_order_cancel_parts_lines($none, 'order_cancel_parts_money', true), 'no card paid: no line');

	$parts = array('payment' => 0, 'refunded' => 0, 'gift_card' => 3000, 'store_credit' => 1950, 'cards' => 4950, 'closed' => 1000, 'provider' => 500);
	$before = pg_order_cancel_parts_lines($parts, 'order_cancel_parts_money', true);
	$after = pg_order_cancel_parts_lines($parts, 'order_cancel_parts_money', false);

	pg_assert_same(4, count($before));
	pg_assert_same(array('EUR 30.00', 'EUR 19.50', 'EUR 10.00', 'EUR 5.00'), array_map(function ($line) { return $line['vars'][0]; }, $before));
	pg_assert_same(array_column($before, 'vars'), array_column($after, 'vars'), 'the same figures before and after');
	pg_assert_contains('will NOT be returned automatically', $before[0]['string']);
	pg_assert_contains('was NOT returned automatically', $after[0]['string']);
	pg_assert_true(!in_array($before[1]['string'], order_cancel_parts_strings($after), true), 'store credit in its own tense');
}

function test_order_cancel_parts_mail_rows()
{
	$html = pg_order_cancel_parts_mail_html(array('payment' => 0, 'refunded' => 2000, 'gift_card' => 3000, 'store_credit' => 1950, 'cards' => 4950, 'closed' => 0, 'provider' => 0), 'order_cancel_parts_money');
	pg_assert_contains('EUR 20.00', $html, 'the earlier refund');
	pg_assert_contains('EUR 30.00', $html, 'the gift card part');
	pg_assert_contains('EUR 19.50', $html, 'the store credit part');

	pg_assert_same('', pg_order_cancel_parts_mail_html(array('payment' => 9000, 'refunded' => 0, 'gift_card' => 0, 'store_credit' => 0, 'cards' => 0, 'closed' => 0, 'provider' => 0), 'order_cancel_parts_money'), 'an order no card paid and nobody refunded: the mail as before');

	$markup = pg_order_cancel_parts_mail_html(array('payment' => 0, 'refunded' => 2000, 'gift_card' => 0, 'store_credit' => 0, 'cards' => 0, 'closed' => 0, 'provider' => 0), function () { return '<b>'; });
	pg_assert_true(strpos($markup, '<b>') === false, 'the money text is escaped');
}

// The page before the cancel and the e-mail after it take the sentence from
// one place.
function test_order_cancel_cards_text()
{
	$none = array('payment' => 9000, 'refunded' => 0, 'gift_card' => 0, 'store_credit' => 0, 'cards' => 0, 'closed' => 0, 'provider' => 0);
	pg_assert_same('', pg_order_cancel_cards_text($none), 'payment money alone');

	foreach (array('gift_card', 'store_credit') as $kind) {
		$parts = array($kind => 3000, 'cards' => 3000) + $none;
		$text = pg_order_cancel_cards_text($parts);
		pg_assert_same(lang('What was paid by gift card or store credit is returned separately, by hand. Please contact us about it.'), $text, $kind);
		pg_assert_contains(h($text), pg_order_cancel_parts_mail_html($parts, 'order_cancel_parts_money'), 'the e-mail says the same of ' . $kind);
	}
}

// The box, the notices and the e-mail read the one function.
function test_order_cancel_parts_readers()
{
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php');
	pg_assert_same(3, substr_count($screen, 'pg_order_cancel_parts_lines('), 'the box, the banner and the notice');
	pg_assert_contains('pg_order_cancel_parts_lines(', pg_test_read_source(PG_FUNCTIONS_DIR . '/cancel_order.php'), 'the list\'s row Cancel');
	pg_assert_contains('pg_order_cancel_parts_mail_html(', pg_test_function_source('_send_order_cancellation_email'), 'the e-mail');
	pg_assert_same(1, substr_count(pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php'), ' _send_order_cancellation_email($order, $mail_reason, $refund_status_outcome, $payment_by_hand)'), 'one call, in the cancellation every door goes through');
}
