<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the sales quote expiry follow-up (includes/erp/quotes.php,
 * includes/erp/alerts.php) that need no database: the days the bell and the
 * dashboard count look at, the Workspace follow-up a sales quote about to
 * run out becomes, and the switch that keeps it off unless the site asks.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// An open sales quote as the hourly job reads it.
function erp_quote_expiry_followup_test_quote($extra = array())
{
	return array_merge(array(
		'id'          => 31,
		'full_number' => 'TS2026000031',
		'account_id'  => 9,
		'valid_until' => '2026-10-29',
		'created_by'  => 7,
	), $extra);
}

// Today and the days ahead, today included; never backwards.
function test_erp_quote_expiry_window()
{
	pg_assert_same(array('2026-10-26', '2026-10-29'), erp_quote_expiry_window('2026-10-26', 3), 'three days ahead');
	pg_assert_same(array('2026-10-30', '2026-11-06'), erp_quote_expiry_window('2026-10-30', 7), 'across a month end');
	pg_assert_same(array('2026-10-26', '2026-10-26'), erp_quote_expiry_window('2026-10-26', -2), 'today alone for no days');
}

// The bell and the dashboard count read the same window.
function test_erp_quote_expiry_window_is_shared()
{
	pg_assert_contains('erp_quote_expiry_window(', pg_test_function_source('erp_quote_expiring_count'), 'the dashboard count');
	pg_assert_contains('erp_quote_expiry_window(', pg_test_function_source('erp_alert_quote_expiry'), 'the bell');
}

// Tagged with the sales quote, for the person who made it, due on its last
// day through the end of it and reminded at the day's reminder time.
function test_erp_quote_followup_input_shape()
{
	$input = erp_quote_followup_input(erp_quote_expiry_followup_test_quote(), 40, '09:00');

	pg_assert_same('Sales quote TS2026000031 runs out', $input['title'], 'named by its number, never its account');
	pg_assert_same(array(array('type' => 'erp_quote', 'id' => 31)), $input['refs'], 'tagged with the sales quote');
	pg_assert_same(40, $input['channel_id'], 'on the customer channel');
	pg_assert_same(array(7), $input['assignees'], 'for the person who made it');
	pg_assert_same('2026-10-29', $input['due_date'], 'due on its last day');
	pg_assert_same('23:59', $input['due_time'], 'valid through the end of the day');
	pg_assert_same(899, $input['remind_minutes'], 'reminded at 09:00 that day');
}

// No channel: the follow-up is the maker's own.
function test_erp_quote_followup_input_without_channel()
{
	$input = erp_quote_followup_input(erp_quote_expiry_followup_test_quote(), 0, '08:30');

	pg_assert_same(0, $input['channel_id'], 'no channel');
	pg_assert_same(array(7), $input['assignees'], 'still for the maker');
	pg_assert_same(929, $input['remind_minutes'], 'reminded at the day\'s time');
}

// A quote nobody made, or with no date, or with no number is not brought back
// on its own; a missing number falls back to the id.
function test_erp_quote_followup_input_refusals()
{
	pg_assert_same(null, erp_quote_followup_input(erp_quote_expiry_followup_test_quote(array('created_by' => 0)), 40, '09:00'), 'nobody to open it as');
	pg_assert_same(null, erp_quote_followup_input(erp_quote_expiry_followup_test_quote(array('valid_until' => '0000-00-00')), 40, '09:00'), 'never runs out');
	pg_assert_same(null, erp_quote_followup_input(erp_quote_expiry_followup_test_quote(array('id' => 0)), 40, '09:00'), 'no quote');

	$input = erp_quote_followup_input(erp_quote_expiry_followup_test_quote(array('full_number' => '')), 40, '09:00');
	pg_assert_same('Sales quote #31 runs out', $input['title'], 'the id when there is no number');
}

// What the follow-up input becomes is a task the follow-up code takes, and
// one whose last day is today is still reminded (at once, after 09:00).
function test_erp_quote_followup_input_passes_the_followup_check()
{
	$now = mktime(10, 0, 0, 10, 29, 2026);
	$check = ws_followup_task_data(7, erp_quote_followup_input(erp_quote_expiry_followup_test_quote(), 40, WS_TASK_REMIND_DAY_TIME), $now);

	pg_assert_true($check['ok'], 'taken on its last day');
	pg_assert_same(array('<#erp_quote:31>'), $check['data']['refs'], 'the sales quote tag');
	pg_assert_same(array(7), $check['data']['assignees'], 'for the maker');
}

// Off unless the site switches it on: the Settings checkbox
// (config.erp_quote_expiry_followup) or the config.php constant.
function test_erp_quote_expiry_followup_is_off_by_default()
{
	pg_assert_false(ERP_QUOTE_EXPIRY_FOLLOWUP, 'the constant is off by default');
	pg_assert_contains('erp_quote_expiry_followup_on()', pg_test_function_source('erp_alert_quote_announce'), 'the bell asks the switch');
	pg_assert_contains('erp_quote_expiry_followups(', pg_test_function_source('erp_alert_quote_announce'), 'the bell opens them');
}

// Either the column or the constant switches it on; both off keeps it off.
function test_erp_quote_expiry_followup_switch()
{
	pg_assert_false(erp_quote_expiry_followup_switch(0, false), 'both off');
	pg_assert_false(erp_quote_expiry_followup_switch(null, false), 'no column yet, constant off');
	pg_assert_true(erp_quote_expiry_followup_switch(1, false), 'the Settings checkbox');
	pg_assert_true(erp_quote_expiry_followup_switch('1', false), 'the column as the database returns it');
	pg_assert_true(erp_quote_expiry_followup_switch(0, true), 'the config.php constant');
	pg_assert_true(erp_quote_expiry_followup_switch(null, true), 'the constant before the update ran');
	pg_assert_true(erp_quote_expiry_followup_switch(1, true), 'both on');
}

// The hourly job prints the same switch the bell uses.
function test_erp_quote_expiry_followup_job_reads_the_switch()
{
	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_stock_alert_job.php');

	pg_assert_contains('erp_quote_expiry_followup_on()', $job, 'the job summary');
	pg_assert_false(strpos($job, '&& ERP_QUOTE_EXPIRY_FOLLOWUP') !== false, 'no second reading of the constant');
}

// The Settings card draws, saves and reads the checkbox.
function test_erp_quote_expiry_followup_settings_checkbox()
{
	$dir = PG_FUNCTIONS_DIR . '/includes/settings/';

	pg_assert_contains("pg_accounting_settings_switch('erp_quote_expiry_followup'", (string) file_get_contents($dir . 'accounting.php'), 'drawn');
	pg_assert_contains("waf_table_has_column('config', 'erp_quote_expiry_followup')", (string) file_get_contents($dir . 'accounting.save.php'), 'saved once the column is there');
	pg_assert_contains("erp_quote_expiry_followup", (string) file_get_contents($dir . 'prep.php'), 'read');
}

// One open follow-up per sales quote: the job runs every hour and a date
// moved forward announces the quote again.
function test_erp_quote_expiry_followups_open_once()
{
	$source = pg_test_function_source('erp_quote_expiry_followups');

	pg_assert_true((bool) preg_match('/ws_followup_task_open\([^;]*,\s*true\)/', $source), 'opened with $once');
	pg_assert_contains('pg_load_user_row(', $source, 'as the person who made it');
	pg_assert_contains("['member']", $source, 'members only');
	pg_assert_false(strpos($source, 'erp_account_for_contact') !== false, 'never opens an account');
}

// A follow-up holds while its quote is open and announced for its present
// date; a decision, an invoice, a moved date or a new opening ends it.
function test_erp_quote_followup_over()
{
	pg_assert_false(erp_quote_followup_over(array('status' => 'open', 'expiry_notified_at' => '1798042643')), 'announced and still open');
	pg_assert_true(erp_quote_followup_over(array('status' => 'open', 'expiry_notified_at' => '0')), 'its date was moved, or it was opened again');

	foreach (array('accepted', 'rejected', 'cancelled', 'invoiced') as $status) {
		pg_assert_true(erp_quote_followup_over(array('status' => $status, 'expiry_notified_at' => '1798042643')), $status);
	}
}

// Only the task the job opened, under its own title, is closed by the job.
function test_erp_quote_followup_own()
{
	$quote = erp_quote_expiry_followup_test_quote();

	pg_assert_true(erp_quote_followup_own(array('title' => 'Sales quote TS2026000031 runs out', 'created_by' => 7), $quote), 'about to run out');
	pg_assert_true(erp_quote_followup_own(array('title' => 'Sales quote TS2026000031 has run out', 'created_by' => 7), $quote), 'has run out');
	pg_assert_false(erp_quote_followup_own(array('title' => 'Call about the quote', 'created_by' => 7), $quote), 'a task somebody wrote');
	pg_assert_false(erp_quote_followup_own(array('title' => 'Sales quote TS2026000031 runs out', 'created_by' => 8), $quote), 'opened by somebody else');
}

// Settled before the notices, so the new date gets a follow-up of its own.
function test_erp_quote_followups_settled_before_the_notices()
{
	$source = pg_test_function_source('erp_alert_quote_expiry');

	pg_assert_true(strpos($source, 'erp_quote_followups_settle()') !== false, 'the job settles them');
	pg_assert_true(strpos($source, 'erp_quote_followups_settle()') < strpos($source, 'erp_alert_quote_announce('), 'before it announces');
}
