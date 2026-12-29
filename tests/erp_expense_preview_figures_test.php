<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the net and the tax the Add Expense form shows while it is filled
 * in: figures() of its script works them out as erp_expense_figures() does,
 * with the rate at the three decimals it is kept with. 12.45 at 8.8755 was
 * shown with 1.10 of tax and saved with 1.11. The script runs under Node.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php');

// What $script prints as JSON under Node; null without Node.
function erp_expense_preview_figures_test_run($script)
{
	if (!function_exists('exec') || (trim((string) @shell_exec('node --version 2>/dev/null')) === '')) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgscreen');
	file_put_contents($file, $script);
	$lines = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $status);
	unlink($file);
	$read = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($read), 'the script ran: ' . implode("\n", array_slice($lines, 0, 5)));

	return is_array($read) ? $read : array();
}

function test_erp_expense_preview_figures_are_the_saved_ones()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_erp_expense.php');
	pg_assert_same(1, preg_match('/\n    function keptRate\(percent\) \{.*?\n    function figures\(.*?\n    }\n/s', $source, $match), 'the form has figures()');
	$cases = array();
	$expected = array();

	foreach (array(0, 1, 8, 8.8755, 7.0005, 10, 18.5, 20, 20.0004, 33.3333) as $rate) {
		foreach (array(true, false) as $included) {
			foreach (array(1, 100) as $unit) {
				for ($amount = 100; $amount <= 60000; $amount += ($unit === 100) ? 700 : 145) {
					$saved = erp_expense_figures($amount, $included, $rate, null, $unit);
					$cases[] = array($amount, $included, $rate, null, $unit);
					$expected[] = array($saved['net'], $saved['tax']);
				}
			}
		}
	}

	$shown = erp_expense_preview_figures_test_run($match[0] . 'console.log(JSON.stringify(' . json_encode($cases) . '.map(function (c) { return figures.apply(null, c); })));');

	if ($shown === null) {
		return;
	}

	$other = 0;
	$first = '';

	foreach ($cases as $index => $case) {
		if ($expected[$index] !== ($shown[$index] ?? null)) {
			$other++;
			$first = ($first === '') ? json_encode(array($case, $expected[$index], $shown[$index] ?? null)) : $first;
		}
	}

	pg_assert_same(array(0, ''), array($other, $first));
}

function test_erp_expense_preview_figures_no_tax_only_at_a_rate_kept_as_zero()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_erp_expense.php');
	pg_assert_true(erp_expense_figures(1000, true, 0.0004, null, 1, '', true)['error'] !== '', 'the save refuses it');
	pg_assert_true(strpos($source, '(allTax && !(keptRate(percent) > 0))') !== false, 'the preview shows no figure for it');
}
