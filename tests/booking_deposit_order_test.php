<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the booking a deposit's order names (includes/fn/
 * booking_deposits.php, order_receipt_notes.php): the facts read from the
 * booking, the words on the receipt in HTML and plain text, the line on View
 * Order with its link, and what a moved, cancelled or lost time says.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_receipt_notes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');

// 26 June 2027, 10:00 to 10:30 in Berlin.
const BOOKING_DEPOSIT_ORDER_START = 1813996800;

function _booking_deposit_order_facts($changes = array())
{
	return pg_booking_deposit_order_facts($changes + array(
		'id' => '7', 'staff_id' => '3', 'service_name' => 'Cut & <wash>', 'staff_name' => 'Ada Kaya', 'order_id' => '40', 'paid_at' => '0',
		'start_at' => (string) BOOKING_DEPOSIT_ORDER_START, 'end_at' => (string) (BOOKING_DEPOSIT_ORDER_START + 1800), 'status' => 'confirmed', 'hold_until' => '0',
	), array('zone' => 'Europe/Berlin', 'date_code' => 'j/n/Y', 'time_code' => 'H:i'), 1800000000) + array('order_item_id' => 90);
}

function test_booking_deposit_order_facts()
{
	$facts = _booking_deposit_order_facts();
	pg_assert_same('26/6/2027 10:00 – 10:30 (Europe/Berlin)', $facts['when'], 'the hour in the site zone, and which one');
	pg_assert_same(array(7, 3, 'Ada Kaya', 'confirmed'), array($facts['id'], $facts['staff_id'], $facts['staff'], $facts['state']));

	// A moved booking: the row as it stands.
	pg_assert_contains('27/6/2027 10:00', _booking_deposit_order_facts(array('start_at' => BOOKING_DEPOSIT_ORDER_START + 86400, 'end_at' => BOOKING_DEPOSIT_ORDER_START + 88200))['when']);

	pg_assert_same('held', _booking_deposit_order_facts(array('status' => 'held', 'hold_until' => 1800000100))['state']);
	pg_assert_same('lapsed', _booking_deposit_order_facts(array('status' => 'held', 'hold_until' => 1799999999))['state']);
	pg_assert_same('lapsed', _booking_deposit_order_facts(array('status' => 'cancelled', 'hold_until' => 1799999999))['state']);
	pg_assert_same('cancelled', _booking_deposit_order_facts(array('status' => 'cancelled'))['state']);
	pg_assert_same('requested', _booking_deposit_order_facts(array('status' => 'requested'))['state']);
	pg_assert_same('lost', _booking_deposit_order_facts(array('status' => 'requested', 'paid_at' => 5))['state'], 'paid after its time was taken');
}

function test_booking_deposit_order_receipt_line()
{
	$notes = array('members' => array(), 'no_renewal' => false, 'booking' => _booking_deposit_order_facts());
	$words = lang('Booking') . ': Cut & <wash> · 26/6/2027 10:00 – 10:30 (Europe/Berlin) · Ada Kaya · ' . lang('Confirmed');

	pg_assert_same('  ' . $words . "\n", pg_order_receipt_line_text($notes, '90'));
	pg_assert_same('<div class="pg-order-receipt-booking">' . h($words) . '</div>', pg_order_receipt_line_html($notes, '90'));
	pg_assert_same('', pg_order_receipt_line_text($notes, 91), 'another line of the order');
	pg_assert_same('', pg_order_receipt_line_html(array('members' => array(), 'no_renewal' => false, 'booking' => null), 90), 'no booking, nothing drawn');

	// No name on the staff member's card, and a hold being paid: no empty part.
	pg_assert_same(lang('Booking') . ': Cut & <wash> · 26/6/2027 10:00 – 10:30 (Europe/Berlin)', pg_booking_deposit_receipt_words(_booking_deposit_order_facts(array('staff_name' => '', 'status' => 'held', 'hold_until' => 1800000100))));

	foreach (array(array('status' => 'cancelled'), array('status' => 'cancelled', 'hold_until' => 5)) as $gone) {
		pg_assert_contains(' · ' . lang('Cancelled'), pg_booking_deposit_receipt_words(_booking_deposit_order_facts($gone)));
	}

	pg_assert_same(false, strpos(pg_booking_deposit_receipt_words(_booking_deposit_order_facts(array('status' => 'requested', 'paid_at' => 5))), '26/6/2027'), 'a lost time is not named as booked');
}

// A receipt page's own layout file from before the line has no place for it.
function test_booking_deposit_order_own_layout()
{
	$notes = array('members' => array(), 'no_renewal' => false, 'booking' => _booking_deposit_order_facts());

	pg_assert_same(array(), pg_order_receipt_layout_messages($notes, null));
	pg_assert_same(array(), pg_order_receipt_layout_messages($notes, "<?=\$item['member_line']?>"));
	pg_assert_contains('26/6/2027 10:00', pg_order_receipt_layout_messages($notes, 'an older layout')['booking_line']);
}

function test_booking_deposit_order_view_line()
{
	$link = '<a href="edit_booking.php?id=7" class="pg-link-secondary">Cut &amp; &lt;wash&gt; · 26/6/2027 10:00 – 10:30 (Europe/Berlin) · Ada Kaya</a>';

	pg_assert_same(h(lang('Booking')) . ': ' . $link . ' ' . pg_booking_agenda_badge('confirmed'), pg_booking_deposit_line_html(_booking_deposit_order_facts(), true));
	pg_assert_same(false, strpos(pg_booking_deposit_line_html(_booking_deposit_order_facts(), false), 'href'), 'no link for who may not open it');
	pg_assert_contains(pg_booking_agenda_badge('cancelled'), pg_booking_deposit_line_html(_booking_deposit_order_facts(array('status' => 'cancelled')), true));
	pg_assert_contains(h(lang('Hold ran out')), pg_booking_deposit_line_html(_booking_deposit_order_facts(array('status' => 'held', 'hold_until' => 5)), true));
	pg_assert_contains(h(lang('Deposit awaiting refund')), pg_booking_deposit_line_html(_booking_deposit_order_facts(array('status' => 'requested', 'paid_at' => 5)), true));
}

function test_booking_deposit_order_wiring()
{
	$view = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php');

	pg_assert_same(1, substr_count($view, 'pg_booking_deposit_order_lines($id, $user)'));
	pg_assert_same(2, substr_count($view, '$output_line_meta[] = $booking_lines[(int) $order_item_id]'), 'a line with an address and one without');
	pg_assert_contains('pg_booking_agenda_user_scope($user)', pg_test_function_source('pg_booking_deposit_order_lines'), 'the link asks what Edit Booking asks');
	pg_assert_contains('pg_booking_deposit_of_order($order_id)', pg_test_function_source('pg_order_receipt_notes'));
	pg_assert_same(3, substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_order_receipt.php'), 'pg_order_receipt_line_html($receipt_notes'));
	pg_assert_same(2, substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_order_receipt_in_plain_text.php'), 'pg_order_receipt_line_text($receipt_notes'));
}
