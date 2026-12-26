<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a variant set with every variant off sale has no card and no
 * line in the Catalog widget and no word in the Tag Cloud, while a set with
 * one variant on sale and a browse group stay. The conditions run on a small
 * SQLite catalogue; that every query asks them is read in the source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog.php');

// 2: every variant off sale, 3: one on sale, 4: a browse group without a
// product on sale, 5: a set without products, 6: a set switched off,
// 7: a set in the Recycle Bin with a variant on sale.
function variant_set_off_sale_lists_test_db()
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec("CREATE TABLE product_groups (id INTEGER, parent_id INTEGER, name TEXT, display_type TEXT, enabled INTEGER, recycled INTEGER, sort_order INTEGER)");
	$db->exec("CREATE TABLE products (id INTEGER, enabled INTEGER, recycled INTEGER)");
	$db->exec("CREATE TABLE products_groups_xref (product INTEGER, product_group INTEGER)");
	$db->exec("CREATE TABLE tag_cloud_keywords (keyword TEXT, item_id INTEGER, item_type TEXT)");
	$db->exec("INSERT INTO product_groups VALUES (1, 0, 'Shop', 'browse', 1, 0, 0), (2, 1, 'Off set', 'select', 1, 0, 1), (3, 1, 'On set', 'select', 1, 0, 2),
		(4, 1, 'Browse', 'browse', 1, 0, 3), (5, 1, 'Empty set', 'select', 1, 0, 4), (6, 1, 'Closed set', 'select', 0, 0, 5), (7, 1, 'Binned set', 'select', 0, 1, 6)");
	$db->exec("INSERT INTO products VALUES (2, 1, 0), (20, 0, 0), (21, 0, 0), (30, 0, 0), (31, 1, 0), (40, 0, 0), (60, 1, 0), (70, 1, 0)");
	$db->exec("INSERT INTO products_groups_xref VALUES (20, 2), (21, 2), (30, 3), (31, 3), (40, 4), (60, 6), (70, 7)");
	$db->exec("INSERT INTO tag_cloud_keywords VALUES ('off', 2, 'product_group'), ('on', 3, 'product_group'), ('binned', 7, 'product_group'), ('product', 2, 'product'), ('page', 2, 'page')");

	return $db;
}

function test_variant_set_off_sale_lists_child_groups()
{
	$db = variant_set_off_sale_lists_test_db();
	$names = function ($sql) use ($db) {
		return $db->query($sql)->fetchAll(PDO::FETCH_COLUMN);
	};

	pg_assert_same(array('On set', 'Browse'), $names(pg_catalog_child_groups_sql(1, 'name')), 'browsing');
	pg_assert_same(array('On set'), $names(pg_catalog_child_groups_sql(1, 'name', "(product_groups.name LIKE '%set%')")), 'searching');

	$db->exec("UPDATE products SET enabled = 1 WHERE id = 21");
	pg_assert_same(array('Off set', 'On set', 'Browse'), $names(pg_catalog_child_groups_sql(1, 'name')), 'one variant back on sale');
}

// The tree, the search and the browsed list: no list of child groups is read
// past the shared query.
function test_variant_set_off_sale_lists_catalog_widget_asks_it()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');

	pg_assert_same(3, preg_match_all('/db_items\(pg_catalog_child_groups_sql\(/', $source), 'tree, search, browsing');
	pg_assert_same(1, preg_match_all('/WHERE (product_groups\.)?parent_id (= |" \. )/', $source), 'the shared query alone');
}

function test_variant_set_off_sale_lists_stored_keywords()
{
	$db = variant_set_off_sale_lists_test_db();
	$words = function ($bin_ready) use ($db) {
		return $db->query("SELECT keyword FROM tag_cloud_keywords WHERE (item_id > 0)" . pg_tcw_binned_item_sql($bin_ready) . " ORDER BY keyword")->fetchAll(PDO::FETCH_COLUMN);
	};

	pg_assert_same(array('on', 'page', 'product'), $words(true), 'a page and a product with the id of the set stay');
	pg_assert_same(array('binned', 'on', 'page', 'product'), $words(false), 'before the upgrade that adds the bin');

	// The stored row was never taken away, so the word is back at once.
	$db->exec("UPDATE products SET enabled = 1 WHERE id = 21");
	pg_assert_same(array('off', 'on', 'page', 'product'), $words(true), 'one variant back on sale');
}

function test_variant_set_off_sale_lists_search_widget_keywords()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_tag_cloud.php');
	$body = substr($source, (int) strpos($source, 'function pg_tcw_widget_keywords('));

	pg_assert_same(1, preg_match('/SELECT keywords FROM product_groups\s+WHERE display_type = \'select\'[^;]*?pg_catalog_set_on_sale_sql\(\)/', $body), 'the sets are read with the condition');
}
