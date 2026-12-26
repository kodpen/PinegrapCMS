<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that an order made in the panel, at the counter or by the API is
 * worked out in the smallest unit of its currency (pg_local_order_lines()):
 * whole units in a shop whose currency has no decimals.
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

// Runs a piece of code against the counter's functions in a PHP process of
// its own, where the shop's currency and the Commerce tax can be set. The
// store stands in a 10% zone and the db layer answers nothing else. The code
// echoes JSON. Null when PHP cannot be started again.
function local_order_currency_step_test_run($currency, $code)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pglos');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
define('ECOMMERCE_TAX', true);
define('DB_CONNECTED', true);
define('BASE_CURRENCY_CODE', $currency);

function db_value($sql)
{
	if (strpos($sql, 'FROM erp_cash_accounts') !== false) { return 1; }
	return (strpos($sql, 'FROM countries WHERE default_selected') !== false) ? 'JP' : null;
}
function db_item($sql) { return null; }
function db_items($sql) { return array(); }
function db($sql) { return true; }
function get_tax_rate_for_address($country, $state) { return ($country === 'JP') ? 10.0 : false; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }

require $pg_dir . '/includes/fn/order_currency.php';
require $pg_dir . '/includes/fn/tax_inside.php';
require $pg_dir . '/includes/fn/ecommerce.php';
require $pg_dir . '/includes/fn/order_completion.php';
require $pg_dir . '/includes/fn/local_order.php';

function row($id, $price, $quantity, $rate = null, $taxable = 1)
{
	return array('id' => $id, 'product_id' => $id, 'price' => $price, 'quantity' => $quantity, 'taxable' => $taxable, 'tax_rate' => $rate);
}
PHP;

	file_put_contents($file, '<?php' . "\n"
		. '$pg_dir = ' . var_export(PG_FUNCTIONS_DIR, true) . ";\n"
		. '$currency = ' . var_export((string) $currency, true) . ";\n"
		. $script . "\n" . $code . "\n");

	$lines = array();
	$exit = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $exit);
	@unlink($file);

	$decoded = json_decode(implode("\n", $lines), true);

	if (($exit !== 0) || !is_array($decoded)) {
		pg_assert_true(false, 'the script ran: ' . implode("\n", $lines));
		return null;
	}

	return $decoded;
}

// 1,999 yen at 10% and 980 at 8%: 199.90 and 78.40 of tax are 200 and 78.
function test_local_order_currency_step_two_rates()
{
	$code = <<<'PHP'
$lines = pg_local_order_lines(array(row(1, 199900, 1), row(2, 98000, 1, '8.000')));
$totals = local_sale_totals($lines);
echo json_encode(array('taxes' => array_column($lines, 'tax'), 'tax' => $totals['tax'], 'gross' => $totals['gross'], 'unit_gross' => array_column($lines, 'unit_gross')));
PHP;

	$yen = local_order_currency_step_test_run('JPY', $code);

	if ($yen === null) {
		return;
	}

	pg_assert_same(array(20000, 7800), $yen['taxes'], 'whole yen on each line');
	pg_assert_same(27800, $yen['tax'], 'the tax');
	pg_assert_same(325700, $yen['gross'], 'the total');
	pg_assert_same(array(219900, 105800), $yen['unit_gross'], 'the price with tax');

	$euro = local_order_currency_step_test_run('EUR', $code);

	pg_assert_same(array(19990, 7840), $euro['taxes'], 'cents stay');
	pg_assert_same(325730, $euro['gross'], 'the total in euro');
}

// A product typed as 19.99 costs 20 yen, as in the cart; an untaxed line and
// one at zero carry no tax; the price view follows.
function test_local_order_currency_step_prices()
{
	$code = <<<'PHP'
$lines = pg_local_order_lines(array(row(1, 1999, 3), row(2, 0, 2), row(3, 50050, 1, null, 0)));
$totals = local_sale_totals($lines);
echo json_encode(array('price' => array_column($lines, 'price'), 'net' => array_column($lines, 'net'), 'tax' => array_column($lines, 'tax'), 'gross' => $totals['gross']));
PHP;

	$yen = local_order_currency_step_test_run('JPY', $code);

	if ($yen === null) {
		return;
	}

	pg_assert_same(array(2000, 0, 50100), $yen['price'], 'the price of one');
	pg_assert_same(array(6000, 0, 50100), $yen['net'], 'the line');
	pg_assert_same(array(600, 0, 0), $yen['tax'], 'the tax');
	pg_assert_same(56700, $yen['gross'], 'the total');

	$lira = local_order_currency_step_test_run('TRY', $code);

	pg_assert_same(array(1999, 0, 50050), $lira['price'], 'a price in lira stays');
}

// The price written on the line: the list price, an agreed one once its
// discount is taken, an offer's, a donation's.
function test_local_order_currency_step_line_price()
{
	$code = <<<'PHP'
define('PG_ERP_ENTRY', true);
require $pg_dir . '/includes/erp/money.php';
require $pg_dir . '/includes/erp/price_lists.php';
require $pg_dir . '/includes/erp/storefront.php';
function line($with) { return $with + array('price' => 1999, 'list_price' => 1999, 'selection_type' => 'checkbox', 'gift_card' => 0, 'added_by_offer' => 0, 'offer_id' => 0); }
$discount = array('price' => 0, 'discount_rate' => 15, 'source' => 'product');
echo json_encode(array(
	local_sale_line_price(line(array()), null),
	local_sale_line_price(line(array('list_price' => 199900)), $discount),
	local_sale_line_price(line(array()), array('price' => 1990, 'discount_rate' => 0, 'source' => 'product')),
	local_sale_line_price(line(array('price' => 1849, 'offer_id' => 3)), $discount),
	local_sale_line_price(line(array('price' => 1250, 'list_price' => 0, 'selection_type' => 'donation')), null),
));
PHP;

	$yen = local_order_currency_step_test_run('JPY', $code);

	if ($yen === null) {
		return;
	}

	pg_assert_same(array(2000, 169900, 2000, 1800, 1300), array_column($yen, 'price'), 'whole yen');
	pg_assert_same(array(false, true, false, false, false), array_column($yen, 'agreed'), 'an agreed price that rounds to the list price is the list price');

	$euro = local_order_currency_step_test_run('EUR', $code);

	pg_assert_same(array(1999, 169915, 1990, 1849, 1250), array_column($euro, 'price'), 'cents stay');
	pg_assert_same(array(false, true, true, false, false), array_column($euro, 'agreed'), 'agreed in euro');
}

// A split part counts as whole yen and is never refused for its fraction:
// two parts that make up the total still do, and cash that rounds to the
// total covers it.
function test_local_order_currency_step_split_part()
{
	$code = <<<'PHP'
$parts = function ($amounts) {
	$raw = array();
	foreach ($amounts as $amount) { $raw[] = array('method' => 'cash', 'till' => 1, 'amount' => $amount); }
	$split = local_sale_split_parts($raw, 10000);
	return ($split['error'] !== '') ? $split['error'] : array_column($split['parts'], 'amount');
};
echo json_encode(array($parts(array(5050, 4950)), $parts(array(1050)), $parts(array(5070, 4970)), $parts(array(6000, 5000)), local_sale_cash_short('cash', pg_local_order_round(9960), 10000)));
PHP;

	$yen = local_order_currency_step_test_run('JPY', $code);

	if ($yen === null) {
		return;
	}

	pg_assert_same(array(5100, 4900), $yen[0], 'together the total');
	pg_assert_same(array(1100), $yen[1], 'one part');
	pg_assert_same(array(5100, 4900), $yen[2], 'a sum that rounds to the total');
	pg_assert_contains('more than the total', $yen[3], 'whole parts past the total');
	pg_assert_same(0, $yen[4], 'cash that rounds to the total');

	$euro = local_order_currency_step_test_run('EUR', $code);
	pg_assert_same(array(5050, 4950), $euro[0], 'cents stay');
	pg_assert_same(40, $euro[4], 'cash a few cents short');
}

// 300 random orders: whole in every currency without decimals, and in any
// other the figures of the plain rule (the price as stored, the tax of each
// rate on the sum of its lines, in hundredths).
function test_local_order_currency_step_random_orders()
{
	$code = <<<'PHP'
mt_srand(19751);
$step = pg_currency_minor_step($currency);
$wrong = 0;
for ($n = 0; $n < 300; $n++) {
	$rows = array();
	for ($i = mt_rand(1, 6); $i > 0; $i--) {
		$rows[] = row($i, mt_rand(0, 300000), mt_rand(1, 9), array(null, '8.000', '20.000', '0.000')[mt_rand(0, 3)], mt_rand(0, 5) ? 1 : 0);
	}
	$plain = array();
	foreach ($rows as $row) {
		$plain[] = array('amount' => $row['price'] * $row['quantity'], 'rate' => local_sale_line_rate($row));
	}
	$taxes = pg_tax_by_rate($plain);
	$lines = pg_local_order_lines($rows);
	$totals = local_sale_totals($lines);
	$bad = ($totals['gross'] !== $totals['net'] + $totals['tax']);
	foreach ($lines as $index => $line) {
		$figures = array($line['price'], $line['net'], $line['tax'], $line['gross'], $line['unit_gross'], $line['unit_till'], $line['amount_till']);
		if ($step === 1) {
			$price = $rows[$index]['price'];
			$net = $plain[$index]['amount'];
			$unit = $price + pg_tax_apply_rate($price, $plain[$index]['rate']);
			$bad = $bad || ($figures !== array($price, $net, $taxes[$index], $net + $taxes[$index], $unit, $unit, $net + $taxes[$index]));
		} else {
			foreach ($figures as $figure) {
				$bad = $bad || (($figure % $step) !== 0);
			}
		}
	}
	$wrong += $bad ? 1 : 0;
}
echo json_encode(array($step, $wrong));
PHP;

	foreach (array('JPY' => 100, 'KRW' => 100, 'CLP' => 100, 'ISK' => 100, 'VND' => 100, 'USD' => 1, 'EUR' => 1, 'TRY' => 1, 'KWD' => 1) as $currency => $step) {
		$run = local_order_currency_step_test_run($currency, $code);

		if ($run === null) {
			return;
		}

		pg_assert_same(array($step, 0), $run, $currency);
	}
}

// The screen reads an amount typed with a fraction as the whole one.
function test_local_order_currency_step_screen_amount()
{
	$source = pg_test_read_source(dirname(__DIR__) . '/pinegrap/assets/js/add_order.js');
	$from = strpos($source, '    function parseAmount(');
	pg_assert_true($from !== false, 'parseAmount() is in add_order.js');
	$parse = substr($source, $from, strpos($source, "\n    }\n", $from) - $from + 6);

	$out = array();
	$exit = 1;
	@exec('node --version 2>&1', $out, $exit);

	if ($exit !== 0) {
		return;
	}

	foreach (array(100 => array(10100, 325700, 0), 1 => array(10050, 325660, 40)) as $step => $expected) {
		$out = array();
		exec('node -e ' . escapeshellarg('var cfg = {}; var moneyStep = ' . $step . ';' . $parse . 'console.log(JSON.stringify([parseAmount("100.50"), parseAmount("3,256.60"), parseAmount("0.40")]));') . ' 2>&1', $out, $exit);
		pg_assert_same($expected, json_decode(implode('', $out), true), 'a step of ' . $step);
	}

	pg_assert_contains("'step' => pg_local_order_step(),", pg_test_read_source(dirname(__DIR__) . '/pinegrap/add_order.php'), 'the page hands the step over');
}
