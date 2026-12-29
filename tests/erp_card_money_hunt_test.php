<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A month's card money on a bank statement: which statement line stands on
 * which till movement when many sales have one price
 * (erp_bank_pair_lines()), and a line whose movement was recorded after the
 * statement was taken in, as a payout's transfer is.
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

// A payout is recorded with the statement in hand: its transfer is in the
// books after the line was read as new. The line then offered only to record
// the money again.
function test_erp_bank_statement_suggestions_leave_out_what_the_books_have()
{
	$lines = array(
		array('id' => 1, 'status' => 'new', 'doc_date' => '2026-11-08', 'amount' => 406655),
		array('id' => 2, 'status' => 'new', 'doc_date' => '2026-11-09', 'amount' => 406655),
	);
	$suggest = function () {
		return array('account_id' => 9, 'invoice_id' => 41, 'why' => 'the one open invoice of this amount');
	};
	$locked = function () {
		return '';
	};
	$pairs = function ($given) use ($lines) {
		pg_assert_same($lines, $given, 'the whole statement is asked about');
		return array(1 => 202);
	};

	pg_assert_same(array(2), array_keys(erp_bank_statement_suggestions($lines, $suggest, $locked, $pairs, function () { return array(); })), 'a line the books have is suggested for no account, and holds no invoice back');
}

function test_erp_bank_statement_screen_matches_later()
{
	$screen = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/erp_bank_statement.php');

	pg_assert_contains("if (\$action === 'match') {", $screen, 'the action');
	pg_assert_contains('$pairs = $readonly ? array() : erp_bank_statement_pairs($lines);', $screen, 'asked once for the screen');
	pg_assert_contains("lang('The books already have a movement of this amount.')", $screen, 'the line says so');

	$import = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/erp/bank_import.php');
	$again = substr($import, (int) strpos($import, 'function erp_bank_statement_match_again('), 1200);
	pg_assert_true(strpos($again, "erp_lock_rows('erp_cash_accounts'") < strpos($again, 'erp_bank_statement_match('), 'the till is held before the movements are read');
}
