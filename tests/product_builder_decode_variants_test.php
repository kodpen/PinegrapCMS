<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_pb_decode_variants() (product_builder.php), the reader of the
 * variant matrix the product screen posts as JSON: a row field that is not
 * text (a list, an object, a number) is read as text or skipped, never
 * handed to trim(), which throws a TypeError on PHP 8.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/product_builder.php');

function test_decode_variants_reads_a_plain_row()
{
	$rows = pg_pb_decode_variants(json_encode(array(array(
		'name'               => ' TEE-S ',
		'short_description'  => ' Tee ',
		'price'              => '12,50',
		'inventory'          => '1',
		'inventory_quantity' => ' 4 ',
		'gtin'               => ' 123 ',
		'barcode'            => '',
		'images'             => array(' a.jpg ', ''),
		'attributes'         => array(array('attribute_id' => '3', 'option_id' => '7')),
	))));

	pg_assert_same(1, count($rows), 'one row');
	pg_assert_same('TEE-S', $rows[0]['name'], 'name trimmed');
	pg_assert_same('Tee', $rows[0]['short_description'], 'short description trimmed');
	pg_assert_same('12,50', $rows[0]['price'], 'price kept as typed');
	pg_assert_same('4', $rows[0]['inventory_quantity'], 'stock trimmed');
	pg_assert_same('123', $rows[0]['gtin'], 'GTIN trimmed');
	pg_assert_same(array('a.jpg'), $rows[0]['images'], 'blank image dropped');
	pg_assert_same(array(array('attribute_id' => 3, 'option_id' => 7)), $rows[0]['attributes'], 'pair read as ids');
}

function test_decode_variants_number_fields_read_as_text()
{
	$rows = pg_pb_decode_variants('[{"name": 1001, "short_description": 5, "price": 9.5, "inventory_quantity": 3, "gtin": 4006381333931}]');

	pg_assert_same('1001', $rows[0]['name'], 'a numeric SKU is text');
	pg_assert_same('5', $rows[0]['short_description'], 'a numeric name is text');
	pg_assert_same('3', $rows[0]['inventory_quantity'], 'a numeric stock is text');
	pg_assert_same('4006381333931', $rows[0]['gtin'], 'a numeric GTIN is text');
}

function test_decode_variants_list_fields_do_not_throw()
{
	$rows = pg_pb_decode_variants('[{"name": "A", "short_description": ["x"], "price": {"a": 1}, "inventory_quantity": [1], "gtin": [], "barcode": {"b": 2}, "images": [["c.jpg"], "d.jpg"]}, {"name": ["B"]}, {"name": "C"}]');

	pg_assert_same(2, count($rows), 'the row whose SKU is a list is skipped');
	pg_assert_same('A', $rows[0]['name'], 'first row kept');
	pg_assert_same('', $rows[0]['short_description'], 'a list name is empty');
	pg_assert_same('0', $rows[0]['price'], 'a list price is 0');
	pg_assert_same('', $rows[0]['inventory_quantity'], 'a list stock is empty');
	pg_assert_same('', $rows[0]['gtin'], 'a list GTIN is empty');
	pg_assert_same('', $rows[0]['barcode'], 'a list barcode is empty');
	pg_assert_same(array('d.jpg'), $rows[0]['images'], 'a list image is dropped');
	pg_assert_same('C', $rows[1]['name'], 'the row after the skipped one is kept');
}

function test_decode_variants_recurring_lists_are_dropped()
{
	$rows = pg_pb_decode_variants('[{"name": "A", "recurring": {"number_of_payments": ["2"], "payment_period": "Monthly", "start": 0, "other": "x"}}]');

	pg_assert_same(array('start' => 0, 'payment_period' => 'Monthly'), array('start' => $rows[0]['recurring']['start'], 'payment_period' => $rows[0]['recurring']['payment_period']), 'scalar values kept');
	pg_assert_false(array_key_exists('number_of_payments', $rows[0]['recurring']), 'a list value is dropped');
	pg_assert_false(array_key_exists('other', $rows[0]['recurring']), 'an unknown column is dropped');
}
