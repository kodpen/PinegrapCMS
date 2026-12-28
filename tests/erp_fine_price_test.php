<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an ERP price finer than a hundredth (includes/erp/money.php,
 * the erp_price_*() functions): how it is typed, kept in two columns, read
 * back from a row, multiplied by a quantity and written, on a site that
 * writes a decimal point and on one that writes a comma. The line editor's
 * script (assets/js/erp_invoice_editor.js) runs under Node on the same cases.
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

// What a box holds => its exact price, per decimal mark of the site; null is
// refused.
function erp_fine_price_typed_cases($mark)
{
	$cases = array(
		'0.085' => '0.085', '0,085' => '0.085', '.085' => '0.085', '0.0850' => '0.085', '0.08500000' => '0.085',
		'0.0085' => '0.0085', '0,0001' => '0.0001', '0.005' => '0.005', '-0.005' => '-0.005', '-0,0' => '0',
		'0.00001' => null, '0,08501' => null, '1.234,56789' => null, '12.3456' => '12.3456', '1234.567' => '1234.567',
		'1.234,567' => '1234.567', '1,234.567' => '1234.567', '1.234,5' => '1234.5', '1,234,567' => '1234567',
		'1.234.567' => '1234567', '1.10' => '1.1', '5' => '5', '007' => '7', '5,' => '5', '8.50' => '8.5',
		'' => '0', '   ' => '0', '0' => '0', 'abc' => null, '12abc' => null, '1e3' => null, '.' => null, '-' => null, '--5' => null,
		"1\u{00A0}250,5" => '1250.5', "1\u{202F}250,125" => '1250.125', ' 0,085 ' => '0.085', '€0.085' => '0.085', '0,085 TL' => '0.085',
		'€-5' => '-5', '99999999999999999999' => '99999999999999999999',
	);

	// A lone mark that can group thousands is settled by the site.
	$cases['1.085'] = ($mark === '.') ? '1.085' : '1085';
	$cases['1,085'] = ($mark === '.') ? '1085' : '1.085';
	$cases['-1.085'] = ($mark === '.') ? '-1.085' : '-1085';

	return $cases;
}

// Exact price, quantity, the line's amount in hundredths.
function erp_fine_price_total_cases()
{
	return array(
		array('0.085', 8430, 71655), array('0.0085', 10000, 8500), array('0.0001', 1, 0), array('0.0001', 50, 1), array('0.0001', 49, 0),
		array('0.005', 1, 1), array('-0.005', 1, -1), array('0.0049', 1, 0), array('-0.0049', 1, 0), array('-0.085', 8430, -71655),
		array('0.085', -2, -17), array('13.1', 1.15, 1507), array('3.45', 2.3, 794), array('1.0015', 0.3333, 33), array('0.0125', 2.4, 3),
		array('0.0125', 0.4, 1), array('0.0125', 0.3999, 0), array('1250', 3, 375000), array('0', 5, 0), array('0.085', 0, 0),
		array('999999.9999', 1234.5678, 123456779988), array('10000000000000', 1, 1000000000000000),
	);
}

// Exact price, currency, its figure where a point is written, and in a box.
function erp_fine_price_written_cases()
{
	return array(
		array('0.085', 'EUR', '0.085', '0.085'), array('0.0085', 'EUR', '0.0085', '0.0085'), array('1.1', 'EUR', '1.10', '1.10'),
		array('5', 'EUR', '5.00', '5.00'), array('0', 'EUR', '0.00', '0.00'), array('1234.567', 'EUR', '1,234.567', '1234.567'),
		array('1234567', 'EUR', '1,234,567.00', '1234567.00'), array('-0.085', 'EUR', '-0.085', '-0.085'), array('-5', 'EUR', '-5.00', '-5.00'),
		array('1250', 'JPY', '1,250', '1250'), array('0.5', 'JPY', '0.50', '0.50'), array('0.085', 'JPY', '0.085', '0.085'),
		array('1.25', 'KWD', '1.250', '1.250'), array('1.255', 'KWD', '1.255', '1.255'), array('0.0085', 'KWD', '0.0085', '0.0085'), array('3', 'KWD', '3.000', '3.000'),
	);
}

// A value written into PHP source, single quotes and arrays alone.
function erp_fine_price_code($value)
{
	return 'json_decode(' . var_export(json_encode($value), true) . ', true)';
}

// Runs $code in a fresh PHP of a site that writes 1,234.56 as $sample, with
// $cases; returns what it puts in $out.
function erp_fine_price_site($sample, $cases, $code)
{
	$script = '<?php
define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
define("PG_ERP_ENTRY", true);
define("BASE_CURRENCY_CODE", "EUR");
define("BASE_CURRENCY_SYMBOL", "€");
$sample = ' . var_export($sample, true) . ';
function lang($text) { global $sample; if ($text === "1,234.56") { return $sample; } return is_array($text) ? str_replace(array("{var:1}", "{var:2}", "{var:3}"), (array) $text["vars"], $text["string"]) : $text; }
function db_items($sql) { return array(array("code" => "JPY", "symbol" => "¥")); }
require_once PG_FUNCTIONS_DIR . "/includes/fn/order_currency.php";
require_once PG_FUNCTIONS_DIR . "/includes/fn/ecommerce.php";
require_once PG_FUNCTIONS_DIR . "/includes/erp/money.php";
$cases = ' . erp_fine_price_code($cases) . ';
$out = array();
' . $code . '
echo "\n@@" . json_encode($out);';
	$file = tempnam(sys_get_temp_dir(), 'pgfine');
	file_put_contents($file, $script);
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);
	$text = implode("\n", $lines);
	$at = strrpos($text, '@@');
	pg_assert_true($at !== false, 'the site answered: ' . substr($text, 0, 600));

	return json_decode(substr($text, (int) $at + 2), true);
}

// Runs $code in Node over the editor's own functions; returns what it puts in
// out, null without Node.
function erp_fine_price_editor($mark, $cases, $code)
{
	$node = trim((string) shell_exec('command -v node 2>/dev/null'));

	if ($node === '') {
		return null;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js');
	$functions = '';

	foreach (array('countsThousandths', 'decimalUnits', 'multiplyUnits', 'typedPrice', 'priceLineTotal', 'priceText', 'priceInput', 'currentStep', 'figureText', 'formatMoney') as $name) {
		$from = strpos($source, '    function ' . $name . '(');
		pg_assert_true($from !== false, $name);
		$functions .= substr($source, (int) $from, strpos($source, "\n    }\n", (int) $from) + 7 - (int) $from);
	}

	pg_assert_same(1, preg_match('/^    var priceDecimals = \d+;$/m', $source, $limit));

	$script = 'var window = {}; var document = { documentElement: { lang: "en" } };'
		. 'window = globalThis; document.addEventListener = function () {};'
		. pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_typed_amount.js') . "\n" . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_price_box.js') . "\n" . $limit[0]
		. "\nvar decimalMark = " . json_encode($mark) . '; var priceMarks = { decimal: decimalMark, thousands: decimalMark === "." ? "," : ".", places: priceDecimals }; var currency = "EUR"; function currentCurrency() { return currency; }'
		. 'var currencySteps = { JPY: 100 }; var currencyThousandths = ["KWD"];'
		. $functions
		. "\nvar cases = " . json_encode($cases) . "; var out = [];\n" . $code . "\nconsole.log(JSON.stringify(out));";
	$file = tempnam(sys_get_temp_dir(), 'pgfine');
	file_put_contents($file, $script);
	$answer = trim((string) shell_exec(escapeshellarg($node) . ' ' . escapeshellarg($file) . ' 2>&1'));
	unlink($file);
	$out = json_decode($answer, true);
	pg_assert_true(is_array($out), 'the editor answered: ' . substr($answer, 0, 600));

	return $out;
}

function test_erp_fine_price_typed_on_both_sides()
{
	foreach (array('.' => '1,234.56', ',' => '1.234,56') as $mark => $sample) {
		$cases = erp_fine_price_typed_cases($mark);
		$typed = array_map('strval', array_keys($cases));
		$server = erp_fine_price_site($sample, $typed, 'foreach ($cases as $typed) { $out[] = erp_price_typed($typed); }');
		$editor = erp_fine_price_editor($mark, $typed, 'cases.forEach(function (typed) { out.push(typedPrice(typed)); });');

		foreach (array_values($cases) as $key => $price) {
			pg_assert_same($price, $server[$key], 'server, ' . $mark . ': ' . $typed[$key]);

			if ($editor !== null) {
				pg_assert_same($price, $editor[$key], 'editor, ' . $mark . ': ' . $typed[$key]);
			}
		}
	}
}

// The editor's number reader answers as it did before it went over the text.
function test_erp_fine_price_typed_amount_twin_stays()
{
	$typed = array('100', '100,50', '1.250,00', '1.250', '0,025', '-5', '5,', '', 'abc', '-');
	$out = erp_fine_price_editor(',', $typed, 'cases.forEach(function (typed) { out.push(window.pgTypedAmount(typed, { decimal: "," })); });');

	if ($out !== null) {
		pg_assert_same(json_encode(array(100, 100.5, 1250, 1250, 0.025, -5, 5, null, null, null)), json_encode($out));
	}
}

function test_erp_fine_price_too_many_decimals_is_refused_by_name()
{
	$code = 'foreach ($cases as $typed) { $out[] = erp_price_decimals_refusal("Line 1: unit price", $typed, "EUR", true, ERP_PRICE_DECIMALS); }
		$out[] = erp_price_decimals_refusal("X", "0,00001", "KWD", false, ERP_PRICE_DECIMALS);
		$out[] = erp_price_decimals_refusal("X", "1,2555", "KWD", false, ERP_PRICE_DECIMALS);
		$out[] = erp_price_decimals_refusal("X", 0.00001, "EUR", false, ERP_PRICE_DECIMALS);';
	$out = erp_fine_price_site('1.234,56', array('0.08501', '0.0850', '0.0085', '8,50', '', 'abc'), $code);

	pg_assert_same('Line 1: unit price: 0,08501 has more than 4 decimals. Enter the price of 100 or 1,000 and divide the quantity by it.', $out[0]);
	pg_assert_same(array('', '', '', '', ''), array_slice($out, 1, 5));
	pg_assert_same(array('X: 0,00001 has more than 4 decimals.', '', 'X: 0,00001 has more than 4 decimals.'), array_slice($out, 6));
}

// The site's marks do not count in a machine's figure.
function test_erp_fine_price_decimal()
{
	foreach (array(array('1.085', '1.085'), array('0.0850', '0.085'), array('-0.00', '0'), array('1250', '1250'), array(5, '5'), array(0.085, '0.085'), array(1234567.89, '1234567.89'), array(0.0001, '0.0001'), array(-1.5, '-1.5'),
		array('0.00001', null), array(0.00001, null), array(1e-12, null), array(0.1 + 0.2, null), array('1,085', null), array('1e3', null), array('', null), array(null, null), array(true, null), array(array(), null), array(NAN, null), array(INF, null)) as $case) {
		pg_assert_same($case[1], erp_price_decimal($case[0]), json_encode($case[1]) . ' of ' . gettype($case[0]));
	}

	pg_assert_same('0.085', erp_price_typed(0.085), 'a number is no text of the site');
}

// The old column rounds half away from zero, the fine one is 0 when nothing
// is finer than a hundredth.
function test_erp_fine_price_pair_and_back()
{
	foreach (array(
		'0.085' => array(9, 85000), '0.0085' => array(1, 8500), '0.0001' => array(0, 100), '0.005' => array(1, 5000), '-0.005' => array(-1, -5000),
		'0.0049' => array(0, 4900), '-0.0049' => array(0, -4900), '0.995' => array(100, 995000), '1.255' => array(126, 1255000), '0.5' => array(50, 0),
		'1250' => array(125000, 0), '8.5' => array(850, 0), '-3.32' => array(-332, 0), '0' => array(0, 0), '0.000001' => array(0, 1), '12.345678' => array(1235, 12345678),
	) as $price => $pair) {
		$price = (string) $price;
		pg_assert_same(array('price' => $pair[0], 'fine' => $pair[1]), erp_price_pair($price), $price);

		// As the server returns them: numbers, or text on PHP 7.1.
		pg_assert_same($price, erp_price_exact(array('unit_price' => $pair[0], 'unit_price_fine' => $pair[1]), 'unit_price'), $price);
		pg_assert_same($price, erp_price_exact(array('avg_cost' => (string) $pair[0], 'avg_cost_fine' => (string) $pair[1]), 'avg_cost'), $price . ' as text');
	}

	foreach (array(null, '', 'abc', '1,5', '0.0000001') as $wrong) {
		pg_assert_same(array('price' => 0, 'fine' => 0), erp_price_pair($wrong), 'no price: ' . json_encode($wrong));
	}
}

// A writer that does not know the fine column changes the old one alone.
function test_erp_fine_price_old_column_wins_when_they_disagree()
{
	pg_assert_same('0.1', erp_price_exact(array('price' => 10, 'price_fine' => 85000), 'price'));
	pg_assert_same('0', erp_price_exact(array('price' => 0, 'price_fine' => 85000), 'price'));
	pg_assert_same('-0.09', erp_price_exact(array('price' => -9, 'price_fine' => 85000), 'price'), 'the sign counts');
	pg_assert_same('0.004', erp_price_exact(array('price' => 0, 'price_fine' => 4000), 'price'), 'they agree');
	pg_assert_same('0.09', erp_price_exact(array('price' => 9, 'price_fine' => 90000), 'price'));
}

function test_erp_fine_price_row_before_the_columns()
{
	foreach (array('unit_price', 'price', 'avg_cost', 'last_cost', 'unit_cost') as $column) {
		pg_assert_same('85', erp_price_exact(array($column => '8500'), $column), $column);
		pg_assert_same('0.09', erp_price_exact(array($column => 9, $column . '_fine' => null), $column), $column);
	}

	pg_assert_same('0', erp_price_exact(array(), 'price'));
}

function test_erp_fine_price_line_total_on_both_sides()
{
	$cases = erp_fine_price_total_cases();
	$editor = erp_fine_price_editor('.', $cases, 'cases.forEach(function (line) { out.push(priceLineTotal(line[0], line[1])); });');

	foreach ($cases as $key => $case) {
		$label = $case[0] . ' x ' . $case[1];
		pg_assert_same($case[2], intval(erp_price_line_total($case[0], $case[1])), $label);

		if ($editor !== null) {
			pg_assert_same($case[2], intval($editor[$key]), 'editor, ' . $label);
		}
	}

	pg_assert_same(716550, intval(erp_price_line_total('0.85', 8430)));
	pg_assert_same(0, erp_price_line_total(null, 5), 'a refused price has no amount');
}

// A price of whole hundredths comes to what it came to before, and a finer
// one to the exact product, worked here in whole numbers.
function test_erp_fine_price_line_total_of_many()
{
	mt_srand(20261225);
	$cases = array();

	for ($i = 0; $i < 3000; $i++) {
		$minor = mt_rand(-2000000, 2000000);
		$quantity = mt_rand(1, 90000000) / 10000;
		pg_assert_same(intval(erp_line_total($minor, $quantity)), intval(erp_price_line_total(erp_price_from_units($minor, 2), $quantity)), $minor . ' x ' . $quantity);

		$ten_thousandths = mt_rand(1, 9999999);
		$price = erp_price_from_units($ten_thousandths, 4);
		$units = mt_rand(1, 9999999);
		$expected = intdiv($ten_thousandths * $units + 500000, 1000000);
		pg_assert_same($expected, intval(erp_price_line_total($price, $units / 10000)), $price . ' x ' . ($units / 10000));
		$cases[] = array($price, $units / 10000, $expected);
	}

	$editor = erp_fine_price_editor('.', $cases, 'cases.forEach(function (line) { if (priceLineTotal(line[0], line[1]) !== line[2]) { out.push(line); } });');

	if ($editor !== null) {
		pg_assert_same(array(), $editor);
	}
}

// Six decimals, as a cost is kept, times a quantity of four.
function test_erp_fine_price_line_total_of_a_cost()
{
	pg_assert_same(8500, intval(erp_price_line_total('0.0085', '10000.0000')), '10,000 screws are worth 85.00');
	pg_assert_same(3333, intval(erp_price_line_total('0.333333', 100)));
	pg_assert_same(999999, intval(erp_price_line_total('99.999999', 99.9999)));
}

function test_erp_fine_price_largest_that_fits()
{
	pg_assert_true(erp_price_fits('0.085', 8430));
	pg_assert_true(erp_price_fits('10000000000000', 1), 'ERP_MAX_LINE_AMOUNT itself');
	pg_assert_false(erp_price_fits('10000000000001', 1));
	pg_assert_same(erp_line_amount_fits(1000000000000000, 1), erp_price_fits('10000000000000', 1));
	pg_assert_true(erp_price_fits('8999999999999.9999', 1));
	pg_assert_false(erp_price_fits('9000000000000.0001', 0.5), 'past what a fine column holds');
	pg_assert_true(erp_price_fits('9000000000001', 0.5), 'without a finer part it has no such limit');
	pg_assert_true(erp_price_fits('-8999999999999.9999', 1));
	pg_assert_false(erp_price_fits('99999999999999999999', 0), 'a price past ten times the cap is held at any quantity');
	pg_assert_false(erp_price_fits(str_repeat('9', 400), 0));
	pg_assert_false(erp_price_fits('0.0001', ERP_MAX_QUANTITY));
	pg_assert_false(erp_price_fits(null, 1), 'a refused price');

	$pair = erp_price_pair('8999999999999.9999');
	pg_assert_same(array('900000000000000', '8999999999999999900'), array((string) $pair['price'], (string) $pair['fine']));
	pg_assert_same('8999999999999.9999', erp_price_exact(array('price' => $pair['price'], 'price_fine' => $pair['fine']), 'price'));
	pg_assert_same('900000000000000', (string) erp_price_line_total('8999999999999.9999', 1));
}

function test_erp_fine_price_written_on_both_sides()
{
	$cases = erp_fine_price_written_cases();
	$code = 'foreach ($cases as $case) { $out[] = array(erp_price_text($case[0], $case[1]), erp_price_input($case[0], $case[1]), erp_price_typed(erp_price_input($case[0], $case[1]))); }';
	$point = erp_fine_price_site('1,234.56', $cases, $code);
	$comma = erp_fine_price_site('1.234,56', $cases, $code);
	$script = 'cases.forEach(function (one) { currency = one[1]; out.push([priceText(one[0]), priceInput(one[0]), typedPrice(priceInput(one[0]))]); });';
	$editors = array('.' => erp_fine_price_editor('.', $cases, $script), ',' => erp_fine_price_editor(',', $cases, $script));

	foreach ($cases as $key => $case) {
		$label = implode(' ', array_slice($case, 0, 2));
		pg_assert_same(array($case[2], $case[3], $case[0]), $point[$key], $label);
		pg_assert_same(array(strtr($case[2], '.,', ',.'), str_replace('.', ',', $case[3]), $case[0]), $comma[$key], $label . ', comma');

		foreach ($editors as $mark => $editor) {
			if ($editor !== null) {
				$box = erp_decimal_text($case[0], array('decimal' => $mark, 'thousands' => ($mark === '.') ? ',' : '.'), 2);
				$written = ($mark === '.') ? $case[2] : strtr($case[2], '.,', ',.');
				pg_assert_same(array($written . ' ' . $case[1], $box, $case[0]), $editor[$key], 'editor ' . $mark . ', ' . $label);
			}
		}
	}
}

// 1.085 goes into a box and comes back as itself wherever the site is.
function test_erp_fine_price_box_reads_back()
{
	$code = 'foreach ($cases as $price) { $out[] = erp_price_typed(erp_price_input($price, "EUR")); }';
	$prices = array('1.085', '12.345', '999.999', '1234.567', '0.5', '1000', '-1.085');

	foreach (array('1,234.56', '1.234,56', '1 234,56') as $sample) {
		pg_assert_same($prices, erp_fine_price_site($sample, $prices, $code), $sample);
	}
}

// With the sign, a price of whole hundredths prints as the ERP's amounts do.
function test_erp_fine_price_out()
{
	$code = 'foreach (array("EUR", "JPY", "KWD", "USD") as $currency) {
			foreach (array(0, 5, 850, 125000, -332) as $minor) { $out["same"][] = array(erp_money_out_currency($minor, $currency), erp_price_out(erp_price_from_units($minor, 2), $currency)); }
		}
		$out["fine"] = array(erp_price_out("0.085", "EUR"), erp_price_out("-0.085", "EUR"));
		$out["placed"] = array(pg_money_placed("0.085", "€", "", ""), pg_money_placed("0.085", "€", "", "-"));';
	$out = erp_fine_price_site('1,234.56', array(), $code);

	foreach ($out['same'] as $pair) {
		pg_assert_same($pair[0], $pair[1]);
	}

	pg_assert_same($out['placed'], $out['fine']);
}

function test_erp_fine_price_one_limit()
{
	pg_assert_same(4, ERP_PRICE_DECIMALS);
	pg_assert_contains('var priceDecimals = ' . ERP_PRICE_DECIMALS . ';', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js'));
}

// The totals under the lines are written with the marks of the boxes above
// them, not with the browser's idea of the page's language: a Spanish panel
// writes a point for the decimals in Mexico and a comma in Spain.
function test_erp_editor_totals_follow_the_sites_marks()
{
	$cases = array(array(290116, 'MXN'), array(-125050, 'MXN'), array(123456789, 'EUR'), array(330000, 'JPY'), array(330050, 'JPY'), array(1250, 'KWD'), array(0, 'EUR'));
	$code = 'cases.forEach(function (one) { out.push(formatMoney(one[0], one[1])); }); out.push(priceText("1250.085", "MXN"));';
	$point = array('2,901.16 MXN', '-1,250.50 MXN', '1,234,567.89 EUR', '3,300 JPY', '3,300.50 JPY', '12.500 KWD', '0.00 EUR', '1,250.085 MXN');
	$comma = array_map(function ($text) { return strtr($text, array('.' => ',', ',' => '.')); }, $point);

	foreach (array('.' => $point, ',' => $comma) as $mark => $expected) {
		$out = erp_fine_price_editor($mark, $cases, $code);

		if ($out !== null) {
			pg_assert_same($expected, $out, 'decimal mark ' . $mark);
		}
	}
}
