<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how an unpaid cash-on-delivery order reads: its status label on
 * the order screen and the printed order (pg_order_offline_unpaid_label())
 * and its place outside the unpaid bank transfer sweep
 * (pg_offline_payment_cancel_sql()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// An unpaid cash-on-delivery order waits for the courier, not for a transfer;
// any other unpaid Offline Payment order still waits for the transfer.
function test_cod_unpaid_label()
{
	$order = array('payment_method' => 'Offline Payment', 'erp_on_account' => 0, 'paid_at' => 0);

	pg_assert_same(lang('Payment on delivery'), pg_order_offline_unpaid_label($order, true), 'cash on delivery');
	pg_assert_same(lang('Awaiting bank transfer'), pg_order_offline_unpaid_label($order, false), 'event off: a bank transfer');
	pg_assert_same(lang('Awaiting bank transfer'), pg_order_offline_unpaid_label(array('erp_on_account' => 1) + $order, true), 'on account is no cash on delivery');
	pg_assert_same(lang('Awaiting bank transfer'), pg_order_offline_unpaid_label(array('payment_method' => 'PayPal Checkout') + $order, true), 'another method');
}

// The sweep leaves a cash-on-delivery order out in the query itself, so the
// batch of fifty is never filled with orders it would skip.
function test_cod_left_out_of_cancel_sql()
{
	$sql = pg_offline_payment_cancel_sql(1700000000, true, 50, true);

	pg_assert_contains('AND NOT ' . pg_order_is_cod_sql(true, true), $sql);
	pg_assert_contains('LIMIT 50', $sql);
	pg_assert_true(strpos($sql, 'NOT ' . pg_order_is_cod_sql(true, true)) < strpos($sql, 'ORDER BY'), 'in the WHERE');

	pg_assert_contains('AND NOT ' . pg_order_is_cod_sql(true, false), pg_offline_payment_cancel_sql(1700000000, false, 50, true), 'without the account column');
	pg_assert_false(strpos(pg_offline_payment_cancel_sql(1700000000, true, 50, false), 'AND NOT (') !== false, 'event off: no condition');
	pg_assert_false(strpos(pg_offline_payment_cancel_sql(1700000000, true, 50), 'AND NOT (') !== false, 'default: no condition');
}
