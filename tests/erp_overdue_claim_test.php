<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which invoice the overdue reminders treat as a claim that can be
 * late (includes/erp/notify.php): the invoice screen's reminder card and its
 * snooze read the same invoices the digest lists, open as of today.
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

function erp_overdue_claim_test_invoice($extra = array())
{
	return array_merge(array('direction' => 'sales', 'doc_type' => 'invoice', 'status' => 'issued'), $extra);
}

// Open today: a claim, whatever the stored status says.
function test_erp_overdue_claim_open_today()
{
	pg_assert_same(true, erp_overdue_is_claim(erp_overdue_claim_test_invoice(), 5000), 'issued and open');
	pg_assert_same(true, erp_overdue_is_claim(erp_overdue_claim_test_invoice(array('status' => 'partially_paid')), 100), 'part paid and open');
}

// A cheque dated after today settles the invoice in its status, yet nothing
// came in by today: the digest lists it, so the card and the snooze take it.
function test_erp_overdue_claim_paid_by_later_dated_settlement()
{
	pg_assert_same(true, erp_overdue_is_claim(erp_overdue_claim_test_invoice(array('status' => 'paid')), 5000), 'paid only by a later-dated cheque');
}

// Nothing open today, a draft, a cancel, a purchase or a return: no claim.
function test_erp_overdue_claim_refused()
{
	pg_assert_same(false, erp_overdue_is_claim(erp_overdue_claim_test_invoice(array('status' => 'paid')), 0), 'paid by today');
	pg_assert_same(false, erp_overdue_is_claim(erp_overdue_claim_test_invoice(), 0), 'returned in full, still issued');
	pg_assert_same(false, erp_overdue_is_claim(erp_overdue_claim_test_invoice(array('status' => 'draft')), 5000), 'a draft');
	pg_assert_same(false, erp_overdue_is_claim(erp_overdue_claim_test_invoice(array('status' => 'cancelled')), 5000), 'cancelled');
	pg_assert_same(false, erp_overdue_is_claim(erp_overdue_claim_test_invoice(array('direction' => 'purchase')), 5000), 'a purchase');
	pg_assert_same(false, erp_overdue_is_claim(erp_overdue_claim_test_invoice(array('doc_type' => 'return')), 5000), 'a return');
}
