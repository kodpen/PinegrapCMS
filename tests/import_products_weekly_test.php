<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Import Products, the same supplier file imported every week over products
 * the shop has changed: yes/no words, blank cells, pictures, products given
 * another code, one code twice, and rows that change nothing.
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

function import_products_weekly_test_source()
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php'));
}

// A yes/no cell written as a word: TRUE and Evet were stored as 0, so the
// weekly file took products off sale and stopped following their stock.
function test_products_import_weekly_yes_no_words()
{
	foreach (array('1', 'TRUE', 'DOĞRU', 'Evet', 'yes', 'Ja', 'Oui', 'WAHR', ' true ', '1.0') as $cell) {
		pg_assert_same('1', pg_products_import_flag_cell($cell), $cell . ' is yes');
	}

	foreach (array('0', 'FALSE', 'YANLIŞ', 'Hayır', 'HAYIR', 'no', 'Nein', 'FAUX') as $cell) {
		pg_assert_same('0', pg_products_import_flag_cell($cell), $cell . ' is no');
	}

	pg_assert_same('', pg_products_import_flag_cell(''), 'an empty cell stays empty');
	pg_assert_same(null, pg_products_import_flag_cell('perhaps'), 'another word is neither');

	$row = pg_products_import_flag_row(array('A1', 'DOĞRU', '', 'TRUE'), array('enabled' => 1, 'taxable' => 2));
	pg_assert_same(array('A1', '1', '', 'TRUE'), $row, 'only the yes/no columns are read');
	pg_assert_same(false, pg_products_import_flag_row(array('A1', 'perhaps'), array('enabled' => 1)), 'an unreadable cell refuses the row');

	$source = import_products_weekly_test_source();
	pg_assert_contains('$row_flags = pg_products_import_flag_row($row, $flag_positions);', $source, 'the import reads them');
	pg_assert_contains('$rows_not_yes_no[] = $row_label;', $source, 'and names the rows left out');
}

// A picture the site cannot show never takes the place of one it can.
function test_products_import_weekly_pictures()
{
	$exists = function ($name) {
		return in_array($name, array('own.jpg', 'new cup.jpg'), true);
	};
	$read = function ($cell, $stored) use ($exists) {
		return pg_products_import_picture_cell($cell, $stored, 'https://shop.example/', $exists);
	};

	pg_assert_same(array('cell' => 'new cup.jpg', 'problem' => ''), $read('new cup.jpg', 'own.jpg'), 'a file on the site is taken');
	pg_assert_same(array('cell' => 'new cup.jpg', 'problem' => ''), $read('https://shop.example/new%20cup.jpg', 'own.jpg'), 'so is its own address');
	pg_assert_same(array('cell' => '', 'problem' => 'address'), $read('https://cdn.supplier.example/a.jpg', 'own.jpg'), 'an address elsewhere is not written');
	pg_assert_same(array('cell' => '', 'problem' => 'address'), $read('//cdn.supplier.example/a.jpg', ''), 'nor on a product without a picture');
	pg_assert_same(array('cell' => '', 'problem' => 'missing'), $read('gone.jpg', 'own.jpg'), 'a missing file leaves the picture');
	pg_assert_same(array('cell' => 'later.jpg', 'problem' => 'missing'), $read('later.jpg', ''), 'a product without one keeps the name for a later upload');
	pg_assert_same(array('cell' => 'later.jpg', 'problem' => 'missing'), $read('later.jpg', 'gone.jpg'), 'as does one whose own file is gone');
	pg_assert_same(array('cell' => '', 'problem' => ''), $read('', 'own.jpg'), 'an empty cell says nothing');

	$source = import_products_weekly_test_source();
	pg_assert_same(2, substr_count($source, 'pg_products_import_picture_cell($row[$picture_position],'), 'read on the update and on a new product');
}

// A cell of blanks is an empty cell: it leaves the column as it is.
function test_products_import_weekly_blank_cells()
{
	pg_assert_same(
		array('A1', '', '', '', ' x ', '0'),
		pg_products_import_blank_cells(array('A1', ' ', "\xC2\xA0 ", "\t", ' x ', '0')),
		'only cells without text are emptied');

	$source = import_products_weekly_test_source();
	pg_assert_contains('$row = pg_products_import_blank_cells($row);', $source, 'every row is read so');
}

// A product whose code the shop changed comes back as a second product: the
// result says whose barcode it carries, and a code that is another product's
// barcode is refused as on the product screen.
function test_products_import_weekly_renamed_products()
{
	$holders = pg_products_import_gtin_holders(array(
		array('name' => 'MUG-RED', 'gtin' => '08690000000011'),
		array('name' => 'MUG-BLUE', 'gtin' => ' '),
		array('name' => 'MUG-TWO', 'gtin' => '8690000000011'),
	));

	pg_assert_same('MUG-RED', pg_products_import_gtin_holder('8690000000011', $holders), 'found without its first zero');
	pg_assert_same('', pg_products_import_gtin_holder('8690000000028', $holders), 'a free barcode');
	pg_assert_same('', pg_products_import_gtin_holder('', $holders), 'no barcode');
	pg_assert_same('', pg_products_import_gtin_holder('000', $holders), 'zeros alone are no barcode');

	$source = import_products_weekly_test_source();
	$check = strpos($source, 'pg_product_name_holder($row[$name_key])');
	pg_assert_true(($check !== false) && ($check < strpos($source, 'INSERT INTO products (')), 'the code is checked against barcodes before the product is made');
	pg_assert_contains('pg_products_import_gtin_holder(', $source, 'the barcode is looked up');
}

// One code twice in a file is one product: named, and counted once.
function test_products_import_weekly_repeated_codes()
{
	$source = import_products_weekly_test_source();

	pg_assert_same(2, substr_count($source, '$product_rows[(int) $product_id] = $row_number;'), 'an updated and a new product are remembered by id');
	pg_assert_contains('$rows_repeated[] = $row_label;', $source, 'a later row is named');
	pg_assert_contains('is also in line {var:2}, so this line was not imported.', $source, 'and has its own reason while Update Existing Products is off');
}

// An empty enabled cell puts a new product on sale, as a file without the
// column does; an existing product keeps its state.
function test_products_import_weekly_new_product_on_sale()
{
	pg_assert_contains(
		"if ((\$enabled_column_exists == false) || (pg_products_import_row_value(\$row, \$enabled_key) === '')) {",
		import_products_weekly_test_source(),
		'an empty cell counts as no column');
}

// A product the file changes nothing of is not stamped as edited nor counted
// as updated, but is still queued for the marketplaces: the run before may
// have been stopped before it queued anything.
function test_products_import_weekly_unchanged_rows()
{
	$source = import_products_weekly_test_source();
	$update = strpos($source, "UPDATE products \n                        SET\n                            \$update_values");
	$affected = strpos($source, '$row_changed = (mysqli_affected_rows(db::$con) > 0);');
	$side = strpos($source, 'pg_products_import_side_state($product_id) !== $side_before');
	$stamp = strpos($source, "UPDATE products SET user = ?, timestamp = UNIX_TIMESTAMP() WHERE id = ?");
	$queue = strpos($source, '$marketplace_product_ids[] = $product_id;');

	pg_assert_true(($update !== false) && ($affected > $update) && ($side > $affected) && ($stamp > $side), 'stamped after everything the row writes was compared');
	pg_assert_true(($queue !== false) && ($queue < $side), 'queued either way');
	pg_assert_contains('$product_unchanged_count ++;', $source, 'counted apart');
}

// An import stopped between a product and its address left a product whose
// page could not be opened: both are written by one statement.
function test_products_import_weekly_new_product_has_its_address()
{
	$source = import_products_weekly_test_source();
	$address = strpos($source, "\$insert_columns .= ', address_name';");

	pg_assert_true(($address !== false) && ($address < strpos($source, 'INSERT INTO products (')), 'the address is part of the insert');
	pg_assert_same(false, strpos($source, 'UPDATE products SET address_name'), 'and no second statement');
}
