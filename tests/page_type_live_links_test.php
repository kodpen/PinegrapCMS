<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the links that find their page by its type alone (the shop, a
 * product, a calendar event, an imported item's redirect): a page in the
 * Recycle Bin keeps its page_type, and a link to it answers 410.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The body of a function of the product, or '' when it is not found.
function page_type_live_links_test_body($file, $name)
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

	return preg_match('/^function ' . preg_quote($name, '/') . '\([^)]*\)\s*\{(.*?)\n\}/ms', $code, $m) ? $m[1] : '';
}

// The empty Favourites list's shop link, as the function stands, over the
// live catalog page.
function test_wishlist_shop_link_skips_the_bin()
{
	$body = page_type_live_links_test_body('includes/fn/widgets_wishlist.php', 'pg_wishlist_widget_shop_url');
	pg_assert_true($body !== '', 'the function is found');
	pg_assert_false(strpos($body, 'FROM page WHERE page_type') !== false, 'no lookup by type alone');
	pg_assert_true(strpos($body, 'pg_page_type_live_row(') !== false, 'the live lookup');
	if (strpos($body, 'pg_page_type_live_row(') === false) {
		return;
	}

	$body = str_replace(
		array('pg_page_type_live_row(', '_pg_member_page_url(', '_pg_sw_open_widget_page_name(', "function_exists('pg_multi_page_design_ready')", 'pg_multi_page_design_ready()', "defined('PATH')"),
		array('$live(', '$chosen(', '$designed(', 'true', 'true', 'false'),
		$body
	);
	$url = eval('return function ($page_ref, $live, $chosen, $designed) {' . $body . '};');
	$run = function ($live_page, $designed_page) use ($url) {
		return $url(
			0,
			function ($type) use ($live_page) {
				return ($type === 'catalog') ? $live_page : null;
			},
			function () {
				return '';
			},
			function () use ($designed_page) {
				return $designed_page;
			}
		);
	};
	pg_assert_same('/shop-two', $run(array('page_name' => 'shop-two'), ''), 'the live catalog page');
	pg_assert_same('/designed', $run(array('page_name' => 'shop-two'), 'designed'), 'a designed page first');
	pg_assert_same('', $run(null, ''), 'no catalog page outside the bin: the link drops');
}

// An imported product's redirect, as the function stands, over the live
// product page.
function test_import_product_redirect_skips_the_bin()
{
	$body = page_type_live_links_test_body('includes/import/write_redirect.php', 'pg_import_redirect_destination');
	pg_assert_true($body !== '', 'the function is found');
	pg_assert_false(strpos($body, 'FROM page WHERE page_type') !== false, 'no lookup by type alone');
	pg_assert_true(strpos($body, 'pg_page_type_live_row(') !== false, 'the live lookup');
	if (strpos($body, 'pg_page_type_live_row(') === false) {
		return;
	}

	$destination = eval('return function ($kind, $id, $live) {' . str_replace('pg_page_type_live_row(', '$live(', $body) . '};');
	$run = function ($live_page) use ($destination) {
		return $destination('product', 5, function ($type) use ($live_page) {
			return ($type === 'catalog detail') ? $live_page : null;
		});
	};
	pg_assert_same(array('destination_type' => 'product', 'product_id' => 5, 'page_id' => 9), $run(array('page_id' => '9')), 'the live product page');
	pg_assert_true(is_string($run(null)) && ($run(null) !== ''), 'none outside the bin: a reason, no redirect');
}

// The record page an imported record's redirect names is looked up by its
// form; a record page in the bin is passed over the same way.
function test_import_record_redirect_skips_the_bin()
{
	$body = page_type_live_links_test_body('includes/import/write_redirect.php', 'pg_import_redirect_destination');
	pg_assert_same(1, preg_match("/FROM form_item_view_pages.*?collection = 'a'\"\s*\. pg_designer_not_binned_sql\('page\.page_folder'\)/s", $body), 'the bin is left out');
}

// The automatic product page: a Manager or above may view every folder, the
// bin included, so the visitor's access alone does not leave its pages out.
function test_auto_product_page_skips_the_bin()
{
	$body = page_type_live_links_test_body('includes/fn/widgets.php', 'pg_sw_auto_catalog_detail_page');
	pg_assert_same(1, preg_match("/WHERE page_type = 'catalog detail'\" \. pg_designer_not_binned_sql\('page_folder'\)/", $body), 'the bin is left out');
}
