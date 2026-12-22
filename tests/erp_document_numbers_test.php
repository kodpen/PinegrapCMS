<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for taking a document number (erp_next_number(),
 * includes/erp/numbering.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A locking read of a series row that is not there yet locks the gap it would
// go into, and two requests can both hold that gap: each then waits for the
// other to insert, and the database refuses one of them with a deadlock. So
// the row is opened first and only read, under its lock, afterwards.
function test_erp_next_number_opens_the_series_before_it_locks_it()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/numbering.php'));
	$from = strpos($source, 'function erp_next_number(');
	pg_assert_true($from !== false, 'the function is there');
	$body = substr($source, $from);

	$opened = strpos($body, 'INSERT INTO erp_document_series');
	$locked = strpos($body, 'FOR UPDATE");');

	pg_assert_true(($opened !== false) && ($locked !== false), 'the row is opened and locked');
	pg_assert_true($opened < $locked, 'opened before the first locking read');
	pg_assert_contains('ON DUPLICATE KEY UPDATE id = id', $body, 'a row that is there stays as it is');
	pg_assert_same(1, substr_count($body, 'FOR UPDATE");'), 'one locking read');
}

// A draft is filed under its own id, known only once the row is in. Inserted
// under one placeholder number that every draft shared, drafts saved at the
// same moment met on the documents' unique key and the database refused some
// of them with a deadlock.
function test_erp_drafts_saved_at_once_do_not_share_a_placeholder_number()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php'));
	$from = strpos($source, 'function erp_invoice_draft_save(');
	$body = substr($source, (int) $from, (int) strpos($source, "\n}\n", (int) $from) - (int) $from);

	pg_assert_true(strpos($body, 'INSERT INTO erp_invoices SET') !== false, 'the draft is inserted');
	pg_assert_true(preg_match('/\bnumber = 0,/', $body) === 0, 'not under a number every draft takes');
	pg_assert_contains('number = 2147483648 + FLOOR(RAND() * 2147483647),', $body, 'a random one above any id in use');
	pg_assert_contains("UPDATE erp_invoices SET number = '\" . \$invoice_id . \"'", $body, 'and its own id right after');
}

// The wait for the series row can run out in any of the three statements that
// touch it. Read with db_item() it ended the request with "Query failed.";
// the others handed the database's own English text to the person.
function test_erp_next_number_wait_that_runs_out_says_try_again()
{
	$sentence = lang('Another document is still taking its number; try again in a moment. No number has been used.');

	pg_assert_same($sentence, erp_number_error_text(1205, 'Lock wait timeout exceeded; try restarting transaction'), 'the wait ran out');
	pg_assert_same($sentence, erp_number_error_text(1213, 'Deadlock found when trying to get lock'), 'ended by the database');
	pg_assert_same('Data truncated', erp_number_error_text(1265, 'Data truncated'), 'any other failure keeps its reason');

	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/numbering.php'));
	$body = substr($source, (int) strpos($source, 'function erp_next_number('));

	pg_assert_same(0, preg_match('/= db(_item|_items|_value)?\(/', $body), 'no query that ends the request');
	pg_assert_same(4, substr_count($body, 'erp_number_error('), 'the insert, the locking read, the missing row and the update');
}

/**
 * A stand-in for the invoices table: 'direction doc_type series' => held.
 */
function erp_document_numbers_held(array $held)
{
	return function ($direction, $doc_type, $series) use ($held) {
		return in_array($direction . ' ' . $doc_type . ' ' . $series, $held, true);
	};
}

function test_erp_series_refused_where_returns_hold_its_numbers()
{
	$held = erp_document_numbers_held(array('sales invoice PGF', 'sales return PGFI'));

	pg_assert_contains('PGFI', erp_series_refusal('PGFI', 'PGF', $held), 'PGF to PGFI names the series');
	pg_assert_same(
		lang(array('string' => 'Sales returns already hold numbers in the series {var:1}, so invoices cannot be numbered in it. Enter another invoice series.', 'vars' => array('PGFI'))),
		erp_series_refusal('PGFI', 'PGF', $held),
		'and the kind'
	);
	pg_assert_same('', erp_series_refusal('ABC', 'PGF', $held), 'a series nobody used');
	pg_assert_same('', erp_series_refusal('PGF', 'ABC', $held), 'and back to the store\'s own');
	pg_assert_same('', erp_series_refusal('PGFI', 'PGF', erp_document_numbers_held(array())), 'a store that issued nothing in PGF may take it');
}

// A return is numbered in its own invoice's series with an I after it, so
// the invoices of the old series still ask for PGFI after the change.
function test_erp_series_refused_where_returns_of_issued_invoices_would_go()
{
	if (defined('ERP_RETURN_SERIES')) {
		return;
	}

	$held = erp_document_numbers_held(array('sales invoice PGF'));
	$refusal = lang(array('string' => 'Sales invoices were issued in the series {var:1}, and their returns are numbered in {var:2}. Enter another invoice series.', 'vars' => array('PGF', 'PGFI')));

	pg_assert_same($refusal, erp_series_refusal('PGFI', 'PGF', $held), 'no return is written yet');
	pg_assert_same($refusal, erp_series_refusal('PGFI', 'ABC', $held), 'an earlier series of the store counts too');
	pg_assert_same('', erp_series_refusal('PGFI', 'PGF', erp_document_numbers_held(array('purchase invoice PGF'))), 'purchases number their returns on their own side');
	pg_assert_same('', erp_series_refusal('I', 'PGF', $held), 'a series of the letter alone');
}

function test_erp_series_refused_where_the_next_return_would_meet_invoices()
{
	$held = erp_document_numbers_held(array('sales invoice PGFI'));

	pg_assert_same(
		lang(array('string' => 'Sales returns would be numbered in the series {var:1}, but sales invoices already hold numbers in it. Enter another invoice series.', 'vars' => array('PGFI'))),
		erp_series_refusal('PGF', 'PGFI', $held),
		'PGFI back to PGF'
	);
	pg_assert_same('', erp_series_refusal('PGF', 'PGFI', erp_document_numbers_held(array('sales return PGFI'))), 'a store stuck on PGFI may go back');
}

function test_erp_series_unchanged_is_never_refused()
{
	$everything = function () {
		return true;
	};

	pg_assert_same('', erp_series_refusal('PGFI', 'PGFI', $everything), 'the other settings of the screen stay savable');
	pg_assert_same('', erp_series_refusal('PGF', 'pgf', $everything), 'the letter case is not a change');
	pg_assert_same('', erp_series_refusal('', 'PGF', $everything), 'empty is refused elsewhere');
}

function test_erp_series_purchase_documents_are_judged_on_their_own_side()
{
	if (defined('ERP_PURCHASE_INVOICE_SERIES') || defined('ERP_RETURN_SERIES')) {
		return;
	}

	pg_assert_same('', erp_series_refusal('PGFAI', 'PGF', erp_document_numbers_held(array('purchase return PGFAI'))), 'another direction is another key');
	pg_assert_contains('PGFIA', erp_series_refusal('PGFI', 'PGF', erp_document_numbers_held(array('purchase return PGFIA'))), 'purchase invoices would meet returns');
	pg_assert_contains('PGFAI', erp_series_refusal('PGF', 'X', erp_document_numbers_held(array('purchase invoice PGFAI'))), 'purchase returns would meet invoices');
}

function test_erp_series_is_checked_before_the_accounting_settings_are_saved()
{
	$save = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/settings/accounting.save.php'));
	$asked = strpos($save, 'erp_series_refusal(');

	pg_assert_true($asked !== false, 'the save asks');
	pg_assert_true($asked < strpos($save, '$liveform->check_form_errors()'), 'before the save stops on errors');
	pg_assert_contains("mark_error('erp_default_series', h(\$erp_series_refusal))", $save, 'on the field');
}

// A caller may hold one transaction around several drafts or invoices. Inside
// it the two functions only count their own begin and commit; the caller's
// commit is the one the database sees.
function test_erp_draft_and_manual_invoice_leave_an_open_transaction_open()
{
	$before = $GLOBALS['_erp_tx_depth'] ?? null;
	$GLOBALS['_erp_tx_depth'] = 1;

	pg_assert_true(erp_tx_begin(), 'an inner begin opens nothing');
	pg_assert_same(2, erp_tx_depth(), 'it is counted');
	pg_assert_true(erp_tx_commit(), 'an inner commit writes nothing');
	pg_assert_same(1, erp_tx_depth(), 'the caller\'s transaction is still open');

	if ($before === null) {
		unset($GLOBALS['_erp_tx_depth']);
	} else {
		$GLOBALS['_erp_tx_depth'] = $before;
	}

	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php'));

	foreach (array('erp_invoice_draft_save', 'erp_invoice_issue', 'erp_invoice_create_manual') as $name) {
		$from = (int) strpos($source, 'function ' . $name . '(');
		$body = substr($source, $from, (int) strpos($source, "\n}\n", $from) - $from);

		pg_assert_same(1, substr_count($body, 'erp_tx_begin()'), $name . ' begins once');
		pg_assert_same(1, substr_count($body, 'erp_tx_commit()'), $name . ' commits once');
		pg_assert_same(0, preg_match('/mysqli_(begin_transaction|commit|rollback|autocommit)|START TRANSACTION|\bCOMMIT\b|\bROLLBACK\b/', $body), $name . ' never goes round the counter');
	}
}
