<?php
/**
 * What a customer owes beyond the open invoices, beside the account in Aging
 * (erp_aging_unexplained()).
 */

require_once(PG_FUNCTIONS_DIR . '/includes/erp/aging.php');

function test_erp_aging_unexplained_is_the_balance_beyond_the_invoices()
{
	// 100.00 open, the account owes 150.00: 50.00 was given back.
	$open = array(array('account_id' => 7, 'currency' => 'USD', 'open' => 10000, 'open_base' => 10000, 'exchange_rate' => 1, 'direction' => 'sales'));
	$beyond = erp_aging_unallocated_fold($open, 'purchase', array(array('account_id' => 7, 'currency' => 'USD', 'at_par' => 1, 'position' => 15000, 'money' => 0, 'money_base' => 0, 'side' => 20000, 'side_base' => 20000)), 'USD', false);

	pg_assert_same(array(7 => 5000), erp_aging_unexplained_fold($beyond, array()));

	$even = erp_aging_unallocated_fold($open, 'purchase', array(array('account_id' => 7, 'currency' => 'USD', 'at_par' => 1, 'position' => 10000, 'money' => 0, 'money_base' => 0, 'side' => 10000, 'side_base' => 10000)), 'USD', false);
	pg_assert_same(array(), erp_aging_unexplained_fold($even, array()), 'the balance is its invoices');
}

function test_erp_aging_unexplained_leaves_an_opening_balance_out()
{
	$beyond = array(7 => array('USD' => array('amount' => 5000, 'amount_base' => 5000)), 8 => array('EUR' => array('amount' => 2000, 'amount_base' => 2200)));
	$openings = array(7 => array('title' => 'A', 'amount' => 3000, 'currency' => 'USD', 'left' => 3000), 8 => array('title' => 'B', 'amount' => 2100, 'currency' => 'EUR', 'left' => 2000));

	pg_assert_same(array(7 => 2000), erp_aging_unexplained_fold($beyond, $openings), 'an opening that explains all of it leaves no rate difference');
	pg_assert_same(array(7 => 5000, 8 => 2200), erp_aging_unexplained_fold($beyond, array(7 => array('title' => 'A', 'amount' => 3000, 'currency' => 'GBP', 'left' => 3000))), 'another currency explains nothing');
}

function test_erp_aging_unexplained_is_beside_the_total_never_in_it()
{
	$row = array('id' => 1, 'account_id' => 7, 'title' => 'A', 'account_title' => 'A', 'direction' => 'sales', 'open' => 10000, 'open_base' => 10000, 'grand_total' => 10000, 'grand_total_base' => 10000,
		'currency' => 'USD', 'exchange_rate' => 1, 'days' => 10, 'bucket' => 'd1_30');
	$folded = erp_aging_by_account(array($row), array(), array(), array(), array(7 => 5000));

	pg_assert_same(array(10000, 5000, 10000, 5000), array($folded['accounts'][7]['total'], $folded['accounts'][7]['unexplained'], $folded['totals']['total'], $folded['totals']['unexplained']));
	pg_assert_same(0, erp_aging_by_account(array($row))['totals']['unexplained']);
}
