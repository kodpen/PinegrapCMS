<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product code rule of the product screen: a product code
 * (products.name, "Product ID / SKU") another product holds is refused on
 * create and on edit, a variant set may not write one code twice, and the
 * refusal names the product that holds it.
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
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');

function test_product_name_repeated_in_one_post()
{
	pg_assert_same('', pg_product_names_repeated(array('A-1', 'A-2', 'B-1')));
	pg_assert_same('a-1', pg_product_names_repeated(array('A-1', 'A-2', 'a-1')), 'a case difference is the same code');
	pg_assert_same('A-2', pg_product_names_repeated(array('A-1', ' A-2', 'A-2 ')), 'trimmed, as it is written');
	pg_assert_same('', pg_product_names_repeated(array('', ' ', 'A-1')), 'an empty row is not a code');
}

function test_product_name_posted_names_single_product()
{
	pg_assert_same(array('KORNA-12'), pg_pb_posted_product_names(array('name' => ' KORNA-12 ')));
	pg_assert_same(array(), pg_pb_posted_product_names(array('name' => '  ')), 'an empty code is the required check\'s');
	pg_assert_same(array('KORNA-12V'),
		pg_pb_posted_product_names(array('name' => 'KORNA', 'variants_json' => '[{"name":"KORNA-12V"}]')),
		'a single matrix row writes its own code');
	pg_assert_same(array('KORNA'),
		pg_pb_posted_product_names(array('name' => 'KORNA', 'variants_json' => '[{"name":""}]')),
		'a matrix row without a code keeps the typed one');
}

function test_product_name_posted_names_variant_set()
{
	pg_assert_same(array('KORNA-12V', 'KORNA-24V'),
		pg_pb_posted_product_names(array('name' => 'KORNA', 'variants_json' => '[{"name":"KORNA-12V"},{"name":"KORNA-24V"}]')),
		'a set writes one code per row; the typed code is only their prefix');
}

function test_product_name_posted_names_edit()
{
	pg_assert_same(array('KORNA-12'),
		pg_pb_posted_product_names(array('name' => 'KORNA-12', 'variants_json' => '[{"name":"X"},{"name":"Y"}]'), 7),
		'editing writes one product, whatever else was posted');
}

function test_product_name_taken_text()
{
	$holder = array('id' => 42, 'name' => 'KORNA-12', 'short_description' => '12 Volt <Korna>', 'recycled' => '0');

	$text = pg_product_name_taken_text('korna-12', $holder);

	pg_assert_contains('korna-12', $text);
	pg_assert_contains('12 Volt <Korna>', $text, 'the holder is named by its title');
	pg_assert_false(strpos($text, 'Recycle Bin') !== false);

	pg_assert_contains('12 Volt &lt;Korna&gt;', pg_product_name_taken_text('korna-12', $holder, true), 'escaped for a page');

	$untitled = pg_product_name_taken_text('X', array_merge($holder, array('short_description' => ' ')));
	pg_assert_contains('#42', $untitled, 'a product without a title is named by its number');

	pg_assert_contains('Recycle Bin', pg_product_name_taken_text('X', array_merge($holder, array('recycled' => '1'))),
		'a binned product still holds its code, and the text says where it is');
}

// The reverse of a barcode on another product's code: a code that is another
// product's barcode would scan as that product.
function test_product_name_taken_by_a_barcode_text()
{
	$holder = array('id' => 185, 'name' => 'FD-A', 'short_description' => 'Import A', 'recycled' => '0', 'barcode' => '1');

	$text = pg_product_name_taken_text('8690000000017', $holder);

	pg_assert_contains('8690000000017', $text);
	pg_assert_contains('Import A', $text);
	pg_assert_contains('barcode', $text, 'says it is a barcode, not a product code');
	pg_assert_false(strpos($text, 'Recycle Bin') !== false);

	$binned = pg_product_name_taken_text('8690000000017', array_merge($holder, array('recycled' => '1')));
	pg_assert_contains('Recycle Bin', $binned);
	pg_assert_contains('barcode', $binned);
}

function test_product_name_holder_looks_at_barcodes()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$start = strpos($source, "\nfunction pg_product_name_holder(");
	$end = strpos($source, "\nfunction ", $start + 10);
	$body = substr($source, $start, $end - $start);

	pg_assert_contains('FROM product_barcodes', $body, 'another product\'s barcode holds the code too');
	pg_assert_contains("'1' AS barcode", $body, 'and is told apart from a product code');
}

function test_product_name_checked_before_anything_is_written()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/product_builder.php');
	$start = strpos($source, "\nfunction pg_pb_validate_product_post(");
	$end = strpos($source, "\nfunction ", $start + 10);
	$body = substr($source, $start, $end - $start);

	pg_assert_contains('pg_pb_posted_product_names($_POST, $product_id)', $body);
	pg_assert_contains('pg_product_name_holder(', $body);
	pg_assert_contains('pg_product_names_repeated(', $body);

	foreach (array('add_product.php', 'edit_product.php') as $screen) {
		$screen_source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $screen);
		pg_assert_contains('pg_pb_validate_product_post(', $screen_source, $screen . ' runs the checks');
	}
}

// A change on a card holds the code to the rule of the product screen, when
// it is proposed and again when it is applied.
function test_product_name_taken_is_refused_on_a_change_card()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_reach_fields.php');

	$asked = array();
	$lookup = function ($name, $except_id) use (&$asked) {
		$asked[] = array($name, $except_id);
		$holders = array(
			'MUG-1' => array('id' => 42, 'name' => 'MUG-1', 'short_description' => 'Blue mug', 'recycled' => '0', 'barcode' => '0'),
			'8690000000017' => array('id' => 43, 'name' => 'CUP', 'short_description' => 'Red cup', 'recycled' => '0', 'barcode' => '1'),
		);

		return $holders[$name] ?? null;
	};
	$record = array('id' => 7, 'name' => 'MUG-2');

	pg_assert_contains('Blue mug', ws_pf_code_refusal('update', $record, array('name' => 'MUG-1'), $lookup), 'another product\'s code, its holder named');
	pg_assert_contains('barcode of Red cup', ws_pf_code_refusal('update', $record, array('name' => '8690000000017'), $lookup), 'another product\'s barcode');
	pg_assert_contains('Red cup', ws_pf_code_refusal('create', null, array('name' => '8690000000017'), $lookup), 'a new product\'s too');
	pg_assert_same(array(array('MUG-1', 7), array('8690000000017', 7), array('8690000000017', 0)), $asked, 'the product itself is left out');

	pg_assert_same('', ws_pf_code_refusal('update', $record, array('name' => 'MUG-3'), $lookup), 'a free code');

	$asked = array();
	pg_assert_same('', ws_pf_code_refusal('update', array('id' => 7, 'name' => 'MUG-1'), array('name' => 'MUG-1', 'price' => 100), $lookup), 'its own code sent back, in a shop that holds it twice');
	pg_assert_same('', ws_pf_code_refusal('update', $record, array('price' => 100), $lookup), 'no code in the change');
	pg_assert_same('', ws_pf_code_refusal('delete', $record, array('name' => 'MUG-1'), $lookup), 'nor in a delete');
	pg_assert_same(array(), $asked, 'nothing is looked up for these');

	pg_assert_contains('ws_pf_code_refusal($action, $record, (array) $values)', pg_test_function_source('ws_change_check'), 'asked by the check every card passes');
}
