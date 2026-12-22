<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ERP invoices and quotes written through the external API
 * (includes/erp/api_documents.php) that need no database: a rehearsal
 * (X-Dry-Run) meets every refusal the write would meet, so a dry run that
 * answers 200 is not refused for real by a check that only the save, the
 * issue or the order's invoice made.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/quotes.php');

// The body of one function in a source file, up to the next top-level function.
function erp_api_documents_hunt_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function ' . $function . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\nfunction ", $start + 1);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

// Asserts that $needle is in the handler and before its rehearsal stop.
function erp_api_documents_hunt_before_stop($function, $needle, $message)
{
	$body = erp_api_documents_hunt_body('includes/erp/api_documents.php', $function);
	$at = strpos($body, $needle);
	$stop = strpos($body, 'api_dry_run_stop(');

	pg_assert_true($at !== false, $message . ': ' . $function . '() asks it');
	pg_assert_true(($at !== false) && ($stop !== false) && ($at < $stop), $message . ': before the dry run stops');
}

// The save refused a due date before the invoice date and a total too large
// in the home currency, and the issue a draft saved before either was
// checked; the API's rehearsal asked neither, so it answered 200 and the
// call 422.
function test_erp_api_documents_total_refusal()
{
	pg_assert_same(array('', ''), erp_api_document_total_refusal('2026-12-10', '2026-12-20', 'TRY', 'TRY', 1.0, 1000), 'nothing wrong');
	pg_assert_same(array('', ''), erp_api_document_total_refusal('2026-12-10', '', 'TRY', 'TRY', 1.0, 1000), 'no due date');
	pg_assert_same(array('', ''), erp_api_document_total_refusal('2026-12-10', '2026-12-10', 'TRY', 'TRY', 1.0, 1000), 'due on its date');

	$due = erp_api_document_total_refusal('2026-12-10', '2026-12-09', 'TRY', 'TRY', 1.0, 1000);
	pg_assert_same('due_date', $due[1], 'due the day before');
	pg_assert_true($due[0] !== '', 'with a reason');

	pg_assert_same(array('', ''), erp_api_document_total_refusal('2026-12-10', '', 'USD', 'TRY', 0.0, 1000), 'no rate yet: the issue looks it up');
	pg_assert_same(array('', ''), erp_api_document_total_refusal('2026-12-10', '', 'USD', 'TRY', 35.5, 1000), 'a rate that fits');

	$large = erp_api_document_total_refusal('2026-12-10', '', 'USD', 'TRY', 999999.0, ERP_MAX_BASE_AMOUNT);
	pg_assert_same('exchange_rate', $large[1], 'too large in the home currency');

	pg_assert_same(array('', ''), erp_api_document_total_refusal('2026-12-10', '', 'TRY', 'TRY', 1.0, ERP_MAX_BASE_AMOUNT), 'the store currency is not converted');
}

// Drafts and quotes, written and changed: the check every one of them runs
// before its rehearsal asks the dates and the total too.
function test_erp_api_documents_draft_check_asks_the_total()
{
	pg_assert_contains('erp_api_document_total_refusal(',
		erp_api_documents_hunt_body('includes/erp/api_documents.php', 'erp_api_document_check'));
}

// A draft opened from a delivery note stays a sale, and one made from a
// purchase order or a late fee keeps its side: the save refused a direction
// changed through the API only after the rehearsal had answered 200.
function test_erp_api_documents_update_asks_the_direction()
{
	erp_api_documents_hunt_before_stop('erp_api_invoices_update', 'erp_invoice_waybill_direction_refusal(', 'a delivery note\'s draft turned into a purchase');
	erp_api_documents_hunt_before_stop('erp_api_invoices_update', 'erp_invoice_source_direction_check($kept', 'a purchase order\'s draft turned into a sale');
}

// Everything erp_invoice_issue() refuses before it takes a number is asked
// before the rehearsal stops.
function test_erp_api_documents_issue_asks_what_the_issue_refuses()
{
	erp_api_documents_hunt_before_stop('erp_api_invoices_issue', 'erp_invoice_waybill_direction_refusal(', 'a delivery note\'s draft as a purchase');
	erp_api_documents_hunt_before_stop('erp_api_invoices_issue', 'erp_api_document_total_refusal(', 'a due date before the date, a total too large');
	erp_api_documents_hunt_before_stop('erp_api_invoices_issue', 'erp_fx_currency_allowed(', 'a currency taken off the list');
	erp_api_documents_hunt_before_stop('erp_api_invoices_issue', 'erp_invoice_series(', 'no invoice series');
}

// An order charged in another currency without its rate, or whose total
// does not fit in the home currency, is refused by the writer; the rehearsal
// of the order's invoice and of a delivery note's answered 200.
function test_erp_api_documents_order_invoice_asks_the_currency()
{
	$body = erp_api_documents_hunt_body('includes/erp/api_documents.php', 'erp_api_order_invoice_check');

	pg_assert_contains('erp_order_invoice_currency(', $body);
	pg_assert_contains('erp_base_amount_fits(', $body);
}

// A quote becomes a draft through erp_invoice_draft_save(); the rehearsal
// checks the same draft (today's date and rate, the quote's lines), so a
// quote in a currency taken off the list is refused on both.
function test_erp_api_documents_quote_invoice_checks_the_draft()
{
	pg_assert_contains('erp_quote_invoice_data(', erp_api_documents_hunt_body('includes/erp/quotes.php', 'erp_quote_to_invoice'));
	erp_api_documents_hunt_before_stop('erp_api_quotes_invoice', 'erp_quote_invoice_data(', 'the draft the quote becomes');
	erp_api_documents_hunt_before_stop('erp_api_quotes_invoice', 'erp_api_document_check(', 'checked as a draft');
}

// Two calls at once: the one that loses the row's lock was answered 422
// with the writer's message, where the route documents 409 for a document
// that came in issued, cancelled or invoiced.
function test_erp_api_documents_a_lost_race_answers_409()
{
	$issue = erp_api_documents_hunt_body('includes/erp/api_documents.php', 'erp_api_invoices_issue');
	pg_assert_true(substr_count($issue, "'invoice_not_draft'") === 2, 'the issue answers invoice_not_draft after the write too');

	$cancel = erp_api_documents_hunt_body('includes/erp/api_documents.php', 'erp_api_invoices_cancel');
	pg_assert_true(substr_count($cancel, "'invoice_cancelled'") === 2, 'the cancel answers invoice_cancelled after the write too');

	$order = erp_api_documents_hunt_body('includes/erp/api_documents.php', 'erp_api_orders_invoice');
	pg_assert_true(substr_count($order, "'order_already_invoiced'") === 2, 'the order\'s invoice answers order_already_invoiced after the write too');
}

// A draft another request deleted while the issue waited for its lock read
// back as an empty status, so the issue answered 409 "Only a draft can be
// issued." for an invoice that no longer exists; it is the 404 of an
// unknown id now, on every write that reads the status again.
function test_erp_api_documents_a_deleted_draft_answers_404()
{
	pg_assert_true(erp_api_invoice_row_gone(null), 'no row read back is a row gone');
	pg_assert_true(erp_api_invoice_row_gone(''), 'an empty status is a row gone');
	pg_assert_true(!erp_api_invoice_row_gone('draft'), 'a draft is kept');
	pg_assert_true(!erp_api_invoice_row_gone('issued'), 'an issued invoice is kept');

	$now = erp_api_documents_hunt_body('includes/erp/api_documents.php', 'erp_api_invoice_status_now');
	pg_assert_true(strpos($now, "api_fail_not_found(lang('Invoice'))") !== false, 'a row gone answers the 404 of an unknown invoice');

	foreach (array('erp_api_invoices_issue', 'erp_api_invoices_cancel', 'erp_api_invoices_delete', 'erp_api_invoices_update') as $handler) {
		$body = erp_api_documents_hunt_body('includes/erp/api_documents.php', $handler);
		pg_assert_true(strpos($body, 'erp_api_invoice_status_now(') !== false, $handler . '() reads the status again through the 404 check');
		pg_assert_true(strpos($body, 'SELECT status FROM erp_invoices') === false, $handler . '() reads no bare status');
	}
}

// A quote turned into an invoice reported a stored line's fault on
// lines[n].<field>, a field the request never carries.
function test_erp_api_documents_quote_line_refusal_names_the_quote()
{
	$names = array('account_id' => 'id', 'currency' => 'id', 'exchange_rate' => 'id', 'due_date' => 'id', 'lines' => 'id');

	pg_assert_same('id', erp_api_document_field('lines[1][description]', $names), 'a quote line refusal is reported on id');
	pg_assert_same('id', erp_api_document_field('lines', $names), 'a quote with no lines is reported on id');
	pg_assert_same('lines[1].unit', erp_api_document_field('lines[1][unit_code]'), 'a sent line keeps its own field');
	pg_assert_same('lines', erp_api_document_field('lines'), 'sent lines keep their field');

	$message = erp_api_document_line_message('Line 2 needs a description.', $names);
	pg_assert_true(strpos($message, 'Line 2 needs a description.') !== false, 'the message keeps the line number');
	pg_assert_true(strpos($message, 'quote') !== false, 'the message names the quote');
	pg_assert_same('Line 2 needs a description.', erp_api_document_line_message('Line 2 needs a description.'), 'a sent line keeps its message');
}

// A quote rejected or cancelled while its conversion waited for the row's
// lock answered 422 validation_failed; any state read back that is not open,
// expired or accepted answers the 409 the route documents, with the message
// of the check made before the conversion.
function test_erp_api_documents_quote_not_invoiceable_states()
{
	foreach (array('open', 'expired', 'accepted') as $state) {
		pg_assert_same('', erp_api_quote_invoice_refusal($state), $state . ' is invoiced');
	}

	pg_assert_same('The quote has already become an invoice.', erp_api_quote_invoice_refusal('invoiced'), 'invoiced meanwhile');

	foreach (array('rejected', 'cancelled') as $state) {
		pg_assert_same('A rejected or cancelled quote is not invoiced. Open it again first.', erp_api_quote_invoice_refusal($state), $state . ' meanwhile');
	}

	$body = erp_api_documents_hunt_body('includes/erp/api_documents.php', 'erp_api_quotes_invoice');
	pg_assert_same(2, substr_count($body, 'erp_api_quote_invoice_refusal('), 'the check before and the state read back after the conversion share the refusal');
	pg_assert_same(2, substr_count($body, "'quote_not_invoiceable'"), 'both answer quote_not_invoiceable');
	pg_assert_true(strpos($body, "=== 'invoiced'") === false, 'no state is singled out after the conversion');
}
