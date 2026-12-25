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
