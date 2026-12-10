<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the payment date an order's invoice states
 * (erp_order_payment_date(), includes/erp/order_bridge.php): the day the
 * payment was recorded, else the order day of a gateway payment confirmed at
 * checkout, and none for a payment its service left pending.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');

function test_erp_order_payment_date_of_a_recorded_payment()
{
	$placed = mktime(12, 0, 0, 11, 2, 2026);
	$paid = mktime(12, 0, 0, 11, 5, 2026);

	pg_assert_same('2026-11-05', erp_order_payment_date(array('paid_at' => $paid, 'order_date' => $placed, 'payment_method' => 'Credit/Debit Card', 'transaction_id' => 'pi_3PqXyZ')));
	pg_assert_same('2026-11-02', erp_order_payment_date(array('paid_at' => 0, 'order_date' => $placed, 'payment_method' => 'Credit/Debit Card', 'transaction_id' => 'ch_1')), 'an older gateway order');
	pg_assert_same('0000-00-00', erp_order_payment_date(array('paid_at' => 0, 'order_date' => $placed, 'payment_method' => 'Offline Payment', 'transaction_id' => '')), 'a bank transfer not yet received');
}

// A Stripe payment still processing and a pending PayPal capture carry a
// transaction id but no payment yet: the invoice states no payment date,
// which settlement fills in once the payment is recorded.
function test_erp_order_payment_date_of_a_pending_payment()
{
	$placed = mktime(12, 0, 0, 11, 2, 2026);

	pg_assert_same('0000-00-00', erp_order_payment_date(array('paid_at' => 0, 'order_date' => $placed, 'payment_method' => 'Credit/Debit Card', 'transaction_id' => 'pi_3PqXyZ')), 'Stripe processing');
	pg_assert_same('0000-00-00', erp_order_payment_date(array('paid_at' => 0, 'order_date' => $placed, 'payment_method' => 'PayPal Checkout', 'transaction_id' => '3C679366HH908993F')), 'PayPal pending');
}
