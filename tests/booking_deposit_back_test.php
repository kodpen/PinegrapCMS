<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a booking whose deposit order was refunded or cancelled
 * (includes/fn/booking_deposit_back.php): what the order's own records say,
 * the label on every screen, the question before a cancel and which callers
 * ask it, and that a cancel nobody was asked about leaves the booking.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

const BOOKING_DEPOSIT_BACK_NOW = 1800000000;

function _booking_deposit_back_order($changes = array())
{
	return $changes + array('id' => 40, 'status' => 'complete', 'total' => '50000', 'payment_method' => 'Offline Payment', 'transaction_id' => '',
		'order_date' => '1799000000', 'paid_at' => '1799000500', 'refunded_amount' => '0', 'refund_status' => '', 'type' => 'online',
		'gift_card_redeemed' => '0', 'gift_card_owed' => '0');
}

function _booking_deposit_back_row($order, $changes = array())
{
	$back = pg_booking_deposit_back(_booking_deposit_back_order($order)) + array('paid_text' => '$500.00', 'back_text' => '$200.00');

	return $changes + array('id' => '7', 'staff_id' => '3', 'service_name' => 'Hall', 'staff_name' => '', 'order_id' => '40', 'paid_at' => '1799000500',
		'start_at' => (string) (BOOKING_DEPOSIT_BACK_NOW + 86400), 'end_at' => (string) (BOOKING_DEPOSIT_BACK_NOW + 90000), 'status' => 'confirmed', 'hold_until' => '0',
		'order_number' => '1042', 'deposit_back' => $back);
}

function _booking_deposit_back_facts($order, $changes = array())
{
	return pg_booking_deposit_order_facts(_booking_deposit_back_row($order, $changes), array('zone' => 'Europe/Berlin', 'date_code' => 'j/n/Y', 'time_code' => 'H:i'), BOOKING_DEPOSIT_BACK_NOW) + array('order_item_id' => 90);
}

// The state, what was paid and what went back, by the order's records.
function test_booking_deposit_back_of_the_order()
{
	$cancelled = array('status' => 'cancelled', 'refund_status' => 'manual_required');

	foreach (array(
		'paid, nothing back'            => array(array(), '', 50000, 0),
		'cancelled, still owed'         => array($cancelled, 'cancelled', 50000, 0),
		'cancelled after a part refund' => array($cancelled + array('refunded_amount' => '20000'), 'cancelled', 50000, 20000),
		'a part back, the order stands' => array(array('refunded_amount' => '20000'), 'partly', 50000, 20000),
		'refunded whole, not cancelled' => array(array('refunded_amount' => '50000'), 'refunded', 50000, 50000),
		'voided, marked or as credit'   => array(array('status' => 'cancelled', 'refund_status' => 'refunded'), 'refunded', 50000, 50000),
		'paid on arrival, cancelled'    => array(array('status' => 'cancelled', 'paid_at' => '0'), 'cancelled', 0, 0),
		'waits for its payment'         => array(array('paid_at' => '0'), 'unpaid', 0, 0),
		'no paid_at column'             => array(array('paid_at' => null), '', 50000, 0),
		'gift card part still owed'     => array(array('status' => 'cancelled', 'total' => '30000', 'refunded_amount' => '30000', 'gift_card_redeemed' => '20000', 'gift_card_owed' => '20000'), 'cancelled', 50000, 30000),
		'gift card alone, given back'   => array(array('status' => 'cancelled', 'total' => '0', 'paid_at' => '0', 'gift_card_redeemed' => '50000', 'gift_card_owed' => '0'), 'refunded', 50000, 50000),
		'gift card alone, nothing back' => array(array('total' => '0', 'paid_at' => '0', 'gift_card_redeemed' => '50000', 'gift_card_owed' => '50000'), '', 50000, 0),
	) as $case => $one) {
		pg_assert_same(array('state' => $one[1], 'paid' => $one[2], 'back' => $one[3]), pg_booking_deposit_back(_booking_deposit_back_order($one[0])), $case);
	}
}

function test_booking_deposit_back_label()
{
	$label = function ($order, $changes = array()) {
		$view = pg_booking_deposit_view(_booking_deposit_back_row($order, $changes));

		return array(pg_booking_deposit_words($view), pg_booking_deposit_tone($view), pg_booking_deposit_state_name($view));
	};

	pg_assert_same(array(lang('Deposit paid'), 'theme-success', 'paid'), $label(array()));
	pg_assert_same(array(lang('Deposit refunded'), 'theme-secondary', 'refunded'), $label(array('refunded_amount' => '50000')));
	pg_assert_same(array(lang('Deposit order cancelled'), 'theme-danger', 'order_cancelled'), $label(array('status' => 'cancelled')));

	$amounts = ' (' . lang(array('string' => '{var:1} paid, {var:2} given back', 'vars' => array('$500.00', '$200.00'))) . ')';
	pg_assert_same(array(lang('Deposit partly refunded') . $amounts, 'theme-warning', 'partly_refunded'), $label(array('refunded_amount' => '20000')));
	pg_assert_same(lang('Deposit order cancelled') . $amounts, $label(array('status' => 'cancelled', 'refunded_amount' => '20000'))[0], 'both amounts beside a cancelled order too');

	// A payment taken back; an order that is gone with its money in the till leaves what the booking says.
	pg_assert_same('unpaid', $label(array('paid_at' => '0'))[2]);
	pg_assert_same('paid', pg_booking_deposit_view(array('order_id' => 40, 'paid_at' => 5, 'status' => 'confirmed', 'deposit_back' => array()))['state']);

	// The coin of the agenda reads the same words.
	pg_assert_contains(h(lang('Deposit partly refunded') . $amounts), pg_booking_deposit_badge(_booking_deposit_back_row(array('refunded_amount' => '20000'))));
}

// An order deleted after its money went back: the booking says it still.
function test_booking_deposit_back_after_its_order_is_deleted()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/booking_deposit_gone_run.php') . ' 2>&1');
	$run = json_decode((string) substr((string) strstr($output, '@@RESULT@@'), 10), true);

	if (!is_array($run) || (strpos($output, '@@RESULT@@') !== 0)) {
		throw new Exception('The helper failed: ' . $output);
	}

	$states = array('1' => 'refunded $500.00', '2' => 'cancelled', '3' => 'partly $200.00', '4' => 'unpaid', '5' => 'paid', '6' => 'unpaid');
	pg_assert_same($states, array_map('strval', $run['before']));
	pg_assert_same($states, $run['after'], 'the same once the orders are gone');
	pg_assert_same(array('booking_deposit_ended_1', 'booking_deposit_ended_2', 'booking_deposit_ended_3', 'booking_deposit_ended_4'), $run['kept'],
		'nothing for a deposit that stands, one never paid or an order of no booking');

	$delete = (string) file_get_contents(PG_FUNCTIONS_DIR . '/delete_order.php');
	$keep = strpos($delete, 'pg_booking_deposit_end_keep($order[\'id\']);');
	pg_assert_true(($keep !== false) && ($keep < strpos($delete, 'DELETE FROM orders WHERE')), 'read while the order is there');
}

// A request paid after its time was taken: owed until the refund is recorded.
function test_booking_deposit_back_request_awaiting_refund()
{
	$policy = array('cancel_hours' => 0, 'reschedule' => true);
	$requested = array('status' => 'requested');

	foreach (array(array(), array('refunded_amount' => '20000'), array('status' => 'cancelled', 'refund_status' => 'manual_required')) as $order) {
		$row = _booking_deposit_back_row($order, $requested);
		pg_assert_same('refund', pg_booking_deposit_view($row)['state'], 'money is still owed');
		pg_assert_same(false, pg_booking_manage_rights($row, $policy, BOOKING_DEPOSIT_BACK_NOW)['cancel']);
	}

	$row = _booking_deposit_back_row(array('status' => 'cancelled', 'refund_status' => 'refunded'), $requested);
	pg_assert_same('refunded', pg_booking_deposit_view($row)['state']);
	$rights = pg_booking_manage_rights($row, $policy, BOOKING_DEPOSIT_BACK_NOW);
	pg_assert_same(array(true, true, false), array($rights['cancel'], $rights['reschedule'], $rights['refund']), 'the customer\'s again');

	// Its time is not held, so the receipt names none, before and after.
	$words = pg_booking_deposit_receipt_words(_booking_deposit_back_facts(array('refunded_amount' => '50000'), $requested));
	pg_assert_contains(lang('Deposit refunded'), $words);
	pg_assert_true((strpos($words, 'Hall') === false) && (strpos($words, 'get in touch') === false));
	pg_assert_same('lost', _booking_deposit_back_facts(array('refunded_amount' => '50000'), $requested)['state']);
}

function test_booking_deposit_back_on_the_order_pages()
{
	pg_assert_contains(' · ' . lang('Confirmed') . ' · ' . lang('Deposit refunded'), pg_booking_deposit_receipt_words(_booking_deposit_back_facts(array('refunded_amount' => '50000'))));
	pg_assert_same(false, strpos(pg_booking_deposit_receipt_words(_booking_deposit_back_facts(array())), lang('Deposit paid')), 'a paid order says so itself');

	$line = pg_booking_deposit_line_html(_booking_deposit_back_facts(array('refunded_amount' => '20000')), true);
	pg_assert_contains(h(lang('Deposit partly refunded')) . '</span> ', $line);
	pg_assert_contains('edit_booking.php?id=7', $line);
	pg_assert_contains(h(lang('Deposit awaiting refund')), pg_booking_deposit_line_html(_booking_deposit_back_facts(array(), array('status' => 'requested')), false));
}

function test_booking_deposit_back_question()
{
	$now = BOOKING_DEPOSIT_BACK_NOW;
	$offer = array('facts' => _booking_deposit_back_facts(array()), 'opens' => true, 'asks' => true);
	$html = pg_booking_deposit_cancel_html($offer, 'order_cancel', $now);

	pg_assert_contains('name="cancel_booking" value="1"', $html);
	pg_assert_contains(' checked>', $html, 'on at first');
	pg_assert_contains('name="cancel_booking_shown"', $html);
	pg_assert_contains('href="edit_booking.php?id=7"', $html);
	pg_assert_true(strpos(pg_booking_deposit_cancel_html($offer, 'x', $now, '', false), 'checked') === false);

	// Past, or not this person's to cancel: a sentence, no box and no link.
	$past = array('facts' => _booking_deposit_back_facts(array(), array('start_at' => $now - 60)), 'opens' => true, 'asks' => false);
	pg_assert_contains(h(lang('Its time has come, so it stays as it is.')), pg_booking_deposit_cancel_html($past, 'x', $now));
	$closed = pg_booking_deposit_cancel_html(array('opens' => false, 'asks' => false) + $offer, 'x', $now);
	pg_assert_contains(h(lang('It stays when the order is cancelled. Its staff member is told.')), $closed);
	pg_assert_true((strpos($closed, 'cancel_booking') === false) && (strpos($closed, 'href') === false));
	pg_assert_same('', pg_booking_deposit_cancel_html(null, 'x', $now));

	foreach (array('requested' => true, 'confirmed' => true, 'held' => false, 'cancelled' => false, 'done' => false, 'no_show' => false) as $status => $cancels) {
		pg_assert_same($cancels, pg_booking_deposit_cancels(array('status' => $status, 'start_at' => $now + 1), $now), $status);
	}

	pg_assert_same(false, pg_booking_deposit_cancels(array('status' => 'confirmed', 'start_at' => $now), $now), 'begun');
}

function test_booking_deposit_back_list_question()
{
	pg_assert_same(array('message' => 'Q', 'check' => null), pg_booking_deposit_list_question('Q', array('asks' => 0, 'stays' => 0)));

	$many = pg_booking_deposit_list_question('Q', array('asks' => 3, 'stays' => 1));
	pg_assert_same(array(lang('Also cancel the bookings'), true), array($many['check']['label'], $many['check']['on']), 'one box for all, on');
	pg_assert_contains('3', $many['check']['message']);
	pg_assert_contains(lang('1 booking rests on the deposit and stays; its staff member is told.'), $many['message']);
	pg_assert_same(lang('Also cancel the booking'), pg_booking_deposit_list_question('Q', array('asks' => 1, 'stays' => 0))['check']['label']);
}

function test_booking_deposit_back_notices()
{
	$facts = _booking_deposit_back_facts(array());

	foreach (array('cancelled' => false, 'kept' => false, 'told' => false, 'passed' => false, 'failed' => true) as $outcome => $warning) {
		$notice = pg_booking_deposit_cancel_notices(array('outcome' => $outcome, 'facts' => $facts), false)[0];
		pg_assert_same($warning, $notice['warning'], $outcome);
		pg_assert_contains('Hall · ', $notice['text']);
		pg_assert_true(strpos($notice['html'], 'href') === false, 'no link for who may not open it');
	}

	pg_assert_same(array(), pg_booking_deposit_cancel_notices(null, true));
}

// Who asks, and what is handed on when nobody does.
function test_booking_deposit_back_doors()
{
	$step = pg_test_function_source('pg_booking_deposit_order_cancelled');
	pg_assert_contains('($cancel === null) || ($cancel && !pg_booking_deposit_may_cancel($user_id, $booking))', $step);
	pg_assert_contains("pg_booking_deposit_tell((int) \$booking['id'], 'deposit_cancelled')", $step);

	// The agenda's own write and announcement, never an UPDATE of its own.
	$cancel = pg_test_function_source('pg_booking_deposit_cancel_booking');
	pg_assert_true(strpos($cancel, 'pg_booking_agenda_status_write(') < strpos($cancel, 'pg_booking_agenda_move_announce('));
	pg_assert_true(stripos($cancel, 'UPDATE') === false);

	$read = function ($file) {
		return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	};

	pg_assert_same(2, substr_count($read('view_order.php'), "pg_order_cancel_stock_asked(\$liveform->get_field_value('cancel_booking_shown')"), 'the cancel and the refund window');
	pg_assert_contains("(\$is_admin && isset(\$_POST['cancel_booking_shown'])) ? isset(\$_POST['cancel_booking']) : null", $read('cancel_order.php'));
	pg_assert_contains('$bulk_cancel_booking', $read('edit_orders.php'));
	pg_assert_contains('data-confirm-ask="cancel_question" data-confirm-check-name="cancel_booking"', $read('view_orders.php'));
	pg_assert_contains('true, 0, false);', $read('job.php'), 'the job asks nobody');
	pg_assert_contains("ws_order_booking_unasked(\$change['fields'], (array) \$action['fields'])", $read('includes/workspace/scheduled.php'), 'nor does a scheduled action or a flow');

	$api = pg_test_function_source('api_orders_update');
	pg_assert_true(strpos($api, 'api_orders_cancel_booking_gate(') < strpos($api, 'api_dry_run_stop('), 'refused in a rehearsal too');
}

function test_booking_deposit_back_staff_line()
{
	foreach (array('deposit_cancelled' => 'Deposit order cancelled', 'deposit_refunded' => 'Deposit refunded') as $event => $short) {
		$fact = pg_booking_staff_bell_fact($event, BOOKING_DEPOSIT_BACK_NOW);
		pg_assert_same($event . ' ' . BOOKING_DEPOSIT_BACK_NOW, $fact);
		pg_assert_same(lang($short), pg_booking_staff_bell_words($fact, 'Hall', '', '')['short']);
	}
}

function test_booking_deposit_back_workspace_card()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_booking.php');

	$status = array('name' => 'status', 'from' => 'complete', 'to' => 'cancelled');
	$keep = array('name' => 'cancel_booking', 'from' => null, 'to' => false);

	pg_assert_same(array($status, array('name' => 'cancel_booking', 'from' => null, 'to' => true)), ws_order_booking_filled(array($status), true), 'on when left out');
	pg_assert_same(array($status, $keep), ws_order_booking_filled(array($status, $keep), true), 'the answer given stands');
	pg_assert_same(array($status), ws_order_booking_filled(array($status, $keep), false), 'no booking, nothing to choose');
	$filled = ws_order_booking_filled(array($status), true);
	pg_assert_same(array($status), ws_order_booking_unasked($filled, array('status' => 'cancelled')), 'a flow that does not name it leaves the booking');
	pg_assert_same($filled, ws_order_booking_unasked($filled, array('status' => 'cancelled', 'cancel_booking' => true)));
	pg_assert_same(array($keep), ws_order_booking_fill(array(), 40, array($keep)), 'without a cancel it stays for the check to refuse');
}
