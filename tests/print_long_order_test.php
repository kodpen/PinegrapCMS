<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The printed order and the packing slip of a long order: a SKU or a name
 * without a space breaks inside its cell, so the quantity, the prices and the
 * recipient stay on the paper, and a recipient's item table may run over
 * several sheets.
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

function test_print_long_order_printed_order_keeps_its_figures_on_paper()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/print_order.php');

	pg_assert_contains('.order_details td { overflow-wrap: anywhere; }', $source);
	pg_assert_contains('.order_details td.print-order-figure { overflow-wrap: normal; white-space: nowrap; }', $source);
	pg_assert_same(7, substr_count($source, '<td class="print-order-figure"'), 'quantity, shipped quantity, price and total cells');
}

function test_print_long_order_recipient_table_runs_over_sheets()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/print_order.php');

	pg_assert_contains('.print-order-shipments > tbody > tr, tr.print-order-answers, .print-order-info tr { break-inside: auto; }', $source);
	pg_assert_contains("(\$ship_to_exists ? ' print-order-shipments' : '')", $source);
	pg_assert_same(2, substr_count($source, '<tr class="print-order-answers">'));
}

function test_print_long_order_packing_slip_keeps_the_quantity_on_paper()
{
	$source = (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/print_packing_slip.php');

	pg_assert_true((bool) preg_match('/\.order_items td\{\s*overflow-wrap: anywhere;/', $source), 'long SKU breaks');
	pg_assert_true((bool) preg_match('/\.order_items td\.item-quantity\{\s*overflow-wrap: normal;\s*white-space: nowrap;/', $source), 'quantity stays whole');
	pg_assert_contains('<td class="item-quantity">', $source);
	pg_assert_contains('tr.item-answers { break-inside: auto; }', $source);
	pg_assert_contains('<tr class="item-answers">', $source);
}
