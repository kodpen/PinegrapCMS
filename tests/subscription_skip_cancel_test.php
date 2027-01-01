<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a subscription cancelled while a skip stands: it runs until the
 * day left out, the end of the period already paid
 * (pg_subscription_paid_until(), includes/fn/subscription_skip.php). The job,
 * the question before the cancel, "Runs until" on both screens, the API, the
 * webhook and the mail say the same day.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Paid on 31 January 2097; 28 February is left out, 31 March is charged.
function subscription_skip_cancel_test_row(array $over = array())
{
	return array_merge(array(
		'id' => '7', 'product_id' => '44', 'driver' => 'stripe', 'status' => 'active', 'period' => 'monthly', 'amount' => '1000', 'currency' => 'TRY',
		'next_charge_at' => (string) mktime(10, 0, 0, 3, 31, 2097), 'retry_count' => '0',
		'created_at' => (string) mktime(10, 0, 0, 1, 31, 2097), 'recurring_start_date' => '', 'skip_ship_to_id' => '31',
		'skip_last_kind' => 'skipped', 'skip_last_detail' => '2097-02-28 customer', 'skip_charge_sent' => '0',
	), $over);
}

function test_subscription_skip_cancel_is_paid_until_the_day_left_out()
{
	$left_out = (int) mktime(10, 0, 0, 2, 28, 2097);
	$moved = (int) mktime(10, 0, 0, 3, 31, 2097);

	pg_assert_same($left_out, pg_subscription_paid_until(subscription_skip_cancel_test_row()), 'a standing skip');
	pg_assert_same($moved, pg_subscription_paid_until(subscription_skip_cancel_test_row(array('skip_last_kind' => 'renewed', 'skip_last_detail' => ''))), 'charged since');
	pg_assert_same($left_out, pg_subscription_paid_until(subscription_skip_cancel_test_row(array('skip_last_kind' => 'skip_taken_back', 'next_charge_at' => (string) $left_out))), 'taken back');
	pg_assert_same($moved, pg_subscription_paid_until(subscription_skip_cancel_test_row(array('skip_last_kind' => '', 'skip_last_detail' => ''))), 'never skipped');
	pg_assert_same(0, pg_subscription_paid_until(subscription_skip_cancel_test_row(array('next_charge_at' => '0'))), 'held for an outcome');
}

function test_subscription_skip_cancel_ends_with_the_paid_period()
{
	$left_out = (int) mktime(10, 0, 0, 2, 28, 2097);
	$cancelled = subscription_skip_cancel_test_row(array('status' => 'cancelled'));

	pg_assert_false(pg_subscription_cancelled_is_over($cancelled, $left_out - 1), 'the paid period runs');
	pg_assert_true(pg_subscription_cancelled_is_over($cancelled, $left_out), 'the day left out has come');
	pg_assert_false(pg_subscription_cancelled_is_over(array('skip_last_kind' => 'renewed') + $cancelled, $left_out), 'charged since the skip');

	// What is asked before the cancel.
	$row = subscription_skip_cancel_test_row();
	pg_assert_false(pg_subscription_cancel_ends_now($row, $left_out - 86400), 'it runs until the day left out');
	pg_assert_true(pg_subscription_cancel_ends_now($row, $left_out + 86400), 'nothing paid is left');
}

function test_subscription_skip_cancel_every_reader_names_the_day_left_out()
{
	$now = (int) mktime(9, 0, 0, 2, 10, 2097);
	$left_out = (int) mktime(10, 0, 0, 2, 28, 2097);
	$moved = (int) mktime(10, 0, 0, 3, 31, 2097);
	$cancelled = subscription_skip_cancel_test_row(array('status' => 'cancelled'));

	pg_assert_same($left_out, pg_subscription_operator_next_charge($cancelled, $now), 'Runs until');
	pg_assert_same(0, pg_subscription_operator_next_charge($cancelled, $left_out + 86400), 'no paid period left');
	pg_assert_same($moved, pg_subscription_operator_next_charge(subscription_skip_cancel_test_row(), $now), 'a running row names its next charge');
	pg_assert_same($moved, pg_subscription_operator_next_charge(subscription_skip_cancel_test_row(array('status' => 'paused')), $now), 'so does a paused one');
	pg_assert_same(gmdate('Y-m-d\TH:i:s\Z', $left_out), pg_subscription_webhook_data($cancelled, 0, 'status_cancelled', 'active', 0, $now)['next_charge_at'], 'the webhook');

	$fields = array_column(pg_subscription_mail_fields($cancelled, array()), 'data', 'name');
	pg_assert_same('2097-02-28', $fields['subscription_next_date'], 'the mail');
}

// A row read without the skip's facts would name the moved date.
function test_subscription_skip_cancel_every_query_reads_the_skip()
{
	foreach (array(
		'pg_subscription_mail_send'          => 'pg_subscription_with_skip_facts_sql($id)',
		'pg_subscription_row_for_event'      => 'pg_subscription_skip_facts_sql()',
		'pg_subscription_cancelled_ends_run' => 'pg_subscription_skip_facts_sql()',
		'pg_subscription_customer_rows'      => 'pg_subscription_skip_facts_sql()',
		'pg_subscription_operator_select_sql' => 'pg_subscription_skip_facts_sql()',
	) as $function => $facts) {
		$reflection = new ReflectionFunction($function);
		$source = implode('', array_slice(file($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
		pg_assert_contains($facts, $source, $function);
	}
}
