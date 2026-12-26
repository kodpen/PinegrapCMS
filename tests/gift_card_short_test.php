<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order whose gift cards gave less than asked at completion
 * (includes/fn/ecommerce.php pg_order_gift_card_short_amount(),
 * pg_order_gift_card_short_waits(), pg_order_awaiting_payment() and the SQL
 * fragments; includes/fn/order_view.php pg_order_view_states();
 * includes/erp/order_bridge.php erp_auto_invoice_decision()): the amount the
 * cards left unpaid is kept in orders.gift_card_short, and while it is above
 * 0 the order waits as Awaiting payment, whatever paid_at says.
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
require_once PG_FUNCTIONS_DIR . '/includes/fn/order_list.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/order_view.php';
require_once PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php';

// What the cards left unpaid: what was asked of them less what they gave,
// whole minor units, never below 0.
function test_gift_card_short_amount()
{
	pg_assert_same(0, pg_order_gift_card_short_amount(5000, 5000), 'the cards gave all');
	pg_assert_same(2000, pg_order_gift_card_short_amount(5000, 3000), 'a card gave less');
	pg_assert_same(5000, pg_order_gift_card_short_amount(5000, 0), 'no card gave anything');
	pg_assert_same(0, pg_order_gift_card_short_amount(5000, 6000), 'never below zero');
	pg_assert_same(0, pg_order_gift_card_short_amount(0, 0), 'nothing asked');
	pg_assert_same(1235, pg_order_gift_card_short_amount('2234.6', '1000'), 'rounded, never truncated');
}

// A card order paid by its service (paid_at set) waits while the column is
// above 0, on a complete or exported order only.
function test_gift_card_short_order_awaits_payment()
{
	$order = array('payment_method' => 'Credit/Debit Card', 'transaction_id' => 'ch_1', 'paid_at' => 1700000000, 'status' => 'complete', 'gift_card_short' => 2000);

	pg_assert_true(pg_order_gift_card_short_waits($order));
	pg_assert_true(pg_order_awaiting_payment($order), 'card paid, cards short');
	pg_assert_true(pg_order_awaiting_payment(array('status' => 'exported') + $order), 'exported');
	pg_assert_false(pg_order_awaiting_payment(array('gift_card_short' => 0) + $order), 'payment recorded');
	pg_assert_false(pg_order_awaiting_payment(array('status' => 'cancelled') + $order), 'cancelled');
	pg_assert_false(pg_order_awaiting_payment(array('status' => 'incomplete') + $order), 'incomplete');

	$no_column = $order;
	unset($no_column['gift_card_short']);
	pg_assert_false(pg_order_awaiting_payment($no_column), 'a row without the column');

	// The cards were to pay all of it: no payment method, total 0.
	pg_assert_true(pg_order_awaiting_payment(array('payment_method' => '', 'transaction_id' => '', 'paid_at' => 0, 'status' => 'complete', 'gift_card_short' => 500)), 'cards were to pay all');
}

// The service's own pending state is not taken for the cards' shortfall: a
// Stripe payment that arrived does not read as pending on Stripe.
function test_gift_card_short_is_not_a_pending_service_payment()
{
	$order = array('payment_method' => 'Credit/Debit Card', 'transaction_id' => 'pi_3PqXyZ', 'paid_at' => 1700000000, 'status' => 'complete', 'gift_card_short' => 2000);

	pg_assert_true(pg_order_awaiting_payment($order));
	pg_assert_false(pg_order_payment_pending($order), 'Stripe took the money');
	pg_assert_false(pg_order_payment_not_arrived($order));

	$offline = array('payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => 0, 'status' => 'complete');
	pg_assert_true(pg_order_payment_not_arrived($offline), 'a bank transfer as before');
	pg_assert_true(pg_order_awaiting_payment($offline));
}

// The SQL forms: the waiting condition, the fragment the paid-order paths
// add, and the column read on a schema with or without it.
function test_gift_card_short_sql_fragments()
{
	pg_assert_same("((o.gift_card_short > 0) AND (o.status IN ('complete', 'exported')))", pg_order_gift_card_short_waits_sql('o'));
	pg_assert_same(' AND (orders.gift_card_short = 0)', pg_order_gift_card_short_none_sql('orders', true));
	pg_assert_same('', pg_order_gift_card_short_none_sql('orders', false), 'a schema before the column');
	pg_assert_same('orders.gift_card_short', pg_order_gift_card_short_select_sql('orders', true));
	pg_assert_same('0 AS gift_card_short', pg_order_gift_card_short_select_sql('orders', false));
}

// The orders list's Awaiting payment and To ship filters read the column.
function test_gift_card_short_order_list_quick_filters()
{
	$awaiting = pg_order_list_quick_sql('awaiting_payment', '2026-12-15', true, true, true);
	pg_assert_contains(pg_order_gift_card_short_waits_sql('orders'), $awaiting);

	$to_ship = pg_order_list_quick_sql('to_ship', '2026-12-15', true, true, true);
	pg_assert_contains('NOT ' . $awaiting, $to_ship, 'an order the cards left short is not to ship');

	pg_assert_false(strpos(pg_order_list_quick_sql('awaiting_payment', '2026-12-15', true, true, false), 'gift_card_short') !== false, 'a schema before the column');
}

// The order screen's payment pill names the amount still owed.
function test_gift_card_short_payment_pill()
{
	$order = array('status' => 'complete', 'total' => 0, 'refunded_amount' => 0, 'payment_method' => '', 'transaction_id' => '', 'paid_at' => 0, 'gift_card_short' => 2000);
	$states = pg_order_view_states($order, array(), '2026-12-15');

	pg_assert_true(is_array($states['payment']), 'shown on an order the cards were to pay in full');
	pg_assert_contains(pg_order_gift_card_short_label($order), $states['payment'][0]);
	pg_assert_same('amber', $states['payment'][1]);
}

// An invoice issued once the order is paid waits for the shortfall too.
function test_gift_card_short_holds_the_automatic_invoice()
{
	$order = array('status' => 'complete', 'type' => 'online', 'paid_at' => 1700000000, 'erp_on_account' => 0, 'total' => 3000, 'gift_card_discount' => 5000, 'erp_invoice_id' => 0, 'gift_card_short' => 2000);

	pg_assert_same('unpaid', erp_auto_invoice_decision('order_paid', 'order_paid', $order, ''));
	pg_assert_same('', erp_auto_invoice_decision('order_paid', 'order_paid', array('gift_card_short' => 0) + $order, ''), 'payment recorded');
}

// The records a fee or deposit order pays for wait for the shortfall too.
function test_gift_card_short_holds_form_and_booking_payments()
{
	$form = pg_form_payment_mark_paid_query(7, 1700000000, true);
	pg_assert_contains('orders.gift_card_short = 0', $form['sql']);
	pg_assert_false(strpos(pg_form_payment_mark_paid_query(7, 1700000000)['sql'], 'gift_card_short') !== false, 'a schema before the column');

	$booking = pg_booking_deposit_mark_paid_query(7, 'held', 'confirm', 1700000000, true);
	pg_assert_contains('orders.gift_card_short = 0', $booking['sql']);
}

// One press of Payment Received records one payment: the part the gift cards
// left unpaid first, while it waits; a bank transfer or a pending service
// payment of the same order only on the next press, with its own words.
function test_gift_card_short_one_press_records_one_payment()
{
	$transfer = array('payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => 0, 'status' => 'complete', 'gift_card_short' => 500);

	pg_assert_same('gift_card_short', pg_order_record_payment_plan($transfer), 'the shortfall first');
	pg_assert_same('payment', pg_order_record_payment_plan(array('gift_card_short' => 0) + $transfer), 'then the transfer');
	pg_assert_same('gift_card_short', pg_order_record_payment_plan(array('payment_method' => 'Credit/Debit Card', 'transaction_id' => 'ch_1', 'paid_at' => 1700000000) + $transfer), 'a card order');
	pg_assert_same('', pg_order_record_payment_plan(array('payment_method' => 'Credit/Debit Card', 'transaction_id' => 'ch_1', 'paid_at' => 1700000000, 'gift_card_short' => 0) + $transfer), 'nothing waits');
	pg_assert_same('', pg_order_record_payment_plan(array('status' => 'cancelled') + $transfer), 'cancelled');

	// Once the shortfall is recorded the pill names the transfer.
	$states = pg_order_view_states(array('gift_card_short' => 0, 'total' => 3000, 'refunded_amount' => 0) + $transfer, array(), '2026-12-15');
	pg_assert_same(lang('Awaiting bank transfer'), $states['payment'][0]);

	// The press records the shortfall and returns before pg_order_mark_paid().
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$start = strpos($source, 'function pg_order_record_payment(');
	$body = ($start === false) ? '' : substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	pg_assert_contains("if (\$plan === 'gift_card_short') {\n            return pg_order_gift_card_short_paid(\$order_id, \$user_id) > 0;\n        }", $body);
}

// The amount is written in the order's own currency, never the base symbol.
function test_gift_card_short_amount_in_the_order_currency()
{
	// The label takes the order row and writes the amount with pg_order_money()
	// (an order in another currency reads its symbol from the database).
	$order = array('gift_card_short' => 500, 'charged_currency' => '');
	pg_assert_contains(pg_order_money($order, 500), pg_order_gift_card_short_label($order));

	$ecommerce = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	pg_assert_contains("pg_order_money(\$order, (int) (\$order['gift_card_short'] ?? 0))", $ecommerce, 'the label');
	pg_assert_contains("pg_order_money(\$order, \$amount)", $ecommerce, 'the log line of the recorded payment');

	$print = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/print_order.php');
	pg_assert_contains("pg_order_money(\$row, (int) \$row['gift_card_short'])", $print, 'the printed order');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php');
	pg_assert_contains("pg_order_money(\$head_order, (int) \$head_order['gift_card_short'])", $screen, 'the confirm text');
}
