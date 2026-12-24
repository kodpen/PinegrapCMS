<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tax rate the Add Expense form's preview reads: rate() in the
 * form's script reads a typed rate the way the save does (erp_quantity_in()),
 * so the net, tax and total it shows are the ones saved. It read a comma
 * store's 8.5 as 85 and a point store's 1,5 as 15. The script runs here
 * under Node.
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

// rate() as the form's script defines it.
function erp_expense_rate_preview_test_function()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_erp_expense.php');

	if (!preg_match('/\n    function rate\(value\) \{.*?\n    }\n/s', $source, $match)) {
		return '';
	}

	return $match[0];
}

// rate() run under Node over each text with the store's decimal comma on or
// off; null without Node.
function erp_expense_rate_preview_test_read(array $texts, $comma)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgexp');

	if ($file === false) {
		return null;
	}

	$script = 'var comma = ' . ($comma ? 'true' : 'false') . ";\n"
		. erp_expense_rate_preview_test_function() . "\n"
		. 'console.log(JSON.stringify(' . json_encode($texts) . '.map(function (t) { var r = rate(t); return isNaN(r) ? null : r; })));' . "\n";
	file_put_contents($file, $script);

	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	$json = json_decode(implode("\n", $out), true);

	return is_array($json) ? $json : array();
}

function test_erp_expense_rate_preview_function_exists()
{
	pg_assert_true(erp_expense_rate_preview_test_function() !== '', 'the expense form script has rate()');
}

function test_erp_expense_rate_preview_reads_as_the_save_does()
{
	// Texts every store reads the same way, whatever its decimal mark.
	$cases = array('20' => 20.0, '8.5' => 8.5, '18,5' => 18.5, '1,5' => 1.5, '%20' => 20.0, '20 %' => 20.0, '0' => 0.0, '0,25' => 0.25, '0,385' => 0.385, '1234,385' => 1234.385);

	foreach ($cases as $text => $expected) {
		pg_assert_same($expected, erp_quantity_in((string) $text), 'the save reads ' . $text);
	}

	foreach (array(true, false) as $comma) {
		$result = erp_expense_rate_preview_test_read(array_map('strval', array_keys($cases)), $comma);

		if ($result === null) {
			return;
		}

		pg_assert_same(count($cases), count($result), 'rate() ran under Node');

		$i = 0;
		foreach ($cases as $text => $expected) {
			pg_assert_same($expected, isset($result[$i]) ? (float) $result[$i] : null, 'the preview reads ' . $text . ($comma ? ' on a comma store' : ' on a point store'));
			$i++;
		}
	}
}

function test_erp_expense_rate_preview_three_decimals_after_one_comma_follow_the_store()
{
	// 1,500 is one and a half where the comma is the decimal mark and
	// fifteen hundred where it is not, as erp_quantity_in() reads it.
	$comma = erp_expense_rate_preview_test_read(array('1,500'), true);
	$point = erp_expense_rate_preview_test_read(array('1,500'), false);

	if (($comma === null) || ($point === null)) {
		return;
	}

	pg_assert_same(1.5, isset($comma[0]) ? (float) $comma[0] : null, 'a comma store reads 1,500 as 1.5');
	pg_assert_same(1500.0, isset($point[0]) ? (float) $point[0] : null, 'a point store reads 1,500 as 1500');
}

function test_erp_expense_rate_preview_refuses_what_the_save_refuses()
{
	$result = erp_expense_rate_preview_test_read(array('yirmi', '-18', '2O'), true);

	if ($result === null) {
		return;
	}

	pg_assert_same(array(null, null, null), $result, 'a rate the save refuses reads as no number');
}
