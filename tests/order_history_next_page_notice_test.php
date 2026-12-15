<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Which form carries the "A new order has been created" / "The order has
 * been retrieved" notice of the order history's Reorder and Retrieve
 * links to the retrieve order next page (pg_order_history_notice_form()):
 * a classic shopping cart or express order page by its type, a page drawn
 * in the visual designer by the cart or express order widget it places.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_order_history_notice_form_classic_pages()
{
	pg_assert_same('shopping_cart', pg_order_history_notice_form('shopping cart', array()), 'classic cart page');
	pg_assert_same('express_order', pg_order_history_notice_form('express order', array()), 'classic express order page');
	pg_assert_same('shopping_cart', pg_order_history_notice_form('shopping cart', array('express_order')), 'the type wins over a widget');
}

function test_order_history_notice_form_designer_pages()
{
	pg_assert_same('shopping_cart', pg_order_history_notice_form('standard', array('menu', 'shopping_cart')), 'designer page with the cart widget');
	pg_assert_same('express_order', pg_order_history_notice_form('standard', array('express_order')), 'designer page with the express order widget');
	pg_assert_same('shopping_cart', pg_order_history_notice_form('standard', array('shopping_cart', 'express_order')), 'the first of the two widgets');
	pg_assert_same('express_order', pg_order_history_notice_form('standard', array('express_order', 'shopping_cart')), 'the first of the two widgets, other order');
}

function test_order_history_notice_form_no_place()
{
	pg_assert_same('', pg_order_history_notice_form('standard', array()), 'designer page without a cart widget');
	pg_assert_same('', pg_order_history_notice_form('standard', array('catalog_listing')), 'another widget only');
	pg_assert_same('', pg_order_history_notice_form(null, array()), 'page not found');
	pg_assert_same('', pg_order_history_notice_form('', 'shopping_cart'), 'widgets not a list');
}

function test_order_history_endpoints_use_the_notice_form()
{
	$root = dirname(__DIR__) . '/pinegrap/';
	foreach (array('order_history_reorder.php', 'order_history_retrieve_order.php') as $file) {
		$source = (string) file_get_contents($root . $file);
		pg_assert_contains('pg_order_history_next_page_form(ECOMMERCE_RETRIEVE_ORDER_NEXT_PAGE_ID)', $source, $file . ' picks the form through the helper');
		pg_assert_same(false, strpos($source, 'switch ($page_type)') !== false, $file . ' no longer switches on the page type alone');
	}
}
