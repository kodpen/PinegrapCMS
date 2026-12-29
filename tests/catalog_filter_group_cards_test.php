<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a Catalog List with a filter on keeps only the group cards that
 * hold a matching product somewhere in their tree, by the condition the
 * product list asks. The queries run on a small SQLite catalogue; that the
 * listing hands one condition to both is read in the source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');

// The cards 10 (with 11 under it and 12 under that), 20, 30 (a donation),
// 40 (its only product switched off) and 50 (no product); as
// _pg_catalog_group_subtree_ids() returns their trees.
function catalog_filter_group_cards_trees()
{
	return array(10 => array(10, 11, 12), 20 => array(20), 30 => array(30), 40 => array(40), 50 => array(50));
}

function catalog_filter_group_cards_rows($filter_sql)
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec("CREATE TABLE products (id INTEGER, price INTEGER, selection_type TEXT, enabled INTEGER, inventory INTEGER, inventory_quantity INTEGER, backorder INTEGER)");
	$db->exec("CREATE TABLE products_groups_xref (product INTEGER, product_group INTEGER)");
	$db->exec("CREATE TABLE products_attributes_xref (product_id INTEGER, attribute_id INTEGER, option_id INTEGER)");
	$db->exec("CREATE TABLE market_prices (market_id INTEGER, product_id INTEGER, price INTEGER)");
	$db->exec("INSERT INTO products VALUES (1, 29995, 'quantity', 1, 0, 0, 0), (2, 1000, 'quantity', 1, 1, 0, 0), (3, 1000, 'quantity', 1, 0, 0, 0),
		(4, 0, 'donation', 1, 0, 0, 0), (5, 1000, 'quantity', 0, 0, 0, 0)");
	$db->exec("INSERT INTO products_groups_xref VALUES (1, 10), (2, 12), (2, 11), (3, 20), (4, 30), (5, 40)");
	$db->exec("INSERT INTO products_attributes_xref VALUES (1, 7, 70), (3, 7, 71), (3, 8, 80)");
	$db->exec("INSERT INTO market_prices VALUES (4, 3, 5000)");

	return $db->query(pg_catalog_card_products_sql(catalog_filter_group_cards_trees(), $filter_sql))->fetchAll(PDO::FETCH_ASSOC);
}

function catalog_filter_group_cards_kept($filter_sql)
{
	return pg_catalog_groups_with_match(catalog_filter_group_cards_trees(), catalog_filter_group_cards_rows($filter_sql));
}

function test_catalog_filter_group_cards_by_price()
{
	pg_assert_same(array(10, 20), catalog_filter_group_cards_kept(" AND products.price >= '500' AND products.price <= '2000' "), 'a match two groups down keeps the card');
	pg_assert_same(array(10), catalog_filter_group_cards_kept(" AND products.price >= '20000' "), 'the group that holds the dear one');
	pg_assert_same(array(30), catalog_filter_group_cards_kept(" AND products.price <= '200' "), 'a donation is a product of the list');
	pg_assert_same(array(), catalog_filter_group_cards_kept(" AND products.price >= '100' AND products.price <= '200' "), 'no card for a range nothing meets');
}

function test_catalog_filter_group_cards_all_filters_on_one_product()
{
	$option = function ($attribute, $value) {
		return " AND EXISTS (SELECT 1 FROM products_attributes_xref _pax WHERE _pax.product_id = products.id AND _pax.attribute_id = '$attribute' AND _pax.option_id = '$value') ";
	};
	$in_stock = ' AND NOT (products.inventory = 1 AND products.inventory_quantity <= 0 AND products.backorder = 0) ';

	pg_assert_same(array(20), catalog_filter_group_cards_kept($option(7, 71) . $option(8, 80)), 'both attributes');
	pg_assert_same(array(), catalog_filter_group_cards_kept($option(7, 70) . " AND products.price <= '2000' "), 'one product meets the attribute, another the price');
	pg_assert_same(array(20), catalog_filter_group_cards_kept($in_stock . " AND products.price = '1000' "), 'the sold out one does not count');
}

// A market of another country: the price compared is the one charged there.
function test_catalog_filter_group_cards_market_price()
{
	$price = 'COALESCE((SELECT market_prices.price FROM market_prices WHERE market_prices.market_id = 4 AND market_prices.product_id = products.id), ROUND(products.price * 0.5))';

	pg_assert_same(array(20), catalog_filter_group_cards_kept(" AND $price >= 4000 AND $price <= 6000 "), 'the fixed price of the market');
	pg_assert_same(array(10), catalog_filter_group_cards_kept(" AND $price >= 400 AND $price <= 600 "), 'the converted price');
}

// Without a filter the rows are those of the cards' price ranges.
function test_catalog_filter_group_cards_no_filter()
{
	$ids = array_map('intval', array_column(catalog_filter_group_cards_rows(''), 'pid'));
	sort($ids);

	pg_assert_same(array(1, 2, 2, 3), $ids, 'every product on sale that is no donation');
	pg_assert_contains("selection_type != 'donation'", pg_catalog_card_products_sql(catalog_filter_group_cards_trees()), 'left out by the server');
}

// The product list and the cards ask one condition: the filters are built
// once, and both queries are given that text.
function test_catalog_filter_group_cards_one_condition()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');
	$start = strpos($source, 'function _render_system_widget_catalog_listing(');
	$body = substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);

	pg_assert_contains('$search_where = $_pg_search_where . $extra_conditions;', $body, 'the list: the text searched and the filters');
	pg_assert_same(1, substr_count($body, 'pg_catalog_card_products_sql($_pg_subtree, $extra_conditions, $_pg_sets_only)'), 'the cards: the same filters, in one query');
	pg_assert_same(1, substr_count($body, 'pg_catalog_groups_with_match('), 'and the cards without a match go');

	$filters = substr($body, strpos($body, '$_pg_search_where = '));
	$filters = substr($filters, 0, strpos($filters, '$search_where = $_pg_search_where'));

	foreach (array('$pmin_param', '$pmax_param', '$stock_filter_active', '$active_attr_filters') as $filter) {
		pg_assert_contains($filter, $filters, 'a filter of the shared condition');
	}
}
