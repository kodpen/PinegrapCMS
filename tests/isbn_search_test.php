<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of a book found by either of its numbers (includes/fn/isbn.php): the
 * ten-digit ISBN and the 978 number under its bars, in the product search,
 * at the till and in a pasted list.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pasted_order_list.php');

// A till that is given 0-306-40615-2 sells the book kept as 9780306406157.
function test_isbn_whole_code_names_the_book_by_either_number()
{
	$sql = pg_product_search_whole_sql('0-306-40615-2', 'products', '', true);
	pg_assert_same(4, substr_count($sql, " = '9780306406157')"), 'ID / SKU, MPN, GTIN and barcode');
	pg_assert_same(4, substr_count($sql, " = '0306406152')"), 'and as typed');
	pg_assert_same(substr_count($sql, '('), substr_count($sql, ')'));

	$sql = pg_product_search_whole_sql('978-3-16-148410-0', 'products', '', true);
	pg_assert_same(4, substr_count($sql, " = '316148410x')"), 'a scan finds the book kept by its old number');
	pg_assert_same(4, substr_count(pg_product_search_whole_sql('3-16-148410-X', 'products', '', true), " = '9783161484100')"));

	pg_assert_false(strpos(pg_product_search_whole_sql('0306406153', 'products', '', true), '978') !== false, 'a ten-digit number that is no ISBN');
	pg_assert_same('', pg_isbn_twin('9791032305690'), '979 has no old number');
	pg_assert_same('043942089x', pg_isbn_twin('9780439420891'));
}

function test_isbn_search_box_finds_the_book_by_either_number()
{
	$where = pg_product_search_column_where('0-306-40615-2', array('expr' => 'p.gtin', 'code' => 'products.gtin'), '');
	pg_assert_same(array('%0-306-40615-2%', '%0306406152%', '9780306406157'), $where['params']);
	pg_assert_same(3, substr_count($where['sql'], '?'));

	$keywords = pg_product_search_column_where('0-306-40615-2', array('expr' => 'p.keywords', 'code' => 'products.keywords'), '');
	pg_assert_same(2, count($keywords['params']), 'the keywords are searched as typed');
}

// A school sends its list with the numbers of the old edition's title page.
function test_isbn_pasted_list_reads_either_number()
{
	$products = array(
		7 => array('name' => 'B-WAL', 'mpn' => '', 'gtin' => '9780306406157'),
		8 => array('name' => '043942089X', 'mpn' => '', 'gtin' => ''),
		9 => array('name' => 'B-X', 'mpn' => '', 'gtin' => '9791032305690'),
	);
	$found = pg_pasted_list_match(array('0-306-40615-2', '0306406152', '978-0-439-42089-1', '043942089X', '0306406153'), $products);

	pg_assert_same(array(7), $found['0-306-40615-2']['ids']);
	pg_assert_same(array(7), $found['0306406152']['ids']);
	pg_assert_same(array(8), $found['978-0-439-42089-1']['ids']);
	pg_assert_same(array(8), $found['043942089X']['ids']);
	pg_assert_same(array(), $found['0306406153']['ids']);

	$sql = pg_pasted_list_codes_sql(array('0-306-40615-2'), '');
	pg_assert_contains("'9780306406157'", $sql, 'the query reads the row the match needs');
}
