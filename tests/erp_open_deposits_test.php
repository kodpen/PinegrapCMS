<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the deposit an open invoice names (includes/erp/open_deposits.php):
 * the invoice read as if nothing had been paid ahead while the account held a
 * receipt no invoice had taken, so the customer was asked for it twice.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/open_deposits.php');

function erp_open_deposits_test_row($id, $date, $left)
{
	return array('id' => $id, 'doc_date' => $date, 'left_amount' => $left, 'cash_id' => $id + 100, 'description' => 'Row ' . $id);
}

// id => named amount, in the order named.
function erp_open_deposits_test_named($rows)
{
	$named = array();
	foreach ($rows as $row) {
		$named[$row['id']] = $row['named'];
	}

	return $named;
}

function test_erp_open_deposit_credit_is_what_the_open_invoices_do_not_explain()
{
	// Invoice of 10,260 with 6,000 collected, and 1,000 paid before it.
	pg_assert_same(100000, erp_open_deposit_credit(326000, 426000, 0, true), 'the deposit, although the balance is a debt');
	pg_assert_same(0, erp_open_deposit_credit(426000, 426000, 0, true), 'a deposit already paid back is no credit');
	pg_assert_same(0, erp_open_deposit_credit(476000, 426000, 0, true), 'a debt without an invoice is not a credit');
	pg_assert_same(100000, erp_open_deposit_credit(276000, 426000, 50000, true), 'what the shop owes the account on a purchase is not a deposit');
}

function test_erp_open_deposit_credit_on_a_purchase_is_the_advance_to_the_supplier()
{
	pg_assert_same(100000, erp_open_deposit_credit(-326000, 0, 426000, false), 'paid ahead of the supplier\'s invoice');
	pg_assert_same(0, erp_open_deposit_credit(-326000, 0, 426000, true), 'and it is nothing a customer left');
	pg_assert_same(0, erp_open_deposit_credit(-426000, 0, 426000, false), 'nothing paid ahead');
}

function test_erp_open_deposit_pick_names_no_more_than_the_credit()
{
	$receipts = array(
		erp_open_deposits_test_row(1, '2026-01-05', 100000),
		erp_open_deposits_test_row(2, '2026-02-05', 30000),
	);

	pg_assert_same(array(2 => 30000, 1 => 100000), erp_open_deposits_test_named(erp_open_deposit_pick($receipts, array(), 200000)), 'each with what it has left, the newest first');
	pg_assert_same(array(2 => 30000, 1 => 20000), erp_open_deposits_test_named(erp_open_deposit_pick($receipts, array(), 50000)), 'the last one only up to the credit');
	pg_assert_same(array(), erp_open_deposit_pick($receipts, array(), 0), 'no credit, nothing named');
	pg_assert_same(array(), erp_open_deposit_pick(array(), array(), 50000), 'a credit without a receipt names none');
}

function test_erp_open_deposit_pick_leaves_the_receipt_paid_back_to_the_last()
{
	$receipts = array(
		erp_open_deposits_test_row(1, '2026-01-05', 30000),
		erp_open_deposits_test_row(2, '2026-02-05', 100000),
	);
	$paid_back = array(erp_open_deposits_test_row(3, '2026-02-10', 100000));

	pg_assert_same(array(1 => 30000), erp_open_deposits_test_named(erp_open_deposit_pick($receipts, $paid_back, 30000)), 'the newer receipt went back, the older one is still held');

	$before = array(erp_open_deposits_test_row(3, '2026-02-01', 100000));
	pg_assert_same(array(2 => 30000), erp_open_deposits_test_named(erp_open_deposit_pick($receipts, $before, 30000)), 'money that went out before a receipt did not give it back');

	$twice = array(
		erp_open_deposits_test_row(1, '2026-01-05', 100000),
		erp_open_deposits_test_row(2, '2026-02-05', 100000),
		erp_open_deposits_test_row(4, '2026-03-05', 40000),
	);
	$both = array(erp_open_deposits_test_row(5, '2026-01-10', 100000), erp_open_deposits_test_row(6, '2026-02-10', 100000));
	pg_assert_same(array(4 => 40000), erp_open_deposits_test_named(erp_open_deposit_pick($twice, $both, 40000)), 'each return gives back one receipt');
}
