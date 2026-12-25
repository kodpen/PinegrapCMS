<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the returns of a foreign invoice in the profit and loss: once
 * they have given the invoice back in full, its net cancels out on every
 * product row, and each document's net is the VAT report's
 * (erp_profit_return_rest() in includes/erp/profit.php).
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
// erp_vat_rest_line() and erp_vat_rest_case(): an invoice and its returns,
// built the way erp_invoice_return() builds them.
require_once(__DIR__ . '/erp_vat_return_rest_test.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');

// A line of a product, or of none (0): the helper takes the id for both.
function erp_profit_rest_line($id, $product_id, $quantity, $unit_price, $tax_rate = 20, $discount = 0)
{
	return array('product_id' => $product_id) + erp_vat_rest_line($id, $quantity, $unit_price, $tax_rate, $discount);
}

// What the documents leave on each product row, and what is left of the net
// the VAT report gives; the rest is added when it is asked for.
function erp_profit_rest_left($case, $with_rest = true)
{
	$rest = erp_vat_return_rest($case['invoice'], $case['returns'], $case['lines']);
	$left = array();
	$vat = 0;

	foreach (array_merge(array($case['invoice']), $case['returns']) as $document) {
		$sign = ($document['id'] === 1) ? 1 : -1;
		$lines = $case['lines'][$document['id']];
		$net = 0;

		foreach (erp_vat_line_bases($document, $lines, 'erp_profit_line_net') as $index => $base) {
			$product_id = $lines[$index]['product_id'];
			$left[$product_id] = ($left[$product_id] ?? 0) + $sign * $base;
			$net += $base;
		}

		if ($with_rest && $rest && ($rest['id'] === $document['id'])) {
			$document['return_rest'] = $rest;
			foreach (erp_profit_return_rest($document, $rest['documents'], $case['lines']) as $product_id => $base) {
				$left[$product_id] = ($left[$product_id] ?? 0) + $sign * $base;
				$net += $base;
			}
		}

		if ($with_rest) {
			$figures = erp_accountant_document_figures($document, $lines);
			pg_assert_same($figures['net_base'], $net, 'document ' . $document['id'] . ': the net of the VAT report');
		}
	}

	return array_filter($left);
}

function test_erp_profit_return_rest_two_parts()
{
	$lines = array(erp_profit_rest_line(1, 36, 4, 1004), erp_profit_rest_line(2, 37, 4, 1006, 10), erp_profit_rest_line(3, 0, 4, 204));
	$case = erp_vat_rest_case($lines, array(array(1 => 1, 2 => 1, 3 => 1), array(1 => 3, 2 => 3, 3 => 3)));

	pg_assert_true(erp_profit_rest_left($case, false) !== array(), 'the parts drift on their own');
	pg_assert_same(array(), erp_profit_rest_left($case));
}

function test_erp_profit_return_rest_three_parts_and_discount()
{
	foreach (array('1.1', '30.5', '0.0333', '41.237') as $rate) {
		$lines = array(erp_profit_rest_line(1, 36, 7, 333, 20, 101), erp_profit_rest_line(2, 37, 3, 1999, 10, 57), erp_profit_rest_line(3, 0, 1, 55, 1), erp_profit_rest_line(4, 36, 5, 777));
		$case = erp_vat_rest_case($lines, array(array(1 => 2, 2 => 1), array(1 => 3, 3 => 1, 4 => 2), array(1 => 2, 2 => 2, 4 => 3)), $rate);
		pg_assert_same(array(), erp_profit_rest_left($case), 'at ' . $rate);

		// A product an earlier return gave back whole cancels out too.
		$case = erp_vat_rest_case($lines, array(array(2 => 2), array(2 => 1, 3 => 1), array(1 => 7, 4 => 5)), $rate);
		pg_assert_same(array(), erp_profit_rest_left($case), 'one product at a time at ' . $rate);
	}
}

// 2 x 10.04 without a product at 1.10: 22.09 bought, 11.04 back twice. The
// goods beside it drift the other way and are no part of the cost.
function test_erp_profit_return_rest_is_split_by_product()
{
	$lines = array(erp_profit_rest_line(1, 36, 2, 1006), erp_profit_rest_line(2, 0, 2, 1004));
	$case = erp_vat_rest_case($lines, array(array(1 => 1), array(2 => 1), array(1 => 1, 2 => 1)));
	$rest = erp_vat_return_rest($case['invoice'], $case['returns'], $case['lines']);

	pg_assert_same(array(1, 2, 3, 4), $rest['documents'], 'the invoice first, then the returns that emptied it');

	$split = erp_profit_return_rest($case['returns'][2], $rest['documents'], $case['lines']);
	ksort($split);
	pg_assert_same($rest['figures']['net_base'], array_sum($split));
	pg_assert_same(array(), erp_profit_rest_left($case));
}

// A return line that kept no product is the product of the line it gives back.
function test_erp_profit_return_rest_takes_the_parent_product()
{
	$lines = array(erp_profit_rest_line(1, 36, 2, 1004));
	$case = erp_vat_rest_case($lines, array(array(1 => 1), array(1 => 1)));
	$case['lines'][2][0]['product_id'] = 0;
	$case['lines'][3][0]['product_id'] = 0;

	pg_assert_same(array(36 => 1), erp_profit_return_rest($case['returns'][1], array(1, 2, 3), $case['lines']));
}

// Two lines that cancel each other leave the invoice at nothing while both
// are still out: that is not rounding.
function test_erp_profit_return_rest_leaves_an_open_product()
{
	$document = array('id' => 2, 'currency' => 'XEU', 'exchange_rate' => '1.1');
	$line = function ($id, $product_id, $total) {
		return array('id' => $id, 'product_id' => $product_id, 'parent_line_id' => 0, 'line_total' => $total, 'discount_amount' => 0);
	};

	pg_assert_same(array(), erp_profit_return_rest($document, array(1, 2), array(1 => array($line(1, 36, 5000), $line(2, 37, -5000)))));
}

function test_erp_profit_report_reads_the_shared_rule()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');

	pg_assert_contains('$documents = erp_vat_with_return_rests((array) db_items(', $source);
	pg_assert_contains("erp_vat_line_bases(\$by_id[\$document_id], \$document_lines, 'erp_profit_line_net')", $source);
}
