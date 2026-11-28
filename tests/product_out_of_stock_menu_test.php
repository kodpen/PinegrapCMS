<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the main menu's Products count (includes/fn/product_list.php):
 * the query run on an in-memory SQLite copy of the table, the quiet count's
 * markup and the Products row that draws it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');

/**
 * The count the menu's query gives on a sample: products as
 * array(out_of_stock, recycled), a variant being a row of its own.
 */
function _product_oos_menu_count($catalog_bin)
{
	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, out_of_stock TEXT, recycled TEXT, seo_score INT, seo_analysis_current INT, seo_flags INT)');

	foreach (array(array('1', '0'), array('1', '0'), array('0', '0'), array('1', '1'), array('0', '1')) as $p) {
		$db->prepare('INSERT INTO products (out_of_stock, recycled) VALUES (?, ?)')->execute($p);
	}

	$result = $db->query(pg_product_out_of_stock_menu_sql($catalog_bin));
	pg_assert_true($result !== false, 'the query runs');

	return $result ? (int) $result->fetchColumn() : -1;
}

// The list's own out-of-stock condition, without the Recycle Bin once it exists.
function test_product_out_of_stock_menu_sql()
{
	pg_assert_same(2, _product_oos_menu_count(true), 'the one in the bin is left out');
	pg_assert_same(3, _product_oos_menu_count(false), 'no bin, every flagged product');

	$filters = pg_product_list_filters();
	pg_assert_contains($filters['out_of_stock_products']['where'], pg_product_out_of_stock_menu_sql(true), 'the view\'s condition, not a copy');
}

// The warning tone is still and keeps the live markup; zero draws nothing.
function test_menu_quiet_count_markup()
{
	if (!function_exists('pg_menu_live_count')) {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
	}

	pg_assert_same('', pg_menu_live_count(0, 'x', 'warning'), 'zero draws nothing');
	$html = pg_menu_live_count(4, '4 product(s) out of stock', 'warning');
	pg_assert_contains('class="pg-menu-live pg-menu-live-warning"', $html, 'the warning tone');
	pg_assert_contains('>4</span>', $html, 'the number');
	pg_assert_contains('class="pg-menu-live"', pg_menu_live_count(2, 'running'), 'the flows\' count keeps its tone');
}

// The Products row reads the count and its entry opens the filtered list.
function test_product_out_of_stock_menu_is_wired()
{
	$output = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/output.php');
	pg_assert_contains("\$menu_items[11]['live'] = pg_product_out_of_stock_menu_count();", $output, 'the Products row reads the count');
	pg_assert_contains("'{var:1} product(s) out of stock'", $output, 'its hover sentence');
	pg_assert_contains("\$menu_items[11]['live_tone'] = 'warning';", $output, 'the quiet tone');
	pg_assert_contains("view_products.php?filter=out_of_stock_products", $output, 'the Out of stock entry');

	$css = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');
	pg_assert_contains('.pg-menu-live.pg-menu-live-warning::before', $css, 'the warning dot');
}
