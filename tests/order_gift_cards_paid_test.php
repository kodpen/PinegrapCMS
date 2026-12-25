<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the gift cards of an order that waits for its payment
 * (includes/fn/order_gift_cards_paid.php): when they are made, that they are
 * made once, the store sending them first, and what the buyer reads.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The stories tests/helpers/order_access_paid_run.php tells; null without SQLite.
function _order_gift_cards_paid_run()
{
	static $result = null;

	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_access_paid_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? (json_decode($parts[1], true)['gift'] ?? null) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function _order_gift_cards_paid_source($path)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path));
}

function test_order_gift_cards_paid_transfer()
{
	if (($run = _order_gift_cards_paid_run()) === null) {
		return;
	}

	$transfer = $run['transfer'];

	pg_assert_same(array(array(), 0), $transfer['before'], 'no card and no e-mail before the payment');
	pg_assert_same(array(0, array()), $transfer['asked early'], 'an unpaid order makes none, whoever asks');
	pg_assert_same(array(1 => array('cards' => 1, 'amount' => 5000, 'paid' => false)), $transfer['waiting']);
	pg_assert_same(array(1 => 'Sent when your payment arrives'), $transfer['label'], 'the buyer reads it on the line');
	pg_assert_same(array(array(), array(5 => '<p>Gift card: Sent when your payment arrives</p>')), $transfer['access rows'], 'a card alone is no access that waits; the receipt names it above its lines');

	pg_assert_same(1, $transfer['paid']);
	pg_assert_same(array(1, 1), array(count($transfer['cards']), $transfer['mails']), 'one card, one e-mail');
	pg_assert_same(array(5000, 'friend1@example.com', ''), array((int) $transfer['cards'][0]['balance'], $transfer['cards'][0]['mail_to'], $transfer['cards'][0]['start']), 'sent at once');
	pg_assert_same(array('de'), $transfer['spoken'], 'in the language of the order');
	pg_assert_same(array(array(), array()), array($transfer['waiting after'], $transfer['label after']));
	pg_assert_same(array(0, 1), array($transfer['again'], $transfer['cards again']), 'a second payment makes no second card');
}

function test_order_gift_cards_paid_taken_back_leaves_them()
{
	if (($run = _order_gift_cards_paid_run()) === null) {
		return;
	}

	$transfer = $run['transfer'];

	pg_assert_same(array(0, 1, array()), array_slice($transfer['taken back'], 0, 3), 'the card stays and nothing waits');
	pg_assert_contains('stay valid', $transfer['taken back'][3], 'the question names it');
	pg_assert_same(array(0, 1, 1), $transfer['paid again'], 'paid again: still one card and one e-mail');

	$with = pg_order_payment_undo_question(null, 0, 'The gift cards stay.');
	pg_assert_contains('The gift cards stay.', $with);
	pg_assert_false(strpos(pg_order_payment_undo_question(null, 0), 'The gift cards stay.'));
}

function test_order_gift_cards_paid_sent_by_the_store_first()
{
	if (($run = _order_gift_cards_paid_run()) === null) {
		return;
	}

	$released = $run['released'];

	pg_assert_same(array(2, 2), array($released['sent'], count($released['cards'])), 'one card a unit');
	pg_assert_same(array(3), array_map('intval', $released['by']), 'made by who sent them');
	pg_assert_contains('before its payment arrived', $released['log'], 'the Site Log says so');
	pg_assert_same(array('begin', 'commit'), $released['transactions'], 'as one piece');
	pg_assert_same(array(0, array(), array()), array($released['twice'], $released['waiting'], $released['label']), 'asked again: none is left');
	pg_assert_same(array(0, 2, 2), array($released['paid'], $released['after'], $released['mails']), 'the payment makes no second card');
}

function test_order_gift_cards_paid_orders_that_owe_nothing()
{
	if (($run = _order_gift_cards_paid_run()) === null) {
		return;
	}

	pg_assert_same(array(1, 0, 1, array()), array_slice($run['paid at once'], 1), 'an order paid at once: with the order, as before');
	pg_assert_same(array(1, 1, 0), $run['nothing to pay'], 'so is one with a total of 0');
	pg_assert_same(array(1, 0, 1, array(), array()), $run['before the update'], 'an order completed before the update keeps its one card');
	pg_assert_same(array(false, array(), array()), $run['no mark to write'], 'files of this version before its database');
}

function test_order_gift_cards_paid_part_payments()
{
	if (($run = _order_gift_cards_paid_run()) === null) {
		return;
	}

	pg_assert_same(array(0, 0, 0, 1), $run['short'], 'a gift card that could not be drawn whole is still owed');
	pg_assert_same(array(1, 1), $run['short made up']);
	pg_assert_same(array(0, 0, 1, 1), $run['part'], 'an invoice paid in part makes none, paid in full it does');
}

function test_order_gift_cards_paid_cancelled_and_returned()
{
	if (($run = _order_gift_cards_paid_run()) === null) {
		return;
	}

	pg_assert_same(array(0, 0, array(), 0, array()), $run['cancelled'], 'a cancelled order makes none, by payment or by hand');
	pg_assert_same(array(1, 1, 1), $run['restored'], 'taken up again it waits as before');
	pg_assert_same(array(array(1 => array('cards' => 2, 'amount' => 10000, 'paid' => false)), 1, 2), $run['one returned'], 'a returned unit has no card');
}

function test_order_gift_cards_paid_later_of_the_two_days()
{
	pg_assert_same('2027-02-14', pg_order_gift_card_later_day('2027-02-14', '2027-01-02'), 'a day still ahead is kept');
	pg_assert_same('2027-01-02', pg_order_gift_card_later_day('2026-12-25', '2027-01-02'), 'a day gone by becomes the day of the payment');
	pg_assert_same('0000-00-00', pg_order_gift_card_later_day('0000-00-00', '2027-01-02'), 'no day: at once');
	pg_assert_same(null, pg_order_gift_card_later_day(null, '2027-01-02'));

	if (($run = _order_gift_cards_paid_run()) === null) {
		return;
	}

	list($ahead, $until_ahead, $until, $cards) = $run['days'];

	pg_assert_same(array($ahead . ' 12:00:00', $until_ahead), array($cards[0]['start'], $cards[0]['until']));
	pg_assert_same($until, $cards[1]['until'], 'the validity counts from the day it is sent');
	pg_assert_same(array('', $until), array($cards[2]['start'], $cards[2]['until']));
}

function test_order_gift_cards_paid_card_that_sells_access_too()
{
	if (($run = _order_gift_cards_paid_run()) === null) {
		return;
	}

	$mixed = $run['mixed'];

	pg_assert_same(array(0, array()), array_slice($mixed['held'], 0, 2), 'card and access wait together');
	pg_assert_same(array(1, 1, array(), PG_ACCESS_WAITS_PAYMENT_CARDS_SENT, 0), $mixed['sent'], 'the store sends the card, the access goes on waiting');
	pg_assert_same(array(1, 1, array(3)), $mixed['paid'], 'the payment opens it and makes no second card');
}

function test_order_gift_cards_paid_card_deleted_after_a_release_stays_deleted()
{
	if (($run = _order_gift_cards_paid_run()) === null) {
		return;
	}

	pg_assert_same(array(array(), 0, array(), 0, 0, array()), $run['deleted since']['card'], 'a card line is done with its release');
	pg_assert_same(array(array(), 0, array(), 1, 0, array(3)), $run['deleted since']['card and course'], 'the payment opens the access and makes no card');
}

function test_order_gift_cards_paid_delivery_word()
{
	if (($run = _order_gift_cards_paid_run()) === null) {
		return;
	}

	$usual = array('Immediate', '', '');

	foreach (array('card', 'card and course') as $kind) {
		pg_assert_same(array('When the payment arrives', '', 'When the payment arrives'), $run['word'][$kind]['waits'], $kind . ': only a day ahead stands');
		pg_assert_same($usual, $run['word'][$kind]['sent'], $kind . ': sent by the store, the order still unpaid');
	}

	foreach (array('paid', 'cancelled', 'refunded') as $kind) {
		pg_assert_same($usual, $run['word'][$kind], $kind);
	}
}

function test_order_gift_cards_paid_receipt_mail_and_deleted_product()
{
	if (($run = _order_gift_cards_paid_run()) === null) {
		return;
	}

	pg_assert_same(array(array(), array(1 => 'Sent when your payment arrives'), array()), $run['mail'], 'the e-mail is drawn before the mark; a paid order says nothing');
	pg_assert_same(array(1, 1, 1, 'Gift Card'), array_slice($run['product deleted'], 0, 4), 'a product deleted meanwhile takes no card away');
	pg_assert_contains('Your code: CARD', $run['product deleted'][4]);
}

function test_order_gift_cards_paid_line_label()
{
	$cards = array(4 => 'Sent when your payment arrives');

	pg_assert_same('Sent when your payment arrives', pg_order_gift_card_label_with('', $cards, 4));
	pg_assert_same('Pre-order - Sent when your payment arrives', pg_order_gift_card_label_with('Pre-order', $cards, 4));
	pg_assert_same('Pre-order', pg_order_gift_card_label_with('Pre-order', $cards, 5));
	pg_assert_same('', pg_order_gift_card_label_with('', array(), 5));
}

// An app connected by sign-in makes no gift card: the order is paid, what
// else it sold opens, and the cards wait for a person of the store.
function test_order_gift_cards_paid_sign_in_app_makes_none()
{
	if (($run = _order_gift_cards_paid_run()) === null) {
		return;
	}

	$bell = array(array('gift_cards_wait', '1042', 1));
	$app = $run['sign-in'];
	pg_assert_same(array(1, array(0, array(PG_ACCESS_WAITS_PERSON, null), array(3), $bell)), array($app['paid'][0], array($app['paid'][1][0], array($app['paid'][1][1][0], null), $app['paid'][1][2], $app['paid'][1][3])), 'the course opens, no card is made, the staff are told');
	pg_assert_true($app['paid'][1][1][1] !== PG_ACCESS_WAITS_PAYMENT, 'the course waits no more');
	pg_assert_same(array(1 => array('cards' => 2, 'amount' => 10000, 'paid' => true)), $app['waiting']);
	pg_assert_same(array(0, 0, $bell), array($app['again'][0], $app['again'][1][0], $app['again'][1][3]), 'paid again: nothing, and the staff are told once');
	pg_assert_same(array(0, 0), $app['send'], 'the app does not send them either');
	pg_assert_same(0, $app['visit'], 'no visit makes them');
	pg_assert_same(array(2, 2, 2, 'The gift cards of order #{var:1} were sent by the store ({var:2} card(s)).'), $app['person']);
	pg_assert_same(array(0, 0, 2, array()), $app['twice']);

	pg_assert_same(array(0, array()), array($run['sign-in reads'][0], $run['sign-in reads'][2]), 'reading the order opens nothing');
	pg_assert_same(array(1, array(3), array()), array($run['buyer visits'][0], $run['buyer visits'][2], $run['buyer visits'][3]), 'the buyer\'s visit opens what a person had paid');

	pg_assert_same(array(array(false), 1, 1), $run['a person pays'], 'a payment recorded by a person makes them');
	pg_assert_same(array(0, array(0, array(PG_ACCESS_WAITS_PERSON), array(), $bell), array()), $run['sign-in in the ERP'], 'inside the receipt\'s transaction too');
	pg_assert_same(array(0, 0, array(0, array(PG_ACCESS_WAITS_PERSON), array(), $bell)), $run['sign-in completes'], 'an order completed already paid');
	pg_assert_same(array(0, array(0, array(PG_ACCESS_WAITS_PERSON), array(), $bell), 1, 1, array(3)), array_slice($run['sign-in mixed'], 0, 5), 'the access sold beside a card waits with it');
	pg_assert_true($run['sign-in mixed'][5][0] < '9999', 'and carries no mark afterwards');
}

function test_order_gift_cards_paid_send_question_of_a_paid_order()
{
	pg_assert_contains('This order is not paid', pg_order_gift_cards_send_question('$50.00'));
	pg_assert_contains('The order is paid.', pg_order_gift_cards_send_question('$50.00', true));
	pg_assert_contains('$50.00', pg_order_gift_cards_send_question('$50.00', true));
}

function test_order_gift_cards_paid_bell_line()
{
	$display = pg_notification_display(array('action' => 'gift_cards_wait', 'title' => '10<b>', 'order_id' => '9', 'target_user_id' => 0));

	pg_assert_same('view_order.php?id=9', $display['url']);
	pg_assert_same('gift_cards_wait', $display['action']);
	pg_assert_contains('10&lt;b&gt;', $display['short']);
	pg_assert_same('The order is paid. Its gift cards wait to be sent.', $display['brief']);
	pg_assert_same('shop', pg_notification_module('gift_cards_wait'));
	pg_assert_contains("'gift_cards_wait' => array('order', 'order_id')", _order_gift_cards_paid_source('includes/api/resources/account.php'), 'the API names the order');
	pg_assert_true(in_array('gift_cards_wait', pg_notification_record_kinds()['order_id']['actions'], true), 'it goes with its order');
}

function test_order_gift_cards_paid_wiring()
{
	$completion = _order_gift_cards_paid_source('includes/fn/order_completion.php');
	pg_assert_contains("\$product['gift_card_waits'] = \$waits_payment;", $completion);

	$view = _order_gift_cards_paid_source('view_order.php');
	$send = strpos($view, 'pg_order_gift_cards_send($order_id');
	pg_assert_true($send !== false, 'the store sends them from View Order');
	pg_assert_true(strpos($view, 'validate_token_field();') < $send, 'behind the form\'s token');
	pg_assert_contains('pg_order_gift_cards_stay_text(', $view, 'the take-back names the cards that stay');
}
