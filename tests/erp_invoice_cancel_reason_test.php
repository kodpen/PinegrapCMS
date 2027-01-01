<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the sentence that says why an issued document cannot be cancelled
 * (includes/erp/invoice_cancel_reason.php): it names the reason that holds
 * and a way out that is open to the reader. A paid invoice and a returned one
 * used to lose their Cancel button without a word.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_cancel_reason.php');

// The facts of an invoice with money on it that its reader may take off.
function pg_test_cancel_reason($facts = array())
{
	return erp_invoice_cancel_reason($facts + array('money' => 1, 'can_return' => true, 'can_cash' => true, 'lock_date' => '1/31/2026'));
}

function test_erp_invoice_cancel_reason_nothing_holds_it()
{
	pg_assert_same('', pg_test_cancel_reason(array('money' => 0)));
	pg_assert_same('', erp_invoice_cancel_reason(array()));
}

function test_erp_invoice_cancel_reason_money_on_the_invoice()
{
	$reason = pg_test_cancel_reason();
	pg_assert_contains('take its allocations off under Settlement first', $reason);
	pg_assert_contains('or make a return invoice', $reason);

	$no_right = pg_test_cancel_reason(array('can_cash' => false));
	pg_assert_contains('make a return invoice, or ask someone with the right to the tills', $no_right, 'no advice the reader cannot follow');
}

function test_erp_invoice_cancel_reason_money_in_the_locked_books()
{
	$reason = pg_test_cancel_reason(array('money_locked' => true));
	pg_assert_contains('settled inside the books locked up to 1/31/2026', $reason);
	pg_assert_true(strpos($reason, 'take its allocations off') === false);
}

function test_erp_invoice_cancel_reason_closed_remainder()
{
	pg_assert_contains('take the closed remainder back under Settlement first', pg_test_cancel_reason(array('remainder_only' => true)));
	pg_assert_true(strpos(pg_test_cancel_reason(array('remainder_only' => true, 'can_cash' => false)), 'under Settlement') === false);
}

// A return document has no return of its own to offer.
function test_erp_invoice_cancel_reason_a_return_document()
{
	pg_assert_true(strpos(pg_test_cancel_reason(array('can_return' => false)), 'return invoice') === false, 'money refunded on it');
	$locked = pg_test_cancel_reason(array('can_return' => false, 'locked' => true));
	pg_assert_contains('locked up to 1/31/2026', $locked);
	pg_assert_true(strpos($locked, 'return invoice') === false, 'in the locked books');
}

function test_erp_invoice_cancel_reason_returns()
{
	pg_assert_contains('takes back what is left', pg_test_cancel_reason(array('returned' => true)));
	pg_assert_contains('returned in full', pg_test_cancel_reason(array('returned' => true, 'returned_in_full' => true, 'can_return' => false)));
}

// What cannot be undone comes before what can: taking the money off frees
// neither a document in the locked books nor one the tax office has.
function test_erp_invoice_cancel_reason_the_final_one_first()
{
	pg_assert_contains('dated inside the books locked', pg_test_cancel_reason(array('locked' => true, 'provider_reason' => 'Gone to the tax office.')));
	pg_assert_same('Gone to the tax office.', pg_test_cancel_reason(array('provider_reason' => 'Gone to the tax office.')));
}

function test_erp_invoice_cancel_facts()
{
	$none = array('money' => 0, 'remainder_only' => false, 'money_locked' => false);
	pg_assert_same($none, erp_invoice_cancel_facts(array()));
	pg_assert_same($none, erp_invoice_cancel_facts(array(array('source_type' => 'gift_card', 'doc_date' => '2026-01-01'))), 'the gift card goes back with the invoice');

	$remainder = array('source_type' => 'remainder', 'doc_date' => '2026-01-01');
	pg_assert_true(erp_invoice_cancel_facts(array($remainder))['remainder_only']);

	$both = erp_invoice_cancel_facts(array($remainder, array('source_type' => 'collection', 'doc_date' => '2026-01-01')));
	pg_assert_same(2, $both['money']);
	pg_assert_false($both['remainder_only']);
}

// The screen asks for the sentence wherever Cancel is not offered, not only
// while nothing hangs on the document.
function test_erp_invoice_cancel_reason_screen()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_erp_invoice.php');
	pg_assert_contains("} elseif (!\$is_cancelled) {\n    require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_cancel_reason.php');", $screen);
	pg_assert_contains('erp_invoice_cancel_reason(erp_invoice_cancel_facts($settlements) + array(', $screen);
}

function test_erp_invoice_cancel_facts_leave_out_what_the_e_document_was_lower()
{
	$row = array('source_type' => 'remainder', 'doc_date' => '2026-05-01');

	pg_assert_same(0, erp_invoice_cancel_facts(array($row + array('source_by' => '0')))['money'], 'it goes with the document');
	pg_assert_same(1, erp_invoice_cancel_facts(array($row + array('source_by' => '4')))['money'], 'what a person closed holds it');
}
