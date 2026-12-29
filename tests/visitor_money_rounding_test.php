<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a price converted to the visitor's currency: the page's script
 * (software_format_money() in frontend.src.js, visitorMoney() of the express
 * order widget) rounds a half to the same hundredth as the server's
 * number_format(). 12.70 at a rate of 0.85 was printed as 10.80 and drawn
 * again as 10.79 once the script wrote it. The scripts run under Node.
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

// What pg_money_format_json() tells the page about this PHP.
function visitor_money_rounding_test_float_halves()
{
	return number_format(200.5 * 0.85, 2, '.', '') === '170.42';
}

// The money functions of the storefront script, or of its hand-kept twin.
function visitor_money_rounding_test_functions($file = 'frontend.src.js')
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($source, 'function software_number_separator(');
	$end = strpos($source, 'function software_parse_money(');

	return (($start !== false) && ($end > $start)) ? substr($source, $start, $end - $start) : '';
}

// $script run under Node with $cases as "cases"; what it returns for each
// case. Null without Node.
function visitor_money_rounding_test_run($script, array $cases)
{
	if (!function_exists('exec') || (trim((string) @shell_exec('node --version 2>/dev/null')) === '')) {
		return null;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgmoney');
	file_put_contents($file, 'var cases = ' . json_encode($cases) . ";\n" . $script);
	$lines = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $status);
	unlink($file);
	$read = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($read), 'the script ran: ' . implode("\n", array_slice($lines, 0, 5)));

	return is_array($read) ? $read : array();
}

// Prices of 10.00 to 210.00 at rates a shop keeps: array(cents, rate).
function visitor_money_rounding_test_cases()
{
	$cases = array();

	foreach (array(1, 0.85, 0.925, 1.05, 0.5, 0.0215, 154.5, 1.17234567) as $rate) {
		for ($cents = 1000; $cents <= 21000; $cents += 10) {
			$cases[] = array($cents, $rate);
		}
	}

	return $cases;
}

// The first case the script wrote otherwise than the server, '' for none.
function visitor_money_rounding_test_first_other(array $cases, array $written)
{
	foreach ($cases as $index => $case) {
		$server = number_format($case[0] / 100 * $case[1], 2);

		if ($server !== ($written[$index] ?? null)) {
			return $case[0] . ' at ' . $case[1] . ': server ' . $server . ', script ' . json_encode($written[$index] ?? null);
		}
	}

	return '';
}

function test_visitor_money_rounding_the_page_writes_what_the_server_writes()
{
	$cases = visitor_money_rounding_test_cases();
	$format = array('decimal' => '.', 'thousands' => ',', 'float_halves' => visitor_money_rounding_test_float_halves());

	foreach (array('frontend.src.js', 'frontend.min.js') as $file) {
		$written = visitor_money_rounding_test_run('var software_money_format = ' . json_encode($format) . ";\n" . visitor_money_rounding_test_functions($file)
			. 'console.log(JSON.stringify(cases.map(function (c) { return software_format_money(c[0] / 100 * c[1], ""); })));', $cases);

		if ($written !== null) {
			pg_assert_same('', visitor_money_rounding_test_first_other($cases, $written), $file);
		}
	}
}

function test_visitor_money_rounding_on_both_kinds_of_php()
{
	// 200.50 at 0.85 is 170.425 on paper and a float just under it: PHP 8.4
	// and later round the float, earlier ones its first 15 digits.
	$float = array('decimal' => '.', 'thousands' => ',', 'float_halves' => true);
	$digits = array('float_halves' => false) + $float;

	foreach (array('frontend.src.js', 'frontend.min.js') as $file) {
		$script = visitor_money_rounding_test_functions($file)
			. 'var software_money_format; console.log(JSON.stringify(cases.map(function (c) { software_money_format = c[0]; return software_format_money(c[1], ""); })));';
		$written = visitor_money_rounding_test_run($script, array(
			array($float, 200.5 * 0.85),
			array($digits, 200.5 * 0.85),
			array($float, 12.7 * 0.85),
			array($digits, 12.7 * 0.85),
			array($float, 0.29),
			array($digits, 0.29),
			array($float, -12.7 * 0.85),
			array($float, -0.004),
		));

		if ($written !== null) {
			pg_assert_same(array('170.42', '170.43', '10.80', '10.80', '0.29', '0.29', '-10.80', '0.00'), $written, $file);
		}
	}
}

function test_visitor_money_rounding_the_express_order_summary()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php');
	pg_assert_same(1, preg_match('/\n    function visitorMoney\(cents\) \{.*?\n    \}\n/s', $source, $match), 'the widget script has visitorMoney()');
	$cases = visitor_money_rounding_test_cases();
	$format = array('decimal' => '.', 'thousands' => ',', 'float_halves' => visitor_money_rounding_test_float_halves());
	$written = visitor_money_rounding_test_run('var rate, software_money_format = ' . json_encode($format) . ";\n" . visitor_money_rounding_test_functions() . $match[0]
		. 'function moneyRate() { return rate; } function formatCost(amount) { return software_format_money(amount, ""); }'
		. 'console.log(JSON.stringify(cases.map(function (c) { rate = c[1]; return visitorMoney(c[0]); })));', $cases);

	if ($written !== null) {
		pg_assert_same('', visitor_money_rounding_test_first_other($cases, $written));
	}
}

function test_visitor_money_rounding_the_page_is_told_how_the_server_rounds()
{
	pg_assert_true(strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php'), "'float_halves' => number_format(200.5 * 0.85, 2, '.', '') === '170.42',") !== false, 'software_money_format carries it');
}
