<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the sales quotes that ran out while the scheduled task stood
 * still (includes/erp/alerts.php): which days a late run looks back on, the
 * bell row that calls them ended and their Workspace follow-up.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/quotes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/alerts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A job that ran without a gap, across midnight too, or that never finished
// looks back on nothing.
function test_erp_alert_quote_ended_window_without_a_gap()
{
	$now = mktime(0, 30, 0, 12, 10, 2026);

	pg_assert_same(array(), erp_alert_quote_ended_window(mktime(23, 30, 0, 12, 9, 2026), $now), 'an hour ago, yesterday');
	pg_assert_same(array(), erp_alert_quote_ended_window(mktime(0, 10, 0, 12, 10, 2026), $now), 'today');
	pg_assert_same(array(), erp_alert_quote_ended_window(0, $now), 'no finished run is known');
	pg_assert_same(array(), erp_alert_quote_ended_window($now + 200000, $now), 'a clock that was ahead');
}

// The days after the last finished run and before today; the day of that run
// was announced by it.
function test_erp_alert_quote_ended_window_of_a_gap()
{
	$now = mktime(12, 0, 0, 12, 10, 2026);

	pg_assert_same(array('2026-12-09', '2026-12-09'), erp_alert_quote_ended_window(mktime(12, 0, 0, 12, 8, 2026), $now), 'one day missed');
	pg_assert_same(array('2026-12-05', '2026-12-09'), erp_alert_quote_ended_window(mktime(12, 0, 0, 12, 4, 2026), $now), 'five days missed');
}

// A site switched off for months does not ring about every old quote.
function test_erp_alert_quote_ended_window_after_months()
{
	$now = mktime(12, 0, 0, 12, 30, 2026);

	pg_assert_same(array('2026-12-09', '2026-12-29'), erp_alert_quote_ended_window(mktime(12, 0, 0, 6, 1, 2026), $now), 'three weeks at most');
}

// The row says which of the two it is; the ordinary one is as it was.
function test_erp_alert_quote_notice_rows()
{
	$row = erp_alert_quote_notice(array(31, 32), '3');

	pg_assert_same('erp_quote_expiry', $row['action'], 'the kind the bell knows');
	pg_assert_same('2', $row['title'], 'the number of quotes');
	pg_assert_same(31, $row['form_id'], 'the first of them');
	pg_assert_same('3', $row['order_total'], 'the days ahead');

	$row = erp_alert_quote_notice(array(30), ERP_ALERT_QUOTE_ENDED);
	pg_assert_same('ended', $row['order_total'], 'ended quotes');
	pg_assert_same(array(), erp_alert_quote_notice(array(), '3'), 'no row for no quotes');
}

// The job's last finished run is read, not the stamp of any tick.
function test_erp_alert_quote_expiry_reads_the_finished_run()
{
	pg_assert_contains("'erp_stock_alert_job_done'", pg_test_function_source('erp_alert_quote_expiry'), 'the completion marker');
	pg_assert_same('erp_stock_alert_job_done', pg_cron_done_marker('erp_stock_alert_job', pg_cron_jobs()), 'the job has one');
}

// The follow-up says the quote has run out and is due today: one due on a
// day already past is refused.
function test_erp_alert_quote_ended_followup()
{
	$quote = array('id' => 31, 'full_number' => 'TS2026000031', 'account_id' => 9, 'valid_until' => '2026-10-29', 'created_by' => 7);
	$input = erp_alert_quote_ended_followup_input($quote, 40, '09:00', '2026-11-02');

	pg_assert_same('Sales quote TS2026000031 has run out', $input['title'], 'worded as ended');
	pg_assert_same('2026-11-02', $input['due_date'], 'due today');
	pg_assert_same(array(array('type' => 'erp_quote', 'id' => 31)), $input['refs'], 'tagged with the sales quote');

	$now = mktime(10, 0, 0, 11, 2, 2026);
	$check = ws_followup_task_data(7, $input, $now);
	pg_assert_true($check['ok'], 'taken by the follow-up code');
	pg_assert_false(ws_followup_task_data(7, erp_quote_followup_input($quote, 40, '09:00'), $now)['ok'], 'the ordinary one is not');

	pg_assert_same('Sales quote #31 has run out', erp_alert_quote_ended_followup_input(array('full_number' => '') + $quote, 0, '09:00', '2026-11-02')['title'], 'the id when there is no number');
	pg_assert_same(null, erp_alert_quote_ended_followup_input(array('created_by' => 0) + $quote, 0, '09:00', '2026-11-02'), 'nobody to open it as');
}

// The bell's sentence comes from what the row was written with, so an older
// "about to expire" row reads the same however late it is opened.
function test_erp_alert_quote_ended_bell_sentence()
{
	$row = array('timestamp' => time()) + erp_alert_quote_notice(array(31, 32), ERP_ALERT_QUOTE_ENDED);
	$display = pg_notification_display($row);

	pg_assert_same(lang('Quotes have expired'), $display['title'], 'the title');
	pg_assert_same(lang(array('string' => '{var:1} quote(s) have expired.', 'vars' => array(2))), $display['description'], 'no number of days');
	pg_assert_same('erp_quotes.php?state=expired', $display['url'], 'the expired quotes');

	$display = pg_notification_display(array('timestamp' => time() - (90 * 86400)) + erp_alert_quote_notice(array(31, 32), '3'));
	pg_assert_same(lang('Quotes about to expire'), $display['title'], 'an old row keeps its title');
	pg_assert_same(lang(array('string' => '{var:1} quote(s) expire within {var:2} days.', 'vars' => array(2, 3))), $display['description'], 'and its sentence');
	pg_assert_same('erp_quotes.php?state=open', $display['url'], 'and its link');
}
