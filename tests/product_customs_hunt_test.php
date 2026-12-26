<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Faults found in a product's customs data (products.hs_code,
 * products.origin_country) on their way through the products file and the
 * carrier label lines.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/export_products_f.php');

// The worksheet XML of a table, parsed.
function product_customs_hunt_test_sheet($table)
{
	$path = tempnam(sys_get_temp_dir(), 'pgsheet');
	pg_assert_true(pg_products_export_sheet($table, $path), 'written');
	$xml = (string) file_get_contents($path);
	unlink($path);

	return $xml;
}

// An HS code typed or edited in the exported workbook stays text: Excel
// turned 0901.21 into the number 901.21 and 6109.10 into 6109.1 in a
// General column, and the import stored that code.
function test_product_customs_hunt_workbook_hs_code_column_is_text()
{
	$xml = product_customs_hunt_test_sheet(array(
		'headings' => array('name', 'hs_code', 'origin_country'),
		'rows' => array(array('COFFEE-1', '0901.21', 'TR'), array('SHIRT-1', '', ''))));

	pg_assert_true(strpos($xml, '<cols><col min="2" max="2" width="9.140625" style="2"/></cols><sheetData>') !== false, 'the column, empty cells included, takes the text format');
	pg_assert_true(strpos($xml, '<c r="B2" s="2" t="inlineStr"><is><t xml:space="preserve">0901.21</t>') !== false, 'the written code is a text cell');
	pg_assert_true(strpos($xml, '<c r="A2" t="inlineStr">') !== false, 'other columns keep the plain format');
	pg_assert_true(strpos($xml, '<c r="B1" s="1" ') !== false, 'the heading stays bold');

	$previous = libxml_use_internal_errors(true);
	pg_assert_true(simplexml_load_string($xml) !== false, 'the worksheet parses');
	libxml_use_internal_errors($previous);

	$parts = pg_products_export_parts('Products');
	$styles = $parts['xl/styles.xml'];
	pg_assert_true(strpos($styles, '<cellXfs count="3">') !== false, 'three cell formats');
	pg_assert_true(strpos($styles, '<xf numFmtId="49" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/></cellXfs>') !== false, 'format 2 is Text (@)');

	$previous = libxml_use_internal_errors(true);
	pg_assert_true(simplexml_load_string($styles) !== false, 'the styles parse');
	libxml_use_internal_errors($previous);
}

// A file without the column has no column formats.
function test_product_customs_hunt_workbook_without_hs_code()
{
	$xml = product_customs_hunt_test_sheet(array('headings' => array('name'), 'rows' => array(array('A'))));

	pg_assert_same(false, strpos($xml, '<cols>'), 'no column format');
}

// A customs line is declared with the product's name (Short Description, the
// "Product Name" of the product screen): order_items.product_name holds the
// Product ID / SKU, which told customs nothing about the goods. A product
// deleted since keeps the line's own copy.
function test_product_customs_hunt_label_line_declares_the_product_name()
{
	$shipment = pg_shipment_label_shipment(array('order_number' => '1001'), array('country' => 'US'), array(
		array('product_name' => 'MUG-01', 'description' => " Stoneware\tmug ", 'quantity' => 2, 'price' => '1250', 'weight' => '1', 'hs_code' => '6912.00', 'origin_country' => 'TR', 'sku' => 'MUG-01'),
		array('product_name' => 'PLATE-01', 'description' => null, 'quantity' => 1, 'price' => '900', 'weight' => '1', 'hs_code' => '', 'origin_country' => '', 'sku' => null),
	));

	pg_assert_same('Stoneware	mug', $shipment['goods'][0]['name'], 'the product name');
	pg_assert_same('MUG-01', $shipment['goods'][0]['sku'], 'the SKU stays the SKU');
	pg_assert_same('PLATE-01', $shipment['goods'][1]['name'], 'a deleted product keeps the line name');
	pg_assert_same(array('title' => 'MUG-01', 'quantity' => 2), $shipment['items'][0], 'the packing lines are unchanged');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/shipment_labels.php');
	pg_assert_same(2, substr_count($source, 'pg_order_line_title_sql() . " AS description,'), 'both line queries read the line name');
}
