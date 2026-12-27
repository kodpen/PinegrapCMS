<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fold of an account's long list of movements: the statement's
 * PDF (includes/erp/statement_pdf.php) and the reconciliation letter
 * (includes/erp/reconciliation.php) leave out the same rows, and say the same
 * of them, just under, at, just over and far over the limit.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/erp_reconciliation_two_sums_test.php');

// Both papers of an account with $payments invoices of 1.00 and then $deposits
// deposits of 0.10, as [movements listed, the first of them, the last of them,
// the opening balance, the closing balance, the lines of words between them,
// the note under the table].
//
// The expected values were taken while each paper had a fold of
// its own.
function erp_statement_fold_test_papers($cases)
{
	return erp_reconciliation_two_sums_run('$cases = ' . var_export($cases, true) . ";\n" . <<<'PHP'
$code = preg_replace('/^<\?php/', '', (string) file_get_contents($pg_dir . '/includes/erp/statement_pdf.php'));
eval(str_replace(array("date('Y-m-d')", "lang(array('info' => ''))"), array('TODAY', "'en'"), $code));
foreach (array('tax_office', 'address', 'district', 'city', 'country_code', 'postcode') as $column) { $pdo->exec("ALTER TABLE erp_accounts ADD COLUMN " . $column . " DEFAULT ''"); }

function paper_told($movements, $opening, $closing, $note)
{
	$listed = array();
	$between = array();
	foreach ($movements as $row) {
		if (!empty($row['heading'])) { $between[] = $row['description'] . ' ' . $row['balance']; continue; }
		$listed[] = $row['debit'] . '/' . $row['credit'] . ' ' . $row['balance'];
	}
	return array(count($listed), $listed[0], end($listed), $opening, $closing, $between, $note);
}

foreach ($cases as $name => $case) {
	$pdo->exec('DELETE FROM erp_account_transactions');
	$pdo->beginTransaction();
	$add = $pdo->prepare("INSERT INTO erp_account_transactions (account_id, doc_date, kind, direction, amount, currency, exchange_rate, amount_base, doc_type, doc_id, description, held_deposit) VALUES (6, ?, ?, ?, ?, 'GBP', 1, ?, ?, ?, '', ?)");
	for ($i = 1; $i <= $case[0]; $i++) { $add->execute(array('2026-02-01', 'invoice', 'debit', 100, 100, 'invoice', $i, 0)); }
	for ($i = 1; $i <= $case[1]; $i++) { $add->execute(array('2026-03-01', 'collection', 'credit', 10, 10, 'collection', $i, 1)); }
	$pdo->commit();
	$letter = erp_reconciliation_data(6, array('from' => '2026-01-01'));
	$sheet = erp_statement_pdf_data(6, '2026-01-01', '');
	$answers[$name] = array(
		'letter' => paper_told($letter['movements'], $letter['letter']['opening_balance'], $letter['letter']['closing_balance'], $letter['letter']['folded_sentence']),
		'sheet' => paper_told($sheet['movements'], $sheet['statement']['opening_balance'], $sheet['statement']['closing_balance'], $sheet['statement']['folded_sentence']),
	);
}

PHP
	);
}

function erp_statement_fold_test_is($expected)
{
	$run = erp_statement_fold_test_papers(array_map(function ($case) { return array($case[0], $case[1]); }, $expected));

	if ($run === null) {
		return;
	}

	foreach ($expected as $name => $case) {
		pg_assert_same($case[2], $run[$name]['letter'], 'the letter, ' . $name);
		pg_assert_same($case[2], $run[$name]['sheet'], 'the statement, ' . $name);
	}
}

function erp_statement_fold_test_note($payments, $deposits)
{
	return trim((($payments > 0) ? 'The opening balance includes ' . $payments . ' earlier movement(s) in this period that are not listed. ' : '')
		. (($deposits > 0) ? 'The line of the deposits includes ' . $deposits . ' earlier movement(s) in this period that are not listed.' : ''));
}

function test_erp_statement_fold_of_both_papers()
{
	erp_statement_fold_test_is(array(
		'399 rows' => array(399, 0, array(399, '£1.00/ £1.00', '£1.00/ £399.00', '£0.00', '£399.00', array(), '')),
		'400 rows' => array(400, 0, array(400, '£1.00/ £1.00', '£1.00/ £400.00', '£0.00', '£400.00', array(), '')),
		'401 rows' => array(401, 0, array(400, '£1.00/ £2.00', '£1.00/ £401.00', '£1.00', '£401.00', array(), erp_statement_fold_test_note(1, 0))),
		'2,000 rows' => array(2000, 0, array(400, '£1.00/ £1,601.00', '£1.00/ £2,000.00', '£1,600.00', '£2,000.00', array(), erp_statement_fold_test_note(1600, 0))),
	));
}

function test_erp_statement_fold_of_both_papers_with_deposits()
{
	$owed = 'Total owed, without the deposits ';
	$held = 'Deposits held before the movements below ';

	erp_statement_fold_test_is(array(
		'399 rows' => array(199, 200, array(399, '£1.00/ £1.00', '/£0.10 £179.00', '£0.00', '£179.00', array($owed . '£199.00'), '')),
		'400 rows' => array(200, 200, array(400, '£1.00/ £1.00', '/£0.10 £180.00', '£0.00', '£180.00', array($owed . '£200.00'), '')),
		'401 rows' => array(200, 201, array(400, '£1.00/ £1.00', '/£0.10 £179.90', '£0.00', '£179.90', array($owed . '£200.00', $held . '£199.90'), erp_statement_fold_test_note(0, 1))),
		'401 rows, one deposit' => array(400, 1, array(400, '£1.00/ £2.00', '/£0.10 £399.90', '£1.00', '£399.90', array($owed . '£400.00'), erp_statement_fold_test_note(1, 0))),
		'2,000 rows' => array(1000, 1000, array(400, '£1.00/ £801.00', '/£0.10 £900.00', '£800.00', '£900.00', array($owed . '£1,000.00', $held . '£920.00'), erp_statement_fold_test_note(800, 800))),
	));
}
