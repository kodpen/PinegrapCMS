<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a year of a marina's contracts: what the late fee invoice and the
 * draft made from hours say is in the customer's language, and a return names
 * the repeat that goes on billing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');

// The late fee invoice is written to the customer: its line, its notes and
// their dates are in the account's document language, not the panel's.
function test_marina_year_hunt_late_fee_texts_in_the_customers_language()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/document.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/late_fee.php');

	$fee = array('from' => '2026-01-01', 'to' => '2026-12-25', 'rate' => 2.0, 'held_off' => 0, 'own_debt_off' => 0, 'lines' => array(
		array('full_number' => 'PGF1', 'due_date' => '2026-04-15', 'average' => 98107, 'days' => 71, 'fee' => 4600),
	));
	$panel = pg_tr_hold_language('en', function () use ($fee) {
		return erp_late_fee_invoice_texts($fee, 'tr');
	});

	pg_assert_contains('01.01.2026', $panel['line'], 'the period in the Turkish form');
	pg_assert_same(false, strpos($panel['line'], 'Late payment fee'), 'the line in Turkish');
	pg_assert_same(2, count($panel['notes']), 'the rate and one invoice');
	pg_assert_contains('15.04.2026', $panel['notes'][1], 'the due date in the Turkish form');
	pg_assert_same(false, strpos(implode(' ', $panel['notes']), 'owed'), 'the notes in Turkish');
}

// The draft made from hours is read by the customer as well.
function test_marina_year_hunt_hours_draft_in_the_customers_language()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/document.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_time.php');

	$texts = pg_tr_hold_language('en', function () {
		return ws_task_time_account_texts('2026-05-04', '2026-05-09', 'tr');
	});
	$turkish = pg_tr_hold_language('tr', function () {
		return ws_task_time_bill_texts('2026-05-04', '2026-05-09');
	});

	pg_assert_same($turkish, $texts, 'the line and the note in the account\'s language');
	pg_assert_same(false, strpos($texts['line'], 'Time spent'), 'not in the panel\'s');

	$code = pg_test_function_source('ws_task_time_invoice');
	pg_assert_contains('erp_account_language(', $code, 'the account is asked for its language');
	pg_assert_same(false, strpos($code, 'ws_task_time_bill_texts('), 'no text in the panel\'s language');
}

// A customer leaves in the middle of a quarter: the return gives the rest
// back, and the repeat would bill the next quarter all the same.
function test_marina_year_hunt_return_names_the_running_repeat()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_recurring.php');

	$repeat = array('source_invoice_id' => 7, 'source_number' => 'PGF<7>', 'source_status' => 'issued', 'next_date' => '2027-01-01');
	$html = erp_invoice_recurring_returned_html($repeat, 'edit_erp_invoice.php?id=');

	pg_assert_contains('<a href="edit_erp_invoice.php?id=7#erp-recurring">PGF&lt;7&gt;</a>', $html, 'the way to the repeat');
	pg_assert_contains(prepare_form_data_for_output('2027-01-01', 'date', false), $html, 'the day of the next invoice');
	pg_assert_same('', erp_invoice_recurring_returned_html(array('source_status' => 'cancelled') + $repeat, ''), 'a repeat that stops by itself');
	pg_assert_same('', erp_invoice_recurring_returned_html(null, ''), 'no repeat');

	$query = pg_test_function_source('erp_invoice_recurrence_reaching');
	pg_assert_contains("r.status = 'active'", $query, 'running ones alone');
	pg_assert_contains('r.last_invoice_id', $query, 'the invoice the repeat wrote last');

	pg_assert_contains('erp_invoice_recurring_returned_html(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_return.php'), 'the return says it');
}

// A berth's electricity is read in kilowatt hours: the document names the
// unit, and İşbaşı is not told "Adet".
function test_marina_year_hunt_electricity_has_its_unit()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/isbasi.php');

	pg_assert_same(lang('kilowatt hour'), erp_waybill_unit_codes()['KWH'] ?? '', 'offered in the unit box');
	pg_assert_same(lang('kilowatt hour'), erp_waybill_unit_label('KWH'), 'read on the document');
	pg_assert_same('kWh', erp_edoc_isbasi_unit_name('KWH'), 'sent to İşbaşı');

	// Every code offered has a name of its own there.
	foreach (array_diff(array_keys(erp_waybill_unit_codes()), array('C62')) as $code) {
		pg_assert_true(erp_edoc_isbasi_unit_name($code) !== 'Adet', $code);
	}
}

// The invoice draft of a delivery note names the note to the customer.
function test_marina_year_hunt_delivery_note_draft_in_the_customers_language()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');

	$turkish = pg_tr_hold_language('tr', function () {
		return lang(array('string' => 'Delivery note {var:1}', 'vars' => 'IRS7'));
	});
	$notes = pg_tr_hold_language('en', function () {
		return erp_waybill_invoice_note('IRS7', 'tr');
	});

	pg_assert_same($turkish, $notes);
	pg_assert_same(false, strpos($notes, 'Delivery note'), 'not in the panel\'s language');
	pg_assert_contains('erp_account_language(', pg_test_function_source('erp_waybill_invoice_locked'), 'the account is asked for its language');
}
