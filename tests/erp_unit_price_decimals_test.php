<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a typed price with more than two decimals in the ERP: 0.085 for
 * a word is refused by name and never read as 85.00.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/price_lists.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');

// Three or more digits behind a mark that cannot group are decimals.
function test_erp_kurus_reads_a_long_fraction_as_decimals()
{
	foreach (array('0.085' => 8, '0,085' => 8, '.085' => 8, '0.850' => 85, '0,0850' => 8, '12.3456' => 1234, '1234.567' => 123456, '1.234,567' => 123456, '1,234.567' => 123456, '-0.125' => -12) as $typed => $kurus) {
		pg_assert_same($kurus, erp_kurus((string) $typed), (string) $typed);
	}
}

// Whatever can group thousands still does, in lakhs too.
function test_erp_kurus_keeps_grouping()
{
	foreach (array('1.234' => 123400, '1,234' => 123400, '12.345' => 1234500, '1,234,567' => 123456700, '1.234.567' => 123456700, '1,23,456' => 12345600, '1.234,56' => 123456, '1,234.5' => 123450, '85' => 8500) as $typed => $kurus) {
		pg_assert_same($kurus, erp_kurus((string) $typed), (string) $typed);
	}
}

// A price that would lose a decimal is refused with the figure in it.
function test_erp_price_decimals_refusal_names_the_figure()
{
	$mark = pg_number_separators()['decimal'];

	foreach (array('0.085', '0,085', '€0.085', '0.0850', '12.3456', '1.234,567') as $typed) {
		$refusal = erp_price_decimals_refusal('Line 1: unit price', $typed, 'EUR');
		pg_assert_true($refusal !== '', $typed);
		pg_assert_true(strpos($refusal, 'Line 1: unit price') === 0, $refusal);
	}

	pg_assert_true(strpos(erp_price_decimals_refusal('X', '0.085', 'EUR'), '0' . $mark . '085') !== false);
}

// Zeros behind the second decimal lose nothing; whole and grouped figures pass.
function test_erp_price_decimals_refusal_lets_the_rest_pass()
{
	foreach (array('', '0', '85', '8.50', '8,5', '0.850', '0,0800', '1.234,56', '1,234,567', '1.085', '1,085', 85, 8.5) as $typed) {
		pg_assert_same('', erp_price_decimals_refusal('X', $typed, 'EUR'), (string) $typed);
	}
}

// A currency counted in thousandths keeps its own sentence.
function test_erp_price_decimals_refusal_of_a_dinar()
{
	pg_assert_same(pg_money_thousandth_refusal('X', '0.085', 'KWD'), erp_price_decimals_refusal('X', '0.085', 'KWD'));
}

// An account's own price takes four decimals, and is held to the same rule past them.
function test_erp_account_price_refuses_a_fifth_decimal()
{
	pg_assert_true(erp_account_price_terms_read(array('price' => '0.07901', 'discount' => ''))['error'] !== '');
	pg_assert_true(erp_account_price_terms_read(array('price' => '0.07901', 'discount' => ''), 0)['error'] !== '');
	pg_assert_same('', erp_account_price_terms_read(array('price' => '0.079', 'discount' => ''), 0)['error']);
	pg_assert_same(7900, erp_account_price_terms_read(array('price' => '79.00', 'discount' => ''), 0)['price']);
}

// The three doors a price is typed at ask the rule.
function test_erp_price_doors_ask_the_decimals_rule()
{
	foreach (array('includes/erp/invoice_form.php', 'includes/erp/price_lists.php', 'includes/workspace/task_time_rates.php') as $file) {
		pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), 'erp_price_decimals_refusal(') !== false, $file);
	}
}

// The editor reads the figure as the server does.
function test_erp_editor_reads_a_long_fraction_as_the_server()
{
	$node = trim((string) shell_exec('command -v node 2>/dev/null'));

	if ($node === '') {
		return;
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js');
	$cut = function ($name) use ($source) {
		$from = strpos($source, '    function ' . $name . '(');
		pg_assert_true($from !== false, $name);

		return substr($source, $from, strpos($source, "\n    }\n", $from) + 7 - $from);
	};
	$script = 'var window = {}; ' . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_typed_amount.js')
		. "\nvar decimalMark = '.'; function currentCurrency() { return 'EUR'; } function countsThousandths() { return false; }\n"
		. $cut('longFraction') . $cut('parseKurus') . $cut('priceTooFine')
		. "\nconsole.log(JSON.stringify(['0.085', '0,850', '1234.567', '1.234', '1,234,567', '1.234,56'].map(parseKurus)"
		. ".concat(['0.085', '0.850', '1.234,56', '1.085'].map(priceTooFine))));";
	$file = tempnam(sys_get_temp_dir(), 'pg_editor_');
	file_put_contents($file, $script);
	$answer = json_decode(trim((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1')), true);
	unlink($file);

	pg_assert_same(array(8, 85, 123456, 123400, 123456700, 123456, true, false, false, false), $answer);
}
