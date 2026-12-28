<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tick "Tell the customer by e-mail" on a return
 * (includes/fn/return_mail_tick.php): each press with it on, off and left
 * out, the line for goods that went to somebody else, and which refund e-mail
 * names an amount.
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

function return_mail_tick_test_run($part = 'tick')
{
	static $out = null;

	if ($out === null) {
		$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/returns_without_goods_run.php') . ' 2>&1');
		$at = strpos($text, '@@RESULT@@');
		$run = ($at === false) ? null : json_decode(substr($text, $at + 10), true);
		pg_assert_true(is_array($run), 'the helper ran: ' . substr($text, 0, 800));
		$out = $run;
	}

	return $out[$part];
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

// The goods went to the buyer, so every refund names its amount; one recorded
// by hand its way and its reference too.
function test_return_mail_tick_refund_names_the_amount()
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

	foreach (array('refund_reference' => true, 'refund_by_hand' => false) as $name => $typed) {
		$mail = return_mail_tick_test_press($name)['mails'][0];

		pg_assert_same('Your refund for order #1042', $mail[0], $name);
		pg_assert_contains('refunded 22.59', $mail[1], $name);
		pg_assert_contains('by bank transfer', $mail[1], $name);
		pg_assert_same($typed, strpos($mail[1], 'Gift card 77') !== false, $name);
		pg_assert_same($typed, strpos($mail[1], 'Refund reference') !== false, $name . ': no empty reference');
		pg_assert_false(strpos($mail[1], 'the way you paid'), $name);
	}
}

// Whether a refund by hand names its amount: what the press said, else whom
// the goods went to. Money sent through the payment service or given as store
// credit is the buyer's whatever was said.
function test_return_mail_tick_money_that_went_elsewhere()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$told = return_mail_tick_test_run('whose_money');

	foreach (array('buyer' => array('left_out' => true, 'to_buyer' => true, 'elsewhere' => false), 'other' => array('left_out' => false, 'to_buyer' => true, 'elsewhere' => false)) as $who => $ways) {
		foreach ($ways as $said => $named) {
			$mail = $told[$who][$said]['manual'];
			$case = $who . ', ' . $said;

			pg_assert_same($named ? 'Your refund for order #1042' : 'Your return for order #1042 is settled', $mail[0], $case);

			foreach (array('22.59', 'refund', 'TR-551', 'bank transfer') as $word) {
				pg_assert_same($named, stripos(implode(' ', $mail), $word) !== false, $case . ': ' . $word);
			}

			foreach (array('driver', 'credit') as $method) {
				pg_assert_same('Your refund for order #1042', $told[$who][$said][$method][0], $case . ', ' . $method);
				pg_assert_contains('refunded 22.59', $told[$who][$said][$method][1], $case . ', ' . $method);
				pg_assert_false(strpos($told[$who][$said][$method][1], 'TR-551'), $case . ', ' . $method . ': the reference is of a refund by hand');
			}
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
	$settled = pg_return_refund_mail_body(array('order_number' => '9', 'amount' => '89.90', 'by_hand' => true, 'reference' => 'TR-1', 'settled' => true, 'without_goods' => true));

	pg_assert_contains('You do not need to send anything back.', $settled);
	pg_assert_contains('Your return was settled', $settled);
	pg_assert_false(strpos($settled, '89.90'), 'an amount handed over all the same is not printed');
	pg_assert_false(strpos($settled, 'TR-1'), 'nor the reference');
	pg_assert_contains('TR &lt;1&gt;', pg_return_refund_mail_body(array('order_number' => '9', 'amount' => '89.90', 'by_hand' => true, 'reference' => 'TR <1>')));
}

function test_return_mail_tick_posted()
{
	pg_assert_true(pg_return_mail_asked(array('notify_asked' => '1', 'notify' => '1')), 'ticked');
	pg_assert_false(pg_return_mail_asked(array('notify_asked' => '1')), 'taken out');
	pg_assert_true(pg_return_mail_asked(array()), 'a form without the tick mails as before');

	pg_assert_same(false, pg_return_money_to_buyer_posted(array('not_to_buyer_asked' => '1', 'not_to_buyer' => '1')));
	pg_assert_same(true, pg_return_money_to_buyer_posted(array('not_to_buyer_asked' => '1')), 'taken off');
	pg_assert_same(null, pg_return_money_to_buyer_posted(array()), 'a form without it says nothing');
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
	pg_assert_same('', pg_return_present_for($sent('Ann Fox'), 'Ann Fox · Acme'), 'a buyer with a company');
	pg_assert_same('', pg_return_present_for($sent('Acme'), 'Ann Fox · Acme'), 'sent to the company');
	pg_assert_same('Ella Stone', pg_return_present_for($sent('Ella Stone'), 'Ann Fox · Acme'));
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
	pg_assert_contains('The goods went to Ella &lt;b&gt;; the e-mail goes to the buyer, who paid.', $present);
	pg_assert_contains('aria-describedby="notify_help"', $present);

	$nobody = pg_return_mail_tick_html(false, true, 'Ella');
	pg_assert_false(strpos($nobody, '<input'), 'nobody to write to: no tick');
	pg_assert_contains('cannot be told by e-mail', $nobody);

	pg_assert_contains(' checked', pg_return_not_to_buyer_html(true, true));
	pg_assert_false(strpos(pg_return_not_to_buyer_html(true, false), ' checked'));
	pg_assert_same('', pg_return_not_to_buyer_html(false, true), 'no e-mail, nothing to ask');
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
