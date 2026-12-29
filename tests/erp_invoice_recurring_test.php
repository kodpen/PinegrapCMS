<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for repeating invoices (includes/erp/invoice_recurring.php): the day
 * of the month a recurrence keeps, the first date proposed and refused.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/expense_recurring.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_recurring.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// An invoice of the 31st repeats on the last day of every month, not on the
// day the first, shorter month cut it to.
function test_erp_invoice_recurring_day_keeps_the_month_end()
{
	pg_assert_same(31, erp_invoice_recurring_day('2026-01-31', '2026-02-28'), '31 January, first on 28 February');
	pg_assert_same(31, erp_invoice_recurring_day('2026-08-31', '2026-09-30'), '31 August, first on 30 September');
	pg_assert_same(30, erp_invoice_recurring_day('2026-01-30', '2026-02-28'), '30 January keeps the 30th');
	pg_assert_same(29, erp_invoice_recurring_day('2027-01-29', '2027-02-28'), '29 January in a short February');

	$day = erp_invoice_recurring_day('2026-01-31', '2026-02-28');
	$dates = array();
	$date = '2026-02-28';
	for ($i = 0; $i < 4; $i++) {
		$date = erp_expense_recurring_step($date, 1, $day);
		$dates[] = $date;
	}
	pg_assert_same(array('2026-03-31', '2026-04-30', '2026-05-31', '2026-06-30'), $dates, 'the run after the first');
}

// A first date the operator moved to another day keeps that day.
function test_erp_invoice_recurring_day_follows_a_chosen_day()
{
	pg_assert_same(15, erp_invoice_recurring_day('2026-01-31', '2026-03-15'), 'moved into the month');
	pg_assert_same(28, erp_invoice_recurring_day('2026-01-15', '2026-02-28'), 'moved to the month end from an earlier day');
	pg_assert_same(10, erp_invoice_recurring_day('2026-01-10', '2026-02-10'), 'the same day');
	pg_assert_same(31, erp_invoice_recurring_day('2026-01-31', '2026-03-31'), 'a month that has the day');
	pg_assert_same(31, erp_invoice_recurring_day('2026-03-31', '2026-06-30'), 'every three months from the 31st');
}

// A new recurrence never proposes a first date in the past: an old invoice
// starts tomorrow, a recent one a period after its date.
function test_erp_invoice_recurring_first_default_never_in_the_past()
{
	pg_assert_same('2026-11-04', erp_invoice_recurring_first_default('2026-10-01', '2026-11-03'), 'an invoice a month old starts tomorrow');
	pg_assert_same('2026-11-04', erp_invoice_recurring_first_default('2026-10-03', '2026-11-03'), 'one period after is today: tomorrow');
	pg_assert_same('2026-12-01', erp_invoice_recurring_first_default('2026-11-01', '2026-11-03'), 'a recent invoice keeps its period');
	pg_assert_same('2027-01-01', erp_invoice_recurring_first_default('2026-11-30', '2026-12-31'), 'tomorrow across the year end');
}

// The proposal is one period after the invoice, for every period the card
// offers: a quarterly delivery was proposed, and billed, after one month.
function test_erp_invoice_recurring_first_default_follows_the_period()
{
	pg_assert_same('2027-01-28', erp_invoice_recurring_first_default('2026-12-28', '2026-12-28', '', 1), 'every month');
	pg_assert_same('2027-03-28', erp_invoice_recurring_first_default('2026-12-28', '2026-12-28', '', 3), 'every three months');
	pg_assert_same('2027-06-28', erp_invoice_recurring_first_default('2026-12-28', '2026-12-28', '', 6), 'every six months');
	pg_assert_same('2027-12-28', erp_invoice_recurring_first_default('2026-12-28', '2026-12-28', '', 12), 'every year');
	pg_assert_same('2027-02-28', erp_invoice_recurring_first_default('2026-11-30', '2026-12-28', '', 3), 'a shorter month: its last day');
	pg_assert_same('2026-12-29', erp_invoice_recurring_first_default('2026-06-10', '2026-12-28', '', 3), 'the period has passed: tomorrow');
}

// The card carries the proposal of every period, and choosing a period moves
// the date to its own.
function test_erp_invoice_recurring_card_moves_the_date_with_the_period()
{
	$page = file_get_contents(dirname(__DIR__) . '/pinegrap/edit_erp_invoice.php');
	pg_assert_same(true, strpos($page, 'data-recur-first="') !== false, 'each period carries its first date');
	pg_assert_same(true, strpos($page, 'getAttribute("data-recur-first")') !== false, 'the script reads it');
}

// A first date before today is refused; today and later are accepted.
function test_erp_invoice_recurring_first_in_past()
{
	pg_assert_same(true, erp_invoice_recurring_first_in_past('2026-11-02', '2026-11-03'), 'yesterday');
	pg_assert_same(false, erp_invoice_recurring_first_in_past('2026-11-03', '2026-11-03'), 'today');
	pg_assert_same(false, erp_invoice_recurring_first_in_past('2026-11-04', '2026-11-03'), 'tomorrow');
}

// A cancelled invoice stops its repeat: it can no longer be started from one,
// and a running one went on copying it after it was cancelled.
function test_erp_invoice_recurring_source_cancelled_stops()
{
	pg_assert_true(erp_invoice_recurring_source_stops('cancelled'), 'cancelled');
	pg_assert_false(erp_invoice_recurring_source_stops('issued'), 'issued');
	pg_assert_false(erp_invoice_recurring_source_stops('paid'), 'paid');
	pg_assert_false(erp_invoice_recurring_source_stops('partially_paid'), 'part paid');
	// A source no longer there keeps its copy of the lines and goes on.
	pg_assert_false(erp_invoice_recurring_source_stops(null), 'gone');
}

// Started again after a stop, the proposal goes on from the date the stopped
// repeat was due next, on its day: one period after the invoice, or
// tomorrow, billed a period the stopped repeat had written already.
function test_erp_invoice_recurring_first_default_goes_on_after_a_stop()
{
	pg_assert_same('2027-01-17', erp_invoice_recurring_first_default('2026-06-17', '2026-12-17', '2027-01-17', 1, 17), 'December written: January next');
	pg_assert_same('2026-12-17', erp_invoice_recurring_first_default('2026-06-17', '2026-12-17', '2026-12-17', 1, 17), 'due today and not written: today');
	pg_assert_same('2027-01-17', erp_invoice_recurring_first_default('2026-06-17', '2026-12-20', '2026-10-17', 1, 17), 'months that passed while stopped are not billed');
	pg_assert_same('2027-02-28', erp_invoice_recurring_first_default('2026-01-31', '2027-02-01', '2026-12-31', 1, 31), 'the month end it kept');
	pg_assert_same('2027-02-02', erp_invoice_recurring_first_default('2026-01-31', '2027-02-01', '0000-00-00', 1, 31), 'no stopped date: as before');
}

// A first date before the date a stopped repeat of the same invoice was due
// next would bill again a period it wrote; on it or later is accepted.
function test_erp_invoice_recurring_first_before_resume()
{
	pg_assert_true(erp_invoice_recurring_first_before_resume('2026-12-18', '2027-01-17'), 'a day after December was written');
	pg_assert_false(erp_invoice_recurring_first_before_resume('2027-01-17', '2027-01-17'), 'the date it was due');
	pg_assert_false(erp_invoice_recurring_first_before_resume('2027-02-01', '2027-01-17'), 'later');
	pg_assert_false(erp_invoice_recurring_first_before_resume('2026-12-18', ''), 'never repeated');
	pg_assert_false(erp_invoice_recurring_first_before_resume('2026-12-18', '0000-00-00'), 'no date kept');
}

// The days to pay a repeat keeps: null while the invoice followed the
// account's term, which the repeats then follow too.
function test_erp_invoice_recurring_due_days()
{
	pg_assert_same(10, erp_invoice_recurring_due_days('2026-01-05', '2026-01-15', '2026-01-05'), 'typed by hand');
	pg_assert_same(31, erp_invoice_recurring_due_days('2026-03-01', '2026-04-01', '2026-03-31'), 'across a clock change');
	pg_assert_same(0, erp_invoice_recurring_due_days('2026-01-05', '2026-01-05', '2026-02-04'), 'due on the day, against the term');
	pg_assert_same(null, erp_invoice_recurring_due_days('2026-01-05', '2026-02-04', '2026-02-04'), 'the account\'s term');
	pg_assert_same(null, erp_invoice_recurring_due_days('2026-01-05', '0000-00-00', '2026-02-04'), 'no due date');
	pg_assert_same(null, erp_invoice_recurring_due_days('2026-01-05', '2026-01-01', '2026-02-04'), 'before the invoice');
}

// The last invoice of a repeat that still runs starts none of its own: both
// would bill every period. The start, the API's dry run and the screen ask
// the same function.
function test_erp_invoice_recurring_written_by_a_running_repeat()
{
	$source = pg_test_function_source('erp_invoice_recurring_written_refusal');

	pg_assert_contains("r.last_invoice_id = '", $source, 'the invoice the repeat wrote last');
	pg_assert_contains("r.status = 'active'", $source, 'a stopped repeat is renewed from its last invoice');

	$start = pg_test_function_source('erp_invoice_recurrence_create_locked');
	pg_assert_true((strpos($start, 'erp_invoice_recurring_written_refusal(') !== false) && (strpos($start, 'erp_invoice_recurring_written_refusal(') < strpos($start, 'INSERT INTO')), 'the start');

	$api = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/api_documents.php');
	$api = substr($api, (int) strpos($api, 'function erp_api_invoices_recurrence('));
	pg_assert_true((strpos($api, 'erp_invoice_recurring_written_refusal(') !== false) && (strpos($api, 'erp_invoice_recurring_written_refusal(') < strpos($api, 'api_dry_run_stop(')), 'before the dry run');

	pg_assert_contains('erp_invoice_recurring_written_refusal($invoice_id)', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_invoice.php'), 'the card');
}
