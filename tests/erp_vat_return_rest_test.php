<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the returns of a foreign invoice in the VAT report and the
 * accountant's pack: once they have given the invoice back in full, its net
 * and its tax cancel out in the base currency at each tax rate
 * (erp_vat_return_rest() in includes/erp/vat_report.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/withholding.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/accountant.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/vat_report.php');

function erp_vat_rest_line($id, $quantity, $unit_price, $tax_rate, $discount = 0, $extra = array())
{
	$line_total = (int) round($quantity * $unit_price);
	$tax2_rate = (float) ($extra['tax2_rate'] ?? 0);
	$withholding_rate = (float) ($extra['withholding_rate'] ?? 0);
	$vat = (int) round(($line_total - $discount) * $tax_rate / 100);
	$tax2 = (int) round(($line_total - $discount) * $tax2_rate / 100);

	return array(
		'id' => $id, 'product_id' => $id, 'description' => '', 'unit_code' => '', 'quantity' => $quantity,
		'unit_price' => $unit_price, 'line_total' => $line_total, 'discount_amount' => $discount,
		'tax_rate' => $tax_rate, 'tax_total' => $vat + $tax2, 'tax2_rate' => $tax2_rate, 'tax2_amount' => $tax2,
		'withholding_code' => ($withholding_rate > 0) ? '624' : '', 'withholding_rate' => $withholding_rate,
		'withholding_amount' => (int) round($vat * $withholding_rate / 100),
	);
}

// An invoice row and its returns, their lines built the way erp_invoice_return()
// builds them. A step is line id => quantity; 'cancelled' in it leaves the
// return out of what later ones see.
function erp_vat_rest_case($lines, $steps, $rate = '1.1', $currency = 'XEU')
{
	$row = function ($id, $lines) use ($rate, $currency) {
		$sum = 0;
		$withheld = 0;
		foreach ($lines as $line) {
			$sum += $line['line_total'] - $line['discount_amount'] + $line['tax_total'] - $line['withholding_amount'];
			$withheld += $line['withholding_amount'];
		}
		return array('id' => $id, 'currency' => $currency, 'exchange_rate' => $rate, 'withholding_total' => $withheld, 'grand_total' => $sum, 'grand_total_base' => 0);
	};

	$all = array(1 => $lines);
	$returns = array();
	$cancelled = array();
	$id = 1;

	foreach ($steps as $step) {
		$id++;
		$parents = array();
		foreach ($lines as $line) {
			$given = array('quantity' => 0, 'line_total' => 0, 'discount_amount' => 0, 'tax_total' => 0, 'tax2_amount' => 0, 'withholding_amount' => 0);
			foreach ($returns as $return) {
				foreach ($all[$return['id']] as $piece) {
					if ($piece['parent_line_id'] === $line['id']) {
						foreach ($given as $column => $sum) {
							$given[$column] += $piece[$column];
						}
					}
				}
			}
			$parents[] = $line + array(
				'returned_qty' => $given['quantity'], 'remaining_qty' => $line['quantity'] - $given['quantity'],
				'returned_line_total' => $given['line_total'], 'returned_discount' => $given['discount_amount'],
				'returned_tax' => $given['tax_total'], 'returned_tax2' => $given['tax2_amount'], 'returned_withholding' => $given['withholding_amount'],
			);
		}

		$is_cancelled = !empty($step['cancelled']);
		unset($step['cancelled']);
		$built = erp_return_build($parents, $step);
		pg_assert_same('', $built['error'], 'return ' . $id);
		$all[$id] = $built['lines'];

		if ($is_cancelled) {
			$cancelled[$id] = $row($id, $built['lines']);
		} else {
			$returns[$id] = $row($id, $built['lines']);
		}
	}

	return array('invoice' => $row(1, $lines), 'returns' => array_values($returns), 'cancelled' => $cancelled, 'lines' => $all);
}

// What is left of the invoice once its returns are taken off, by rate and in
// the documents' own figures: every figure that is not zero.
function erp_vat_rest_left($case)
{
	$rest = erp_vat_return_rest($case['invoice'], $case['returns'], $case['lines']);
	$left = array();
	$add = function ($name, $amount) use (&$left) {
		$left[$name] = ($left[$name] ?? 0) + $amount;
	};

	foreach (array_merge(array($case['invoice']), $case['returns']) as $document) {
		$sign = ($document['id'] === 1) ? 1 : -1;

		if ($rest && ($rest['id'] === $document['id'])) {
			$document['return_rest'] = $rest;
		}

		$bucket = erp_vat_bucket();
		erp_vat_add_document($bucket, 'x', $document, $case['lines'][$document['id']]);
		$figures = erp_accountant_document_figures($document, $case['lines'][$document['id']]);
		$sums = array('net' => 0, 'vat' => 0, 'tax2' => 0);

		foreach ($bucket['vat'] as $key => $item) {
			$add($key . ' net', $sign * $item['net']);
			$add($key . ' tax', $sign * $item['tax_amount']);
			$sums[$item['tax']] += $item['tax_amount'];
			$sums['net'] += ($item['tax'] === 'vat') ? $item['net'] : 0;
		}
		foreach ($bucket['withholding'] as $key => $item) {
			$add($key . ' net', $sign * $item['net']);
			$add($key . ' tax', $sign * $item['tax_amount']);
			$add($key . ' amount', $sign * $item['amount']);
		}
		foreach ($sums as $name => $sum) {
			pg_assert_same($figures[$name . '_base'], $sum, 'document ' . $document['id'] . ': by rate adds up to its ' . $name);
		}
		foreach (array('net_base', 'vat_base', 'tax2_base', 'withholding_base') as $name) {
			$add($name, $sign * $figures[$name]);
		}
	}

	return array_filter($left);
}

// 10 x 10.33 at 20% and 5 x 20.77 at 10%, two pieces first and the rest after.
function test_erp_vat_return_rest_two_rates()
{
	$lines = array(erp_vat_rest_line(1, 10, 1033, 20), erp_vat_rest_line(2, 5, 2077, 10));
	$case = erp_vat_rest_case($lines, array(array(1 => 2), array(1 => 8, 2 => 5)));

	pg_assert_same(array(), erp_vat_rest_left($case));
	pg_assert_same(3, erp_vat_return_rest($case['invoice'], $case['returns'], $case['lines'])['id'], 'the second return takes the rest');
}

function test_erp_vat_return_rest_three_returns_and_discount()
{
	foreach (array('1.1', '30.5', '0.0333', '41.237') as $rate) {
		$lines = array(erp_vat_rest_line(1, 7, 333, 20, 101), erp_vat_rest_line(2, 3, 1999, 10, 57), erp_vat_rest_line(3, 1, 55, 1));
		$case = erp_vat_rest_case($lines, array(array(1 => 2, 2 => 1), array(1 => 3, 3 => 1), array(1 => 2, 2 => 2)), $rate);
		pg_assert_same(array(), erp_vat_rest_left($case), 'at ' . $rate);

		// A rate given back whole by an earlier return: its rest too goes to
		// the return that completes the invoice.
		$case = erp_vat_rest_case($lines, array(array(2 => 3), array(3 => 1), array(1 => 7)), $rate);
		pg_assert_same(array(), erp_vat_rest_left($case), 'one rate at a time at ' . $rate);
	}
}

function test_erp_vat_return_rest_second_tax_and_withholding()
{
	$lines = array(erp_vat_rest_line(1, 7, 1333, 20, 0, array('withholding_rate' => 50)), erp_vat_rest_line(2, 3, 777, 10, 0, array('tax2_rate' => 2)));
	$case = erp_vat_rest_case($lines, array(array(1 => 2, 2 => 1), array(1 => 2), array(1 => 3, 2 => 2)), '1.137');

	pg_assert_same(array(), erp_vat_rest_left($case));
}

// A cancelled return counts for nothing: the ones left complete the invoice.
function test_erp_vat_return_rest_cancelled_return()
{
	$lines = array(erp_vat_rest_line(1, 10, 1033, 20), erp_vat_rest_line(2, 5, 2077, 10));
	$case = erp_vat_rest_case($lines, array(array(1 => 2), array(1 => 8, 2 => 5, 'cancelled' => true), array(1 => 3), array(1 => 5, 2 => 5)));

	pg_assert_same(array(), erp_vat_rest_left($case));
	pg_assert_same(5, erp_vat_return_rest($case['invoice'], $case['returns'], $case['lines'])['id']);
}

// Only the return that completes the invoice moves, and only for rounding.
function test_erp_vat_return_rest_none()
{
	$lines = array(erp_vat_rest_line(1, 10, 1033, 20), erp_vat_rest_line(2, 5, 2077, 10));

	$case = erp_vat_rest_case($lines, array(array(1 => 2), array(1 => 7, 2 => 5)));
	pg_assert_same(array(), erp_vat_return_rest($case['invoice'], $case['returns'], $case['lines']), 'a piece is still out');

	$case = erp_vat_rest_case($lines, array(array(1 => 2), array(1 => 8, 2 => 5)));
	$case['returns'][0]['exchange_rate'] = '1.2';
	pg_assert_same(array(), erp_vat_return_rest($case['invoice'], $case['returns'], $case['lines']), 'another rate is no rounding');

	$case = erp_vat_rest_case($lines, array(array(1 => 2), array(1 => 8, 2 => 5)), '1', erp_base_currency());
	pg_assert_same(array(), erp_vat_return_rest($case['invoice'], $case['returns'], $case['lines']), 'the base currency is never converted');

	// A free line given back afterwards does not take the rest over.
	$lines[] = erp_vat_rest_line(3, 1, 0, 20);
	$case = erp_vat_rest_case($lines, array(array(1 => 2), array(1 => 8, 2 => 5), array(3 => 1)));
	pg_assert_same(3, erp_vat_return_rest($case['invoice'], $case['returns'], $case['lines'])['id'], 'the return that completed it keeps the rest');
	pg_assert_same(array(), erp_vat_rest_left($case));
}
