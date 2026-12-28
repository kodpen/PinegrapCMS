<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A bank line that names its payer closes that account's one open invoice of
 * the amount, as a line that names nobody does; before, the invoice stayed
 * open beside money on the account (erp_bank_line_suggestion() and
 * erp_bank_statement_suggestions(), includes/erp/bank_import.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/erp_bank_line_several_accounts_test.php');

function test_a_bank_line_that_names_its_account_closes_that_accounts_one_invoice()
{
	erp_bank_line_several_accounts_assert(array(
		71 => array('account_id' => 7, 'grand_total' => 10000),
		31 => array('account_id' => 3, 'grand_total' => 10000),
		72 => array('account_id' => 7, 'grand_total' => 20000),
		73 => array('account_id' => 7, 'grand_total' => 20000),
		74 => array('account_id' => 7, 'grand_total' => 30000, 'direction' => 'purchase'),
		32 => array('account_id' => 3, 'grand_total' => 40000),
		75 => array('account_id' => 7, 'grand_total' => 50000, 'currency' => 'USD', 'exchange_rate' => 0.9),
	), array(
		'by the name, beside another account\'s of the amount' => array('7/71', 'BERGMANN OBST NOVEMBER', 10000),
		'by the tax number' => array('3/31', 'SEPA ATU87654321', 10000),
		'two of the amount' => array('7/0', 'BERGMANN OBST', 20000),
		'a purchase invoice, money in' => array('7/0', 'BERGMANN OBST', 30000),
		'a purchase invoice, money out' => array('7/74', 'BERGMANN OBST', -30000),
		'another account\'s invoice only' => array('7/0', 'BERGMANN OBST', 40000),
		'a dollar invoice, euro line' => array('7/0', 'BERGMANN OBST', 50000),
		'a dollar invoice, dollar line' => array('7/75', 'BERGMANN OBST', 50000, 2),
	));
}

function test_a_second_line_for_the_invoice_keeps_the_account_it_names()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php');

	$line = function ($id, $day, $named) {
		return array('id' => $id, 'status' => 'new', 'doc_date' => $day, 'amount' => 100, 'named' => $named);
	};
	$suggest = function ($line) {
		return array('account_id' => 1, 'invoice_id' => 9, 'why' => 'invoice')
			+ ($line['named'] ? array('alone' => array('account_id' => 1, 'invoice_id' => 0, 'why' => 'name')) : array());
	};
	$none = function () {
		return array();
	};
	$open = function () {
		return '';
	};
	$opened = function () {
		return array('account' => array(1 => '2026-11-30'), 'contact' => array());
	};
	$lines = array($line(1, '2026-11-20', true), $line(2, '2026-12-02', true), $line(3, '2026-12-03', false), $line(4, '2026-11-21', true));

	pg_assert_same(array(
		1 => array('account_id' => 1, 'invoice_id' => 9, 'why' => 'invoice'),
		2 => array('account_id' => 1, 'invoice_id' => 0, 'why' => 'name'),
	), erp_bank_statement_suggestions($lines, $suggest, $open, $none, $opened), 'the invoice goes to the first; one from before the opening balance gets no account alone');
}

function test_a_line_that_names_nobody_leaves_the_invoice_to_the_line_that_names_its_account()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php');

	$suggest = function ($line) {
		return array('account_id' => 1, 'invoice_id' => $line['invoice'], 'why' => 'invoice')
			+ ($line['named'] ? array('alone' => array('account_id' => 1, 'invoice_id' => 0, 'why' => 'name')) : array());
	};
	$none = function () {
		return array();
	};
	$locked = function ($day) {
		return ($day < '2026-11-01') ? 'locked' : '';
	};
	$lines = array();

	foreach (array(1 => array('2026-11-20', 9, false), 2 => array('2026-11-21', 9, true), 3 => array('2026-10-20', 8, true), 4 => array('2026-11-22', 8, false)) as $id => $line) {
		$lines[] = array('id' => $id, 'status' => 'new', 'doc_date' => $line[0], 'amount' => 100, 'invoice' => $line[1], 'named' => $line[2]);
	}

	$suggestions = erp_bank_statement_suggestions($lines, $suggest, $locked, $none, $none);

	pg_assert_same(array(2 => 9, 4 => 8), array_map(function ($suggestion) {
		return $suggestion['invoice_id'];
	}, $suggestions), 'the named line keeps its invoice; one the lock holds back claims none');
}
