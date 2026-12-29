<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the overdue reminder's customer mail (includes/erp/notify.php)
 * that need no database: a run stopped after the customers were mailed but
 * before the documents were stamped must not mail them again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/notify.php');

// Never mailed: the first notice is owed.
function test_erp_overdue_customer_mail_owed_first_notice()
{
	pg_assert_true(erp_overdue_customer_mail_owed(array('notified_at' => 0, 'customer_notified_at' => 0)));
	pg_assert_true(erp_overdue_customer_mail_owed(array()));
}

// Mailed by a run that stopped before stamping the announcement.
function test_erp_overdue_customer_mail_not_owed_after_stopped_first_run()
{
	pg_assert_false(erp_overdue_customer_mail_owed(array('notified_at' => 0, 'customer_notified_at' => 1764800000)));
}

// The first notice wrote both stamps with one time: the second is owed.
function test_erp_overdue_customer_mail_owed_second_notice()
{
	pg_assert_true(erp_overdue_customer_mail_owed(array('notified_at' => 1764800000, 'customer_notified_at' => 1764800000)));
	// Mailed at an earlier, stopped run, announced later.
	pg_assert_true(erp_overdue_customer_mail_owed(array('notified_at' => 1764803600, 'customer_notified_at' => 1764800000)));
	// Announced while the customer mail was off.
	pg_assert_true(erp_overdue_customer_mail_owed(array('notified_at' => 1764800000, 'customer_notified_at' => 0)));
}

// The second notice mailed by a run that stopped before its stamp.
function test_erp_overdue_customer_mail_not_owed_after_stopped_second_run()
{
	pg_assert_false(erp_overdue_customer_mail_owed(array('notified_at' => 1764800000, 'customer_notified_at' => 1767392000)));
}

// The dashboard's attempt takes the job's lock and gives it back.
function test_erp_overdue_check_takes_the_job_lock()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/notify.php');

	pg_assert_contains("if (!pg_cron_claim('erp_overdue_job')) {", $src, 'the dashboard run claims the job lock');
	pg_assert_contains("pg_cron_release('erp_overdue_job');", $src, 'and releases it');
}

// The invoice screen's reminder card: an invoice returned in full stays
// issued but owes nothing, so it is off rather than "in the next digest".
function test_erp_overdue_invoice_state_skips_nothing_owed()
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/notify.php');

	pg_assert_contains("if (!erp_overdue_is_claim(\$invoice, erp_overdue_open_today((int) (\$invoice['id'] ?? 0), date('Y-m-d', \$now)))) {", $src);
}

// An order whose money came in (a card, or a transfer marked Payment
// Received) is not asked for it again, though its invoice stays open until
// staff record the receipt in the ERP.
function test_erp_overdue_customer_not_asked_for_a_paid_order()
{
	$rows = array(
		array('id' => 1, 'order_id' => 10),
		array('id' => 2, 'order_id' => 11),
		array('id' => 3, 'order_id' => 0),
		array('id' => 4, 'order_id' => 12),
		array('id' => 5, 'order_id' => 13),
	);
	$orders = array(
		array('id' => '10', 'paid_at' => '1764800000', 'gift_card_short' => '0'),
		array('id' => '11', 'paid_at' => '0', 'gift_card_short' => '0'),
		// A part a gift card left unpaid is still owed.
		array('id' => '12', 'paid_at' => '1764800000', 'gift_card_short' => '500'),
		// Before the column exists.
		array('id' => '13', 'paid_at' => '1764800000'),
	);

	pg_assert_same(array(2, 3, 4), array_column(erp_overdue_unpaid_documents($rows, $orders), 'id'));
	pg_assert_same($rows, erp_overdue_unpaid_documents($rows, array()));
	pg_assert_same(array(), erp_overdue_unpaid_documents(array(), $orders));
}

// The mail and the text message both leave them out: the rows are filtered
// before either is written.
function test_erp_overdue_customer_paid_orders_left_out_first()
{
	$src = pg_test_function_source('erp_overdue_notify_customers');
	$filter = strpos($src, 'erp_overdue_asked_of_customer(');

	pg_assert_true($filter !== false);
	pg_assert_true($filter < strpos($src, 'erp_overdue_sms_queue('));
}
