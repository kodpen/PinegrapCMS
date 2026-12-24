<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A month's card money on a bank statement: which statement line stands on
 * which till movement when many sales have one price
 * (erp_bank_pair_lines()).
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/bank_import.php');

// Rows as erp_bank_pair_lines() takes them: id, doc_date and an amount, a
// line's signed, a movement's with its direction.
function erp_card_money_lines($days, $amount = 9900)
{
	$lines = array();

	foreach ($days as $id => $day) {
		$lines[] = array('id' => $id, 'doc_date' => sprintf('2026-11-%02d', $day), 'amount' => $amount);
	}

	return $lines;
}

function erp_card_money_movements($days, $direction = 'in', $amount = 9900)
{
	$movements = array();

	foreach ($days as $id => $day) {
		$movements[] = array('id' => $id, 'doc_date' => sprintf('2026-11-%02d', $day), 'amount' => $amount, 'direction' => $direction);
	}

	return $movements;
}

// Sales of one price that the provider books days later: each line taking the
// nearest movement left the last lines with none, and recording them counted
// the money twice.
function test_erp_bank_pair_lines_takes_every_line_it_can()
{
	pg_assert_same(array(1 => 11, 2 => 12), erp_bank_pair_lines(erp_card_money_lines(array(1 => 3, 2 => 6)), erp_card_money_movements(array(11 => 1, 12 => 4))), 'booked two days later');

	$lines = array();
	$movements = array();
	$expected = array();

	for ($i = 1; $i <= 20; $i++) {
		$lines[$i] = $i + 3;
		$movements[100 + $i] = $i;
		$expected[$i] = 100 + $i;
	}

	pg_assert_same($expected, erp_bank_pair_lines(erp_card_money_lines($lines), erp_card_money_movements($movements)), 'a sale a day, booked three days later');
}

function test_erp_bank_pair_lines_keeps_the_nearest()
{
	pg_assert_same(array(1 => 12), erp_bank_pair_lines(erp_card_money_lines(array(1 => 5)), erp_card_money_movements(array(11 => 3, 12 => 5, 13 => 6))), 'the same day wins');
	pg_assert_same(array(1 => 11), erp_bank_pair_lines(erp_card_money_lines(array(1 => 5, 2 => 5)), erp_card_money_movements(array(11 => 5))), 'one movement goes to the first of two lines');
	pg_assert_same(array(1 => 11), erp_bank_pair_lines(erp_card_money_lines(array(1 => 5)), erp_card_money_movements(array(11 => 5, 12 => 5))), 'the earlier entry of two');
}

function test_erp_bank_pair_lines_leaves_what_does_not_fit()
{
	pg_assert_same(array(), erp_bank_pair_lines(erp_card_money_lines(array(1 => 9)), erp_card_money_movements(array(11 => 5))), 'four days apart');
	pg_assert_same(array(), erp_bank_pair_lines(erp_card_money_lines(array(1 => 5)), erp_card_money_movements(array(11 => 5), 'out')), 'the other way');
	pg_assert_same(array(), erp_bank_pair_lines(erp_card_money_lines(array(1 => 5)), erp_card_money_movements(array(11 => 5), 'in', 9901)), 'another amount');
	pg_assert_same(array(1 => 11), erp_bank_pair_lines(erp_card_money_lines(array(1 => 5), -9900), erp_card_money_movements(array(11 => 5), 'out')), 'money out');
	pg_assert_same(array(1 => 11), erp_bank_pair_lines(array(array('id' => 1, 'doc_date' => '2027-01-02', 'amount' => 500)), array(array('id' => 11, 'doc_date' => '2026-12-30', 'amount' => 500, 'direction' => 'in'))), 'across the year');
}
