<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The search, sort and price forms the form list and catalog listing
 * widgets print above their items: every control has an accessible name,
 * the price filter's words are translated, and the router's page name on a
 * pretty address is not carried into the forms or the Clear link.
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

function _list_search_controls_box($uri, $get, $query)
{
	$saved_get = $_GET;
	$saved_uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : null;
	$_GET = $get;
	$_SERVER['REQUEST_URI'] = $uri;

	$html = _pg_sw_search_box_html('query', $query, 'Search the blog...', 'w-100', 'page_number');

	$_GET = $saved_get;
	if ($saved_uri === null) unset($_SERVER['REQUEST_URI']); else $_SERVER['REQUEST_URI'] = $saved_uri;
	return $html;
}

function test_search_box_controls_are_named()
{
	$html = _list_search_controls_box('/blog?query=coffee&lang=en', array('page' => 'blog', 'query' => 'coffee', 'lang' => 'en'), 'coffee');

	pg_assert_contains('placeholder="Search the blog..." aria-label="Search the blog..."', $html);
	pg_assert_contains('<button type="submit" class="btn btn-outline-secondary" aria-label="' . h(lang('Search')) . '">', $html);
	pg_assert_contains('aria-label="' . h(lang('Clear search')) . '"><span class="bi bi-x-lg" aria-hidden="true"></span></a>', $html);
	pg_assert_contains('<input type="hidden" name="lang" value="en">', $html);
	pg_assert_contains('href="?lang=en"', $html);
	pg_assert_false(strpos($html, 'name="page"') !== false, 'no router page name in the form');
	pg_assert_false(strpos($html, 'page=blog') !== false, 'no router page name in the Clear link');
	pg_assert_false(strpos($html, 'type="hidden" name="query"') !== false, 'the query is not repeated as a hidden input');
}

// On /index.php?page=… the page name is the address and stays.
function test_search_box_keeps_page_on_index_php()
{
	$html = _list_search_controls_box('/index.php?page=blog', array('page' => 'blog'), '');

	pg_assert_contains('<input type="hidden" name="page" value="blog">', $html);
	pg_assert_false(strpos($html, 'bi-x-lg') !== false, 'no Clear link without a query');
}

function _list_search_controls_fn($file, $name)
{
	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
	$start = strpos($src, 'function ' . $name . '(');
	pg_assert_true($start !== false, $name . ' is found');
	$end = strpos($src, "\nfunction ", (int) $start + 10);
	return substr($src, (int) $start, ($end === false ? strlen($src) : (int) $end) - (int) $start);
}

// Both widgets print the shared search box; the catalog's sort label points
// at its select, the price boxes are named and its words go through lang().
function test_list_widgets_use_the_named_controls()
{
	$catalog = _list_search_controls_fn('widgets_catalog.php', '_render_system_widget_catalog_listing');
	pg_assert_contains('_pg_sw_search_box_html($query_param, $search_query, $search_label, $search_width_cls, $page_param)', $catalog);
	pg_assert_contains("_pg_sw_hidden_query_inputs(array('sort', (string)\$page_param))", $catalog);
	pg_assert_contains("_pg_sw_hidden_query_inputs(array('pmin', 'pmax', (string)\$page_param))", $catalog);
	pg_assert_contains('for="\' . $sort_id . \'"', $catalog);
	pg_assert_contains('<select name="sort" id="\' . $sort_id . \'"', $catalog);
	// The price form is built by its own builder.
	pg_assert_contains('pg_catalog_price_filter_html($hidden_for_price, $cur_min, $cur_max)', $catalog);
	$form = pg_catalog_price_filter_html('', '10', '');
	pg_assert_contains('name="pmin" value="10" placeholder="' . h(lang('Min')) . '" aria-label="' . h(lang('Minimum price')) . '"', $form);
	pg_assert_contains('name="pmax" value="" placeholder="' . h(lang('Max')) . '" aria-label="' . h(lang('Maximum price')) . '"', $form);
	pg_assert_contains(h(lang('Price')) . ':</span>', $form);
	$price = _list_search_controls_fn('widgets_catalog.php', 'pg_catalog_range_form_html') . _list_search_controls_fn('widgets_catalog.php', 'pg_catalog_price_filter_html');
	pg_assert_false(strpos($catalog . $price, 'Fiyat') !== false || strpos($catalog . $price, 'Uygula') !== false, 'no fixed Turkish text');

	$src = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_true(substr_count($src, '_pg_sw_search_box_html($query_param, $search_query, $search_label, $search_width_cls, $page_param)') === 1, 'form list prints the shared box');
}

function _list_search_controls_with($uri, $get, $fn)
{
	$saved_get = $_GET;
	$saved_uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : null;
	$_GET = $get;
	$_SERVER['REQUEST_URI'] = $uri;

	$out = $fn();

	$_GET = $saved_get;
	if ($saved_uri === null) unset($_SERVER['REQUEST_URI']); else $_SERVER['REQUEST_URI'] = $saved_uri;
	return $out;
}

// The page links and the catalog's filter links of a list on a pretty
// address carry the visitor's other parameters, not the router's page name:
// /blog?page_number=2, never /blog?page=blog&page_number=2.
function test_page_links_drop_router_page_name()
{
	$get = array('page' => 'blog', 'lang' => 'en', 'page_number' => '2');

	pg_assert_same('lang=en&page_number=3', _list_search_controls_with('/blog?lang=en&page_number=2', $get, function () {
		return _pg_sw_build_query('page_number', 3);
	}));
	pg_assert_same('lang=en', _list_search_controls_with('/blog?lang=en&page_number=2', $get, function () {
		return _build_clear_filters_query(array('page_number'));
	}));

	$html = _list_search_controls_with('/blog?lang=en&page_number=2', $get, function () {
		return pg_sw_pagination_html('page_number', 2, 3);
	});
	pg_assert_contains('href="?lang=en&amp;page_number=3"', $html);
	pg_assert_false(strpos($html, 'page=blog') !== false, 'no router page name in the page links');

	$paging = _list_search_controls_with('/blog?page_number=2', array('page' => 'blog', 'page_number' => '2'), function () {
		return pg_sw_list_paging('page_number', 2, 3);
	});
	pg_assert_same('?page_number=1', $paging['tokens']['__prev_page_url']);
	pg_assert_same('?page_number=3', $paging['tokens']['__next_page_url']);
}

// On /index.php?page=… and on the site's root (/?page=…) the page name is
// the address and stays in the links.
function test_page_links_keep_page_on_index_php()
{
	foreach (array('/index.php?page=blog', '/?page=blog') as $uri) {
		pg_assert_same('page=blog&page_number=2', _list_search_controls_with($uri, array('page' => 'blog'), function () {
			return _pg_sw_build_query('page_number', 2);
		}), $uri);
	}
}

// After an add to cart that stays on the page the listing comes back with
// ?cart_added=<id>, which shows the "added to cart" notice once. The page,
// sort and filter links and the search box drawn on that page must not
// carry it, or the next page shows the notice again with nothing added.
function test_list_links_drop_cart_added_notice()
{
	$uri = '/urunler?page_number=2&cart_added=42&lang=en';
	$get = array('page' => 'urunler', 'page_number' => '2', 'cart_added' => '42', 'lang' => 'en');

	pg_assert_same('page_number=3&lang=en', _list_search_controls_with($uri, $get, function () {
		return _pg_sw_build_query('page_number', 3);
	}), 'page link');
	pg_assert_same('lang=en', _list_search_controls_with($uri, $get, function () {
		return _build_clear_filters_query(array('page_number'));
	}), 'clear link');

	$paging = _list_search_controls_with($uri, $get, function () {
		return pg_sw_list_paging('page_number', 2, 3);
	});
	pg_assert_same('?page_number=3&amp;lang=en', $paging['tokens']['__next_page_url'], 'next page token');

	$rows = _list_search_controls_with($uri, $get, function () {
		return pg_sw_list_paging_rows('page_number', 2, 3);
	});
	pg_assert_same('?page_number=1&lang=en', $rows['paging.pages'][2][0]['__pager_url'], 'page links list');

	$html = _list_search_controls_with($uri, $get, function () {
		return pg_sw_pagination_html('page_number', 2, 3) . _pg_sw_hidden_query_inputs(array('query', 'page_number'));
	});
	pg_assert_false(strpos($html, 'cart_added') !== false, 'no notice parameter in the pagination or the search box');
}
