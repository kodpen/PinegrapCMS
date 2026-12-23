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
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/bookings.php');

// Paid, owed, or no deposit order at all.
function test_booking_deposit_pay_view()
{
	pg_assert_same(array('state' => 'none', 'paid_at' => 0, 'order_id' => 0, 'order_number' => ''),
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

	$paid = api_booking_present($row + array('order_id' => '31', 'paid_at' => '1793440000', 'order_number' => '1042'), array(), array());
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
	pg_assert_contains("if (\$return_mode !== '') {\n        pg_session_cookie_allow_cross_site();", $charge, 'only for a driver that comes back');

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
