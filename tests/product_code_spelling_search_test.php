<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a product code is found however its dashes, slashes and blanks
 * are typed (pg_list_search_code(), pg_list_search_code_sql() and
 * pg_list_search_where() in includes/fn/list_paging.php): "AB12003" finds
 * the part "AB-1200/3" in the site search, the shop, the products list, the
 * panel search and the product picker.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker_products.php');

function test_product_code_spelling_is_one_code()
{
	foreach (array('AB-1200/3', 'ab1200 3', 'AB12003', 'ab 1200–3', 'AB.1200_3') as $typed) {
		pg_assert_same('ab12003', pg_list_search_code($typed), $typed);
	}

	pg_assert_same('iş77i', pg_list_search_code('IŞ-77/İ'), 'the Turkish letters fold');
	pg_assert_same('iş77i', pg_list_search_code('ış77ı'));
	pg_assert_same('m20', pg_list_search_code('M-20'));
}

function test_product_code_spelling_leaves_other_words_alone()
{
	foreach (array('', 'kapak contası', "O'Neil 50%", '50%_off', '12', '12-0', '1200', 'A1', '%12003', '1.234,50', '12500.00', '12.500') as $typed) {
		pg_assert_same('', pg_list_search_code($typed), $typed);
	}

	pg_assert_same('12003', pg_list_search_code('1200-3'), 'a long number is a code');
	pg_assert_same('9901122', pg_list_search_code('990.11.22'), 'a dotted code is no amount');
}

// The column's text after the REPLACE() steps of the condition.
function product_code_spelling_stored($column, $text)
{
	preg_match_all("/, '([^']*)', '([^']*)'\\)|'(İ|ı)', 'i'\\)/u", pg_list_search_code_sql($column, 'utf8mb4'), $steps, PREG_SET_ORDER);

	foreach ($steps as $step) {
		$text = str_replace($step[1], $step[2], $text);
	}

	return mb_strtolower($text, 'UTF-8');
}

function test_product_code_spelling_reads_the_stored_code_alike()
{
	foreach (array('AB-1200/3', 'AB 1200 3', 'IŞ-77/İ', 'CD.45.10', 'KL_7(2)') as $stored) {
		pg_assert_same(pg_list_search_code($stored), product_code_spelling_stored('products.name', $stored), $stored);
	}

	// Keywords stay apart, so no code is made of the end of one and the
	// start of the next.
	pg_assert_same('conta, ab12003, mp77', product_code_spelling_stored('products.keywords', 'conta, AB-1200/3, MP-77'));
}

function test_product_code_spelling_only_in_code_columns()
{
	$where = pg_list_search_where(array('ab1200 3'), array('products.name', 'products.short_description'), array(), 'utf8mb4');

	pg_assert_contains(pg_list_search_code_sql('products.name', 'utf8mb4') . ' LIKE ?', $where['sql']);
	pg_assert_same(true, in_array('%ab12003%', $where['params'], true));
	pg_assert_same(1, substr_count($where['sql'], "'-', ''"), 'the description is matched as typed');
	pg_assert_same(substr_count($where['sql'], '?'), count($where['params']));
	pg_assert_same('', pg_list_search_code_sql('contacts.company', 'utf8mb4'));

	$where = pg_list_search_where(array('Kapak'), array('products.name'), array(), 'utf8mb4');
	pg_assert_same('(products.name LIKE ?)', $where['sql'], 'a word is no code');
}

function test_product_code_spelling_reaches_the_site_search()
{
	$condition = pg_catalog_search_condition('products.name', 'contains', 'AB12003', 'utf8mb4');
	pg_assert_same(true, in_array('%ab12003%', $condition['params'], true));

	$condition = pg_catalog_search_condition('products.keywords', 'contains', 'AB1200/3', 'utf8mb4');
	pg_assert_same(true, in_array('%ab12003%', $condition['params'], true), 'the code a part replaces, kept in its keywords');
}

function test_product_code_spelling_in_the_picker()
{
	$rows = array(
		array('id' => 1, 'name' => 'AB-1200/31', 'short_description' => 'Conta'),
		array('id' => 2, 'name' => 'ZX-1', 'short_description' => 'Kapak'),
		array('id' => 3, 'name' => 'X-AB 1200/3', 'short_description' => 'Conta'),
	);

	pg_assert_same(array(1, 3), array_column(pg_picker_product_matches($rows, 'ab1200 3'), 'id'), 'a code that starts with it first');
	pg_assert_same(array(2), array_column(pg_picker_product_matches($rows, 'kapak'), 'id'));
	pg_assert_same(array(), pg_picker_product_matches($rows, 'ab 99'));
}
