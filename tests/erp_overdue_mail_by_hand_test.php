<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the overdue reminders beside a mail a person sent by hand
 * (includes/erp/notify.php): which notice such a mail stands for, and that an
 * account gets one reminder mail a day whichever sent it.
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

// A document due on 1 March with a threshold of 10 days: its first notice
// falls due on 11 March, its second 30 days later, on 10 April.
function _erp_overdue_by_hand_row($notified, $mailed, $more = array())
{
	$at = function ($day) {
		return ($day === '') ? 0 : strtotime($day);
	};

	return $more + array('id' => 1, 'account_id' => 5, 'effective_due' => '2026-03-01', 'threshold' => 10, 'notified_at' => $at($notified), 'customer_notified_at' => $at($mailed),
		'account_email' => 'a@example.test', 'customer_wanted' => true);
}

function test_erp_overdue_by_hand_before_the_threshold_leaves_the_first_notice()
{
	pg_assert_true(erp_overdue_customer_mail_owed(_erp_overdue_by_hand_row('', '2026-03-05 15:00')));
	pg_assert_true(erp_overdue_customer_mail_owed(_erp_overdue_by_hand_row('', '2026-03-10 23:59')), 'the day before');
}

function test_erp_overdue_by_hand_between_the_notices_leaves_the_second()
{
	pg_assert_same(30, erp_overdue_second_notice_days());
	pg_assert_true(erp_overdue_customer_mail_owed(_erp_overdue_by_hand_row('2026-03-11 09:00', '2026-03-20 15:00')));
	pg_assert_true(erp_overdue_customer_mail_owed(_erp_overdue_by_hand_row('2026-03-11 09:00', '2026-04-09 15:00')), 'the day before');
}

function test_erp_overdue_by_hand_once_a_notice_is_due_stands_for_it()
{
	pg_assert_false(erp_overdue_customer_mail_owed(_erp_overdue_by_hand_row('', '2026-03-11 00:01')), 'the first, on its day before the run');
	pg_assert_false(erp_overdue_customer_mail_owed(_erp_overdue_by_hand_row('', '2026-03-15 10:00')), 'the first, the run late');
	pg_assert_false(erp_overdue_customer_mail_owed(_erp_overdue_by_hand_row('2026-03-11 09:00', '2026-04-10 08:00')), 'the second');
	// It stood for the first alone.
	pg_assert_true(erp_overdue_customer_mail_owed(_erp_overdue_by_hand_row('2026-03-16 09:00', '2026-03-15 10:00')), 'the second is still to come');
}

// The run leaves the owed notices of an account mailed today for a later day.
function test_erp_overdue_one_mail_a_day()
{
	$now = strtotime('2026-04-20 09:00');
	$today = strtotime('2026-04-20 08:00');
	$rows = array(
		_erp_overdue_by_hand_row('', '', array('id' => 1)),
		_erp_overdue_by_hand_row('', '2026-04-20 08:00', array('id' => 2)),
		_erp_overdue_by_hand_row('', '', array('id' => 3, 'account_id' => 6)),
		_erp_overdue_by_hand_row('', '', array('id' => 4, 'account_id' => 7, 'customer_wanted' => false)),
		_erp_overdue_by_hand_row('', '', array('id' => 5, 'account_id' => 8)),
	);
	$mailed = array(5 => $today, 6 => $today - 86400, 7 => $today);

	pg_assert_same(array(2, 3, 4, 5), array_column(erp_overdue_without_mailed_today($rows, $mailed, $now), 'id'), 'only what a second mail would name waits');
	pg_assert_same(array(1, 2, 3, 4, 5), array_column(erp_overdue_without_mailed_today($rows, $mailed, $now + 86400), 'id'), 'and is there the day after');
	pg_assert_same(array(), erp_overdue_without_mailed_today(array(), $mailed, $now));

	$src = pg_test_function_source('erp_overdue_send');
	$left = strpos($src, 'erp_overdue_without_mailed_today(');
	pg_assert_true($left !== false);
	pg_assert_true($left < strpos($src, 'erp_overdue_notify_customers('), 'left out before anything of it is told or stamped');
}
