<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how the shop and site builder readers of the content import
 * (Shopify, Wix, Squarespace, Webflow and a collection of records) split a
 * row into cells: a backslash before a quote or at the end of a cell is a
 * backslash (pg_import_csv_cells(), includes/fn/importers.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/importers.php');

foreach (array('shopify', 'wix', 'squarespace', 'webflow') as $pg_test_csv_reader) {
	pg_import_reader_load($pg_test_csv_reader);
}

// Every item a reader gives for rows written as plain CSV: every cell
// quoted, a quote doubled, a backslash as it is.
function pg_test_import_csv_cells_items($reader, $rows)
{
	$columns = array_keys($rows[0]);
	$lines = '';

	foreach (array_merge(array($columns), $rows) as $row) {
		$cells = array();

		foreach (array_values($row) as $cell) {
			$cells[] = '"' . str_replace('"', '""', (string) $cell) . '"';
		}

		$lines .= implode(',', $cells) . "\n";
	}

	$file = tempnam(sys_get_temp_dir(), 'pgc');
	file_put_contents($file, $lines);
	$cursor = call_user_func('pg_import_' . $reader . '_open', $file);
	$items = array();

	while (count($items) < 20) {
		$item = call_user_func_array('pg_import_' . $reader . '_next', array(&$cursor));

		if ($item === null) {
			break;
		}

		$items[] = $item;
	}

	unlink($file);

	return $items;
}

// Three products of a reader: a name with \" in it, one ending in a
// backslash and a plain one, each beside the price that must stay its own.
function pg_test_import_csv_cells_products($reader, $row)
{
	$items = pg_test_import_csv_cells_items($reader, array($row('Pipe 3\\", steel', 'a', '10.00'), $row('Folder C:\\', 'b', '12.00'), $row('Last', 'c', '14.00')));

	pg_assert_same(3, count($items), $reader . ': three products');
	pg_assert_same(array('Pipe 3\\", steel', 'Folder C:\\', 'Last'), array_column($items, 'title'), $reader . ': names');
	pg_assert_same(array(1000, 1200, 1400), array_column(array_column($items, 'data'), 'price'), $reader . ': prices');
}

function test_import_csv_cells_shopify()
{
	pg_test_import_csv_cells_products('shopify', function ($name, $key, $price) {
		return array('Handle' => $key, 'Title' => $name, 'Body (HTML)' => '', 'Option1 Name' => 'Title', 'Option1 Value' => 'Default Title', 'Variant SKU' => $key, 'Variant Price' => $price);
	});
}

function test_import_csv_cells_wix()
{
	pg_test_import_csv_cells_products('wix', function ($name, $key, $price) {
		return array('handle' => $key, 'fieldType' => 'PRODUCT', 'name' => $name, 'visible' => 'TRUE', 'price' => $price, 'inventory' => '3', 'sku' => $key);
	});
}

function test_import_csv_cells_squarespace()
{
	pg_test_import_csv_cells_products('squarespace', function ($name, $key, $price) {
		return array('Product ID [Non Editable]' => $key, 'Variant ID [Non Editable]' => 'v' . $key, 'Product Type [Non Editable]' => 'Physical', 'Product Page' => 'shop', 'Product URL' => $key, 'Title' => $name, 'Description' => '', 'SKU' => $key, 'Price' => $price, 'Stock' => '3', 'Visible' => 'Yes');
	});
}

function test_import_csv_cells_webflow()
{
	pg_test_import_csv_cells_products('webflow', function ($name, $key, $price) {
		return array('Product ID' => $key, 'Variant ID' => 'v' . $key, 'Product Type' => 'Physical', 'Product Handle' => $key, 'Product Name' => $name, 'Product Description' => '', 'Variant Price' => $price, 'Variant SKU' => $key);
	});
}

// Webflow and Wix collections share one reader.
function test_import_csv_cells_collection()
{
	$row = function ($name, $key) {
		return array('Name' => $name, 'Slug' => $key, 'Collection ID' => 'c', 'Item ID' => 'i' . $key, 'Post Summary' => 'Of ' . $key);
	};
	$items = pg_test_import_csv_cells_items('webflow', array($row('Pipe 3\\", steel', 'a'), $row('Folder C:\\', 'b'), $row('Last', 'c')));

	pg_assert_same(3, count($items), 'three records');
	pg_assert_same(array('Pipe 3\\", steel', 'Folder C:\\', 'Last'), array_column($items, 'title'), 'names');
}
