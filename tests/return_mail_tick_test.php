<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tick "Tell the customer by e-mail" on a return
 * (includes/fn/return_mail_tick.php): each press with it on, off and left
 * out, the line for a present, and which refund e-mail names an amount.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/return_mail_tick.php';

function return_mail_tick_test_run()
{
	static $out = null;

	if ($out === null) {
		$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/returns_without_goods_run.php') . ' 2>&1');
		$at = strpos($text, '@@RESULT@@');
		$run = ($at === false) ? null : json_decode(substr($text, $at + 10), true);
		pg_assert_true(is_array($run), 'the helper ran: ' . substr($text, 0, 800));
		$out = $run['tick'];
	}

	return $out;
}

// One press three ways: the move is the same each time, only the e-mail is not.
function return_mail_tick_test_press($name)
{
	$press = return_mail_tick_test_run()[$name];

	foreach (array('left_out', 'on') as $way) {
		pg_assert_same(array(true, true, 1), array($press[$way]['ok'], $press[$way]['mailed'], count($press[$way]['mails'])), $name . ', the tick ' . $way);
	}

	pg_assert_same(array(true, null, 0), array($press['off']['ok'], $press['off']['mailed'], count($press['off']['mails'])), $name . ', the tick off: no e-mail, and nobody asked for one');

	foreach (array('status', 'log', 'events') as $part) {
		pg_assert_same($press['on'][$part], $press['off'][$part], $name . ': the ' . $part . ' without the e-mail');
	}

	return $press['on'];
}

function test_return_mail_tick_approve_and_reject()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	pg_assert_same('approved', return_mail_tick_test_press('approve')['status']);
	pg_assert_same('rejected', return_mail_tick_test_press('reject')['status']);
}

function test_return_mail_tick_without_the_goods()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	return_mail_tick_test_press('approve_without_goods');
	return_mail_tick_test_press('refund_without_goods');
}

// Money that went to the buyer is named; money recorded by hand is not, as
// nobody knows whom it went to.
function test_return_mail_tick_refund_names_only_the_buyers_money()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	foreach (array('refund_payment', 'refund_credit') as $name) {
		$mail = return_mail_tick_test_press($name)['mails'][0];

		pg_assert_same('Your refund for order #1042', $mail[0], $name);
		pg_assert_contains('refunded 22.59', $mail[1], $name);
	}

	pg_assert_contains('store credit of 22.59', return_mail_tick_test_run()['refund_credit']['on']['mails'][0][1]);

	foreach (array('refund_reference', 'refund_by_hand') as $name) {
		$mail = return_mail_tick_test_press($name)['mails'][0];

		pg_assert_same('Your return for order #1042 is settled', $mail[0], $name);
		pg_assert_contains('The return is settled.', $mail[1], $name);

		foreach (array('22.59', 'refund', 'Gift card 77', 'the way you paid') as $said) {
			pg_assert_false(stripos(implode(' ', $mail), $said), $name . ' does not say: ' . $said);
		}
	}
}

// 0 marks a return whose money went back elsewhere: nobody is mailed.
function test_return_mail_tick_refund_of_nothing()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	foreach (return_mail_tick_test_run()['refund_nothing'] as $way => $press) {
		pg_assert_same(array(true, 0, 'refunded'), array($press['ok'], count($press['mails']), $press['status']), $way);
	}
}

function test_return_mail_tick_settled_body()
{
	$settled = pg_return_refund_mail_body(array('order_number' => '9', 'amount' => '89.90', 'without_goods' => true));

	pg_assert_contains('You do not need to send anything back.', $settled);
	pg_assert_contains('Your return was settled', $settled);
	pg_assert_false(strpos($settled, '89.90'), 'an amount handed over all the same is not printed');
}

function test_return_mail_tick_posted()
{
	pg_assert_true(pg_return_mail_asked(array('notify_asked' => '1', 'notify' => '1')), 'ticked');
	pg_assert_false(pg_return_mail_asked(array('notify_asked' => '1')), 'taken out');
	pg_assert_true(pg_return_mail_asked(array()), 'a form without the tick mails as before');
}

function test_return_mail_tick_present_for()
{
	$sent = function ($name, $given = '') {
		return array('ship_to' => array('name' => $name, 'ship_to_name' => $given));
	};

	pg_assert_same('Ella Stone', pg_return_present_for($sent('Ella Stone', 'Mum'), 'Ann Fox'));
	pg_assert_same('Ella Stone', pg_return_present_for($sent('Ella Stone', 'myself'), 'Ann Fox'), 'a shop with one recipient');
	pg_assert_same('Mum', pg_return_present_for($sent('', 'Mum'), 'Ann Fox'), 'the name given in the cart');
	pg_assert_same('', pg_return_present_for($sent('Ann Fox', 'Mum'), 'Ann Fox'), 'the buyer took it');
	pg_assert_same('', pg_return_present_for($sent('ann  FOX', 'myself'), 'Ann Fox'));
	pg_assert_same('', pg_return_present_for($sent('Ann Mary Fox'), 'Ann Fox'));
	pg_assert_same('', pg_return_present_for($sent('', 'myself'), 'Ann Fox'));
	pg_assert_same('', pg_return_present_for($sent('', ''), 'Ann Fox'), 'a counter sale');
	pg_assert_same('', pg_return_present_for($sent('Ella Stone'), ''), 'no buyer to compare with');
	pg_assert_same('', pg_return_present_for(null, 'Ann Fox'), 'the delivery is gone');
}

function test_return_mail_tick_html()
{
	$plain = pg_return_mail_tick_html(true, true, '');
	pg_assert_contains(' checked', $plain);
	pg_assert_contains('name="notify_asked" value="1"', $plain);
	pg_assert_contains('Tell the customer by e-mail', $plain);
	pg_assert_false(strpos($plain, 'present'));

	$present = pg_return_mail_tick_html(true, false, 'Ella <b>');
	pg_assert_false(strpos($present, ' checked'), 'as a refused post had it');
	pg_assert_contains('The order was a present for Ella &lt;b&gt;. The e-mail goes to the buyer, who paid.', $present);
	pg_assert_contains('aria-describedby="notify_help"', $present);

	$nobody = pg_return_mail_tick_html(false, true, 'Ella');
	pg_assert_false(strpos($nobody, '<input'), 'nobody to write to: no tick');
	pg_assert_contains('cannot be told by e-mail', $nobody);
}

function test_return_mail_tick_notice()
{
	pg_assert_same('Done. No e-mail was sent to the customer.', pg_return_mail_notice(array('mailed' => null), 'Done.', 'Sent.', 'Failed.'));
	pg_assert_same('Sent.', pg_return_mail_notice(array('mailed' => true), 'Done.', 'Sent.', 'Failed.'));
	pg_assert_contains('Connection refused', pg_return_mail_notice(array('mailed' => false, 'mail_error' => 'Connection refused'), 'Done.', 'Sent.', 'Failed.'));
}

// Every press of the screen that mails reads the tick, and each of its forms
// draws it.
function test_return_mail_tick_on_the_screen()
{
	$screen = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_return.php'));

	pg_assert_same(3, substr_count($screen, "'notify' => \$notify,") + substr_count($screen, "\$options['notify'] = \$notify;"), 'the decision, the goods not wanted, the refund');
	pg_assert_same(3, substr_count($screen, "' . \$output_notify . '"), 'the answer, the goods not wanted, the refund');
	pg_assert_false(strpos($screen, 'told why by e-mail'), 'no question promises an e-mail the tick may have off');
}
