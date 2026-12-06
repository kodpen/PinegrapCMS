<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Orders list's product filter (includes/fn/order_list.php):
 * one product by its id, as Edit Product's Performance card links to it,
 * beside the Product Name search, which matches parts of SKUs and names.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_order_list_product_id_reads_a_positive_id_only()
{
	pg_assert_same(42, pg_order_list_product_id('42'), 'an id');
	pg_assert_same(0, pg_order_list_product_id(''), 'empty: no filter');
	pg_assert_same(0, pg_order_list_product_id(null), 'none: no filter');
	pg_assert_same(0, pg_order_list_product_id('0'), 'zero: no filter');
	pg_assert_same(0, pg_order_list_product_id('-3'), 'negative: no filter');
	pg_assert_same(0, pg_order_list_product_id('GC10'), 'a SKU is not an id');
	pg_assert_same(0, pg_order_list_product_id('12abc'), 'not a whole number');
	pg_assert_same(0, pg_order_list_product_id(array('1')), 'not a string');
}

function test_order_list_product_sql_matches_the_product_exactly()
{
	pg_assert_same('', pg_order_list_product_sql(0, ''), 'no product: no condition');

	$sql = pg_order_list_product_sql(42, ' AND (order_items.saved_for_later = 0)');

	pg_assert_same(" AND (orders.id IN (SELECT order_items.order_id FROM order_items WHERE order_items.product_id = '42' AND (order_items.saved_for_later = 0)))", $sql, 'the orders holding an active line of the product');
	pg_assert_true(strpos($sql, 'LIKE') === false, 'an exact id, never a search (#13145)');
	pg_assert_same(" AND (orders.id IN (SELECT order_items.order_id FROM order_items WHERE order_items.product_id = '7'))", pg_order_list_product_sql(7, ''), 'before the saved-line column exists');
}

function test_order_list_product_note_html()
{
	$html = pg_order_list_product_note_html(42, 'Shirt <b>', 'SHIRT&1');

	pg_assert_contains('Shirt &lt;b&gt;', $html, 'the name, escaped');
	pg_assert_contains('SHIRT&amp;1', $html, 'the SKU, escaped');
	pg_assert_contains('href="view_orders.php?product_id="', $html, 'a link that takes the filter off');
	pg_assert_contains(lang('Show every product'), $html);

	pg_assert_contains('GC10', pg_order_list_product_note_html(5, '', 'GC10'), 'no name: the SKU');
	pg_assert_contains('#9', pg_order_list_product_note_html(9, '', ''), 'a deleted product: its id');
	pg_assert_same('', pg_order_list_product_note_html(0, 'X', 'Y'), 'no filter: nothing');
}
