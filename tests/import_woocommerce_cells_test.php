<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how the WooCommerce reader (includes/import/woocommerce.php)
 * takes the cells of a file: quotes, backslashes and line breaks inside a
 * cell, and stock counts that are not whole.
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
require_once(PG_FUNCTIONS_DIR . '/includes/import/woocommerce.php');

// A products file as WooCommerce's exporter writes it: a cell with a quote,
// a separator, a space, a backslash or a line break is quoted, a quote is
// doubled and a backslash means nothing. Returns every item by source key.
function pg_test_woocommerce_cells_items($rows, $separator = ',')
{
	$columns = array('ID', 'Type', 'SKU', 'Name', 'Published', 'Short description', 'Description', 'In stock?', 'Stock', 'Regular price', 'Parent', 'Attribute 1 name', 'Attribute 1 value(s)');
	$lines = '';

	foreach (array_merge(array(array_combine($columns, $columns)), $rows) as $row) {
		$cells = array();

		foreach ($columns as $column) {
			$cell = (string) ($row[$column] ?? '');
			$cells[] = (strpbrk($cell, "\" \\\n\r\t" . $separator) !== false) ? '"' . str_replace('"', '""', $cell) . '"' : $cell;
		}

		$lines .= implode($separator, $cells) . "\n";
	}

	$file = tempnam(sys_get_temp_dir(), 'pgw');
	file_put_contents($file, $lines);
	$cursor = pg_import_woocommerce_open($file);
	$items = array();

	while (($item = pg_import_woocommerce_next($cursor)) !== null) {
		$items[$item['source_key']] = $item;
	}

	unlink($file);

	return $items;
}

// A quote and a real line break inside a cell stay in it.
function test_import_woocommerce_cells_quote_and_line_break()
{
	$items = pg_test_woocommerce_cells_items(array(
		array('ID' => '1', 'Type' => 'simple', 'SKU' => 'A', 'Name' => 'Shelf 30", oak', 'Published' => '1', 'Description' => "One\nTwo", 'In stock?' => '1', 'Stock' => '4', 'Regular price' => '10'),
		array('ID' => '2', 'Type' => 'simple', 'SKU' => 'B', 'Name' => 'Next', 'Published' => '1', 'In stock?' => '1', 'Regular price' => '12'),
	));

	pg_assert_same(array('woo:product:1', 'woo:product:2'), array_keys($items), 'two products');
	pg_assert_same('Shelf 30", oak', $items['woo:product:1']['data']['name'], 'the name');
	pg_assert_same("One\nTwo", $items['woo:product:1']['data']['description'], 'the description');
	pg_assert_same(4, $items['woo:product:1']['data']['stock'], 'the stock');
}

// A backslash before a quote, or at the end of a cell, is a backslash: the
// cells after it stay in their columns and the next row is a row.
function test_import_woocommerce_cells_backslash()
{
	$items = pg_test_woocommerce_cells_items(array(
		array('ID' => '1', 'Type' => 'simple', 'SKU' => 'A', 'Name' => 'Pipe 3\\"', 'Published' => '1', 'Description' => 'Size 3\\", steel', 'In stock?' => '1', 'Stock' => '4', 'Regular price' => '10'),
		array('ID' => '2', 'Type' => 'simple', 'SKU' => 'B', 'Name' => 'Folder C:\\', 'Published' => '1', 'Description' => 'Ends in \\', 'In stock?' => '1', 'Stock' => '5', 'Regular price' => '12'),
		array('ID' => '3', 'Type' => 'simple', 'SKU' => 'C', 'Name' => 'Last', 'Published' => '1', 'In stock?' => '1', 'Stock' => '6', 'Regular price' => '14'),
	));

	pg_assert_same(array('woo:product:1', 'woo:product:2', 'woo:product:3'), array_keys($items), 'three products');
	pg_assert_same(array('Pipe 3\\"', 'Folder C:\\', 'Last'), array_column(array_column($items, 'data'), 'name'), 'names');
	pg_assert_same('Size 3\\", steel', $items['woo:product:1']['data']['description'], 'a separator after it');
	pg_assert_same(array(4, 5, 6), array_column(array_column($items, 'data'), 'stock'), 'stock');
	pg_assert_same(array(1000, 1200, 1400), array_column(array_column($items, 'data'), 'price'), 'price');
}

// The variation rows are found by the byte offsets of the first pass, before
// and after rows with a backslash, whatever the separator.
function test_import_woocommerce_cells_backslash_variations()
{
	$variation = array('Type' => 'variation', 'Published' => '1', 'In stock?' => '1', 'Parent' => 'id:1', 'Attribute 1 name' => 'Size');
	$rows = array(
		array('ID' => '2', 'SKU' => 'T-S', 'Name' => 'Tube - 3\\"', 'Stock' => '7', 'Regular price' => '10', 'Attribute 1 value(s)' => '3\\"') + $variation,
		array('ID' => '1', 'Type' => 'variable', 'SKU' => 'T', 'Name' => 'Tube \\', 'Published' => '1', 'Description' => 'Of 3\\" and \\', 'In stock?' => '1', 'Attribute 1 name' => 'Size', 'Attribute 1 value(s)' => '3\\", 4\\"'),
		array('ID' => '3', 'SKU' => 'T-M', 'Name' => 'Tube - 4\\"', 'Stock' => '8', 'Regular price' => '12', 'Attribute 1 value(s)' => '4\\"') + $variation,
	);

	foreach (array(',', ';', "\t") as $separator) {
		$items = pg_test_woocommerce_cells_items($rows, $separator);
		pg_assert_same(array('woo:product:1'), array_keys($items), 'one product, separator ' . json_encode($separator));

		$data = $items['woo:product:1']['data'];
		pg_assert_same(array('T-S', 'T-M'), array_column($data['variants'], 'sku'), 'both variations');
		pg_assert_same(array(7, 8), array_column($data['variants'], 'stock'), 'their stock');
		pg_assert_same(array(array('Size' => '3\\"'), array('Size' => '4\\"')), array_column($data['variants'], 'options'), 'their options');
	}
}

// A count with a part of a unit is tracked, rounded down.
function test_import_woocommerce_cells_decimal_stock()
{
	$counts = array('25' => 25, '0' => 0, '25.00' => 25, '2.5' => 2, '2,5' => 2, '0.75' => 0, '-3' => 0, "'-3" => 0, '-2.5' => 0);

	foreach ($counts as $cell => $count) {
		pg_assert_same($count, pg_import_woocommerce_stock(array('stock' => (string) $cell, 'in stock?' => '1')), 'stock ' . $cell);
	}

	pg_assert_same(null, pg_import_woocommerce_stock(array('stock' => '', 'in stock?' => '1')), 'not tracked');
	pg_assert_same(0, pg_import_woocommerce_stock(array('stock' => '', 'in stock?' => '0')), 'out of stock');
}

// The report says once a product that a part of a unit was left off.
function test_import_woocommerce_cells_decimal_stock_note()
{
	$simple = array('Type' => 'simple', 'Published' => '1', 'In stock?' => '1', 'Regular price' => '10');
	$variation = array('Type' => 'variation', 'Published' => '1', 'In stock?' => '1', 'Parent' => 'id:3', 'Attribute 1 name' => 'Size');
	$items = pg_test_woocommerce_cells_items(array(
		array('ID' => '1', 'SKU' => 'A', 'Name' => 'Cloth', 'Stock' => '2,5') + $simple,
		array('ID' => '2', 'SKU' => 'B', 'Name' => 'Rope', 'Stock' => '4.00') + $simple,
		array('ID' => '3', 'Type' => 'variable', 'SKU' => 'C', 'Name' => 'Cheese', 'Published' => '1', 'In stock?' => '1', 'Attribute 1 name' => 'Size', 'Attribute 1 value(s)' => 'S, M, L'),
		array('ID' => '4', 'SKU' => 'C-S', 'Name' => 'Cheese - S', 'Stock' => '1.5', 'Regular price' => '10', 'Attribute 1 value(s)' => 'S') + $variation,
		array('ID' => '5', 'SKU' => 'C-M', 'Name' => 'Cheese - M', 'Stock' => '7.25', 'Regular price' => '10', 'Attribute 1 value(s)' => 'M') + $variation,
		array('ID' => '6', 'SKU' => 'C-L', 'Name' => 'Cheese - L', 'Stock' => '9.5', 'Attribute 1 value(s)' => 'L') + $variation,
	));

	pg_assert_same(1, count($items['woo:product:1']['data']['notes']), 'one note');
	pg_assert_contains('2,5', $items['woo:product:1']['data']['notes'][0], 'the count of the file');
	pg_assert_same(array(), $items['woo:product:2']['data']['notes'], 'a whole count says nothing');

	foreach (array('0.5', '0,75', '-3', "'-3", '-2.5') as $cell) {
		pg_assert_contains('0', pg_import_woocommerce_stock_note(array(array('stock' => $cell))), 'a product closed by ' . $cell . ' is named');
	}

	pg_assert_same('', pg_import_woocommerce_stock_note(array(array('stock' => '0'), array('stock' => ''), array('stock' => '-0'), array('stock' => 'parent'), array())), 'nothing to say');

	$notes = $items['woo:product:3']['data']['notes'];
	pg_assert_same(array(1, 7), array_column($items['woo:product:3']['data']['variants'], 'stock'), 'rounded down');
	pg_assert_same(2, count($notes), 'the variation left out and the counts');
	pg_assert_contains('2 variations', $notes[1], 'only those that are kept');
}
