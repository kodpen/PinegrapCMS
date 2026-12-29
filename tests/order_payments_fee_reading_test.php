<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the fee typed in Payment Received: the dialog's script reads it as
 * the save does (erp_kurus()). It read 0.080 as 80.00 and 1234.560 as
 * 1,234,560.00, said the fee was more than the sum and held the form back.
 * The script runs under Node.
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

// What $script prints as JSON under Node; null without Node.
function order_payments_fee_reading_test_run($script)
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

// The fee in hundredths the script reads for each text: the dialog's sum less
// what it says arrives.
function order_payments_fee_reading_test_read(array $texts, $decimals, $mark)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_payments_bulk.php');
	pg_assert_same(1, preg_match('/\n        var fee = function \(\) \{.*?\n        \};\n/s', $source, $match), 'the script has fee()');

	return order_payments_fee_reading_test_run('global.window = {};' . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_typed_amount.js') . '
		var data = {"data-decimals": "' . $decimals . '", "data-mark": "' . $mark . '", "data-sum": "900000000", "data-sample": "1,234,567.89", "data-over": "over"};
		var input = {value: "", getAttribute: function (name) { return data[name]; }, setCustomValidity: function () {}};
		var parts = {order_payments_fee: input, order_payments_fee_category: {}, order_payments_fee_shown: {}, order_payments_arrives: {}};
		var document = {getElementById: function (id) { return parts[id]; }};
		var body = {querySelectorAll: function () { return []; }};
		' . ($match[0] ?? '') . '
		console.log(JSON.stringify(' . json_encode($texts) . '.map(function (text) {
			input.value = text;
			fee();
			return Math.round(parseFloat(parts.order_payments_fee_shown.textContent.replace(/,/g, "")) * 100);
		})));');
}

function test_order_payments_fee_reading_as_the_save_reads_it()
{
	$texts = array('12.50', '12,5', '1,234', '1.234', '2500', '1.234,56', '1,234.56', '0.080', '0,080', '1234.560', '1.234,500', '1,234.500', '12.3456', '0.29', '');

	foreach (array('USD' => '2', 'KWD' => '3', 'JPY' => '0') as $currency => $decimals) {
		$expected = array();

		foreach ($texts as $text) {
			$expected[] = erp_kurus($text, $currency);
		}

		$read = order_payments_fee_reading_test_read($texts, $decimals, pg_number_separators()['decimal']);

		if ($read !== null) {
			pg_assert_same($expected, $read, $currency);
		}
	}
}
