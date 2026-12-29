<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the refund groups of a bulk cancel on the Orders list
 * (includes/fn/ecommerce.php, pg_order_bulk_cancel_refunds()): the orders
 * whose payment was refunded, the ones whose payment must be returned by hand
 * (by bank transfer or in the provider's dashboard) and the gift card part,
 * decided as the per-row Cancel button decides them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function order_bulk_cancel_refunds_row($id, $number, $method, $total, $paid_at, $gift_card = 0)
{
	return array(
		'id'                 => $id,
		'order_number'       => $number,
		'payment_method'     => $method,
		'total'              => $total,
		'refunded_amount'    => 0,
		'paid_at'            => $paid_at,
		'gift_card_owed'     => $gift_card,
	);
}

function test_order_bulk_cancel_refunds_empty()
{
	pg_assert_same(
		array('refunded' => array(), 'transfer' => array(), 'counter' => array(), 'provider' => array(), 'gift_card' => array(), 'gift_card_amount' => 0),
		pg_order_bulk_cancel_refunds(array()),
		'no cancelled order gives empty groups');
}

function test_order_bulk_cancel_refunds_groups()
{
	$groups = pg_order_bulk_cancel_refunds(array(
		array('order' => order_bulk_cancel_refunds_row(456, '1185', 'Offline Payment', 4103568, 1790000000), 'refund_status' => 'manual_required', 'payment_by_hand' => true),
		array('order' => order_bulk_cancel_refunds_row(457, '1186', 'Credit/Debit Card', 5000, 1790000000), 'refund_status' => 'refunded'),
		array('order' => order_bulk_cancel_refunds_row(458, '1187', 'Credit/Debit Card', 7000, 1790000000), 'refund_status' => 'manual_required', 'payment_by_hand' => true),
		array('order' => order_bulk_cancel_refunds_row(459, '1188', 'Offline Payment', 9000, 0), 'refund_status' => ''),
		array('order' => order_bulk_cancel_refunds_row(460, '', 'Credit/Debit Card', 0, 1790000000, 2500), 'refund_status' => 'manual_required', 'payment_by_hand' => false),
		array('order' => order_bulk_cancel_refunds_row(461, '1190', 'Credit/Debit Card', 3000, 1790000000, 1500), 'refund_status' => 'none'),
		array('order' => order_bulk_cancel_refunds_row(462, '1191', 'PayPal Checkout', 3000, 0, 500), 'refund_status' => 'manual_required', 'payment_by_hand' => true),
	));

	pg_assert_same(array('1186'), $groups['refunded'], 'a refunded payment is told');
	pg_assert_same(array('1185'), $groups['transfer'], 'a paid bank transfer goes back by transfer; one never received owes nothing');
	pg_assert_same(array('1187', '1191'), $groups['provider'], 'a refused void goes to the provider dashboard, of a payment still pending beside a gift card too');
	pg_assert_same(array('460', '1190', '1191'), $groups['gift_card'], 'gift card parts are named by number, the row id without one');
	pg_assert_same(4500, $groups['gift_card_amount'], 'the gift card amounts add up in minor units');
}

// A deposit taken in cash at the counter was told to go back by bank transfer.
function test_order_bulk_cancel_refunds_deposit_paid_on_arrival()
{
	$deposit = array('booking_deposit' => 1) + order_bulk_cancel_refunds_row(470, '1200', 'Offline Payment', 4000, 1790000000);
	$groups = pg_order_bulk_cancel_refunds(array(array('order' => $deposit, 'refund_status' => 'manual_required', 'payment_by_hand' => true)));

	pg_assert_same(array(array('1200'), array()), array($groups['counter'], $groups['transfer']));
	pg_assert_same('', pg_order_refund_way($deposit));
	pg_assert_same('Offline Payment', pg_order_refund_way(array('booking_deposit' => 0) + $deposit), 'a bank transfer');
	pg_assert_same('Credit/Debit Card', pg_order_refund_way(array('payment_method' => 'Credit/Debit Card') + $deposit), 'a deposit paid by card');

	foreach (array('view_order.php' => 3, 'cancel_order.php' => 1, 'includes/workspace/change_order_money_left.php' => 1) as $file => $times) {
		pg_assert_same($times, substr_count((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), 'pg_order_refund_way('), $file);
	}
}
