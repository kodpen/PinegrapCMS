<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the query of the unpaid bank transfer sweep (job.php,
 * pg_offline_payment_cancel_sql()): the orders it reads are the ones it may
 * cancel, so a shipped order never fills its batch.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A shipped order is left out by the query itself: skipped only after the
// batch was read, fifty of them in front kept every later order from ever
// being cancelled.
function test_offline_payment_cancel_sql_leaves_shipped_orders_out()
{
	$sql = pg_offline_payment_cancel_sql(1700000000, true, 50);

	pg_assert_contains("NOT EXISTS (SELECT 1 FROM shipping_tracking_numbers WHERE (shipping_tracking_numbers.order_id = orders.id) AND (TRIM(shipping_tracking_numbers.number) != ''))", $sql);
	pg_assert_contains('LIMIT 50', $sql);
}

// The rest of the rule stays: an unpaid, complete Offline Payment order
// older than the threshold, not invoiced and, with the column, not on the
// customer's account; the oldest first.
function test_offline_payment_cancel_sql_keeps_the_rule()
{
	$sql = pg_offline_payment_cancel_sql(1700000000, true, 50);

	pg_assert_contains("(orders.payment_method = 'Offline Payment')", $sql);
	pg_assert_contains('(orders.paid_at = 0)', $sql);
	pg_assert_contains("(orders.status = 'complete')", $sql);
	pg_assert_contains("(orders.order_date < '1700000000')", $sql);
	pg_assert_contains('(COALESCE(orders.erp_invoice_id, 0) = 0)', $sql);
	pg_assert_contains('(orders.erp_on_account = 0)', $sql);
	pg_assert_contains('ORDER BY orders.order_date ASC, orders.id ASC', $sql);

	pg_assert_false(strpos(pg_offline_payment_cancel_sql(1700000000, false, 50), 'erp_on_account') !== false, 'without the column the query does not name it');
	pg_assert_contains('LIMIT 1', pg_offline_payment_cancel_sql(1700000000, true, 0), 'a batch reads at least one order');
}
