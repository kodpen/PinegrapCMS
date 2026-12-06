<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Import Products, the faults of its bug hunt: a row read whole whatever its
 * length, a converted spreadsheet cell ending in a backslash, a contact group
 * the importing user cannot reach, a product code with spaces around it, a
 * row without a name, and a .xlsx written without cell references.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');

// The rows the importer reads from a file holding $bytes.
function import_products_hunt_test_rows($bytes, $separator = ',')
{
	$path = tempnam(sys_get_temp_dir(), 'pgimp');
	file_put_contents($path, $bytes);
	$handle = fopen($path, 'r');
	$rows = array();

	while (($row = pg_products_import_read_row($handle, $separator)) !== false) {
		$rows[] = $row;
	}

	fclose($handle);
	unlink($path);

	return $rows;
}

// A description longer than 100,000 bytes (the CSV export never cuts one) is
// read whole, in its own row: the old line limit cut it there and read the
// rest of the line as a new product.
function test_products_import_reads_a_long_row_whole()
{
	$long = str_repeat('<p>x</p>', 20000);
	$rows = import_products_hunt_test_rows("name,full_description,price\nA1,\"" . $long . "\",\"12,50\"\nB2,short,3\n");

	pg_assert_same(3, count($rows), 'three rows');
	pg_assert_same(array('A1', $long, '12,50'), $rows[1], 'the long row whole');
	pg_assert_same(array('B2', 'short', '3'), $rows[2], 'the next row');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php');
	pg_assert_same(0, substr_count($source, 'fgetcsv($handle, 100000'), 'no line limit in the importer');
	pg_assert_same(2, substr_count($source, 'pg_products_import_read_row($handle, $separator)'), 'heading and rows read through the helper');
}
