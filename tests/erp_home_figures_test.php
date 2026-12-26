<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the home-currency figures of an ERP document in a foreign
 * currency (includes/erp/home_figures.php): whole in a yen shop, to the penny
 * as before in lira, euro and dinar; the total first, the VAT for each rate,
 * the net the rest; a document booked in hundredths before keeps them, and a
 * rate that did not move leaves no exchange difference.
 *
 * The home currency is a constant, so each one runs in a PHP of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');

// The figures of a shop: an invoice of 10.05 USD at 10% and 3.35 at 8%,
// booked as today and with a fraction, and the money and returns that close
// an invoice of 10.05.
function erp_home_figures_run($base, $rate)
{
	static $runs = array();

	if (isset($runs[$base])) {
		return $runs[$base];
	}

	$answer = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
define("PG_ERP_ENTRY", true);
define("BASE_CURRENCY_CODE", ' . var_export($base, true) . ');
$rate = ' . var_export($rate, true) . ';' . <<<'PHP'

error_reporting(E_ALL);
require $pg_dir . '/functions.php';
foreach (array('money', 'fx', 'ledger', 'remainder', 'returns', 'settlement', 'accountant', 'vat_report', 'profit', 'credit', 'cash_forecast', 'cash', 'order_profit', 'order_profit_deductions') as $file) {
	require_once $pg_dir . '/includes/erp/' . $file . '.php';
}
$line = function ($net, $tax_rate, $tax) {
	return array('line_total' => $net, 'discount_amount' => 0, 'tax_rate' => $tax_rate, 'tax_total' => $tax, 'tax2_rate' => 0, 'tax2_amount' => 0,
		'withholding_code' => '', 'withholding_rate' => 0, 'withholding_amount' => 0);
};
$lines = array($line(1005, 10, 101), $line(335, 8, 27));
$document = array('id' => 1, 'currency' => 'USD', 'exchange_rate' => $rate, 'withholding_total' => 0, 'grand_total' => 1468);
$out = array('unit' => erp_home_unit());

foreach (array('new' => erp_home_value(1468, $rate), 'old' => erp_to_base(1468, $rate)) as $age => $booked) {
	$row = $document + array('grand_total_base' => $booked);
	$figures = erp_accountant_document_figures($row, $lines);
	$bucket = erp_vat_bucket();
	erp_vat_add_document($bucket, 'sales', $row, $lines);
	$rates = array();
	foreach ($bucket['vat'] as $item) {
		$rates[] = array((int) $item['rate'], $item['net'], $item['tax_amount']);
	}
	$out[$age] = array('net' => $figures['net_base'], 'vat' => $figures['vat_base'], 'total' => $figures['total_base'], 'rates' => $rates,
		'profit' => array_sum(erp_vat_line_bases($row, $lines, 'erp_profit_line_net')));
}

// An invoice of 10.05 closed by pieces: what is booked for each, and the
// difference where the last one came at another rate.
foreach (array('new' => erp_home_value(1005, $rate), 'old' => erp_to_base(1005, $rate)) as $age => $booked) {
	$invoice = array('exchange_rate' => $rate, 'grand_total' => 1005, 'grand_total_base' => $booked);
	foreach (array('full' => array(1005), 'parts' => array(333, 333, 339), 'late' => array(500, 505)) as $name => $pieces) {
		$given = array();
		$bases = array();
		foreach ($pieces as $index => $piece) {
			$at = (($name === 'late') && ($index === 1)) ? $rate + 1 : $rate;
			$bases[] = erp_home_allocation($invoice, $given, $piece, $at);
			$given[] = $piece;
		}
		$out['closed'][$age][$name] = array('bases' => $bases, 'left' => array_sum($bases) - $booked);
	}

	// Three returns of 3.35 each.
	$back = array();
	foreach (array(0, 1, 2) as $turn) {
		$back[] = erp_return_grand_total_base(335, $rate, $invoice, 335 * $turn, array_sum($back));
	}
	$out['returned'][$age] = $back;

	// Money put on the account, then the rest of it.
	$first = erp_home_on_account(array('amount' => 1005, 'base' => $booked), 500, $rate, 'credit');
	$out['on_account'][$age] = array($first, erp_home_on_account(array('amount' => 505, 'base' => $booked - $first), 505, $rate, 'credit'));
	$out['excess'][$age] = erp_fx_difference(1200, $booked + 1000 * $out['unit'], 1005, $booked, 0, 0, $rate) - 1000 * $out['unit'];
}
$out['credit'] = array(erp_credit_take(500, 1005, erp_home_value(1005, $rate), $rate)['base'], erp_credit_take(500, 1005, erp_to_base(1005, $rate) * 100 + 53, $rate)['base']);
$due = erp_store_credit_order_due(1005, array('in' => 1005, 'in_base' => erp_home_value(500, $rate) + erp_home_value(505, $rate), 'out' => 0, 'out_base' => 0, 'posted' => 0, 'posted_base' => 0), $rate);
$out['order_due'] = array($due['base'], $due['difference']);
$out['square'] = array(erp_fx_square_text('USD', -47), erp_fx_square_text('USD', 99), erp_fx_square_text('USD', 100), erp_fx_square_text('USD', 1));
$out['draft'] = erp_credit_draft_adding(array('grand_total' => 1005, 'grand_total_base' => 0, 'currency' => 'USD', 'exchange_rate' => $rate), $base = erp_base_currency(), false);
$transfer = erp_transfer_sides('USD', 'GBP', 1005, 800, $base, '2026-12-24', array('rate' => $rate), array('rate' => $rate * 1.25));
$out['transfer'] = array($transfer['out']['amount_base'], $transfer['in']['amount_base']);

// Money turned into an order's own currency counts in that one.
$out['orders'] = array(
	'fee' => array(erp_order_profit_fee_amount(array('fee' => 45, 'fee_currency' => 'USD', 'fee_rate' => 150.5), 'JPY', 0.0), erp_order_profit_fee_amount(array('fee' => 45, 'fee_currency' => 'USD', 'fee_rate' => 0.91), 'EUR', 0.0)),
	'label' => array(erp_order_profit_label_amount(array('value' => '7.25', 'currency' => 'USD'), 'JPY', 150.5), erp_order_profit_label_amount(array('value' => '7.25', 'currency' => 'USD'), 'EUR', 0.91)),
	'cost' => array(erp_order_profit_from_base(1005, 1 / 150.5, 100), erp_order_profit_from_base(1005, 1 / 0.91)),
	'deduction' => array(
		erp_order_profit_deduction_convert(1005, 'USD', 'JPY', '2026-12-24', function ($code) { return ($code === 'JPY') ? 0.2 : 30.1; }),
		erp_order_profit_deduction_convert(1005, 'USD', 'EUR', '2026-12-24', function ($code) { return ($code === 'EUR') ? 33.0 : 30.03; }),
	),
);
echo json_encode($out);
PHP
	);

	return $runs[$base] = $answer;
}

function erp_home_figures_shops()
{
	return array('TRY' => 38.4521, 'EUR' => 0.91237, 'KWD' => 0.30715);
}

function test_erp_home_figures_are_whole_in_yen_and_add_up()
{
	$run = erp_home_figures_run('JPY', 150.5);
	pg_assert_same(100, $run['unit'] ?? json_encode($run));

	// 14.68 USD is 2,209.34; the VAT 152.005 and 40.635; the nets 1,512.525
	// and 504.175, of which the larger takes the rest.
	pg_assert_same(array('net' => 201600, 'vat' => 19300, 'total' => 220900,
		'rates' => array(array(10, 151200, 15200), array(8, 50400, 4100)), 'profit' => 201600), $run['new']);
	pg_assert_same($run['new']['total'], $run['new']['net'] + $run['new']['vat'], 'a posting balances');
}

function test_erp_home_figures_of_an_old_yen_document_keep_their_fractions()
{
	$run = erp_home_figures_run('JPY', 150.5);
	pg_assert_same(array('net' => 201670, 'vat' => 19264, 'total' => 220934,
		'rates' => array(array(10, 151253, 15201), array(8, 50417, 4063)), 'profit' => 201670), $run['old']);
}

function test_erp_home_figures_stay_to_the_penny_elsewhere()
{
	foreach (erp_home_figures_shops() as $base => $rate) {
		$run = erp_home_figures_run($base, $rate);
		pg_assert_same(1, $run['unit'] ?? json_encode($run), $base);
		pg_assert_same($run['old'], $run['new'], $base);
		pg_assert_same((int) round(1340 * $rate), $run['new']['net'], $base . ': the net on its own');
		pg_assert_same((int) round(128 * $rate), $run['new']['vat'], $base . ': the VAT on its own');
		pg_assert_same((int) round(1468 * $rate), $run['new']['total'], $base);
		pg_assert_same((int) round(500 * $rate), $run['closed']['new']['late']['bases'][0], $base);
		pg_assert_same((int) round(1005 * $rate), $run['draft'], $base);
		pg_assert_same(array((int) round(335 * $rate), (int) round(335 * $rate)), array_slice($run['returned']['new'], 0, 2), $base);
	}
}

function test_erp_home_figures_money_at_the_invoice_rate_leaves_nothing()
{
	$run = erp_home_figures_run('JPY', 150.5);

	pg_assert_same(array('bases' => array(151300), 'left' => 0), $run['closed']['new']['full']);
	pg_assert_same(array('bases' => array(50100, 50100, 51100), 'left' => 0), $run['closed']['new']['parts']);
	pg_assert_same(array('bases' => array(75300, 76500), 'left' => 500), $run['closed']['new']['late'], 'a rate that moved: whole yen');
	pg_assert_same(array('bases' => array(151253), 'left' => 0), $run['closed']['old']['full'], 'never 47 hundredths');
	pg_assert_same(0, $run['closed']['old']['parts']['left']);
	pg_assert_same(array(75250, 76508), $run['closed']['old']['late']['bases'], 'an old one in hundredths');

	foreach (array('new' => 151300, 'old' => 151253) as $age => $booked) {
		pg_assert_same($booked, array_sum($run['returned'][$age]), $age . ' returned in three');
		pg_assert_same($booked, array_sum($run['on_account'][$age]), $age . ' paid on the account');
	}

	pg_assert_same(array(50400, 50400, 50500), $run['returned']['new']);
	pg_assert_same(-29300, $run['excess']['new'], 'money over the invoice at its rate, whole');
	pg_assert_same(array(75300, 75250), $run['credit'], 'a part of a credit in the unit the credit was booked in');
	pg_assert_same(0, $run['order_due'][1], 'a refund as store credit writes no rounding as a difference');
	pg_assert_same(array(151300, 150500), $run['transfer']);
}

// A foreign invoice of two rates, a discount, a second tax and a withholding
// given back in pieces comes to nothing at every rate, in whole yen.
// The line that brings an account to zero names a rate only where one can
// have left it: under one yen it is a fraction booked before whole units.
function test_erp_home_figures_a_fraction_left_on_an_account_is_named()
{
	$rate = 'Exchange difference, the balance in USD is zero';
	$fraction = 'Remainder of amounts booked in fractions before whole units, the balance in USD is zero';

	pg_assert_same(array($fraction, $fraction, $rate, $fraction), erp_home_figures_run('JPY', 150.5)['square'] ?? null, 'yen');

	foreach (erp_home_figures_shops() as $base => $value) {
		pg_assert_same(array($rate, $rate, $rate, $rate), erp_home_figures_run($base, $value)['square'] ?? null, $base);
	}

	pg_assert_contains("'description' => erp_fx_square_text(\$currency, \$position['base'], \$doc_type),", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/fx.php'));
}

function test_erp_home_figures_returns_cancel_a_yen_invoice_at_each_rate()
{
	$run = pg_test_php_run('
define("PG_FUNCTIONS_DIR", $pg_dir);
define("PG_ERP_ENTRY", true);
define("PG_TEST_RUNNER", true);
define("BASE_CURRENCY_CODE", "JPY");
$tests = ' . var_export(__DIR__, true) . ';' . <<<'PHP'

$wrong = array();
function pg_assert_same($expected, $actual, $message = '') { if ($expected !== $actual) { $GLOBALS['wrong'][] = $message . ': ' . json_encode(array($expected, $actual)); } }
require $pg_dir . '/functions.php';
require $tests . '/erp_vat_return_rest_test.php';
require_once $pg_dir . '/includes/erp/profit.php';
$cases = array(
	array(array(erp_vat_rest_line(11, 10, 1033, 20), erp_vat_rest_line(12, 5, 2077, 10)), array(array(11 => 3), array(11 => 7, 12 => 2), array(12 => 3))),
	array(array(erp_vat_rest_line(11, 7, 333, 8, 101), erp_vat_rest_line(12, 3, 1999, 10, 7)), array(array(11 => 1, 12 => 1), array(11 => 6), array(12 => 2))),
	array(array(erp_vat_rest_line(11, 6, 1777, 20, 0, array('tax2_rate' => 5, 'withholding_rate' => 50)), erp_vat_rest_line(12, 2, 555, 10)), array(array(11 => 2), array(11 => 4, 12 => 2))),
);
$left = array();
$whole = true;
foreach ($cases as $number => $case) {
	foreach (array('150.37000000', '149.99990000', '0.10730000') as $rate) {
		foreach (array(true, false) as $new) {
			$built = erp_vat_rest_case($case[0], $case[1], $rate, 'USD');
			$total = $built['invoice']['grand_total'];
			$booked = $new ? erp_home_value($total, $rate) : erp_to_base($total, $rate);
			$built['invoice']['grand_total_base'] = $booked;
			$given = array(0, 0);
			foreach ($built['returns'] as $index => $return) {
				$value = erp_return_grand_total_base($return['grand_total'], $rate, $built['invoice'], $given[0], $given[1]);
				$built['returns'][$index]['grand_total_base'] = $value;
				$given = array($given[0] + $return['grand_total'], $given[1] + $value);
			}
			$left[] = erp_vat_rest_left($built);
			$rest = erp_vat_return_rest($built['invoice'], $built['returns'], $built['lines']);
			$products = 0;
			foreach (erp_profit_return_rest(array('return_rest' => $rest) + end($built['returns']), $rest['documents'], $built['lines']) as $amount) { $products += $amount; }
			pg_assert_same($rest['figures']['net_base'], $products, 'case ' . $number . ' at ' . $rate . ': the products come to the net');
			if ($new) {
				foreach (array_merge(array($built['invoice']), $built['returns']) as $document) {
					$figures = erp_accountant_document_figures($document, $built['lines'][$document['id']]);
					pg_assert_same($figures['total_base'], $figures['net_base'] + $figures['vat_base'] + $figures['tax2_base'] - $figures['withholding_base'], 'the figures add up');
					foreach ($figures as $name => $amount) { $whole = $whole && ((substr($name, -5) !== '_base') || (($amount % 100) === 0)); }
				}
			}
		}
	}
}
echo json_encode(array('left' => array_filter($left), 'whole' => $whole, 'wrong' => $wrong));
PHP
	);

	pg_assert_same(array('left' => array(), 'whole' => true, 'wrong' => array()), $run);
}

function test_erp_home_figures_an_orders_costs_count_in_its_currency()
{
	foreach (array('JPY' => 150.5) + erp_home_figures_shops() as $base => $rate) {
		$orders = erp_home_figures_run($base, $rate)['orders'] ?? null;
		pg_assert_same(array('fee' => array(6800, 41), 'label' => array(109100, 660), 'cost' => array(151300, 915), 'deduction' => array(151300, 915)), $orders, 'a shop in ' . $base);
	}
}

// Money that all came at the invoice's rate has no exchange difference in yen,
// and the readers of a document share one function.
function test_erp_home_figures_are_read_in_one_place()
{
	$fx = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
	pg_assert_contains("ABS(t.exchange_rate - ", $fx);

	$allowed = array('money.php' => 3, 'home_figures.php' => 3, 'stock.php' => 1, 'order_profit.php' => 1);

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/erp/*.php') as $file) {
		$count = 0;

		foreach (explode("\n", pg_test_read_source($file)) as $text) {
			$count += preg_match('/^\s*(\*|\/\/)/', $text) ? 0 : substr_count($text, 'erp_to_base(');
		}

		pg_assert_true($count <= ($allowed[basename($file)] ?? 0), basename($file) . ' converts with erp_to_base(): a booked value goes through erp_home_value()');
	}
}
