<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the unpaid deposit order of a booking that is cancelled
 * (includes/fn/booking_cancel_order.php): which order goes with its booking
 * and which stays, the one cancel it goes through, what staff and the
 * customer read, and the mark of the order lists.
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

function _booking_cancel_order_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/booking_cancel_order_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output, 2);
		$result = isset($parts[1]) ? json_decode($parts[1], true) : null;

		if (!is_array($result)) {
			$result = array('failed' => $output);
		}
	}

	return $result;
}

// Only an unpaid order that holds the deposit alone goes with its booking.
function test_booking_cancel_order_kind()
{
	$alone = array('invoiced' => false, 'lines' => 1, 'shared' => false);

	foreach (array(
		array('goes', 'cancel', array(), 'placed and unpaid'),
		array('', 'none', array(), 'cancelled before'),
		array('', 'open', array(), 'never placed'),
		array('', 'started', array(), 'never placed, a payment begun'),
		array('paid', 'paid', array(), 'any money on it'),
		array('paying', 'paying', array(), 'a payment on its way'),
		array('invoice', 'cancel', array('invoiced' => true), 'invoiced'),
		array('goods', 'cancel', array('lines' => 2), 'other goods beside the deposit'),
		array('shared', 'cancel', array('shared' => true), 'another booking rests on it'),
		array('paid', 'paid', array('invoiced' => true, 'lines' => 3), 'money comes first'),
	) as $case) {
		pg_assert_same($case[0], pg_booking_cancel_order_kind($case[1], $case[2] + $alone), $case[3]);
	}
}

// Each booking of the run is cancelled once; what became of its order.
function test_booking_cancel_order_ends_with_its_booking()
{
	$run = _booking_cancel_order_run();
	pg_assert_same('', (string) ($run['failed'] ?? ''), 'the run answers');

	pg_assert_same(array(
		'1' => 'cancelled cancelled',
		'2' => 'paid complete',
		'3' => 'invoice complete',
		'4' => 'invoice complete',
		'5' => 'goods complete',
		'6' => 'shared complete',
		'7' => 'nothing cancelled',
		'8' => 'nothing incomplete',
		'9' => 'nothing complete',
		'10' => 'kept complete',
		'11' => 'cancelled cancelled',
		'12' => 'paying complete',
		'13' => 'nothing none',
		'14' => 'paid complete',
		'15' => 'failed complete',
		'16' => 'failed complete',
	), $run['outcomes']);

	// A second cancel of the same booking finds nothing to end.
	pg_assert_same(false, $run['again']);
}

// One road: the shop's own cancel, quiet, never over a payment.
function test_booking_cancel_order_uses_the_one_cancel()
{
	$run = _booking_cancel_order_run();
	$calls = $run['calls'];

	pg_assert_same(array('mail' => false, 'unpaid_only' => true, 'booking_cancelled' => true), $calls['1']['ask']);
	pg_assert_same(true, $calls['1']['admin']);
	pg_assert_same(5, $calls['1']['user']);
	pg_assert_same(false, $calls['1']['refund'], 'no refund is tried');
	pg_assert_same('The booking was cancelled: Haircut · 04/01/2027 10:00.', $calls['1']['reason']);
	pg_assert_same(false, $calls['11']['admin'], 'the customer\'s own cancel is said to be theirs');
	pg_assert_same(null, $calls['11']['ask']['mail'], 'no e-mail of the booking goes, so the order\'s own does');
	pg_assert_false(isset($calls['2']) || isset($calls['3']) || isset($calls['5']) || isset($calls['10']), 'an order that stays is not tried');

	pg_assert_same(array(1, 11), $run['audited']);
	pg_assert_contains('Booking #1 was cancelled: its unpaid order #1001 was cancelled with it.', implode("\n", $run['log']));
	pg_assert_contains('Booking #10 was cancelled and its order #1010 stays.', implode("\n", $run['log']));
	pg_assert_same(array(), $run['locked'], 'no lock is left behind');
}

// An order whose bookings are all cancelled is marked, one that is over is not.
function test_booking_cancel_order_marks()
{
	$run = _booking_cancel_order_run();

	pg_assert_same(array(2, 3, 4, 5, 10, 12, 14, 15, 16), $run['marks']);
}

// The customer's cancel guard steps aside only for an order that may not
// have been paid meanwhile.
function test_booking_cancel_order_passes_the_customer_check()
{
	$source = pg_test_function_source('process_order_cancellation_locked');

	pg_assert_contains("(!empty(\$ask['fee_record_deleted']) || !empty(\$ask['booking_cancelled'])) && !empty(\$ask['unpaid_only'])", $source);
}

// Every road that cancels a booking tells the change in one place.
function test_booking_cancel_order_stands_in_the_one_place()
{
	$changed = pg_test_function_source('pg_booking_changed');
	$end = strpos($changed, 'pg_booking_cancel_order_end(');

	pg_assert_true(($end !== false) && ($end < strpos($changed, 'pg_announce(')) && ($end < strpos($changed, 'pg_booking_message_send(')),
		'before the event and the message, which say what became of the order');
	pg_assert_contains("array('by_customer' => true)", pg_test_function_source('pg_booking_manage_cancel'));
	pg_assert_contains('pg_booking_cancel_order_end(', pg_test_function_source('_pg_privacy_erase_apply_bookings'), 'an erasure cancels bookings without the event');
}

function test_booking_cancel_order_staff_words()
{
	$order = array('order_id' => 7, 'order_number' => '1042', 'offline' => true, 'kind' => 'goes');
	$html = pg_booking_cancel_order_html($order, true, true);

	pg_assert_contains('name="cancel_order_shown" value="1"', $html);
	pg_assert_contains('Also cancel the unpaid order', $html);
	pg_assert_contains('#1042', $html);
	pg_assert_contains('the money may already be on its way', $html);
	pg_assert_contains(' checked>', $html);
	pg_assert_false(strpos(pg_booking_cancel_order_html($order, false, true), ' checked') !== false);
	pg_assert_same('', pg_booking_cancel_order_html(null, true, true));

	$stays = pg_booking_cancel_order_html(array('kind' => 'invoice') + $order, true, true);
	pg_assert_contains('Order #1042 stays: it is invoiced.', $stays);
	pg_assert_false(strpos($stays, 'name="cancel_order') !== false, 'nothing to choose');

	pg_assert_same(array('warning' => false, 'text' => 'Its unpaid order #1042 was cancelled too.'), pg_booking_cancel_order_notice(array('order_number' => '1042', 'outcome' => 'cancelled'), true));
	pg_assert_same(true, pg_booking_cancel_order_notice(array('order_number' => '1042', 'outcome' => 'failed'), true)['warning']);
	pg_assert_same(null, pg_booking_cancel_order_notice(null, true));
}

function test_booking_cancel_order_customer_words()
{
	pg_assert_same('Its unpaid order is cancelled too.', pg_booking_cancel_order_customer_text(array('kind' => 'goes'), false));
	pg_assert_same('', pg_booking_cancel_order_customer_text(null, false));
	pg_assert_same('Its order stays. Please contact us about it.', pg_booking_cancel_order_customer_text(array('kind' => 'goods'), false));
	pg_assert_same('Its order stays. Please contact us about it.', pg_booking_cancel_order_customer_text(array('kind' => 'goes'), false, true), 'its cancel failed');
	pg_assert_same('Its unpaid order was cancelled too.', pg_booking_cancel_order_customer_text(null, true));
}

// The built-in cancellation e-mail says it in the language it is stored in;
// a text the site wrote itself is left alone.
function test_booking_cancel_order_in_the_mail()
{
	$body = "Hello ^^booking_name^^,\n\nYour appointment has been cancelled.\n\nAppointment: x";

	pg_assert_same("Hello ^^booking_name^^,\n\nYour appointment has been cancelled. Its unpaid order was cancelled too.\n\nAppointment: x", pg_booking_mail_body($body, false, array(), true));
	pg_assert_same($body, pg_booking_mail_body($body, false, array(), false));
	pg_assert_same('See you.', pg_booking_mail_body('See you.', false, array(), true));

	$turkish = pg_lang_wording('Your appointment has been cancelled.', 'tr');
	pg_assert_same($turkish . ' ' . pg_lang_wording('Its unpaid order was cancelled too.', 'tr'), pg_booking_mail_body($turkish, false, array(), true));
}

function test_booking_cancel_order_ended()
{
	$row = array('status' => 'cancelled', 'order_id' => '7', 'paid_at' => '0', 'deposit_back' => array('state' => 'cancelled', 'paid' => 0));

	pg_assert_true(pg_booking_cancel_order_ended($row));
	pg_assert_false(pg_booking_cancel_order_ended(array('status' => 'confirmed') + $row));
	pg_assert_false(pg_booking_cancel_order_ended(array('deposit_back' => array('state' => 'cancelled', 'paid' => 500)) + $row), 'its money is still owed');
	pg_assert_false(pg_booking_cancel_order_ended(array('status' => 'cancelled')));
}
