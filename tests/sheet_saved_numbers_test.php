<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the helpers that tell a number a spreadsheet damaged when it
 * saved an exported file: Excel and LibreOffice read 00123 as the number
 * 123, and Excel saves a number of twelve digits or more as shown,
 * 1,23457E+15. An import that took the cell as typed added a second key
 * code beside the first and wrote the short phone and postal code over the
 * stored ones.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_pg_sheet_shortened_number_knows_the_scientific_form()
{
	foreach (array('1,23457E+15', '1.23457E+15', '1,00E+05', '9,05321E+11', '1E+12', '1.23456789012346E+018', '1.2e+15') as $cell) {
		pg_assert_true(pg_sheet_shortened_number($cell), $cell . ' is a shortened number');
	}

	foreach (array('', '123', '00123', 'E+15', '1E5', 'YAZ25', '12,5', '1,5E+3x', '12E+05', 'A1E+05') as $cell) {
		pg_assert_false(pg_sheet_shortened_number($cell), '"' . $cell . '" is not');
	}
}

function test_pg_sheet_damaged_number_compares_with_the_stored_value()
{
	$damaged = array(
		array('6100', '06100'), array('5321112233', '05321112233'), array('123', '00123'),
		array('905321112233', '+905321112233'), array('9,05321E+11', '905321112233'), array('9.05321E+11', '+905321112233'),
		array('1,23457E+15', '1234567890123456'), array('1,00E+05', '100000'), array('0', '000'),
	);
	foreach ($damaged as $case) {
		pg_assert_true(pg_sheet_damaged_number($case[0], $case[1]), $case[0] . ' is what a spreadsheet left of ' . $case[1]);
	}

	$changed = array(
		array('06100', '06100'), array('6200', '06100'), array('06100', '6100'), array('', '06100'), array('6100', ''),
		array('6100', '0 6100'), array('9,05322E+11', '905321112233'), array('9,05321E+12', '905321112233'),
		array('ABC', '0ABC'), array('0', ''),
	);
	foreach ($changed as $case) {
		pg_assert_false(pg_sheet_damaged_number($case[0], $case[1]), '"' . $case[0] . '" is another value than "' . $case[1] . '"');
	}
}

// Import Products: which of a row's GTIN, MPN and code cells are only what a
// spreadsheet left of the product's stored numbers.
function test_products_import_damaged_numbers_of_a_row()
{
	require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');

	$positions = array('gtin' => 1, 'mpn' => 2, 'code' => 4);
	$stored = array('gtin' => '0012345678905', 'mpn' => '00077', 'code' => '000123', 'title' => 'Pen');

	pg_assert_same(array('gtin', 'mpn', 'code'), pg_products_import_damaged_numbers(array('Pen', '12345678905', '77', '', '123'), $positions, $stored));
	pg_assert_same(array('gtin'), pg_products_import_damaged_numbers(array('Pen', '1,23457E+10', '78', '', '000123'), $positions, $stored), 'a long number shortened, a new MPN, a code as stored');
	pg_assert_same(array(), pg_products_import_damaged_numbers(array('Pen', '', '', '', ''), $positions, $stored), 'an empty cell is never written');
	pg_assert_same(array(), pg_products_import_damaged_numbers(array('Pen', '12345678905'), $positions, array('gtin' => '', 'mpn' => 'AB-77', 'code' => null)), 'nothing on file, a short row');
	pg_assert_same(array(), pg_products_import_damaged_numbers(array('Pen', '12345678905', '77', '', '123'), array(), $stored), 'a file without the columns');
}

// The update of a product leaves those cells out and names them.
function test_products_import_damaged_numbers_wired()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php');
	$call = strpos($source, 'pg_products_import_damaged_numbers($row, $number_positions, $row_2)');

	pg_assert_true($call !== false, 'the stored numbers are compared');
	pg_assert_true($call < strpos($source, '$update_values = \'\';'), 'before the update is built');
	pg_assert_contains('if ($rows_numbers_kept) {', $source);
}

// A shortened cell has lost its digits, whatever the product holds; a code
// of letters and digits is one the shop wrote.
function test_products_import_shortened_numbers_of_a_row()
{
	require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');

	$positions = array('gtin' => 1, 'mpn' => 2, 'code' => 3);

	pg_assert_same(array('gtin', 'mpn', 'code'), pg_products_import_shortened_numbers(array('Pen', '8,69012E+12', ' 1.23457E+15 ', '9e+11'), $positions));
	pg_assert_same(array('mpn'), pg_products_import_shortened_numbers(array('Pen', '8690123456789', '8,69012E+12'), $positions), 'a whole barcode, a short row');

	foreach (array('', '8E12', '12E+12', 'AB8,69E+12', 'E+12', '8,69012E+12-A', '5E-10', '1E+5', '0012345678905', 'SKU-1E+12') as $code) {
		pg_assert_same(array(), pg_products_import_shortened_numbers(array('Pen', $code, $code, $code), $positions), '"' . $code . '" stays as written');
	}

	pg_assert_same(array(), pg_products_import_shortened_numbers(array('Pen', '8,69012E+12'), array()), 'a file without the columns');
	pg_assert_same(array(), pg_products_import_shortened_numbers(array('Pen', '8,69012E+12'), $positions, array('gtin' => '8,69012E+12')), 'as it is on file already');
}

// The sentence is the one of the contact import.
function test_products_import_names_a_shortened_number_as_contacts_do()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_import.php');

	pg_assert_same(pg_contact_import_value('mobile_phone', '8,69012E+12', 50, 'Barcode')['problem'], pg_sheet_shortened_number_problem('Barcode', ' 8,69012E+12 '));
}

function test_products_import_shortened_numbers_wired()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php');
	$new = strpos($source, 'pg_products_import_shortened_numbers($row, $number_positions)');

	pg_assert_true($new !== false, 'a new product is looked at');
	pg_assert_true($new > strpos($source, '$update_values = \'\';'), 'beside the update');
	pg_assert_true($new < strpos($source, '$insert_values = \'\';'), 'before the insert is built');
	pg_assert_contains('pg_products_import_shortened_numbers($row, $number_positions, $row_2)', $source, 'an updated product too');
	pg_assert_contains('if ($rows_numbers_emptied) {', $source);
}

// Import My Site makes new products only: a shortened barcode is a note, and
// is looked at before the barcode is kept (Code 128 takes any text).
function test_import_my_site_keeps_no_shortened_barcode()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/import/write_product.php');
	$function = (string) substr($source, (int) strpos($source, 'function pg_import_product_barcode('));
	$looked = strpos($function, 'pg_sheet_shortened_number($barcode)');

	pg_assert_true($looked !== false, 'a shortened barcode is looked for');
	pg_assert_true($looked < strpos($function, 'pg_assign_product_barcode('), 'before it is kept');
}
