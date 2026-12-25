<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that every box a shop price is typed in reads it the same way: the
 * same list of typed figures through the product screen, its variant table,
 * the list cells, the bulk edits, the Catalog Manager, a market's price, the
 * product file and /price, on a site that writes a decimal point and on one
 * that writes a comma.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/three_decimal_currencies_test.php');

// What each door makes of a text: hundredths, or 'no' for a refusal.
function one_reading_shop($base, $sample, $typed)
{
	return three_decimals_shop($base, $sample, '
require_once PG_FUNCTIONS_DIR . "/product_builder.php";
require_once PG_FUNCTIONS_DIR . "/includes/workspace/commands.php";
require_once PG_FUNCTIONS_DIR . "/includes/explorer/handle_catalog_edit.php";
require_once PG_FUNCTIONS_DIR . "/includes/explorer/handle_products_bulk.php";
$code = BASE_CURRENCY_CODE;
$or = function ($refusal, $minor) { return ($refusal !== "") ? "no" : (int) $minor; };
$markets = array(5 => array("name" => "Europe", "currency_code" => $code));
$out = array();
foreach (json_decode(' . var_export(json_encode($typed), true) . ') as $text) {
	$bulk = pg_explorer_bulk_price_value("increase", $text);
	$edit = pg_products_mass_price_value("2", $text);
	$quick = pg_explorer_catalog_quick_price($text);
	$posted = pg_market_prices_posted(array("market_price_drawn_5" => 1, "market_price_5" => $text, "market_price_was_5" => ""), $markets);
	$file = pg_products_import_row_prices(array("A-1", $text), array("price" => 1));
	$command = ws_command_parse_amount($text);
	$out[$text] = array(
		"box" => $or(pg_money_fraction_refusal("Price", pg_pb_price_to_cents($text), $code, null, $text), pg_pb_price_to_cents($text)),
		"variant" => $or(pg_pb_variant_prices_problem(array(array("name" => "A", "price" => $text))), pg_pb_price_to_cents($text)),
		"bulk" => $or(pg_products_mass_price_refusal("increase", $bulk, $text), round((float) $bulk)),
		"edit" => $or(pg_products_mass_price_refusal("2", $edit, $text), $edit),
		"quick" => ($quick === null) ? "no" : $or(pg_money_fraction_refusal("Price", $quick, $code, null, $text), $quick),
		"market" => ($posted["refused"] || $posted["fractions"]) ? "no" : $posted["prices"][5],
		"command" => ($command === null) ? "no" : $command,
		"file" => $file["refused"] ? "no" : $file["prices"]["price"],
	);
}
');
}

function test_one_reading_of_a_typed_price_at_every_door()
{
	// text => on a site with a decimal point, on one with a comma, in a file
	// where it differs (a bare figure with a point is a decimal one there)
	$figures = array(
		'0.085' => array('no', 'no'),
		'0,085' => array('no', 'no'),
		'1.085' => array('no', 108500, 'no'),
		'1,085' => array(108500, 'no'),
		'1.0850' => array('no', 'no'),
		'1.0800' => array(108, 108),
		'0.850' => array(85, 85),
		'1.08' => array(108, 108),
		'1,5' => array(150, 150),
		'0.5' => array(50, 50),
		'12.345,67' => array(1234567, 1234567),
		'12,345.67' => array(1234567, 1234567),
		'1234.567' => array('no', 'no'),
		'1.234,567' => array('no', 'no'),
		'1.234.567' => array(123456700, 123456700),
		'1.2.3' => array('no', 'no'),
		'1,2,3' => array('no', 'no'),
		'1.234.56' => array('no', 'no'),
		'1.255' => array('no', 125500, 'no'),
		'abc' => array('no', 'no'),
		'١٢' => array('no', 'no'),
		"1\u{00A0}085,00" => array(108500, 108500),
		"1\u{202F}085,00" => array(108500, 108500),
		"1\u{2009}085,00" => array(108500, 108500),
	);

	foreach (array(array('USD', '1,234.56', 0), array('TRY', '1.234,56', 1), array('EUR', '1 234,56', 1)) as $site) {
		$got = one_reading_shop($site[0], $site[1], array_map('strval', array_keys($figures)));

		if ($got === null) {
			return;
		}

		foreach ($figures as $text => $expected) {
			foreach ($got[$text] as $door => $answer) {
				$want = (($door === 'file') && isset($expected[2])) ? $expected[2] : $expected[$site[2]];
				pg_assert_same($want, $answer, $site[0] . ' in ' . $site[1] . ': ' . $door . ' reads ' . $text);
			}
		}
	}
}

// The seven currencies counted in thousandths and the ones without decimals
// keep their own sentences.
function test_one_reading_keeps_the_other_currencies()
{
	$kuwait = one_reading_shop('KWD', '1,234.56', array('1.250', '1.255', '0.085', '1,250'));
	$japan = one_reading_shop('JPY', '1,234.56', array('1,085', '50.5', '0.001', '3300'));

	if (($kuwait === null) || ($japan === null)) {
		return;
	}

	foreach (array('1.250' => 125, '1.255' => 'no', '0.085' => 'no', '1,250' => 125000) as $text => $expected) {
		pg_assert_same(array($expected), array_values(array_unique($kuwait[$text])), 'KWD ' . $text);
	}

	foreach (array('1,085' => 108500, '0.001' => 'no', '3300' => 330000) as $text => $expected) {
		pg_assert_same(array($expected), array_values(array_unique($japan[$text])), 'JPY ' . $text);
	}

	// A file's fraction is rounded to a whole yen, as before; /price leaves
	// the fraction to the save.
	unset($japan['50.5']['file'], $japan['50.5']['command']);
	pg_assert_same(array('no'), array_values(array_unique($japan['50.5'])), 'JPY 50.5');
}

// A half is rounded on the figure's own digits: round() of the float
// 125.49999999999999 is 126 before PHP 8.4 and 125 since.
function test_one_reading_rounds_the_same_on_every_php()
{
	foreach (array('1.255' => 126, '1.005' => 101, '8.165' => 817, '1.254' => 125, '-1.255' => -126, '0.004' => 0, '' => 0, '12' => 1200, '12.5' => 1250, '1.2549999' => 125, '19.99' => 1999, '21474836.47' => 2147483647) as $figure => $minor) {
		pg_assert_same($minor, (int) pg_amount_figure_minor((string) $figure), (string) $figure);
	}

	foreach (array('1E+3' => 100000, '1.2555E+1' => 1256) as $figure => $minor) {
		pg_assert_same($minor, (int) pg_amount_figure_minor($figure), $figure);
	}
}

function test_one_reading_tells_a_text_that_is_no_amount()
{
	foreach (array('', ' ', '0', '99', '1.', '.5', '+5', '-5', '₺1.085,00', "1'085.00", '1,234,567', '1,23,456', '1.234.567,89') as $typed) {
		pg_assert_same(false, pg_amount_typed_unreadable($typed), $typed);
	}

	foreach (array('abc', '-', '١٢٫٥', '1.2.3', '12,5,0', '1,234.5.6', '1..5') as $typed) {
		pg_assert_same(true, pg_amount_typed_unreadable($typed), $typed);
	}
}

// The mask of a price box takes a third decimal and a pasted figure as the
// server would read it, and leaves the box with two decimals.
function test_one_reading_of_a_pasted_price()
{
	if (!function_exists('exec') || (trim((string) @shell_exec('node --version 2>/dev/null')) === '')) {
		return;
	}

	$source = str_replace("\r\n", "\n", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js'));
	$from = strpos($source, '    var filled = function (text, opts) {');
	$to = strpos($source, '    var settle = function (box) {');
	pg_assert_true(($from !== false) && ($to !== false) && ($from < $to), 'the two readers of the box');

	$file = tempnam(sys_get_temp_dir(), 'pgpaste');
	file_put_contents($file, 'var window = {};' . pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/pg_typed_amount.js') . '(function () {' . substr($source, (int) $from, $to - $from)
		. 'var out = {};
		[".", ","].forEach(function (mark) { out[mark] = ["0.085", "0,085", "1.085", "12.345,67", "12,345.67", "₺1.085,00", "abc"].map(function (text) { return pasted(text, {radixPoint: mark}); }); });
		out.filled = ["12", "12.5", "12.50", "0.085", "", "-"].map(function (text) { return filled(text, {radixPoint: ".", pgDecimals: "2"}); });
		out.yen = filled("12", {radixPoint: ".", pgDecimals: "0"});
		console.log(JSON.stringify(out)); })();');
	$got = json_decode((string) shell_exec('node ' . escapeshellarg($file) . ' 2>&1'), true);
	unlink($file);

	pg_assert_same(array('0.085', '0.085', '1.085', '12345.67', '12345.67', '1085', 'abc'), $got['.'] ?? null, 'a decimal point');
	pg_assert_same(array('0,085', '0,085', '1085', '12345,67', '12345,67', '1085', 'abc'), $got[','] ?? null, 'a decimal comma');
	pg_assert_same(array(array('12.00', '12.50', '', '', '', ''), ''), array($got['filled'] ?? null, $got['yen'] ?? null), 'left with two decimals, a yen with none');
}
