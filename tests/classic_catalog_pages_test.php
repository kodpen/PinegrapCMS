<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pages of a product group on the classic Catalog page
 * (includes/fn/classic_catalog_pages.php): the page an address asks for, what
 * is read for it, the links under the items, and that both layouts and the
 * page's head ask the same functions.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog_pages.php');

// pg_catalog_browse_read() and what it asks, over a group of $products
// products and two child groups: the functions are read into a namespace
// whose database answers from the ids and notes every query.
function _classic_catalog_pages_read($products, $requested)
{
	if (!function_exists('ClassicCatalogPages\pg_catalog_browse_read')) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/classic_catalog_pages.php');
		$code = '';

		foreach (array('sources', 'total', 'read', 'keys', 'rows') as $name) {
			$start = strpos($source, 'function pg_catalog_browse_' . $name . '(');
			$code .= substr($source, $start, strpos($source, "\n}\n", $start) - $start + 2) . "\n";
		}

		eval('namespace ClassicCatalogPages;
			function pg_list_search_connection_charset() { return "utf8mb4"; }
			function pg_catalog_open_below_sql($group_id) { return array("groups" => "", "products" => ""); }
			function db_value($query) { return (strpos($query, "FROM products_groups_xref") === strpos($query, "FROM")) ? $GLOBALS["classic_catalog_pages"]["products"] : 2; }
			function db_q($query) { return \_classic_catalog_pages_answer($query); }
			function mysqli_fetch_assoc($rows) { $row = $rows->current(); $rows->next(); return $row; }
			' . $code);
	}

	$GLOBALS['classic_catalog_pages'] = array('products' => $products, 'queries' => array());

	return \ClassicCatalogPages\pg_catalog_browse_read(7, $requested);
}

function _classic_catalog_pages_answer($query)
{
	$GLOBALS['classic_catalog_pages']['queries'][] = $query;
	$products = $GLOBALS['classic_catalog_pages']['products'];
	$rows = array();

	if (preg_match('/LIMIT (\d+) OFFSET (\d+)/', $query, $match)) {
		for ($i = (int) $match[2] + 1; $i <= min($products + 2, (int) $match[1] + (int) $match[2]); $i++) {
			$rows[] = array('is_product' => ($i > 2) ? '1' : '0', 'id' => (string) (($i > 2) ? $i - 2 : 900 + $i));
		}

		return new ArrayIterator($rows);
	}

	$groups = (strpos($query, 'product_groups.display_type FROM') !== false);
	$ids = preg_match('/\.id IN \(([\d,]+)\)\)$/', $query, $match) ? explode(',', $match[1]) : ($groups ? array(901, 902) : ($products ? range(1, $products) : array()));

	// The database answers in an order of its own.
	foreach (array_reverse($ids) as $id) {
		$rows[] = array('id' => (string) $id, 'name' => ($groups ? 'A ' : 'B ') . sprintf('%06d', $id), 'sort_order' => '0');
	}

	return new ArrayIterator($rows);
}

function test_catalog_browse_page_stays_inside_the_pages()
{
	$page = function ($requested, $total) {
		$shown = pg_catalog_browse_page($requested, $total);

		return $shown['page'] . '/' . $shown['pages'];
	};

	pg_assert_same('1/1', $page(null, 0), 'an empty group');
	pg_assert_same('1/1', $page('2', 120), '120 items are one page');
	pg_assert_same('2/2', $page('2', 121));
	pg_assert_same('1/417', $page(null, 50000));
	pg_assert_same('417/417', $page('417', 50000));
	pg_assert_same('417/417', $page('9999', 50000), 'past the end: the last page');

	foreach (array('0', '-3', '2abc', '', array('2')) as $typed) {
		pg_assert_same('1/417', $page($typed, 50000), 'not a page number: the first page');
	}
}

function test_catalog_browse_small_group_is_read_whole()
{
	$read = _classic_catalog_pages_read(3, '5');

	pg_assert_same(array('901', '902', '1', '2', '3'), array_column($read['rows'], 'id'), 'sorted by position and name');
	pg_assert_same(array(5, 1, 1), array($read['total'], $read['page'], $read['pages']));
	pg_assert_same(2, count($GLOBALS['classic_catalog_pages']['queries']), 'no query for the keys');
}

// The page's own items are read and nothing else, and every item of the group
// is on one page, once.
function test_catalog_browse_large_group_is_read_by_the_page()
{
	$seen = array();

	for ($page = 1; $page <= 3; $page++) {
		$read = _classic_catalog_pages_read(300, (string) $page);
		pg_assert_same(3, $read['pages']);
		pg_assert_same(302, $read['total'], 'the total is the whole group');
		pg_assert_same(($page < 3) ? 120 : 62, count($read['rows']), 'page ' . $page);

		foreach ($GLOBALS['classic_catalog_pages']['queries'] as $query) {
			pg_assert_true((strpos($query, 'LIMIT 120 OFFSET ' . (($page - 1) * 120)) !== false) || (strpos($query, '.id IN (') !== false), 'every read is cut to the page');
			pg_assert_false((strpos($query, 'LIMIT') !== false) && (strpos($query, 'full_description') !== false), 'the wide columns are not sorted');
		}

		$seen = array_merge($seen, array_column($read['rows'], 'id'));
	}

	pg_assert_same(array_merge(array('901', '902'), array_map('strval', range(1, 300))), $seen, 'in the order of the keys');
}

function test_catalog_browse_links_reach_every_page()
{
	pg_assert_same('', pg_catalog_browse_links_html(1, 1, '/shop'), 'one page has no links');
	pg_assert_same(array(1, 2, 3, 4, 417), pg_catalog_browse_link_numbers(1, 417));
	pg_assert_same(array(1, 47, 48, 49, 50, 51, 52, 53, 417), pg_catalog_browse_link_numbers(50, 417));
	pg_assert_same(array(1, 2), pg_catalog_browse_link_numbers(2, 2));

	$html = pg_catalog_browse_links_html(2, 5, '/en/shop/lamps?lang=en&page_number=2&cart_added=1&a[]=x');
	pg_assert_contains('<a href="/en/shop/lamps?lang=en&amp;a%5B%5D=x" class="number">1</a>', $html, 'the first page has no number');
	pg_assert_contains('<a href="/en/shop/lamps?lang=en&amp;a%5B%5D=x&amp;page_number=3" class="number">3</a>', $html);
	pg_assert_contains('<span class="current" aria-current="page">2</span>', $html);
	pg_assert_contains('rel="prev"', $html);
	pg_assert_contains('rel="next"', $html);

	pg_assert_contains('href="/shop"', pg_catalog_browse_links_html(2, 2, '/shop?page_number=2'), 'a plain address stays plain');
	pg_assert_false(strpos(pg_catalog_browse_links_html(1, 2, '/shop'), 'class="previous"'));
	pg_assert_false(strpos(pg_catalog_browse_links_html(2, 2, '/shop'), 'class="next"'));
	pg_assert_contains('href="/evil.example/?page_number=2"', pg_catalog_browse_links_html(1, 2, '//evil.example/'), 'never another host');
	pg_assert_contains('&quot;', pg_catalog_browse_links_html(1, 2, '/shop"onmouseover'));
}

function test_catalog_browse_group_item_columns()
{
	$row = array('id' => '4', 'name' => 'Lampen', 'sort_order' => '2', 'short_description' => 'Lampen', 'full_description' => '<p>x</p>',
		'keywords' => '', 'image_name' => 'l.jpg', 'address_name' => 'lampen', 'display_type' => 'browse', 'type' => 'product group');

	pg_assert_same(array('id', 'name', 'sort_order', 'short_description', 'full_description', 'keywords', 'image_name', 'display_type', 'type'), array_keys(pg_catalog_browse_group_item($row, true)));
	pg_assert_false(array_key_exists('full_description', pg_catalog_browse_group_item($row, false)));
}

// Both layouts read one page, print the links outside a site's own layout
// file, name the whole group's total and leave the page number out of the
// search form.
function test_classic_catalog_layouts_read_one_page()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_catalog.php');

	pg_assert_same(2, substr_count($source, 'pg_catalog_browse_read($current_product_group_id'), 'both layouts');
	pg_assert_same(2, substr_count($source, 'pg_catalog_browse_links_html('), 'both print the links');
	pg_assert_same(2, substr_count($source, "(\$name != 'page_number')"), 'both search forms start at the first page');
	pg_assert_false(strpos($source, 'pg_catalog_browse_sort('), 'no whole group is sorted here');
	pg_assert_contains('$output_limited . $content . $output_page_links', $source, 'outside the layout file');
	pg_assert_contains("\$number_of_items = \$browse['total'];", $source);
}

// A search holds what orders it and no more; the rest is read for the items
// a page prints.
function test_catalog_search_reads_details_for_the_items_printed()
{
	foreach (array('get_catalog.php' => 2, 'get_search_results.php' => 1) as $file => $times) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($times, substr_count($source, "pg_catalog_search_item_details(\$best['items'])"), $file);
		pg_assert_same($times, preg_match_all('/get_catalog_search_results\([^()]+, false\)/', $source), $file . ': the light list');
	}
}

// The head names the page shown: canonical address, title and list data.
function test_classic_catalog_head_names_the_page_shown()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');

	pg_assert_contains('$query_string = \'?page_number=\' . $pg_catalog_later_page[\'page\'];', $source);
	pg_assert_same(1, preg_match('/if \(!\$email && \(\$page_type == \'catalog\'\) && !\$pg_item_gone && !pg_shop_off_page_feed\(\$page_type\) && isset\(\$_GET\[\'page_number\'\]\)\) \{\s+require_once\(PG_FUNCTIONS_DIR \. \'\/includes\/fn\/classic_catalog_pages\.php\'\);\s+\$pg_catalog_later_page = \(\(strpos\(\$content, \'<system><\/system>\'\) !== false\).*?\|\| pg_catalog_browse_widget\(\$page_id\)\)/s', $source), 'only the classic page or a widget built from it, and no group that is refused');
	pg_assert_contains('$content = pg_head_title_replace($content, h($page_title));', $source);
	pg_assert_same(1, substr_count($source, 'pg_catalog_browse_products($legacy_catalog_group_id'), 'the list data has the products of the page');
}

// The page cache keeps the group's first page alone: an address with a page
// number is neither kept nor answered from the first page's copy.
function test_classic_catalog_pages_stay_apart_in_the_page_cache()
{
	$request = array('ttl' => 120, 'method' => 'GET', 'status' => 200, 'query_string' => '', 'get' => array('page' => 'shop/lampen'),
		'rendered_html_page' => true, 'access_control_type' => 'public', 'session_name' => 'PHPSESSID');

	pg_assert_same(array('cacheable' => true, 'reason' => ''), pg_page_cache_decide($request), 'the first page');

	$request['query_string'] = 'page_number=2';
	$request['get']['page_number'] = '2';
	pg_assert_same(array('cacheable' => false, 'reason' => 'query'), pg_page_cache_decide($request), 'a later page');

	$asked = array('ttl' => 120, 'file' => true, 'generation_known' => true, 'method' => 'GET', 'host' => 'example.com', 'hostname' => 'example.com', 'cookies' => array());
	pg_assert_same('', pg_page_cache_serve_check($asked + array('uri' => '/shop/lampen')));
	pg_assert_same('query', pg_page_cache_serve_check($asked + array('uri' => '/shop/lampen?page_number=2')), 'not answered from the first page');
}

// A converted shop page may list another number of items a page.
function test_classic_catalog_pages_other_length()
{
	pg_assert_same(array('page' => 3, 'pages' => 3), pg_catalog_browse_page('9', 60, 24));
	pg_assert_same(array('page' => 1, 'pages' => 1), pg_catalog_browse_page('2', 60));
}
