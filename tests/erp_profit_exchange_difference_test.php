<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the realised exchange difference of Profit and loss
 * (erp_profit_exchange_by_month(), includes/erp/profit.php): the differences
 * written on accounts and those of transfers between tills of two currencies,
 * each once, on their own date, in the net profit of the report, of its months,
 * of the API and of the workbook. Each shop is worked out by
 * helpers/erp_gift_card_profit_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The exchange part of a shop's report; null where the run is not possible.
function erp_profit_exchange_test_run($ledger, $cash = array(), $from = '2026-03-01', $to = '2026-04-30')
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$shop = array(
		'base' => 'USD',
		'from' => $from,
		'to' => $to,
		'erp_invoices' => array(array('id' => 1, 'issue_date' => '2026-03-05', 'currency' => 'USD', 'account_id' => 1)),
		'erp_invoice_items' => array(array('id' => 1, 'invoice_id' => 1, 'line_total' => 10000)),
		'erp_account_transactions' => $ledger,
		'erp_cash_transactions' => $cash,
	);

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_gift_card_profit_run.php') . ' ' . escapeshellarg(json_encode($shop)) . ' 2>&1', $lines);
	$figures = json_decode(implode("\n", $lines), true);
	pg_assert_true(isset($figures['exchange']), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 400));

	return $figures['exchange'] ?? null;
}

function erp_profit_exchange_test_row($id, $date, $direction, $base, $changes = array())
{
	return $changes + array('id' => $id, 'doc_date' => $date, 'kind' => 'fx_diff', 'direction' => $direction, 'amount_base' => $base, 'doc_type' => 'fx_diff', 'doc_id' => 90 + $id);
}

// The two rows of one transfer: what left and what arrived, in the store's currency.
function erp_profit_exchange_test_transfer($id, $date, $left, $arrived)
{
	$row = array('doc_date' => $date, 'doc_type' => 'transfer', 'doc_id' => $id);

	return array(
		$row + array('id' => $id, 'direction' => 'out', 'amount_base' => $left),
		$row + array('id' => $id + 1, 'direction' => 'in', 'amount_base' => $arrived),
	);
}

function test_erp_profit_exchange_difference_gain_and_loss()
{
	// A debit is a gain, a credit a loss; the invoice's own row is no difference.
	$figures = erp_profit_exchange_test_run(array(
		erp_profit_exchange_test_row(1, '2026-03-10', 'debit', 600),
		erp_profit_exchange_test_row(2, '2026-04-02', 'credit', 250, array('doc_type' => 'fx_square')),
		erp_profit_exchange_test_row(3, '2026-03-05', 'debit', 10000, array('kind' => 'invoice', 'doc_type' => 'invoice')),
	));

	if ($figures === null) {
		return;
	}

	pg_assert_same(350, $figures['totals']['exchange_difference'], 'the gain less the loss');
	pg_assert_same(10350, $figures['totals']['net'], 'in the net profit');
	pg_assert_same(10000, $figures['totals']['gross'], 'not in the gross profit');
	pg_assert_same(600, $figures['months']['2026-03']['exchange_difference'], 'the gain in its month');
	pg_assert_same(-250, $figures['months']['2026-04']['exchange_difference'], 'the loss in its own');
	pg_assert_same(-250, $figures['months']['2026-04']['net'], 'a month of a loss alone');
	pg_assert_same(350, $figures['api']['exchange_difference'], 'the API says the same');
	pg_assert_same(10350, $figures['api']['net'], 'and the same net');
	pg_assert_same(2, $figures['workbook'], 'the workbook has the line and the month column');
}

function test_erp_profit_exchange_difference_of_transfers_once()
{
	$figures = erp_profit_exchange_test_run(
		array(erp_profit_exchange_test_row(1, '2026-03-10', 'debit', 600)),
		array_merge(
			erp_profit_exchange_test_transfer(1, '2026-03-12', 22000, 22800),
			erp_profit_exchange_test_transfer(3, '2026-04-12', 11000, 10880),
			erp_profit_exchange_test_transfer(5, '2026-04-13', 5000, 5000),
			array(array('id' => 7, 'doc_date' => '2026-03-10', 'direction' => 'in', 'amount_base' => 11600, 'doc_type' => 'receipt', 'doc_id' => 7))
		)
	);

	if ($figures === null) {
		return;
	}

	pg_assert_same(1400, $figures['months']['2026-03']['exchange_difference'], 'the account\'s and the transfer\'s, each once');
	pg_assert_same(-120, $figures['months']['2026-04']['exchange_difference'], 'less arrived than left is a loss');
	pg_assert_same(1280, $figures['totals']['exchange_difference']);
	pg_assert_same(3, $figures['rows'], 'a transfer in one currency is no difference');
}

function test_erp_profit_exchange_difference_cancelled()
{
	$figures = erp_profit_exchange_test_run(array(
		erp_profit_exchange_test_row(1, '2026-03-10', 'debit', 600),
		erp_profit_exchange_test_row(2, '2026-04-20', 'credit', 600, array('doc_type' => 'cancel', 'doc_id' => 1)),
	));

	if ($figures === null) {
		return;
	}

	pg_assert_same(600, $figures['months']['2026-03']['exchange_difference'], 'the month it was written in stays');
	pg_assert_same(-600, $figures['months']['2026-04']['exchange_difference'], 'taken back in the month of the cancel');
	pg_assert_same(0, $figures['totals']['exchange_difference'], 'nothing is left over both');
	pg_assert_same(10000, $figures['totals']['net']);
	pg_assert_same(2, $figures['workbook'], 'the months still say it');
}

function test_erp_profit_exchange_difference_period_edges()
{
	$figures = erp_profit_exchange_test_run(array(
		erp_profit_exchange_test_row(1, '2026-02-28', 'debit', 1),
		erp_profit_exchange_test_row(2, '2026-03-01', 'debit', 10),
		erp_profit_exchange_test_row(3, '2026-03-31', 'debit', 100),
		erp_profit_exchange_test_row(4, '2026-04-01', 'debit', 1000),
	), array_merge(
		erp_profit_exchange_test_transfer(1, '2026-03-31', 0, 10000),
		erp_profit_exchange_test_transfer(3, '2026-04-01', 0, 100000)
	), '2026-03-01', '2026-03-31');

	if ($figures === null) {
		return;
	}

	pg_assert_same(10110, $figures['totals']['exchange_difference'], 'the first and the last day count, the days beside them do not');
}

function test_erp_profit_exchange_difference_unseen_in_one_currency()
{
	$figures = erp_profit_exchange_test_run(array(), erp_profit_exchange_test_transfer(1, '2026-03-12', 5000, 5000));

	if ($figures === null) {
		return;
	}

	pg_assert_same(0, $figures['rows'], 'nothing for the screen to show');
	pg_assert_same(0, $figures['totals']['exchange_difference']);
	pg_assert_same(10000, $figures['totals']['net']);
	pg_assert_same(0, $figures['workbook'], 'no line and no column in the workbook');
}
