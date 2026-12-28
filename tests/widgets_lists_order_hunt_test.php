<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order view's steps and line links
 * (includes/fn/widgets_lists_order.php): the "Payment Received" step of a
 * payment that never settled, and a line's link to its product.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _widgets_lists_order_hunt_order($extra = array())
{
	return $extra + array(
		'payment_method' => 'Credit/Debit Card', 'transaction_id' => 'ch_123', 'paid_at' => 0,
		'gift_card_short' => 0, 'status' => 'complete', 'order_date' => 1700000000,
	);
}

function test_widgets_lists_order_paid_step()
{
	$pend = 'PayPal Checkout';

	pg_assert_same(1700000500, pg_sw_order_paid_step_ts(_widgets_lists_order_hunt_order(array('paid_at' => 1700000500)), true), 'paid_at wins');
	pg_assert_same(1700000000, pg_sw_order_paid_step_ts(_widgets_lists_order_hunt_order(), true), 'a settled card payment at the order date');
	pg_assert_same(0, pg_sw_order_paid_step_ts(_widgets_lists_order_hunt_order(array('transaction_id' => '')), true), 'no reference, no step');
	pg_assert_same(0, pg_sw_order_paid_step_ts(_widgets_lists_order_hunt_order(array('order_date' => 0)), true), 'no date, no step');

	// A payment that may pend, still unpaid: no step while complete, and
	// none once the order is cancelled (its debit failed).
	pg_assert_same(0, pg_sw_order_paid_step_ts(_widgets_lists_order_hunt_order(array('payment_method' => $pend)), true), 'pending, complete');
	pg_assert_same(0, pg_sw_order_paid_step_ts(_widgets_lists_order_hunt_order(array('payment_method' => $pend, 'status' => 'cancelled')), true), 'pending, cancelled');
	pg_assert_same(0, pg_sw_order_paid_step_ts(_widgets_lists_order_hunt_order(array('gift_card_short' => 500, 'status' => 'cancelled')), true), 'gift cards short, cancelled');
	pg_assert_same(1700000900, pg_sw_order_paid_step_ts(_widgets_lists_order_hunt_order(array('payment_method' => $pend, 'status' => 'cancelled', 'paid_at' => 1700000900)), true), 'settled, then cancelled');

	// An exchange is paid once its difference is; its paid_at is the day it
	// was made. A card that paid beside gift cards that fell short did pay.
	$exchange = array('payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => 1700000900, 'follows_kind' => 'exchange');
	pg_assert_same(0, pg_sw_order_paid_step_ts(_widgets_lists_order_hunt_order(array('gift_card_short' => 100) + $exchange), true), 'an exchange with its difference open');
	pg_assert_same(0, pg_sw_order_paid_step_ts(_widgets_lists_order_hunt_order(array('gift_card_short' => 100, 'status' => 'cancelled') + $exchange), true), 'cancelled before it was paid');
	pg_assert_same(1700000900, pg_sw_order_paid_step_ts(_widgets_lists_order_hunt_order($exchange), true), 'the same price, a cheaper one, or paid since');
	pg_assert_same(1700000900, pg_sw_order_paid_step_ts(_widgets_lists_order_hunt_order(array('gift_card_short' => 100, 'paid_at' => 1700000900)), true), 'gift cards short beside a card payment');

	// Before the paid_at column the reference stands in, as before.
	pg_assert_same(1700000000, pg_sw_order_paid_step_ts(_widgets_lists_order_hunt_order(array('payment_method' => $pend, 'status' => 'cancelled')), false), 'no column');
}

function test_widgets_lists_order_item_url()
{
	pg_assert_same('/shop/linen-shirt', pg_sw_order_item_url('linen-shirt', true, 'shop', '/'), 'under the detail page');
	pg_assert_same('/sub/%C3%BCr%C3%BCn/k%C4%B1rm%C4%B1z%C4%B1', pg_sw_order_item_url('kırmızı', true, 'ürün', '/sub/'), 'encoded');
	pg_assert_same('', pg_sw_order_item_url('linen-shirt', true, '', '/'), 'no detail page: a bare address does not resolve');
	pg_assert_same('', pg_sw_order_item_url('linen-shirt', false, 'shop', '/'), 'switched-off product');
	pg_assert_same('', pg_sw_order_item_url(null, false, 'shop', '/'), 'removed product');
	pg_assert_same('', pg_sw_order_item_url('', true, 'shop', '/'), 'no address');
}
