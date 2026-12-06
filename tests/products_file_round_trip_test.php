<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The products file Export Products writes and Import Products reads back: a
 * custom field labelled like a fixed heading, and a workbook cell longer than
 * Excel holds.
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

function test_products_file_fixed_column_reads_every_spelling()
{
	pg_assert_same('brand', pg_products_import_fixed_column('Brand'));
	pg_assert_same('notes', pg_products_import_fixed_column(' NOTES '));
	pg_assert_same('short_description', pg_products_import_fixed_column('Short Description'));
	pg_assert_same('required_product', pg_products_import_fixed_column('required_product_id'), 'the heading, not the column');
	pg_assert_same('compare_at_price', pg_products_import_fixed_column('compare_at_price'));
	pg_assert_same('custom_field_3', pg_products_import_fixed_column('Custom Field 3'));
	pg_assert_same(false, pg_products_import_fixed_column('Fabric'));
	pg_assert_same(false, pg_products_import_fixed_column('custom_field_5'));
	pg_assert_same(false, pg_products_import_fixed_column(''));
}

function test_products_file_custom_heading_moves_a_fixed_label_only()
{
	pg_assert_same('custom_field_1', pg_products_export_custom_heading('Brand', 1));
	pg_assert_same('custom_field_2', pg_products_export_custom_heading('Weight ', 2));
	pg_assert_same('custom_field_4', pg_products_export_custom_heading('custom_field_1', 4), 'another slot\'s heading');
	pg_assert_same('Fabric', pg_products_export_custom_heading('Fabric', 3), 'any other label stays');
	pg_assert_same('Kumaş Türü', pg_products_export_custom_heading('Kumaş Türü', 1));
}

function test_products_file_convert_asks_fixed_headings_first()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php');
	pg_assert_true(preg_match('/^function convert_column_name\(.*?^\}/ms', $source, $match) === 1, 'convert_column_name() found');
	$body = $match[0];

	$fixed = strpos($body, 'pg_products_import_fixed_column(');
	$label = strpos($body, 'ECOMMERCE_CUSTOM_PRODUCT_FIELD_1_LABEL');
	pg_assert_true(($fixed !== false) && ($label !== false) && ($fixed < $label), 'fixed headings before the custom labels');
}

function test_products_file_cell_cut_keeps_short_values()
{
	pg_assert_same('', pg_products_export_cell_cut(''));
	pg_assert_same('Çay', pg_products_export_cell_cut('Çay'));

	$exact = str_repeat('ş', 32767);
	pg_assert_same($exact, pg_products_export_cell_cut($exact), '32,767 letters of two bytes each stay whole');
}

function test_products_file_cell_cut_ends_a_long_value_with_the_mark()
{
	$long = str_repeat('a', 40000);
	$cut = pg_products_export_cell_cut($long);

	pg_assert_same(32767, mb_strlen($cut, 'UTF-8'), 'what Excel holds');
	pg_assert_same(PG_PRODUCTS_FILE_CUT_MARK, substr($cut, -strlen(PG_PRODUCTS_FILE_CUT_MARK)), 'ends with the mark');

	$letters = pg_products_export_cell_cut(str_repeat('ğ', 32768));
	pg_assert_same(32767, mb_strlen($letters, 'UTF-8'), 'counted in letters, not bytes');
	pg_assert_same(1, preg_match('//u', $letters), 'no letter cut in half');
}

function test_products_file_cut_mark_survives_the_xml_and_is_fixed()
{
	pg_assert_same(PG_PRODUCTS_FILE_CUT_MARK, pg_products_export_xml(PG_PRODUCTS_FILE_CUT_MARK), 'no character the XML changes');
	pg_assert_true(strpos((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php'), "define('PG_PRODUCTS_FILE_CUT_MARK', '") !== false, 'a plain constant, never lang()');
}

function test_products_file_cut_positions_find_the_mark()
{
	$row = array('SKU-1', 'short', 'x' . PG_PRODUCTS_FILE_CUT_MARK, '', PG_PRODUCTS_FILE_CUT_MARK . ' edited after');

	pg_assert_same(array(2, 4), pg_products_import_cut_positions($row, array(1, 2, 3, 4, 9)));
	pg_assert_same(array(), pg_products_import_cut_positions($row, array(0, 1, 3)));
}

function test_products_file_sheet_writes_the_cut_value()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/export_products_f.php');
	pg_assert_contains('pg_products_export_xml(pg_products_export_cell_cut($value))', $source, 'the workbook cuts');

	pg_assert_true(preg_match('/^function pg_products_export_csv_line\(.*?^\}/ms', $source, $match) === 1, 'CSV line writer found');
	pg_assert_true(strpos($match[0], 'pg_products_export_cell_cut') === false, 'the CSV stays whole');
}
