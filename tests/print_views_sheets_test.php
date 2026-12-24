<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for the order print views on paper: the packing slip escapes
 * the order number and repeats its item heading on every sheet, the printed
 * order names the shop's country, and the printed order, the packing slip
 * and the customer's printed invoice keep a row, the totals and a shipping
 * card on one sheet.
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

function print_views_sheets_source($path)
{
	return (string) pg_test_read_source(dirname(__DIR__) . '/pinegrap/' . $path);
}

function test_print_views_sheets_packing_slip_order_number_escaped()
{
	$source = print_views_sheets_source('print_packing_slip.php');

	pg_assert_contains("#: ' . h(\$order['order_number']) . '<br/>", $source);
	pg_assert_true(strpos($source, "#: ' . \$order['order_number']") === false, 'order number printed raw');
}

function test_print_views_sheets_packing_slip_heading_repeats()
{
	$source = print_views_sheets_source('print_packing_slip.php');

	pg_assert_true((bool) preg_match('#<table class="order_items">\s*<thead>\s*<tr>\s*<th scope="col">#', $source), 'item heading in a <thead>');
	pg_assert_contains("' . \$output_order_item_rows . '\n                </tbody>", $source);
	pg_assert_contains("<th scope=\"col\">' . h(ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL) . '</th>", $source);
}

function test_print_views_sheets_print_order_shop_country_by_name()
{
	$source = print_views_sheets_source('print_order.php');

	pg_assert_contains('pg_organization_address(), pg_order_view_country(ORGANIZATION_COUNTRY))', $source);
	pg_assert_true(strpos($source, '? h(ORGANIZATION_COUNTRY) :') === false, 'shop country printed as its code');
}

function test_print_views_sheets_rows_kept_on_one_sheet()
{
	$rules = array(
		'print_order.php' => array('tr, .print-order-shipping-card, .print-order-totals { break-inside: avoid; }', 'class="print-order-totals"'),
		'print_packing_slip.php' => array('tr, fieldset { break-inside: avoid; }'),
		'order_invoice_print.php' => array('tr,.totals,.addrs .col{break-inside:avoid}'),
	);

	foreach ($rules as $path => $needles) {
		$source = print_views_sheets_source($path);

		foreach ($needles as $needle) {
			pg_assert_contains($needle, $source, $path);
		}
	}
}
