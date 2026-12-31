<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An opening balance in lines (includes/fn/erp_opening_lines.php): what the
 * boxes make of the old documents, their sum, and how a line is aged.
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/aging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/erp_opening_lines.php');

function erp_opening_lines_test_typed($more = array())
{
	return $more + array('number' => 'A-2026/118', 'date' => '2026-11-03', 'due_date' => '2026-12-03', 'side' => 'debit', 'amount' => '1000');
}

function test_erp_opening_lines_read_takes_the_documents_and_skips_empty_rows()
{
	$read = erp_opening_lines_read(array(
		erp_opening_lines_test_typed(),
		array('number' => ' ', 'date' => '', 'due_date' => '', 'side' => 'debit', 'amount' => ''),
		erp_opening_lines_test_typed(array('number' => 'B 7', 'due_date' => '', 'side' => 'credit', 'amount' => '250')),
	), '2026-12-31', 'TRY');

	pg_assert_same(array(), $read['errors'], 'nothing is refused');
	pg_assert_same(array(
		0 => array('number' => 'A-2026/118', 'date' => '2026-11-03', 'due_date' => '2026-12-03', 'direction' => 'debit', 'amount' => 100000),
		2 => array('number' => 'B 7', 'date' => '2026-11-03', 'due_date' => '2026-11-03', 'direction' => 'credit', 'amount' => 25000),
	), $read['lines'], 'the documents; one without a term is due on its own day');
	pg_assert_same(75000, erp_opening_lines_sum($read['lines']), 'the balance is their sum');
}

function test_erp_opening_lines_read_refuses_what_it_cannot_book()
{
	$field = function ($more) {
		return erp_opening_lines_read(array(5 => erp_opening_lines_test_typed($more)), '2026-12-31', 'TRY')['errors'][5][0] ?? '';
	};

	pg_assert_same('number', $field(array('number' => '')), 'no number');
	pg_assert_same('number', $field(array('number' => str_repeat('9', 33))), 'a number the column would cut');
	pg_assert_same('', $field(array('number' => str_repeat('ğ', 32))), 'counted in characters');
	pg_assert_same('date', $field(array('date' => '')), 'no date');
	pg_assert_same('date', $field(array('date' => null)), 'a date that cannot be read');
	pg_assert_same('date', $field(array('date' => '2027-01-02')), 'a document after the books start');
	pg_assert_same('due_date', $field(array('due_date' => null)), 'a due date that cannot be read');
	pg_assert_same('due_date', $field(array('due_date' => '2026-11-02')), 'due before it was written');
	pg_assert_same('amount', $field(array('amount' => '0')), 'nothing owed is no line');
	pg_assert_same('amount', $field(array('amount' => '-5')), 'the side says who owes');
	pg_assert_same('amount', $field(array('amount' => 'abc')), 'no figure');

	$read = erp_opening_lines_read(array(array('number' => '', 'date' => null, 'due_date' => '', 'amount' => '')), '2026-12-31', 'TRY');
	pg_assert_same(1, count($read['errors']), 'an unreadable date alone is not an empty row');
}

// 29 February of a year without one, or letters: the box is not empty and the
// day is not early, so neither of those is said.
function test_erp_opening_lines_read_says_a_day_cannot_be_read()
{
	$message = function ($more) {
		return erp_opening_lines_read(array(erp_opening_lines_test_typed($more)), '2026-12-31', 'TRY')['errors'][0];
	};

	pg_assert_same(array('date', 'Please enter a valid date.'), $message(array('date' => null)), 'the date');
	pg_assert_same(array('due_date', 'Please enter a valid date.'), $message(array('due_date' => null)), 'the due date');
	pg_assert_same(array('date', 'Enter the date of the old document.'), $message(array('date' => '')), 'an empty box');
	pg_assert_same(array('due_date', 'The due date is not before the date of the document.'), $message(array('due_date' => '2026-11-02')), 'an early day');
}

function test_erp_opening_lines_age_by_their_due_dates()
{
	$row = array('id' => 9, 'account_id' => 3, 'title' => 'Cari 3', 'direction' => 'debit', 'amount' => 100000, 'amount_base' => 5000000, 'currency' => 'EUR',
		'exchange_rate' => '50.00000000', 'opening_number' => 'A-1', 'opening_date' => '2026-11-01', 'opening_due_date' => '2026-12-01', 'paid' => 0, 'paid_base' => 0);

	$aged = erp_opening_lines_aged(array(
		$row,
		array('id' => 10, 'direction' => 'credit', 'paid' => 25000, 'paid_base' => 1300000, 'opening_due_date' => '2027-02-01') + $row,
		array('id' => 11, 'paid' => 100000) + $row,
	), '2027-01-04', 1);

	pg_assert_same(array(9, 10), array_column($aged, 'opening_txn_id'), 'a paid line is not open');
	pg_assert_same(array(34, -28), array_column($aged, 'days'), 'the days since each one was due');
	pg_assert_same(array('d31_60', 'current'), array_column($aged, 'bucket'), 'and the column they stand in');
	pg_assert_same(array('sales', 'purchase'), array_column($aged, 'direction'), 'what is owed to the shop, and what it owes');
	pg_assert_same(array(100000, 75000), array_column($aged, 'open'), 'what is left open');
	pg_assert_same(array(5000000, 3750000), array_column($aged, 'open_base'), 'at the rate it was booked at');
}
