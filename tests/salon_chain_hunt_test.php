<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the hair salon chain hunt: how an unpaid booking deposit to be
 * paid on arrival reads on the order screen, the printed order and the
 * orders list.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The visitor chose "Pay on arrival": nobody waits for a transfer.
function test_salon_deposit_on_arrival_label()
{
	$order = array('booking_deposit' => 1, 'hands_over' => 0, 'payment_method' => 'Offline Payment', 'erp_on_account' => 0, 'paid_at' => 0);

	pg_assert_same(lang('Payment on arrival'), pg_order_offline_unpaid_label($order, false), 'a booking deposit');
	pg_assert_same(lang('Payment on arrival'), pg_order_offline_unpaid_label(array('hands_over' => 1) + $order, true), 'a deposit is paid at the counter, whatever its product is');
	pg_assert_same(lang('Awaiting bank transfer'), pg_order_offline_unpaid_label(array('booking_deposit' => 0) + $order, false), 'any other order');
}

// Payment Received asks for the money at the counter.
function test_salon_deposit_on_arrival_question()
{
	$order = array('booking_deposit' => 1, 'hands_over' => 0, 'payment_method' => 'Offline Payment', 'erp_on_account' => 0, 'paid_at' => 0);

	pg_assert_same(lang('Record that the deposit of this booking has been paid?'), pg_order_part_payment_question($order, null, false), 'a booking deposit');
	pg_assert_same('', pg_order_part_payment_question(array('booking_deposit' => 0) + $order, null, false), 'a bank transfer keeps its own question');
}

// The list's search and sorting read the same word as the pill.
function test_salon_deposit_on_arrival_list_word()
{
	$exists = 'EXISTS (SELECT 1 FROM bookings WHERE bookings.order_id = orders.id)';

	pg_assert_same($exists, pg_order_booking_deposit_sql(true), 'the condition');
	pg_assert_same('', pg_order_booking_deposit_sql(false), 'a site without deposits');

	$db = new PDO('sqlite::memory:');
	$db->exec("CREATE TABLE orders (id INTEGER, payment_method TEXT); CREATE TABLE bookings (order_id INTEGER);
		INSERT INTO orders VALUES (1, 'Offline Payment'), (2, 'Offline Payment'), (3, 'PayPal Checkout'); INSERT INTO bookings VALUES (1), (3), (NULL)");
	$words = $db->query("SELECT id, CASE" . pg_order_page_list_deposit_word_sql(true) . " WHEN orders.payment_method = 'Offline Payment' THEN 'offline' ELSE 'paypal' END FROM orders")->fetchAll(PDO::FETCH_KEY_PAIR);

	pg_assert_same(array(1 => 'arrival', 2 => 'offline', 3 => 'paypal'), $words);
	pg_assert_same('', pg_order_page_list_deposit_word_sql(false));
}

// Reorder put a booking's deposit alone into a new cart: the customer paid it
// with no time kept behind it.
function test_salon_deposit_order_is_not_ordered_again()
{
	pg_assert_same('', pg_order_reorder_paid_record_message(''), 'an order of goods');
	pg_assert_same(lang('This order is the deposit of a booking. Please make a new booking.'), pg_order_reorder_paid_record_message('booking'));
	pg_assert_same(lang('This order is the fee of a form. Please fill in the form again.'), pg_order_reorder_paid_record_message('form'));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/order_history_reorder.php');
	$asked = strpos($source, 'pg_order_reorder_paid_record($old_order_id)');

	pg_assert_true(($asked !== false) && ($asked < strpos($source, 'pg_order_reorder_lines($old_order_id)')), 'asked before any cart is made');
}
