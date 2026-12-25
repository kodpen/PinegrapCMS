<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an expense whose whole amount is tax, paid at customs (the import
 * VAT or GST on a paper with no goods on it): net 0, the tax is the total,
 * taken only with its tick; its own line in the tax report and the
 * accountant's workbook, the API's write, read and dry run, no repeat.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/products.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php');

// What tests/helpers/expense_tax_only_run.php answers for a store of $base
// naming its tax $tax_name; null when PHP cannot be started.
function erp_expense_tax_only_test_run($base, $tax_name = '')
{
	static $runs = array();

	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	if (!isset($runs[$base . $tax_name])) {
		$lines = array();
		$code = 1;
		@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/expense_tax_only_run.php') . ' ' . escapeshellarg($base)
			. (($tax_name !== '') ? ' ' . escapeshellarg($tax_name) : '') . ' 2>&1', $lines, $code);
		$answer = json_decode(implode("\n", $lines), true);
		pg_assert_true(is_array($answer), $base . ': the run answers: ' . substr(implode("\n", $lines), 0, 600));
		$runs[$base . $tax_name] = is_array($answer) ? $answer : null;
	}

	return $runs[$base . $tax_name];
}

function test_erp_expense_tax_only_figures()
{
	$parts = function ($figures) { return array($figures['net'], $figures['tax'], $figures['total'], $figures['error'], $figures['field']); };

	pg_assert_same(array(0, 200000, 200000, '', ''), $parts(erp_expense_figures(200000, true, 20, null, 1, '', true)), 'all of it is tax');
	pg_assert_same(array(0, 200000, 200000, '', ''), $parts(erp_expense_figures(200000, false, 5, 200000, 1, '', true)), 'typed as the tax too');
	pg_assert_same(array(0, 199900, 199900, '', ''), $parts(erp_expense_figures(199900, true, 10, null, 100, 'JPY', true)), 'whole yen');
	pg_assert_same(array(0, 1234567, 1234567, '', ''), $parts(erp_expense_figures(1234567, true, 7.5, null, 1, '', true)), 'a rate with a fraction');

	foreach (array(0, 0.0, 0.0004) as $rate) {
		$refused = erp_expense_figures(200000, true, $rate, null, 1, '', true);
		pg_assert_same('tax_rate', $refused['field'], 'a rate of ' . $rate . ' marks the rate');
		pg_assert_contains(erp_tax_label('tax'), $refused['error'], 'and says why in the store\'s name of the tax');
	}
	pg_assert_same('tax_rate', erp_expense_figures(200000, true, 100, null, 1, '', true)['field']);
	pg_assert_same('amount', erp_expense_figures(0, true, 20, null, 1, '', true)['field'], 'a total of 0 is not one');
	pg_assert_same('tax_amount', erp_expense_figures(200000, true, 20, 33333, 1, '', true)['field'], 'another tax amount');
}

// The tick is the only way to a net of 0.
function test_erp_expense_tax_only_needs_its_tick()
{
	pg_assert_same('tax_amount', erp_expense_figures(200000, true, 20, 200000)['field']);
	pg_assert_same('tax_amount', erp_expense_figures(2, true, 20, 2)['field'], 'nor inside the rounding slack of a tiny receipt');
	pg_assert_same('tax_amount', erp_expense_figures(1, true, 20, 2)['field'], 'nor below it');
	pg_assert_same('tax_amount', erp_expense_figures(200, true, 10, 200, 100, 'JPY')['field'], 'nor of two yen');
	pg_assert_same(array(100000, 20000), array_slice(array_values(erp_expense_figures(120000, true, 20)), 0, 2), 'an ordinary receipt is as it was');

	pg_assert_true(erp_expense_tax_only(array('net_amount' => '0', 'tax_amount' => '200000')));
	pg_assert_false(erp_expense_tax_only(array('net_amount' => '0', 'tax_amount' => '0')), 'a total of 0');
	pg_assert_false(erp_expense_tax_only(array('net_amount' => '1', 'tax_amount' => '0', 'net_base' => '0', 'tax_base' => '0')), 'a net too small in the home currency');
}

function test_erp_expense_tax_only_api()
{
	$run = erp_expense_tax_only_test_run('TRY');
	if ($run === null) { return; }

	pg_assert_same(array(0, 200000, 200000, true), array($run['dry']['detail']['net_amount'], $run['dry']['detail']['tax_amount'], $run['dry']['detail']['total_amount'], $run['dry']['detail']['tax_only']), 'the dry run');
	pg_assert_same('tax_rate', $run['refused_rate']['field']);
	pg_assert_same($run['refused_rate'], $run['dry_rate'], 'a dry run answers the same refusal');
	pg_assert_same('tax_amount', $run['refused_plain']['field'], 'without the mark it is refused');
	pg_assert_same(0, $run['stored_after_refusals']);

	foreach (array('created', 'read') as $answer) {
		pg_assert_same(array(0, 200000, 200000, true, true, 'IM-77'), array($run[$answer]['net_amount'], $run[$answer]['tax_amount'], $run[$answer]['total_amount'],
			$run[$answer]['tax_only'], $run[$answer]['tax_deductible'], $run[$answer]['document_no']), $answer);
	}
	pg_assert_same(array(100000, 20000, false), array($run['ordinary']['net_amount'], $run['ordinary']['tax_amount'], $run['ordinary']['tax_only']));
	pg_assert_same(array(0, 405041, 405041, true), array($run['foreign']['net_base'], $run['foreign']['tax_base'], $run['foreign']['total_base'], $run['foreign']['tax_only']), 'at the day\'s rate');

	pg_assert_same(array(0, 300000, true), array($run['changed']['net_amount'], $run['changed']['tax_amount'], $run['changed']['tax_only']), 'a new amount keeps the mark');
	pg_assert_same(array(0, 300000, 'November'), array($run['words_only']['net_amount'], $run['words_only']['tax_amount'], $run['words_only']['description']));
	pg_assert_same('tax_rate', $run['refused_change']['field']);
	pg_assert_same(array(250000, 50000, false), array($run['taken_off']['net_amount'], $run['taken_off']['tax_amount'], $run['taken_off']['tax_only']));
	pg_assert_same(array(0, 120000, true), array($run['put_on']['net_amount'], $run['put_on']['tax_amount'], $run['put_on']['tax_only']));
}

function test_erp_expense_tax_only_copy_and_repeat()
{
	$run = erp_expense_tax_only_test_run('TRY');
	if ($run === null) { return; }

	pg_assert_same(array('', '0', '200000'), $run['copy'], 'its figures are written again');
	pg_assert_false($run['repeat']['success']);
	pg_assert_contains('cannot repeat', $run['repeat']['error']);

	pg_assert_same(array(), erp_expense_recurrence_changes(array('net_amount' => 0, 'tax_amount' => 500, 'total_amount' => 500, 'currency' => 'TRY', 'supplier' => 'Customs'),
		array('status' => 'active', 'currency' => 'TRY', 'supplier' => 'Landlord', 'amount' => 100)), 'nor does it reach a repeat of its family');
}

// The line stands beside the rate's own expenses, in the store's tax name.
function test_erp_expense_tax_only_report_line()
{
	foreach (array(array('TRY', '', 'VAT', 40.5), array('AUD', 'GST', 'GST', 40.5), array('JPY', '', 'VAT', 40.5)) as $case) {
		$run = erp_expense_tax_only_test_run($case[0], $case[1]);
		if ($run === null) { return; }

		$lines = array_map(function ($line) { return array($line['key'], (float) $line['rate'], !empty($line['import']), $line['net'], $line['documents']); }, $run['rates']);
		pg_assert_same(array(
			array('expense', 10.0, false, 100000, 1),
			array('expense', 20.0, false, 100000, 1),
			array('expense', 20.0, true, 0, 3),
		), $lines, $case[0]);

		$import = $run['rates'][2]['tax_amount'];
		pg_assert_true($import > 800000, $case[0] . ': two of 2,000 and the foreign one');
		pg_assert_same($import + 20000 + 10000, $run['deductible'], $case[0] . ': the total is the lines\'');
		pg_assert_same(array(false, false, true), array_column($run['api_rates'], 'at_import'), 'the API tells the lines apart');

		if (is_array($run['workbook'])) {
			$book = implode("\n", $run['workbook']);
			pg_assert_contains($case[2] . ' paid at import', $book, $case[0] . ': the workbook');
			pg_assert_contains('IM-77', $book, 'with the paper\'s number');
		}

		$sheet = array_map(function ($row) { return array_slice($row, 1, 4); }, array_slice($run['pack_vat'], 0, 3));
		pg_assert_same(array($case[2], $case[2], $case[2] . ' paid at import'), array_column($sheet, 0), $case[0] . ': the accountant\'s sheet has the same split');
		pg_assert_same($import, $run['pack_vat'][2][5]);
		pg_assert_same(array('2026-11-05', 'IM-77', 0), array($run['pack_expense'][0], $run['pack_expense'][5], $run['pack_expense'][7]), 'and the paper\'s date and number');
	}
}

function test_erp_expense_tax_only_screens()
{
	$read = function ($file) { return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file); };

	pg_assert_contains('h(erp_vat_tax_name($item))', $read('erp_vat_report.php'), 'the report names the line');

	$form = $read('add_erp_expense.php');
	pg_assert_contains("'name' => 'tax_only'", $form);
	pg_assert_contains("'tax_only' => ((string) \$liveform->get_field_value('tax_only') !== ''),", $form, 'the form posts the tick');
	pg_assert_contains("erp_expense_tax_only(\$existing)", $form, 'a change reads it from the figures');
}
