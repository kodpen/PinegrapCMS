<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the unpaid fee order of a submitted form that is deleted
 * (includes/fn/form_fee_delete.php): what the delete means for each state of
 * the order, the question before it and its switch, the closing message, what
 * each door asks, and a payment that comes for a record that is gone.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/form_fee_delete.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/submitted_form_writes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');

function _form_fee_delete_order($changes = array())
{
	return $changes + array('id' => '7', 'status' => 'complete', 'payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => '0',
		'total' => '4500', 'refunded_amount' => '0', 'gift_card_short' => '0', 'type' => 'online');
}

function _form_fee_delete_fee($kind, $changes = array())
{
	return $changes + array('order_id' => 7, 'reference_code' => 'AB12', 'kind' => $kind, 'order_number' => in_array($kind, array('open', 'started'), true) ? '' : '1042', 'offline' => false, 'mails' => false);
}

function _form_fee_delete_result($outcome, $changes = array())
{
	return $changes + array('order_id' => 7, 'order_number' => '1042', 'outcome' => $outcome, 'note' => '');
}

// Only an order nothing was paid of, and nothing is being paid of, goes.
function test_form_fee_delete_kind()
{
	$open = array('status' => 'incomplete', 'payment_method' => '');

	foreach (array(
		array('cancel', array(), 0, 'placed, waiting for a transfer'),
		array('paid', array('paid_at' => '1766000000'), 0, 'paid'),
		array('paid', array(), 1, 'a part of the transfer came'),
		array('paid', array('gift_card_short' => '500'), 0, 'gift cards paid a part'),
		array('paid', array('refunded_amount' => '4500'), 0, 'its money came and went back'),
		array('none', array('status' => 'cancelled'), 0, 'cancelled before'),
		array('none', array('status' => 'cancelled', 'paid_at' => '1766000000'), 4500, 'cancelled after it was paid'),
		array('paying', array('payment_method' => 'PayPal Checkout', 'transaction_id' => '3C679366HH908993F'), 0, 'PayPal has not settled it'),
		array('paying', array('payment_method' => 'Credit/Debit Card', 'transaction_id' => 'pi_123'), 0, 'a direct debit still processing'),
		array('paid', array('total' => '0'), 0, 'nothing to pay'),
		array('open', $open, 0, 'never sent to pay'),
		array('started', $open + array('transaction_id' => 'pi_123'), 0, 'a card payment begun'),
		array('started', $open + array('transaction_id' => 'PG7T1766000000'), 0, 'on PayTR\'s page'),
		array('paid', $open, 100, 'an open order a gift card paid of'),
	) as $case) {
		pg_assert_same($case[0], pg_form_fee_delete_kind(_form_fee_delete_order($case[1]), $case[2]), $case[3]);
	}
}

function test_form_fee_delete_question_of_one()
{
	pg_assert_same(array('text' => '', 'check' => null), pg_form_fee_delete_question(array(), false, true), 'no fee order');

	$question = pg_form_fee_delete_question(array(3 => _form_fee_delete_fee('cancel', array('offline' => true, 'mails' => true))), false, true);
	pg_assert_same('Its unpaid fee order is cancelled with it. It waits for an offline payment: the money may already be on its way.', $question['text']);
	pg_assert_same(array('label' => 'Tell the customer by e-mail', 'on' => 'The customer gets an e-mail.', 'off' => 'No e-mail is sent.'), $question['check']);

	$question = pg_form_fee_delete_question(array(3 => _form_fee_delete_fee('cancel')), false, true);
	pg_assert_same(null, $question['check'], 'no switch where no e-mail would go');
	pg_assert_same('Its unpaid fee order is cancelled with it.', pg_form_fee_delete_question(array(3 => _form_fee_delete_fee('open')), false, true)['text']);
	pg_assert_contains('the payment service is asked first', pg_form_fee_delete_question(array(3 => _form_fee_delete_fee('started')), false, true)['text']);

	pg_assert_same('Its fee order #1042 stays: it is paid, in whole or in part.', pg_form_fee_delete_question(array(3 => _form_fee_delete_fee('paid')), false, true)['text']);
	pg_assert_same('Its fee order #1042 stays: its payment is on its way.', pg_form_fee_delete_question(array(3 => _form_fee_delete_fee('paying')), false, true)['text']);
}

// Without the order right nothing of the order is shown.
function test_form_fee_delete_question_without_the_order_right()
{
	foreach (array('cancel', 'open', 'started') as $kind) {
		pg_assert_same('Its unpaid fee order is cancelled with it.', pg_form_fee_delete_question(array(3 => _form_fee_delete_fee($kind)), false, false)['text'], $kind);
	}

	foreach (array('paid', 'paying') as $kind) {
		pg_assert_same('Its fee order stays: it is paid or being paid.', pg_form_fee_delete_question(array(3 => _form_fee_delete_fee($kind)), false, false)['text'], $kind);
	}

	foreach (pg_form_fee_delete_notices(array(_form_fee_delete_result('paying', array('note' => 'Order 7')), _form_fee_delete_result('paid'), _form_fee_delete_result('failed')), true, false) as $notice) {
		pg_assert_false(strpos($notice['html'], '1042'));
		pg_assert_false(strpos($notice['html'], 'view_order'));
		pg_assert_false(strpos($notice['html'], 'Order 7'));
	}

	pg_assert_same(array('id' => null, 'outcome' => 'cancelled'), pg_form_fee_delete_api(_form_fee_delete_result('cancelled'), false));
}

// Many at once: one question with the counts, and a started payment stays.
function test_form_fee_delete_question_of_many()
{
	$fees = array(
		_form_fee_delete_fee('cancel', array('offline' => true, 'mails' => true)),
		_form_fee_delete_fee('cancel', array('offline' => true)),
		_form_fee_delete_fee('open'),
		_form_fee_delete_fee('started'),
		_form_fee_delete_fee('paid'),
		_form_fee_delete_fee('paying'),
	);
	$question = pg_form_fee_delete_question($fees, true, true);

	pg_assert_same('Unpaid fee orders cancelled with them: 3. Of these, 2 wait for an offline payment: the money may already be on its way. Fee orders that stay, paid or being paid: 3.', $question['text']);
	pg_assert_same('E-mails to customers: 1.', $question['check']['on']);
	pg_assert_same('', pg_form_fee_delete_question(array(), true, true)['text']);
}

function test_form_fee_delete_button_switch()
{
	pg_assert_same('data-confirm-content="Sure? &quot;x&quot;"', pg_form_fee_delete_confirm('Sure? "x"', null));

	$button = pg_form_fee_delete_confirm('Sure?', array('label' => 'Tell', 'on' => 'Mail.', 'off' => 'None.'));
	pg_assert_contains('data-confirm-content="Sure? None."', $button, 'what a browser without the dialog asks is what it then does');
	pg_assert_contains('data-confirm-check-content="Sure? Mail."', $button);
	pg_assert_contains('data-confirm-check-name="tell_customer" data-confirm-check-on', $button);
}

function test_form_fee_delete_closing_message()
{
	pg_assert_same(array(), pg_form_fee_delete_notices(array(), false, true));
	pg_assert_same(array(array('warning' => false, 'html' => 'Its unpaid fee order was cancelled with it.')), pg_form_fee_delete_notices(array(_form_fee_delete_result('deleted')), false, true));

	$one = pg_form_fee_delete_notices(array(_form_fee_delete_result('paid')), false, true);
	pg_assert_contains('<a href="view_order.php?id=7">#1042</a>', $one[0]['html'], 'one paid order is named');

	$many = pg_form_fee_delete_notices(array(_form_fee_delete_result('cancelled'), _form_fee_delete_result('deleted'), _form_fee_delete_result('paid'), _form_fee_delete_result('paying', array('order_number' => ''))), true, true);
	pg_assert_same('Unpaid fee orders cancelled with them: 2.', $many[0]['html']);
	pg_assert_same('Fee orders that stay because they are paid: 1.', $many[1]['html'], 'the count is enough for paid ones');
	pg_assert_true($many[2]['warning']);
	pg_assert_same('Fee orders that stay because their payment was started: 1. <a href="view_order.php?id=7">Incomplete order 7</a>', $many[2]['html']);

	pg_assert_same('', pg_form_fee_delete_sender_text(array()));
	pg_assert_contains('nothing left to pay', pg_form_fee_delete_sender_text(array(_form_fee_delete_result('cancelled'))));
	pg_assert_contains('contact us', pg_form_fee_delete_sender_text(array(_form_fee_delete_result('cancelled'), _form_fee_delete_result('paying'))));
}

function test_form_fee_delete_results_are_taken_once()
{
	pg_form_fee_delete_results();
	pg_form_fee_delete_results(_form_fee_delete_result('cancelled'));
	pg_form_fee_delete_results(_form_fee_delete_result('paid'));
	pg_assert_same(2, count(pg_form_fee_delete_results()));
	pg_assert_same(array(), pg_form_fee_delete_results());
}

function test_form_fee_delete_api_answer()
{
	pg_assert_same(null, pg_form_fee_delete_api(null, true));
	pg_assert_same(array('id' => 7, 'outcome' => 'paid'), pg_form_fee_delete_api(_form_fee_delete_result('paid'), true));

	foreach (array('cancel' => 'cancelled', 'open' => 'deleted', 'started' => 'paying', 'paid' => 'paid') as $kind => $outcome) {
		pg_assert_same($outcome, pg_form_fee_delete_api(_form_fee_delete_fee($kind), true)['outcome'], 'a dry run: ' . $kind);
	}
}

// The order is read again under the locks, and only while no record names it.
function test_form_fee_delete_ends_the_order_under_the_locks()
{
	$one = pg_test_function_source('pg_form_fee_delete_one');
	$lock = strpos($one, 'pg_order_cancel_lock(');
	$read = strpos($one, 'pg_form_fee_delete_orders(');

	pg_assert_true(($lock !== false) && ($lock < $read), 'read under the cancel\'s lock');
	pg_assert_true(strpos($one, 'pg_payment_order_lock(') < strrpos($one, '$order = $paying ? (pg_form_fee_delete_orders('), 'an open one read again under the payment\'s');
	pg_assert_contains("!empty(\$ask['service'])", $one, 'a service is asked only where the door says so');
	pg_assert_contains("pg_audit('record_deleted', 'order'", $one, 'an order that stays says whose record is gone');

	// A record its sender leaves is still there and may name its order.
	pg_assert_contains("(\$of_form > 0) ? \" AND (id <> '\"", $one);
	pg_assert_contains("(\$of_form <= 0) && (\$result['outcome'] !== 'cancelled')", $one, 'its order is not said to have lost its record');

	$cancel = pg_test_function_source('pg_form_fee_delete_cancel');
	pg_assert_contains('process_order_cancellation(', $cancel, 'the one cancel path');
	pg_assert_contains("'unpaid_only' => true", $cancel);
	pg_assert_contains("array_key_exists('mail', \$ask) ? \$ask['mail'] : false", $cancel, 'nobody is e-mailed unasked');

	$locked = pg_test_function_source('process_order_cancellation_locked');
	pg_assert_contains("(!empty(\$ask['unpaid_only']) && pg_schema_has('orders', 'paid_at')) ? \" AND paid_at = 0\"", $locked, 'in the statement that cancels');
	pg_assert_contains("&& ((\$ask['mail'] ?? null) !== false);", $locked);

	$record = pg_test_function_source('pg_order_record_payment');
	pg_assert_true(strpos($record, 'pg_order_cancel_lock(') < strpos($record, 'SELECT payment_method'), 'Payment Received waits for a cancel');
}

function test_form_fee_delete_doors()
{
	$delete = pg_test_function_source('pg_submitted_form_delete');
	pg_assert_true(strpos($delete, 'pg_form_fee_delete_read(') < strpos($delete, 'DELETE FROM forms'), 'read while the record is there');
	pg_assert_true(strpos($delete, 'DELETE FROM forms') < strpos($delete, 'pg_form_fee_delete_apply($fees, $fee_ask)'), 'ended once it is gone');

	foreach (array('includes/fn/privacy.php' => 2, 'includes/import/write_record.php' => 1) as $file => $reads) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('pg_form_fee_delete_apply($fees);', $source, $file . ': nobody is e-mailed, no service is asked');
		pg_assert_true(strpos($source, 'pg_form_fee_delete_read(') < strpos($source, 'pg_form_fee_delete_apply($fees);'), $file);
	}

	pg_assert_contains("array('mail' => !empty(\$_POST['tell_customer']))", pg_test_read_source(PG_FUNCTIONS_DIR . '/delete_submitted_forms.php'));
	pg_assert_contains("array('mail' => !empty(\$_GET['tell_customer']))", pg_test_read_source(PG_FUNCTIONS_DIR . '/view_submitted_forms.php'));

	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_submitted_form.php');
	pg_assert_contains("'mail' => \$own_delete ? false :", $screen, 'the sender reads it on the page');
	pg_assert_contains("'mail' => !empty(\$params['notify_customer'])", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/forms.php'));
}

// A service reports the payment of a record deleted meanwhile: told as one
// for a cancelled order is, and the order is not completed.
function test_form_fee_delete_payment_reported_for_a_gone_record()
{
	$answer = array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_9', 'order_reference' => '7', 'amount' => 4500, 'installments' => 0,
		'log' => array('Stripe reports that payment pi_9 of 45.00 GBP was taken'), 'raw' => array('currency' => 'GBP'));
	$order = array('id' => '7', 'status' => 'incomplete', 'transaction_id' => 'pi_9', 'payment_method' => 'Credit/Debit Card', 'total' => '4500', 'paid_at' => '0');

	$outcome = pg_payment_notify_outcome('stripe', $answer, $order + array('record_gone' => true), 'GBP');
	pg_assert_same('alerted', $outcome['status']);
	pg_assert_false($outcome['complete']);
	pg_assert_same(200, $outcome['http']);
	pg_assert_same('Stripe reports that payment pi_9 of 45.00 GBP was taken for order #7, the fee of a submitted form that was deleted. The order was not completed: refund the payment on Stripe\'s own screen.', $outcome['alert']);

	pg_assert_true(pg_payment_notify_outcome('stripe', $answer, $order + array('record_gone' => false), 'GBP')['complete'], 'with its record it is completed');

	// One the service had left pending: recorded, and the staff are told.
	$pending = array('id' => '7', 'status' => 'complete', 'transaction_id' => 'pi_9', 'payment_method' => 'Credit/Debit Card', 'total' => '4500', 'paid_at' => '0');
	$outcome = pg_payment_notify_outcome('stripe', $answer, $pending + array('record_gone' => true), 'GBP');
	pg_assert_true($outcome['mark_paid']);
	pg_assert_contains('The payment was recorded: give it back', $outcome['alert']);
	pg_assert_same('', pg_payment_notify_outcome('stripe', $answer, $pending, 'GBP')['alert']);
}

// The visitor comes back from the service after the record was deleted.
function test_form_fee_delete_visitor_comes_back_to_a_gone_record()
{
	$logged = $alerted = array();
	$run = function ($answer, $log = array()) use (&$logged, &$alerted) {
		$logged = $alerted = array();

		return pg_form_payment_gone_return(array('id' => '7', 'total' => '4500'), array('driver' => 'stripe', 'state' => array()), array(
			'earlier' => function () use ($answer, $log) {
				return array('answer' => $answer, 'driver' => 'stripe', 'log' => $log);
			},
			'log'     => function ($line) use (&$logged) { $logged[] = $line; },
			'alert'   => function ($line) use (&$alerted) { $alerted[] = $line; },
		));
	};

	pg_assert_same('This submission was deleted, so there is nothing to pay any more.', $run(null, array('nothing was taken')));
	pg_assert_same(array('nothing was taken'), $logged);
	pg_assert_same(array(), $alerted);

	$paid = array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_9', 'amount' => 4500, 'error' => '', 'log' => array('Stripe took pi_9'), 'raw' => array());
	pg_assert_contains('Please contact us', $run($paid));
	pg_assert_same(1, count($alerted), 'the staff are told');
	pg_assert_contains('the fee of a submitted form that was deleted', $alerted[0]);
}

function test_form_fee_delete_no_payment_starts_for_a_gone_record()
{
	$charge = pg_test_function_source('pg_form_payment_charge');
	$lock = strpos($charge, 'pg_payment_order_lock(');
	$gone = strpos($charge, 'pg_form_payment_record_gone(');

	pg_assert_true(($lock !== false) && ($lock < $gone) && ($gone < strpos($charge, "'authorize'")), 'asked under the lock, before anything is charged');

	$return = pg_test_function_source('pg_form_payment_return');
	pg_assert_true(strpos($return, 'pg_form_payment_record_gone(') < strpos($return, "'complete', array("), 'nothing is finished on the return either');
	pg_assert_contains('pg_form_payment_gone_html(', pg_test_function_source('pg_form_payment_render'));
}
