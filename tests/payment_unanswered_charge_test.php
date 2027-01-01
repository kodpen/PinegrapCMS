<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the mark a charge without an answer leaves on its order
 * (includes/fn/payment_unanswered.php): what is a definite answer of each
 * gateway, when the mark goes and when it stays. No service is reached and
 * every value is made up.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_unanswered.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_earlier.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');

// A stand-in order row and what was done around it.
function payment_unanswered_charge_test_io(&$order, &$did)
{
	$did = array();

	return array(
		'change'  => function ($id, $from, $to) use (&$order) {
			if (($order['status'] !== 'incomplete') || ((string) $order['transaction_id'] !== (string) $from)) {
				return false;
			}

			$order['transaction_id'] = $to;

			return true;
		},
		'amount'  => function ($id, $mark, $total) use (&$order) {
			if ((string) $order['transaction_id'] === (string) $mark) {
				$order['total'] = $total;
			}
		},
		'started' => function ($id) use (&$did) { $did[] = 'started'; },
		'log'     => function ($line) use (&$did) { $did[] = 'log'; },
		'alert'   => function ($line, $row) use (&$did) { $did[] = 'alert'; },
		'keep'    => function ($id) use (&$did) { $did[] = 'stock kept'; },
		'leave'   => function ($sentence) use (&$did) { $did[] = 'leave'; },
		'now'     => 1798700000,
	);
}

function test_payment_unanswered_charge_way_is_known()
{
	$card = 'Credit/Debit Card';

	pg_assert_same('authorizenet', pg_payment_unanswered_way($card, 'Authorize.Net', ''));
	pg_assert_same('firstdata', pg_payment_unanswered_way($card, 'First Data Global Gateway', ''));
	pg_assert_same('clearcommerce', pg_payment_unanswered_way($card, 'ClearCommerce', ''));
	pg_assert_same('payflow', pg_payment_unanswered_way($card, 'PayPal Payflow Pro', ''));
	pg_assert_same('paymentspro', pg_payment_unanswered_way($card, 'PayPal Payments Pro', ''));
	pg_assert_same('sage', pg_payment_unanswered_way($card, 'Sage', ''));
	pg_assert_same('stripeclassic', pg_payment_unanswered_way($card, 'Stripe', ''));
	pg_assert_same('express', pg_payment_unanswered_way('PayPal Express Checkout', 'Sage', 'paypal_express_checkout_return'));

	// Going to PayPal takes no money; the rest charges nothing here.
	pg_assert_same('', pg_payment_unanswered_way('PayPal Express Checkout', 'Sage', ''));
	pg_assert_same('', pg_payment_unanswered_way('Offline Payment', 'Sage', ''));
	pg_assert_same('', pg_payment_unanswered_way($card, '', ''));
	pg_assert_same('', pg_payment_unanswered_way($card, 'Iyzipay', ''));
}

function test_payment_unanswered_charge_mark_is_read_back()
{
	$mark = pg_payment_unanswered_value('stripeclassic', '', 1798700000);
	pg_assert_same('unanswered-stripeclassic-1798700000', $mark);
	pg_assert_same(array('way' => 'stripeclassic', 'token' => '', 'at' => 1798700000), pg_payment_unanswered_read($mark));

	$mark = pg_payment_unanswered_value('express', 'EC-1AB23456CD789012E', 1798700000);
	pg_assert_true(strlen($mark) <= 50);
	pg_assert_same(array('way' => 'express', 'token' => 'EC-1AB23456CD789012E', 'at' => 1798700000), pg_payment_unanswered_read($mark));

	// A token of another shape is not written into the row.
	pg_assert_same('unanswered-express-1798700000', pg_payment_unanswered_value('express', "EC-1' OR", 1798700000));

	foreach (array('', 'pi_1', 'EC-1AB23456CD789012E', 'unanswered-none-1798700000', 'unanswered-sage-', "unanswered-sage-1\n") as $other) {
		pg_assert_same(null, pg_payment_unanswered_read($other));
	}
}

function test_payment_unanswered_charge_never_left()
{
	foreach (array(5, 6, 7, 35, 60) as $errno) {
		pg_assert_true(pg_payment_unanswered_never_left($errno));
	}

	foreach (array(0, 28, 52, 55, 56) as $errno) {
		pg_assert_false(pg_payment_unanswered_never_left($errno));
	}

	// No connection within the time: nothing was sent, where that is known.
	pg_assert_true(pg_payment_unanswered_never_left(28, 0));
	pg_assert_false(pg_payment_unanswered_never_left(28, 412));
	pg_assert_false(pg_payment_unanswered_never_left(0, 0));

	// Where the size is not known, cURL's words tell a connection that never
	// stood from an answer that never came.
	pg_assert_true(pg_payment_unanswered_never_left(28, null, 'Connection timed out after 300001 milliseconds'));
	pg_assert_true(pg_payment_unanswered_never_left(28, null, 'Resolving timed out after 300001 milliseconds'));
	pg_assert_false(pg_payment_unanswered_never_left(28, null, 'Operation timed out after 300001 milliseconds with 0 bytes received'));
	pg_assert_false(pg_payment_unanswered_never_left(28, null, 'SSL connection timeout'));
	pg_assert_false(pg_payment_unanswered_never_left(56, null, 'Connection timed out'));
	pg_assert_false(pg_payment_unanswered_never_left(28, 412, 'Connection timed out after 300001 milliseconds'));
}

function test_payment_unanswered_charge_refusals()
{
	$refused = array(
		array('authorizenet', '2,1,2,This transaction has been declined.,,P,0'),
		array('authorizenet', '3,1,13,The merchant login ID is invalid.,,P,0'),
		array('clearcommerce', '<a><CcErrCode DataType="S32">50</CcErrCode></a>'),
		array('clearcommerce', '<a><Text DataType="String">Invalid user</Text></a>'),
		array('firstdata', '<r_approved>DECLINED</r_approved><r_error>SGS-000001: D</r_error>'),
		array('payflow', array('RESULT' => '12', 'RESPMSG' => 'Declined')),
		array('payflow', array('RESULT' => '-1', 'RESPMSG' => 'Failed to connect to host')),
		// A code nobody listed is a refusal.
		array('payflow', array('RESULT' => '98765', 'RESPMSG' => 'Something new')),
		array('paymentspro', array('ACK' => 'Failure', 'L_ERRORCODE0' => '98765')),
		array('authorizenet', '9,1,1,Something new.,,P,0'),
		array('paymentspro', array('ACK' => 'Failure', 'L_ERRORCODE0' => '15005')),
		array('sage', "\x02E000005DECLINED"),
		array('sage', "\x02X911911SECURITY VIOLATION"),
		array('express', array('ACK' => 'Failure', 'L_ERRORCODE0' => '10419')),
	);

	foreach ($refused as $case) {
		pg_assert_true(pg_payment_unanswered_is_refusal($case[0], $case[1]), $case[0] . ' ' . json_encode($case[1]));
	}

	$unclear = array(
		// Held for review: the card is authorized.
		array('authorizenet', '4,1,253,Your order has been received.,,P,20'),
		array('authorizenet', '<html><head>a,b,c,d</head></html>'),
		array('clearcommerce', '<html>502</html>'),
		array('clearcommerce', '<a><CcErrCode DataType="S32">1</CcErrCode><Text DataType="String">Approved.</Text></a>'),
		array('firstdata', '<html>502</html>'),
		array('payflow', array('RESULT' => '104', 'RESPMSG' => 'Timeout waiting for processor response')),
		array('payflow', array('RESULT' => '109', 'RESPMSG' => 'Timeout waiting for host')),
		array('payflow', array('RESULT' => '126', 'RESPMSG' => 'Under review')),
		array('payflow', array('RESULT' => '-12', 'RESPMSG' => 'Timeout waiting for response')),
		array('payflow', array('<html>502</html>' => '')),
		array('paymentspro', array('ACK' => 'Failure', 'L_ERRORCODE0' => '10001')),
		array('paymentspro', array('ACK' => 'SuccessWithWarning', 'L_ERRORCODE0' => '11610')),
		array('sage', '<html>502</html>'),
		array('express', array('ACK' => 'Failure', 'L_ERRORCODE0' => '10415')),
		array('express', array('ACK' => 'Failure', 'L_ERRORCODE0' => '10001')),
	);

	foreach ($unclear as $case) {
		pg_assert_false(pg_payment_unanswered_is_refusal($case[0], $case[1]), $case[0] . ' ' . json_encode($case[1]));
	}

	foreach (array_keys(pg_payment_unanswered_ways()) as $way) {
		pg_assert_false(pg_payment_unanswered_is_refusal($way, false), $way);
		pg_assert_false(pg_payment_unanswered_is_refusal($way, ''), $way);
		pg_assert_false(pg_payment_unanswered_is_refusal($way, array()), $way);
	}
}

function test_payment_unanswered_charge_refusal_lifts()
{
	$order = array('id' => 41, 'status' => 'incomplete', 'transaction_id' => 'pi_old');
	$io = payment_unanswered_charge_test_io($order, $did);

	pg_assert_true(pg_payment_unanswered_begin($order, 'sage', '', $io));
	pg_assert_same('unanswered-sage-1798700000', $order['transaction_id']);

	pg_payment_unanswered_refused("\x02E000005DECLINED");
	pg_assert_same('pi_old', $order['transaction_id']);
	pg_assert_same(array('started'), $did);

	// Nothing stands any more.
	pg_payment_unanswered_no_answer(28, 'timed out');
	pg_assert_same(array('started'), $did);
}

function test_payment_unanswered_charge_no_answer_keeps()
{
	$order = array('id' => 42, 'status' => 'incomplete', 'transaction_id' => '');
	$io = payment_unanswered_charge_test_io($order, $did);

	pg_payment_unanswered_begin($order, 'authorizenet', '', $io);
	pg_payment_unanswered_no_answer(28, 'Operation timed out');

	pg_assert_same('unanswered-authorizenet-1798700000', $order['transaction_id']);
	pg_assert_same(array('started', 'log', 'alert', 'stock kept', 'leave'), $did);
}

function test_payment_unanswered_charge_neither_counts_as_none()
{
	$order = array('id' => 43, 'status' => 'incomplete', 'transaction_id' => '');
	$io = payment_unanswered_charge_test_io($order, $did);

	pg_payment_unanswered_begin($order, 'payflow', '', $io);
	pg_payment_unanswered_refused(array('RESULT' => '104'));

	pg_assert_same('unanswered-payflow-1798700000', $order['transaction_id']);
	pg_assert_true(in_array('leave', $did, true));
}

function test_payment_unanswered_charge_unclear_words_go_to_the_log()
{
	$cases = array(
		array('payflow', array('RESULT' => '104', 'RESPMSG' => 'Timeout waiting for processor', 'PNREF' => 'V19A2E45', 'AVSADDR' => 'secret-field'), 'Timeout waiting for processor'),
		array('paymentspro', array('ACK' => 'Failure', 'L_ERRORCODE0' => '10001', 'L_LONGMESSAGE0' => 'Internal Error', 'TOKEN' => 'secret-field'), 'Internal Error'),
		array('authorizenet', '4,1,253,Held for review.,,P,20,secret-field', 'Held for review.'),
		// A page is not logged, only that nothing could be read in it.
		array('sage', '<html>secret-field</html>', 'the answer could not be read'),
	);

	foreach ($cases as $case) {
		$order = array('id' => 48, 'status' => 'incomplete', 'transaction_id' => '');
		$line = $sentence = '';
		$io = payment_unanswered_charge_test_io($order, $did);
		$io['log'] = function ($text) use (&$line) { $line = $text; };
		$io['leave'] = function ($text) use (&$sentence) { $sentence = $text; };

		pg_payment_unanswered_begin($order, $case[0], '', $io);
		pg_payment_unanswered_refused($case[1]);

		pg_assert_contains($case[2], $line);
		pg_assert_same(false, strpos($line, 'secret-field'), $case[0]);
		pg_assert_same(false, strpos($sentence, $case[2]), $case[0]);
		pg_assert_true($sentence !== '');
	}
}

function test_payment_unanswered_charge_paid_without_a_number_is_unanswered()
{
	// way, the transaction number its body read, held?
	$cases = array(
		array('payflow', null, true), array('payflow', '', true), array('payflow', " \n", true),
		array('paymentspro', null, true), array('express', null, true),
		array('payflow', 'V19A2E45', false), array('paymentspro', '9AB12345CD678901E', false), array('express', '9AB12345CD678901E', false),
		array('payflow', '0', false),
		// The others name their success, so no rule is guessed for them.
		array('authorizenet', '', false), array('clearcommerce', null, false), array('firstdata', '', false), array('sage', '', false), array('stripeclassic', null, false),
	);

	foreach ($cases as $case) {
		$order = array('id' => 49, 'status' => 'incomplete', 'transaction_id' => '');
		$io = payment_unanswered_charge_test_io($order, $did);

		pg_payment_unanswered_begin($order, $case[0], '', $io);
		pg_payment_unanswered_taken($case[1]);

		pg_assert_same($case[2] ? array('started', 'log', 'alert', 'stock kept', 'leave') : array('started'), $did, json_encode($case));
		pg_assert_same('unanswered-' . $case[0] . '-1798700000', $order['transaction_id']);
	}

	// Without a mark of this request there is nothing to hold.
	pg_payment_unanswered_held(false);
	pg_payment_unanswered_taken(null);
}

function test_payment_unanswered_charge_checkout_asks_for_the_number_once()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');

	pg_assert_same(1, substr_count($source, 'pg_payment_unanswered_taken('));
	pg_assert_true(strpos($source, 'pg_payment_unanswered_taken(') > strpos($source, '$response[\'PAYMENTINFO_0_TRANSACTIONID\']'));
	pg_assert_true(strpos($source, 'pg_payment_unanswered_taken(') < strpos($source, '$key_code = pg_order_key_code('));
}

function test_payment_unanswered_charge_unsent_leaves_no_mark()
{
	$order = array('id' => 44, 'status' => 'incomplete', 'transaction_id' => '');
	$io = payment_unanswered_charge_test_io($order, $did);

	pg_payment_unanswered_begin($order, 'firstdata', '', $io);
	pg_payment_unanswered_no_answer(6, 'Could not resolve host');
	pg_assert_same('', $order['transaction_id']);

	// The body goes on to its own error, whose refusal line finds nothing.
	pg_payment_unanswered_refused(false);
	pg_assert_same(array('started'), $did);
}

function test_payment_unanswered_charge_changed_order_starts_none()
{
	$order = array('id' => 45, 'status' => 'incomplete', 'transaction_id' => 'unanswered-sage-1798600000');
	$read = array('transaction_id' => '') + $order;

	pg_assert_false(pg_payment_unanswered_begin($read, 'sage', '', payment_unanswered_charge_test_io($order, $did)));
	pg_assert_same('unanswered-sage-1798600000', $order['transaction_id']);
	pg_assert_same(array(), $did);
}

function payment_unanswered_charge_test_marked($way = 'sage', $row = array())
{
	return $row + array(
		'id' => 46, 'status' => 'incomplete', 'order_number' => '', 'total' => '12350', 'payment_method' => 'Credit/Debit Card',
		'transaction_id' => pg_payment_unanswered_value($way, 'EC-1AB23456CD789012E', 1798700000),
	);
}

function test_payment_unanswered_charge_met_by_a_later_try()
{
	$io = array(
		'call'   => function () { pg_assert_true(false, 'no service is asked'); },
		'change' => function () { pg_assert_true(false, 'the mark stays'); },
	);

	foreach (array('', 'stripe', 'paypal', 'iyzico') as $key) {
		$earlier = pg_payment_earlier(payment_unanswered_charge_test_marked(), 12350, $key, array(), $io);

		pg_assert_same('unanswered', $earlier['driver'], $key);
		pg_assert_same('Credit/Debit Card', $earlier['method'], $key);
		pg_assert_false($earlier['answer']['success'], $key);
		pg_assert_true($earlier['answer']['unclear'], $key);
		pg_assert_false($earlier['unpaid'], $key);

		// The request that put the mark may have died untold: the line the
		// staff are alerted with comes with every later try.
		$line = pg_payment_unclear_line('unanswered', 46, $earlier['answer']);
		pg_assert_true(strpos($line, 'Sage') !== false, $key);
		pg_assert_true(pg_payment_notice_names_order(array($line), 46), $key);
	}

	pg_assert_same('PayPal Express Checkout', pg_payment_earlier(payment_unanswered_charge_test_marked('express'), 12350, '', array(), $io)['method']);
	pg_assert_same('', pg_payment_earlier_driver(payment_unanswered_charge_test_marked('sage', array('status' => 'complete'))));
}

function test_payment_unanswered_charge_alert_is_once_a_day_an_order()
{
	$told = array();
	$io = array(
		'order'        => function () { return array('status' => 'incomplete', 'transaction_id' => ''); },
		'told'         => function () use (&$told) { return $told; },
		'number_taken' => function () { return false; },
		'alert'        => function ($code, $detail, $subject) use (&$told) {
			$told[] = $detail;

			return array('sent' => true);
		},
	);
	$order = payment_unanswered_charge_test_marked();
	$line = pg_payment_unclear_line('unanswered', 46, pg_payment_unanswered_met($order));

	pg_assert_true(pg_payment_unclear_alert($line, $order, false, $io));
	pg_assert_false(pg_payment_unclear_alert($line, $order, false, $io));
	pg_assert_false(pg_payment_unclear_alert(pg_payment_unanswered_line('Sage', 46, 'cURL 28'), $order, false, $io), 'the first answer and a later try are one matter');
	pg_assert_same(1, count($told));
}

function test_payment_unanswered_charge_order_is_under_payment()
{
	$io = array(
		'kept'    => function () { return ''; },
		'keep'    => function () { pg_assert_true(false, 'nothing to keep'); },
		'look'    => function () { pg_assert_true(false, 'no service is asked'); },
		'earlier' => function () { pg_assert_true(false, 'no service is asked'); },
		'now'     => 1798700100,
	);

	pg_assert_same('open', pg_order_under_payment_state(payment_unanswered_charge_test_marked(), $io, false));
	pg_assert_same('open', pg_order_under_payment_state(payment_unanswered_charge_test_marked('express'), $io, true));
}

function test_payment_unanswered_charge_express_return_is_the_orders_own()
{
	pg_assert_same('EC-1AB23456CD789012E', pg_payment_reference_key('unanswered-EC-1AB23456CD789012E-1798700000'));
	pg_assert_same('unanswered-sage-1798700000', pg_payment_reference_key('unanswered-sage-1798700000'));
	pg_assert_true(pg_payment_is_current(payment_unanswered_charge_test_marked('express'), 'EC-1AB23456CD789012E'));
	pg_assert_false(pg_payment_is_current(payment_unanswered_charge_test_marked('express'), 'EC-9AB23456CD789012E'));
}

function test_payment_unanswered_charge_deletion_names_the_service()
{
	$did = array();
	$done = pg_payment_earlier_before_delete(payment_unanswered_charge_test_marked('payflow'), array(
		'log'   => function ($line) use (&$did) { $did[] = 'log'; },
		'alert' => function ($line, $order) use (&$did) { $did[] = 'alert'; },
	));

	pg_assert_true($done['delete']);
	pg_assert_true(strpos($done['message'], 'PayPal Payflow Pro') !== false);
	pg_assert_true(strpos($done['message'], 'unanswered-') === false);
	pg_assert_same(array('log', 'alert'), $did);
}

function test_payment_unanswered_charge_no_completed_order_keeps_a_mark()
{
	$order = payment_unanswered_charge_test_marked();

	pg_assert_same('', pg_order_payment_completion_transaction($order, array())['transaction_id']);
	pg_assert_same('T1', pg_order_payment_completion_transaction($order, array('transaction_id' => 'T1'))['transaction_id']);
	pg_assert_same('pi_1', pg_order_payment_completion_transaction(array('transaction_id' => 'pi_1') + $order, array())['transaction_id']);

	// The checkout writes what the way answered, an empty id too.
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	pg_assert_true(preg_match("/pg_order_complete\\((?:(?!\\n    \\)).)*'transaction_id'\\s*=> \\\$transaction_id/s", $source) === 1);
}

function test_payment_unanswered_charge_mark_is_no_transaction_number()
{
	pg_assert_same('', pg_payment_unanswered_shown('unanswered-sage-1798700000'));
	pg_assert_same('', pg_payment_unanswered_shown(null));
	pg_assert_same('pi_1', pg_payment_unanswered_shown('pi_1'));
}

function test_payment_unanswered_charge_staff_take_the_mark_off()
{
	$order = payment_unanswered_charge_test_marked();
	$log = array();
	$free = true;
	$io = array(
		'lock'   => function ($id) use (&$free) { return $free; },
		'unlock' => function ($id) {},
		'amount' => payment_unanswered_charge_test_io($order, $did)['amount'],
		'change' => payment_unanswered_charge_test_io($order, $did)['change'],
		'stock'  => function ($id) use (&$log) { $log[] = 'stock'; },
		'log'    => function ($line) use (&$log) { $log[] = $line; },
	);

	// Another request pays the order right now.
	$free = false;
	pg_assert_false(pg_payment_unanswered_staff_lift(46, $order['transaction_id'], $io)['ok']);
	$free = true;

	// An old page, whose mark another one has replaced.
	pg_assert_false(pg_payment_unanswered_staff_lift(46, 'unanswered-sage-1798600000', $io)['ok']);

	// Only a mark is taken off.
	$order['transaction_id'] = 'pi_1';
	pg_assert_false(pg_payment_unanswered_staff_lift(46, 'pi_1', $io)['ok']);
	pg_assert_same('pi_1', $order['transaction_id']);
	pg_assert_same('12350', $order['total'], 'nor is its amount touched');

	$order = payment_unanswered_charge_test_marked('sage', array('status' => 'complete'));
	pg_assert_false(pg_payment_unanswered_staff_lift(46, $order['transaction_id'], $io)['ok']);
	pg_assert_same(array(), $log);

	$order = payment_unanswered_charge_test_marked();
	pg_assert_true(pg_payment_unanswered_staff_lift(46, $order['transaction_id'], $io)['ok']);
	pg_assert_same('', $order['transaction_id']);
	pg_assert_same(0, $order['total'], 'an open cart again');
	pg_assert_same(2, count($log));
	pg_assert_true(strpos($log[1], '#46') !== false);

	// Express goes back to the payment the buyer approved.
	$order = payment_unanswered_charge_test_marked('express');
	pg_assert_true(pg_payment_unanswered_staff_lift(46, $order['transaction_id'], $io)['ok']);
	pg_assert_same('EC-1AB23456CD789012E', $order['transaction_id']);
}

function test_payment_unanswered_charge_panel_only_for_an_open_marked_order()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_unanswered_panel.php');

	$order = array('id' => 46, 'status' => 'incomplete', 'transaction_id' => 'unanswered-sage-1790000000');
	$html = pg_payment_unanswered_panel($order, '<i>token</i>');

	pg_assert_contains('value="unanswered-sage-1790000000"', $html, 'the button carries the mark that was shown');
	pg_assert_contains('<i>token</i>', $html);
	pg_assert_contains('data-confirm-content=', $html);
	pg_assert_same('', pg_payment_unanswered_panel(array('status' => 'complete') + $order, ''), 'a placed order');
	pg_assert_same('', pg_payment_unanswered_panel(array('transaction_id' => 'pi_1') + $order, ''), 'another payment');
}

function test_payment_unanswered_charge_brings_no_cart_reminder()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_recovery.php');

	$sql = pg_abandoned_order_lines_sql('', false);

	pg_assert_contains(pg_payment_unanswered_none_sql(), $sql);
	pg_assert_same(array('(', ')'), array($sql[0], substr($sql, -1)), 'one condition, so a NOT before it takes all of it');
}

// What the charge takes stands on the order while nobody knows its answer: the
// storefront API tells it to the buyer.
function test_payment_unanswered_charge_amount_stands_with_the_mark()
{
	$order = array('id' => 50, 'status' => 'incomplete', 'transaction_id' => '', 'total' => '700');
	$io = payment_unanswered_charge_test_io($order, $did);

	pg_payment_unanswered_begin($order, 'sage', '', array('total' => 12989.999999) + $io);
	pg_assert_same(12990, $order['total'], 'rounded, never cut');
	pg_payment_unanswered_refused("\x02E000005DECLINED");
	pg_assert_same(array(700, ''), array($order['total'], $order['transaction_id']), 'a refusal puts back what stood there');

	pg_payment_unanswered_begin($order, 'sage', '', array('total' => 12990) + $io);
	pg_payment_unanswered_no_answer(28, 'Operation timed out');
	pg_assert_same(array(12990, 'unanswered-sage-1798700000'), array($order['total'], $order['transaction_id']));
	pg_payment_unanswered_held(false);

	pg_assert_contains('array(\'leave\' => $payment_sent_back, \'total\' => $total)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php'));
}

// The two lines of each frozen way, and the mark before the ways part.
function test_payment_unanswered_charge_checkout_marks_before_the_ways()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	$begin = strpos($source, 'pg_payment_unanswered_begin(');
	$places = array("case 'Authorize.Net':", "case 'ClearCommerce':", "case 'First Data Global Gateway':", "case 'PayPal Payflow Pro':", "case 'PayPal Payments Pro':", "case 'Sage':", "case 'Stripe':");

	foreach ($places as $i => $place) {
		$places[$i] = strpos($source, $place, $begin);
		pg_assert_true($places[$i] > $begin, $place);
	}

	for ($i = 0; $i < 6; $i++) {
		$body = substr($source, $places[$i], $places[$i + 1] - $places[$i]);
		pg_assert_same(array(1, 1, 2), array(
			substr_count($body, 'pg_payment_unanswered_no_answer('),
			substr_count($body, 'pg_payment_unanswered_refused('),
			substr_count($body, 'pg_payment_unanswered_'),
		), 'way ' . $i);
	}
}
