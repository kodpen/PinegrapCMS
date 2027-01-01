<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the booking widget's deposit payment
 * (includes/fn/booking_deposit_pay.php): the deposit's state and words, the
 * agenda's mark, the page the payment comes back to, the offline line of
 * the payment step, the Booking fields of the API and the wiring of the
 * details step, the payment form, the return and the hold kept with an
 * order.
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
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/auth.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/bookings.php');

// Paid, owed, or no deposit order at all.
function test_booking_deposit_pay_view()
{
	pg_assert_same(array('state' => 'none', 'paid_at' => 0, 'order_id' => 0, 'order_number' => '', 'back' => array()),
		pg_booking_deposit_view(array('id' => 4, 'status' => 'confirmed')), 'before the columns');
	pg_assert_same('none', pg_booking_deposit_view(array('order_id' => '0', 'paid_at' => '0'))['state']);

	$owed = pg_booking_deposit_view(array('order_id' => '31', 'paid_at' => '0', 'order_number' => '0'));
	pg_assert_same('unpaid', $owed['state']);
	pg_assert_same('', $owed['order_number'], 'an incomplete order has no number yet');

	$paid = pg_booking_deposit_view(array('order_id' => '31', 'paid_at' => '1793440000', 'order_number' => '1042'));
	pg_assert_same('paid', $paid['state']);
	pg_assert_same(1793440000, $paid['paid_at']);
	pg_assert_same('1042', $paid['order_number']);

	pg_assert_same('', pg_booking_deposit_label(array('state' => 'none')));
	pg_assert_true(pg_booking_deposit_label($paid) !== pg_booking_deposit_label($owed));

	// Only a payment that found its time taken leaves a request paid.
	$refund = pg_booking_deposit_view(array('order_id' => '31', 'paid_at' => '1793440000', 'status' => 'requested'));
	pg_assert_same('refund', $refund['state']);
	pg_assert_same('Deposit awaiting refund', pg_booking_deposit_label($refund));
	pg_assert_same('paid', pg_booking_deposit_view(array('order_id' => '31', 'paid_at' => '1793440000', 'status' => 'confirmed'))['state']);
	pg_assert_same('paid', pg_booking_deposit_view(array('order_id' => '31', 'paid_at' => '1793440000', 'status' => 'cancelled'))['state']);
	pg_assert_same('unpaid', pg_booking_deposit_view(array('order_id' => '31', 'paid_at' => '0', 'status' => 'requested'))['state'], 'paid on arrival');
}

// The agenda's mark: none without an order, green when paid, red while it awaits a refund.
function test_booking_deposit_pay_badge()
{
	pg_assert_same('', pg_booking_deposit_badge(array('status' => 'confirmed')));
	pg_assert_contains('theme-success', pg_booking_deposit_badge(array('order_id' => 3, 'paid_at' => 5)));
	pg_assert_contains('theme-warning', pg_booking_deposit_badge(array('order_id' => 3, 'paid_at' => 0)));
	pg_assert_contains('theme-danger', pg_booking_deposit_badge(array('order_id' => 3, 'paid_at' => 5, 'status' => 'requested')));
	pg_assert_contains('Deposit awaiting refund', pg_booking_deposit_badge(array('order_id' => 3, 'paid_at' => 5, 'status' => 'requested')));
	pg_assert_contains('visually-hidden', pg_booking_deposit_badge(array('order_id' => 3, 'paid_at' => 0)), 'read out, not only an icon');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_booking.php');
	pg_assert_contains('pg_booking_deposit_tone($deposit)', $screen, 'the booking screen colours it the same way');
}

// The widget's closing words after the payment: confirmed within the hold,
// booked again, or honest about a time that was taken.
function test_booking_deposit_pay_done_text()
{
	$texts = array();
	$confirmed = pg_booking_widget_done_text('confirmed', $texts);
	$request = pg_booking_widget_done_text('requested', $texts);

	pg_assert_same($confirmed, pg_booking_pay_done_text(array('status' => 'confirmed', 'order_id' => 31, 'paid_at' => 5), $texts), 'paid within the hold, or booked again');
	pg_assert_same($request, pg_booking_pay_done_text(array('status' => 'requested', 'order_id' => 31, 'paid_at' => 0), $texts), 'paid on arrival');
	pg_assert_same($request, pg_booking_pay_done_text(array('status' => 'held', 'order_id' => 31, 'paid_at' => 0), $texts), 'a card payment still being confirmed');

	$lost = pg_booking_pay_done_text(array('status' => 'requested', 'order_id' => 31, 'paid_at' => 5), $texts);
	pg_assert_true($lost !== $request, 'no request is said to wait');
	pg_assert_contains('no longer held for you', $lost);
	pg_assert_contains('get in touch with you about your deposit', $lost);
	pg_assert_same($lost, pg_booking_pay_done_text(array('status' => 'cancelled', 'order_id' => 31, 'paid_at' => 5), $texts));
	pg_assert_same($lost, pg_booking_pay_done_text(array('status' => 'requested', 'order_id' => 31, 'paid_at' => 5), array('done' => 'See you soon!')), 'the site\'s own closing words are not used for a lost time');
	pg_assert_same($request, pg_booking_pay_done_text(null, $texts), 'a booking no longer there');

	$pay = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposit_pay.php');
	pg_assert_contains("'message' => pg_booking_pay_done_text(\$row, pg_booking_texts())", $pay);
}

// The day and the hour beside those words: only while the booking holds them.
function test_booking_deposit_pay_done_time()
{
	$now = 1793440000;
	$start = 1793482200; // 31 October 2026 21:30 UTC
	$row = array('start_at' => (string) $start, 'order_id' => '31', 'paid_at' => '0', 'hold_until' => '0');
	$when = array('day' => '2026-11-01', 'label' => pg_booking_time_label($start, 'Europe/Istanbul'));

	pg_assert_same($when, pg_booking_pay_done_time(array('status' => 'confirmed', 'paid_at' => '5') + $row, 'Europe/Istanbul', $now), 'the day of the site, not of UTC');
	pg_assert_same('2026-10-31', pg_booking_pay_done_time(array('status' => 'confirmed') + $row, 'UTC', $now)['day']);
	pg_assert_same($when, pg_booking_pay_done_time(array('status' => 'requested') + $row, 'Europe/Istanbul', $now), 'paid on arrival');
	pg_assert_same($when, pg_booking_pay_done_time(array('status' => 'held', 'hold_until' => $now + 60) + $row, 'Europe/Istanbul', $now), 'a card payment still being confirmed');

	pg_assert_same(null, pg_booking_pay_done_time(array('status' => 'requested', 'paid_at' => '5') + $row, 'UTC', $now), 'paid after its time was taken');
	pg_assert_same(null, pg_booking_pay_done_time(array('status' => 'held', 'hold_until' => $now - 1) + $row, 'UTC', $now), 'a hold that ran out');
	pg_assert_same(null, pg_booking_pay_done_time(array('status' => 'cancelled', 'paid_at' => '5') + $row, 'UTC', $now));
	pg_assert_same(null, pg_booking_pay_done_time(null, 'UTC', $now), 'a booking no longer there');

	$pay = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposit_pay.php');
	pg_assert_contains("'when' => pg_booking_pay_done_time(\$row, pg_booking_widget_policy()['zone'], time())", $pay);
}

// The payment comes back to a page of this site only.
function test_booking_deposit_pay_page()
{
	pg_assert_same('/booking?x=1', pg_booking_pay_page('/booking?x=1'));
	pg_assert_same(PATH, pg_booking_pay_page('https://evil.example/'), 'another host');
	pg_assert_same(PATH, pg_booking_pay_page('//evil.example/'), 'a protocol-relative address');
	pg_assert_same(PATH, pg_booking_pay_page(array('/x')));
	pg_assert_same(PATH, pg_booking_pay_page(''));
}

// The step's offline line is the caller's when given, the form's otherwise.
function test_booking_deposit_pay_offline_note()
{
	$view = array('amount' => '50', 'methods' => array('Credit/Debit Card' => 'Card', 'Offline Payment' => 'On arrival'), 'box' => '');
	$form = pg_form_payment_step_html($view);
	$booking = pg_form_payment_step_html($view + array('offline_note' => 'Pay when you come <b>'));

	pg_assert_contains('data-pg-cf-offline', $form);
	pg_assert_contains('Pay when you come &lt;b&gt;', $booking, 'escaped');
	pg_assert_false(strpos($booking, 'submission') !== false, 'not the form\'s words');
}

// The API's Booking carries the deposit order and its payment.
function test_booking_deposit_pay_api_fields()
{
	$row = array(
		'id' => '12', 'service_id' => '3', 'staff_id' => '5', 'user_id' => '0',
		'name' => 'Ada', 'email' => '', 'phone' => '', 'notes' => '',
		'start_at' => '1793440800', 'end_at' => '1793442600', 'status' => 'confirmed', 'source' => 'site',
		'hold_until' => '0', 'created_at' => '1793000000', 'updated_at' => '1793000100',
	);
	$none = api_booking_present($row, array(), array());
	pg_assert_same(null, $none['order_id']);
	pg_assert_same(null, $none['order_number']);
	pg_assert_same(null, $none['paid_at']);

	api_current_scopes(array('orders:read'));
	$paid = api_booking_present($row + array('order_id' => '31', 'paid_at' => '1793440000', 'order_number' => '1042'), array(), array());
	api_current_scopes(array());
	pg_assert_same(31, $paid['order_id']);
	pg_assert_same('1042', $paid['order_number']);
	pg_assert_same('2026-10-31T09:46:40Z', $paid['paid_at']);

	pg_assert_same(array_keys(api_booking_schema()), array_keys($paid), 'the schema names every field');
}

// The details step pays first, the payment posts and comes back here, and
// a hold with an order is cancelled rather than removed.
function test_booking_deposit_pay_wiring()
{
	$widget = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_booking.php');
	$confirm = substr($widget, strpos($widget, 'function pg_booking_confirm_request'));
	pg_assert_true(strpos($confirm, 'pg_booking_pay_start(') < strpos($confirm, 'pg_booking_confirm($booking'), 'paid before it is booked');
	pg_assert_contains("status = 'cancelled', slot_at = NULL", $widget, 'release keeps a row with an order');

	$bookings = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/bookings.php');
	pg_assert_contains('pg_booking_clear_expired_hold($staff_id, $start, $now);', $bookings);
	pg_assert_contains('pg_booking_clear_expired_hold($staff_id, $start, $now);', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_manage.php'));

	$slots = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/booking_slots.php');
	pg_assert_contains('pg_booking_pay_return();', $slots);
	pg_assert_true(strpos($slots, 'validate_token_field();') < strpos($slots, 'pg_booking_pay_retry('), 'the payment post carries the form token');
	pg_assert_contains("'payment'", $slots);

	$pay = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposit_pay.php');
	pg_assert_contains("pg_booking_confirm(\$booking, 'requested', \$now)", $pay, 'paid on arrival is a request');
	pg_assert_contains("'/booking_slots.php?mode='", $pay, 'a payment page comes back to booking_slots.php');
	pg_assert_contains('get_token_field()', $pay);
	$charge = substr($pay, strpos($pay, 'function pg_booking_pay_charge'));
	$cookie = strpos($charge, 'pg_session_cookie_allow_cross_site();');
	pg_assert_true(($cookie !== false) && ($cookie < strpos($charge, "pg_payment_call(\$key, 'authorize'")), 'the session cookie is re-issued for a gateway that posts back cross-site before the visitor is sent there');
	pg_assert_contains("if (pg_payment_return_mode(\$key) !== '') {\n        pg_session_cookie_allow_cross_site();", $charge, 'only for a driver that comes back');

	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_booking.js');
	pg_assert_contains("answer.status === 'pay'", $script);
	pg_assert_contains('#pg-booking-payment', $script);
	pg_assert_contains("'#' . PG_BOOKING_PAY_FRAGMENT", $pay);
}

// Pay names the booking its form was drawn for: another tab may have opened
// a payment since, and the session keeps the last one only.
function test_booking_deposit_pay_charges_only_the_payment_its_form_shows()
{
	$open = array('booking_id' => 12, 'order_id' => 31);

	pg_assert_true(pg_booking_pay_form_matches($open, '12'), 'the open payment');
	pg_assert_false(pg_booking_pay_form_matches($open, '9'), 'the payment of another tab');
	pg_assert_false(pg_booking_pay_form_matches($open, null), 'a form that names none');
	pg_assert_false(pg_booking_pay_form_matches($open, array('12')), 'a list is no booking');
	pg_assert_false(pg_booking_pay_form_matches(null, '12'), 'no open payment');

	$pay = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposit_pay.php');
	pg_assert_contains('name="pg_booking_pay_booking"', $pay, 'the form names its booking');
	$retry = substr($pay, strpos($pay, 'function pg_booking_pay_retry'), 1500);
	$asked = strpos($retry, 'pg_booking_pay_form_matches(');
	pg_assert_true(($asked !== false) && ($asked < strpos($retry, 'pg_booking_pay_charge(')), 'asked before anything is charged');
}

// The refused visitor reads why, once, and the other tab's payment stays open.
function test_booking_deposit_pay_refusal_is_said_once()
{
	$kept = $_SESSION ?? null;
	$open = array('booking_id' => 12, 'order_id' => 31);

	$_SESSION = array('software' => array('booking_pay' => $open));
	pg_booking_pay_refuse(9);
	$left = $_SESSION['software']['booking_pay'] ?? null;
	$answer = pg_booking_pay_state_request();
	$again = !empty($_SESSION['software']['booking_pay_refused']);

	$_SESSION = array('software' => array('booking_pay_done' => 9));
	pg_booking_pay_refuse(9);
	$paid = $_SESSION['software'];

	$_SESSION = array('software' => array());
	pg_booking_pay_refuse(9);
	$gone = pg_booking_pay_state_request();
	$_SESSION = $kept;

	pg_assert_same($open, $left);
	pg_assert_same('other_window', $answer['state']);
	pg_assert_contains('Nothing was charged', $answer['message']);
	pg_assert_false($again, 'said once');
	pg_assert_same(9, $paid['booking_paid'] ?? 0, 'Pay pressed again for a booking just paid shows its end');
	pg_assert_true(empty($paid['booking_pay_refused']));
	pg_assert_same('other_window', $gone['state'], 'a payment given back by the other tab');
}

// Pay sent again for a booking already paid shows its closing words again,
// but the link that changes the booking stands in the first answer only.
function test_booking_deposit_pay_end_told_again_gives_no_second_link()
{
	$kept = $_SESSION ?? null;
	$_SESSION = array('software' => array());
	$told = array(pg_booking_pay_end_first(9), pg_booking_pay_end_first(9), pg_booking_pay_end_first(12));
	$_SESSION = $kept;

	pg_assert_same(array(true, false, true), $told);

	$pay = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/booking_deposit_pay.php');
	$state = substr($pay, strpos($pay, 'function pg_booking_pay_state_request'), 4000);
	pg_assert_contains("'manage' => (\$first && ", $state, 'the link hangs on the first answer');
}

// The end of one booking's payment forgets that booking's hold, never the
// time another tab has picked since.
function test_booking_deposit_pay_end_leaves_the_hold_of_another_tab()
{
	$kept = $_SESSION ?? null;
	$hold = array('booking_hold' => 12, 'booking_hold_slot' => array(1, 5, 2000));

	$_SESSION = array('software' => $hold);
	pg_booking_pay_forget_hold(9);
	$other = $_SESSION['software'];
	pg_booking_pay_forget_hold(12);
	$own = $_SESSION['software'];
	$_SESSION = $kept;

	pg_assert_same($hold, $other);
	pg_assert_same(array(), $own);
}

// A payment service can send the visitor back twice: the deposit this visit
// has paid is told again, under the way it was paid with alone.
function test_booking_deposit_pay_return_sent_twice()
{
	$modes = array_values(pg_payment_return_modes());

	foreach (array('iyzipay_threedsecure_return', 'pay_with_iyzico_return', 'paypal_return') as $mode) {
		pg_assert_true(in_array($mode, $modes, true), $mode . ' is a way back');
	}

	foreach ($modes as $mode) {
		$paid = array('mode' => $mode, 'booking_id' => 7, 'page' => 'booking');
		pg_assert_same($paid, pg_booking_pay_back($paid, $mode), $mode . ' again');
		pg_assert_same(null, pg_booking_pay_back(null, $mode), $mode . ' with nothing open or paid');
		pg_assert_same(null, pg_booking_pay_back(array('booking_id' => 0) + $paid, $mode), $mode . ' with no booking');

		foreach (array_diff($modes, array($mode)) as $other) {
			pg_assert_same(null, pg_booking_pay_back($paid, $other), $mode . ' is not told to ' . $other);
		}
	}

	// A deposit paid in place has no way back.
	pg_assert_same(null, pg_booking_pay_back(array('mode' => '', 'booking_id' => 7, 'page' => ''), ''));
	pg_assert_same(null, pg_booking_pay_back(array('mode' => 'paypal_return', 'booking_id' => 7), array('paypal_return')));

	$return = pg_test_function_source('pg_booking_pay_return');
	$back = strpos($return, 'pg_booking_pay_back(');
	pg_assert_true(($back !== false) && ($back < strpos($return, "lang('The payment could not be found.')")), 'asked before the visitor is told that nothing was found');

	$slots = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/booking_slots.php');
	pg_assert_true(strpos($slots, 'pg_error_throws(true);') > strpos($slots, 'pg_booking_pay_retry('), 'a refused return or form is an error page, not a bare 500');
}

// Back from the service with the payment still open, the widget says which
// time is held.
function test_booking_deposit_pay_open_payment_names_its_time()
{
	$state = pg_test_function_source('pg_booking_pay_state_request');
	$open = substr($state, 0, (int) strpos($state, 'pg_booking_pay_paid('));
	pg_assert_contains("'when' => pg_booking_pay_done_time(\$row", $open);

	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_booking.js');
	$resume = substr($script, strpos($script, 'Widget.prototype.resume'));
	pg_assert_contains("summary.hidden = when === '';", $resume, 'no empty box without a time');
}

// Opened at the page's plain address, the widget is told of a payment only
// while the time is held, and does not use up a refusal meant for another page.
function test_booking_deposit_pay_waiting_is_told_while_the_hold_lives()
{
	$kept = $_SESSION ?? null;
	$_SESSION = array('software' => array('booking_pay_refused' => true));
	$plain = pg_booking_pay_state_request(true);
	$left = !empty($_SESSION['software']['booking_pay_refused']);
	$_SESSION = $kept;

	pg_assert_same(array('ok' => true, 'state' => 'none'), $plain);
	pg_assert_true($left, 'the refusal waits for its own page');

	$state = pg_test_function_source('pg_booking_pay_state_request');
	$asked = strpos($state, 'if ($waiting && (!is_array($row)');
	pg_assert_true(($asked !== false) && ($asked < strpos($state, 'pg_booking_pay_html()')), 'asked before the payment is drawn, which says a refusal once');
	pg_assert_contains("pg_booking_pay_state_request(!empty(\$request['waiting']))", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/booking_slots.php'));
}

// Over a payment whose hold ran out nothing says that the time is kept.
function test_booking_deposit_pay_line_is_true_after_the_hold()
{
	$row = array('status' => 'held', 'hold_until' => 2000, 'start_at' => 1798621200);

	pg_assert_contains('Your time is kept while you pay.', pg_booking_pay_line($row, 1999));
	pg_assert_contains('Your time is kept while you pay.', pg_booking_pay_line(null, 1999));

	foreach (array($row, array('status' => 'cancelled') + $row) as $lapsed) {
		$line = pg_booking_pay_line($lapsed, 2001);
		pg_assert_contains('We no longer keep', $line);
		pg_assert_contains('2026', $line, 'the day is named');
		pg_assert_contains(' (' . pg_booking_widget_policy()['zone'] . ') ', $line, 'and the zone its time is written in');
		pg_assert_false(strpos($line, '{var') !== false);
	}
}
