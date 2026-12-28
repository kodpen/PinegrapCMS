<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Who bought a product: the buyers of a bundle it was sold in are found by
 * the Orders list's product filter, its Product Name search and the contact
 * group rules, not only those who bought it on a line of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');

// "Bought a product" and "Bought from a product group" read what a bundle
// line was sold with; "no" keeps such a buyer out.
function test_product_recall_group_rules_read_bundles()
{
	foreach (array('bought_product' => 'order_item_components.product_id = ?', 'bought_product_group' => 'products_groups_xref.product = order_item_components.product_id') as $key => $part) {
		$yes = pg_audience_sql(array('conditions' => array(array('key' => $key, 'op' => 'yes', 'value' => 12))), 1800000000);
		pg_assert_contains($part, $yes['sql'], $key . ': the contents of a sold bundle');
		pg_assert_same(array(12, 12), $yes['params'], $key . ': on its own line and in a bundle');
		pg_assert_same(2, substr_count($yes['sql'], "orders.status IN ('complete', 'exported')"), $key . ': finished orders in both');
		pg_assert_same(1, preg_match('/\(\(contacts\.id IN \(.+\)\) OR \(contacts\.id IN \(.+\)\)\)/', $yes['sql']), $key . ': either way counts');

		$no = pg_audience_sql(array('conditions' => array(array('key' => $key, 'op' => 'no', 'value' => 12))), 1800000000);
		pg_assert_same(1, preg_match('/\(\(\(contacts\.id NOT IN \(.+\)\).*\) AND \(\(contacts\.id NOT IN \(.+\)\).*\)\)/', $no['sql']), $key . ': neither way');
	}
}

// The product filter keeps to the product's own lines, as the Performance
// card counts them, until the bundles are asked for.
function test_product_recall_orders_filter_takes_bundles_when_asked()
{
	$own = pg_order_list_product_sql(42, '');

	pg_assert_true(strpos($own, 'order_item_components') === false, 'its own lines alone');
	pg_assert_same(
		" AND ((orders.id IN (SELECT order_items.order_id FROM order_items WHERE order_items.product_id = '42'))"
		. " OR (orders.id IN (SELECT order_item_components.order_id FROM order_item_components WHERE order_item_components.product_id = '42')))",
		pg_order_list_product_sql(42, '', true), 'and the bundles it was sold in');
	pg_assert_same('', pg_order_list_product_sql(0, '', true), 'no product: no condition');

	$state = pg_order_page_list_state(array('product_id' => '42', 'product_bundles' => '1'));
	pg_assert_same('1', $state['product_bundles'] ?? '', 'an export and a later batch read the same orders');
}

// The line above the list says when a product was sold in bundles too.
function test_product_recall_orders_note_offers_the_bundles()
{
	$plain = pg_order_list_product_note_html(42, 'Kettle', 'K-1', 'k1');
	pg_assert_true(strpos($plain, 'product_bundles') === false, 'never sold in a bundle: nothing to offer');

	$offer = pg_order_list_product_note_html(42, 'Kettle', 'K-1', 'k1', false);
	pg_assert_contains('href="view_orders.php?product_bundles=1&amp;list_tab=k1"', $offer);
	pg_assert_contains(h(lang('Show the orders of its bundles too')), $offer);

	$with = pg_order_list_product_note_html(42, 'Kettle', 'K-1', 'k1', true);
	pg_assert_contains('href="view_orders.php?product_bundles=&amp;list_tab=k1"', $with);
	pg_assert_contains(h(lang('Leave the bundles out')), $with);
	pg_assert_contains(h(lang(array('string' => 'Orders of the product {var:1} and of the bundles it was sold in', 'vars' => array('Kettle (K-1)')))), $with);
}

// The Product Name search finds a bundle's line by what was in it.
function test_product_recall_name_search_reads_bundles()
{
	pg_assert_same('', pg_order_list_bundle_name_sql("'%x%'", false), 'before the bundles exist');
	pg_assert_same(
		" OR (order_items.id IN (SELECT order_item_components.order_item_id FROM order_item_components"
		. " INNER JOIN products ON products.id = order_item_components.product_id"
		. " WHERE (products.name LIKE '%x%') OR (products.short_description LIKE '%x%')))",
		pg_order_list_bundle_name_sql("'%x%'", true));

	$titled = pg_order_list_bundle_name_sql("'%x%'", true, true);
	pg_assert_contains(' LEFT JOIN products', $titled, 'a product deleted since the sale is found too');
	pg_assert_contains("OR (order_item_components.product_title LIKE '%x%')))", $titled, 'by the name it was sold under');
}
