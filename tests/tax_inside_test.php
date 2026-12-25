<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for prices that hold their tax (includes/fn/tax_inside.php): one
 * table of carts, each under both rules (the tax on top of the price, the tax
 * inside it), for a buyer who pays tax and one who pays none, in shops of six
 * countries; an order discount, a refund's share of a line, and the figures
 * of a shop without the setting, which must stay today's to the last unit.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Shop => its currency, its lines (unit price in hundredths, pieces, rate),
// the lines' taxes on top and inside, and the unit prices without tax.
function tax_inside_test_carts()
{
	return array(
		'Germany, 19 and 7 %' => array('EUR', array(array(12900, 1, 19), array(499, 3, 7)),
			array(2451, 105), array(2060, 98), array(10840, 466)),
		'Australia, 10 % on two lines' => array('AUD', array(array(1995, 2, 10), array(500, 1, 10)),
			array(399, 50), array(363, 45), array(1814, 455)),
		'Japan, 10 and 8 %, whole yen' => array('JPY', array(array(100000, 1, 10), array(29800, 3, 8)),
			array(10000, 7200), array(9100, 6600), array(90900, 27600)),
		'Switzerland, 8.1 and 2.6 %' => array('CHF', array(array(4990, 1, '8.100'), array(395, 2, '2.600')),
			array(404, 21), array(374, 20), array(4616, 385)),
		'Türkiye, 20 %' => array('TRY', array(array(549900, 1, 20)),
			array(109980), array(91650), array(458250)),
		'A rate of 0 beside 19 %' => array('EUR', array(array(1000, 2, 0), array(1190, 1, 19)),
			array(0, 226), array(0, 190), array(1000, 1000)),
	);
}

function tax_inside_test_lines($rows)
{
	$lines = array();

	foreach ($rows as $row) {
		$lines[] = array('amount' => $row[0] * $row[1], 'rate' => $row[2]);
	}

	return $lines;
}

function test_tax_inside_carts_under_both_rules()
{
	foreach (tax_inside_test_carts() as $shop => $cart) {
		list($currency, $rows, $on_top, $inside, $bare) = $cart;

		$step = pg_currency_minor_step($currency);
		$lines = tax_inside_test_lines($rows);
		$sum = array_sum(array_column($lines, 'amount'));

		// The tax on top: added to the total, the lines hold none.
		$taxes = pg_tax_lines_by_rule(0, $lines, $step);
		pg_assert_same($on_top, $taxes, $shop . ': the tax on top');
		pg_assert_same($sum + array_sum($on_top), $sum + pg_order_tax_added(0, array_sum($taxes)), $shop . ': the total with the tax on top');

		// The tax inside: the buyer pays the typed prices.
		$taxes = pg_tax_lines_by_rule(1, $lines, $step);
		pg_assert_same($inside, $taxes, $shop . ': the tax inside');
		pg_assert_same($sum, $sum + pg_order_tax_added(1, array_sum($taxes)), $shop . ': the total is the typed prices');

		foreach ($lines as $key => $line) {
			pg_assert_same($line['amount'], pg_line_amount_without_tax(0, $line['amount'], $on_top[$key]), $shop . ': a line without its tax, tax on top');
			pg_assert_same($line['amount'] - $inside[$key], pg_line_amount_without_tax(1, $line['amount'], $inside[$key]), $shop . ': a line without its tax, tax inside');
		}

		// A buyer who pays no tax: the unit price without it, and no tax on
		// the line under either rule.
		foreach ($rows as $key => $row) {
			$price = pg_price_without_tax($row[0], $row[2], $step);
			pg_assert_same($bare[$key], $price, $shop . ': the unit price without tax');
			pg_assert_same(0, $price % $step, $shop . ': in whole units of the currency');

			foreach (array(0, 1) as $include) {
				pg_assert_same(array(0), pg_tax_lines_by_rule($include, array(array('amount' => $price * $row[1], 'rate' => 0)), $step), $shop . ': an untaxed line');
			}
		}
	}
}

// 10 % off the German cart of 143.97: the tax is worked out of what is left.
function test_tax_inside_after_an_order_discount()
{
	$lines = tax_inside_test_lines(array(array(12900, 1, 19), array(499, 3, 7)));
	$shares = pg_order_discount_shares(1440, $lines);
	pg_assert_same(array(1290, 150), $shares);

	foreach ($shares as $key => $share) {
		$lines[$key]['amount'] -= $share;
	}

	pg_assert_same(array(1854, 88), pg_tax_lines_by_rule(1, $lines));
	pg_assert_same(12957, 12957 + pg_order_tax_added(1, 1942), 'the typed prices less the discount');
	pg_assert_same(array(2206, 94), pg_tax_lines_by_rule(0, $lines));
	pg_assert_same(15257, 12957 + pg_order_tax_added(0, 2300));
}

// One of three pieces comes back: its share of the line's tax and the rest's
// add up to the line, and so do the amounts without tax.
function test_tax_inside_refund_share_of_a_line()
{
	$tax = pg_tax_lines_by_rule(1, array(array('amount' => 1497, 'rate' => 7)))[0];
	$shares = pg_tax_spread($tax, array('back' => 1, 'kept' => 2));

	pg_assert_same(array('back' => 33, 'kept' => 65), $shares);
	pg_assert_same(499, 499 + pg_order_tax_added(1, $shares['back']), 'the piece gives back what was paid for it');
	pg_assert_same(466, pg_line_amount_without_tax(1, 499, $shares['back']));
	pg_assert_same(933, pg_line_amount_without_tax(1, 998, $shares['kept']));
	pg_assert_same(pg_line_amount_without_tax(1, 1497, $tax), 466 + 933);
}

// A shop in the United States that never saw the setting, and every other
// one: the taxes, the total and the lines are today's, whatever the cart.
function test_tax_inside_shop_without_the_setting()
{
	pg_assert_same(array(825), pg_tax_lines_by_rule(0, array(array('amount' => 10000, 'rate' => '8.250'))));

	mt_srand(20261224);

	for ($run = 0; $run < 2000; $run++) {
		$step = mt_rand(0, 3) ? 1 : 100;
		$lines = array();

		for ($index = mt_rand(1, 8); $index > 0; $index--) {
			$lines[] = array('amount' => mt_rand(-500, 90000) * $step, 'rate' => array(0, 2.6, 7, 8.1, 8.25, 10, 19, 20)[mt_rand(0, 7)]);
		}

		$today = pg_tax_by_rate($lines, $step);

		foreach (array(0, '0', false, null, '') as $off) {
			pg_assert_same($today, pg_tax_lines_by_rule($off, $lines, $step));
			pg_assert_same(array_sum($today), pg_order_tax_added($off, array_sum($today)));
			pg_assert_same($lines[0]['amount'], pg_line_amount_without_tax($off, $lines[0]['amount'], $today[0]));
		}
	}
}

// One exact division on whole numbers: half away from zero, rounded once in a
// currency without decimals, an int whatever comes in.
function test_tax_inside_is_exact()
{
	mt_srand(20261225);

	for ($run = 0; $run < 5000; $run++) {
		$amount = mt_rand(0, 2000000000);
		$units = mt_rand(0, 40000);
		$step = mt_rand(0, 1) ? 1 : 100;
		$rate = sprintf('%d.%03d', intdiv($units, 1000), $units % 1000);
		$whole = (100000 + $units) * $step;

		pg_assert_same(intdiv(2 * $amount * $units + $whole, 2 * $whole) * $step, pg_tax_inside($amount, $rate, $step), $amount . ' at ' . $rate);
		pg_assert_same(($units === 0) ? $amount : intdiv(2 * $amount * 100000 + $whole, 2 * $whole) * $step, pg_price_without_tax($amount, $rate, $step), $amount . ' without ' . $rate);
		pg_assert_same(-pg_tax_inside($amount, $rate, $step), pg_tax_inside(-$amount, $rate, $step));
	}

	pg_assert_same(1, pg_tax_inside(1, 100), 'half a cent goes up');
	pg_assert_same(-1, pg_tax_inside(-1, 100), 'and away from zero below it');
	pg_assert_same(1000, pg_tax_inside('6000', '20.000'), 'as the database gives them');
	pg_assert_same(0, pg_tax_inside(6000, null));
	pg_assert_same(0, pg_tax_inside(6000, -5));
	pg_assert_same(6000, pg_price_without_tax('6000', null));
	pg_assert_same(2700, pg_tax_inside(36700, '8.1', 100), '27.4995 is 27: rounded once, not to 27.50 and then to 28');
}

// The lines of a rate share the tax of their sum; keys and order stay, a
// negative amount stands alone.
function test_tax_inside_by_rate_groups()
{
	pg_assert_same(array(11 => 17, 12 => 17, 7 => 0, 9 => -20, 3 => 0), pg_tax_inside_by_rate(array(
		11 => array('amount' => 101, 'rate' => 20),
		12 => array('amount' => 101, 'rate' => '20.000'),
		7 => array('amount' => 500),
		9 => array('amount' => -120, 'rate' => 20),
		3 => array('amount' => 0, 'rate' => 20),
	)));
	pg_assert_same(array(), pg_tax_inside_by_rate(array()));
	pg_assert_same(array(17, 16), pg_tax_inside_by_rate(array(
		array('amount' => 98, 'rate' => 20),
		array('amount' => 98, 'rate' => 20),
	)), 'one unit of the group goes to its first line');
}

// The shop's setting: only a stored '1' turns it on, and a value written in
// the same request is the one read next, though pg_config_text() still gives
// the text it read first.
function test_tax_inside_reads_the_shop_setting()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/tax_inside_setting_run.php') . ' 2>&1');

	pg_assert_same(array(
		'no table' => false,
		'no row' => false,
		'kept text' => '',
		'write 0 of "1"' => true,
		'write 1 of "0"' => false,
		'write 2 of "1"' => true,
		'write 3 of ""' => false,
		'kept text after a write' => '',
		'row removed' => false,
	), json_decode($output, true), $output);
}

// No other file reads the setting's row.
function test_tax_inside_setting_has_one_reader()
{
	$readers = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR . '/includes', FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		if ($file->getExtension() !== 'php') {
			continue;
		}

		$source = (string) file_get_contents($file->getPathname());

		if ((strpos($source, 'ecommerce_prices_include_tax') !== false)
			&& (preg_match('/SELECT[^;]*ecommerce_prices_include_tax|pg_config_text\(\s*[\'"]ecommerce_prices_include_tax/', $source) === 1)) {
			$readers[] = $file->getFilename();
		}
	}

	pg_assert_same(array('tax_inside.php'), $readers);
}
