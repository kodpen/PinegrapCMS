<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the feed of a classic Order Form, Catalog and Catalog Detail page
 * while the shop is switched off (pg_shop_off_page_feed()): no RSS icon, no
 * feed at its address and no product data in the page's head. Also the
 * classic comments block's watcher count, which reads the shared sentence.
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

function test_shop_off_order_form_has_no_feed()
{
	pg_assert_true(pg_shop_off_page_feed('order form', false), 'the shop is off');
	pg_assert_false(pg_shop_off_page_feed('order form', true), 'the shop is on');
}

function test_shop_off_catalog_pages_have_no_feed()
{
	foreach (array('catalog', 'catalog detail') as $page_type) {
		pg_assert_true(pg_shop_off_page_feed($page_type, false), $page_type . ', the shop is off');
		pg_assert_false(pg_shop_off_page_feed($page_type, true), $page_type . ', the shop is on');
	}
}

function test_shop_off_catalog_head_names_no_product()
{
	$content = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	$guard = strpos($content, "&& !pg_shop_off_page_feed(\$system_region_properties['page_type'])");

	pg_assert_true($guard !== false, 'the feed branch asks the switch');

	// Both types' structured data is built inside the guarded branch.
	foreach (array('_pg_build_catalog_listing_jsonld(', 'pg_catalog_group_list_jsonld((array)', "'@type'    => 'Product'") as $part) {
		pg_assert_true((int) strrpos($content, $part) > $guard, $part);
	}

	pg_assert_contains("if (((\$page_type == 'catalog') || (\$page_type == 'catalog detail')) && !pg_shop_off_page_feed(\$page_type) && !\$pg_item_gone) {", $content, 'title, description and share picture');
	pg_assert_contains("if ((\$page_type == 'catalog detail') && !pg_shop_off_page_feed(\$page_type) && !\$pg_item_gone) {", $content, 'og:type');
}

function test_shop_off_other_pages_keep_their_feed()
{
	foreach (array('form list view', 'calendar view', 'standard', '') as $page_type) {
		pg_assert_false(pg_shop_off_page_feed($page_type, false), $page_type . ', the shop is off');
		pg_assert_false(pg_shop_off_page_feed($page_type, true), $page_type . ', the shop is on');
	}
}

function test_shop_off_feed_icon_and_address_ask_the_switch()
{
	$content = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');
	$page = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page.php');

	pg_assert_same(1, preg_match('/== \'catalog detail\'\)\s*\)\s*&& \(\$access_control_type == \'public\'\)\s*&& !pg_shop_off_page_feed\(\$system_region_properties\[\'page_type\'\]\)\s*&& [^\n]*\n\s*\) \{\s*\/\/ Get RSS URL/', $content), 'the icon and the head link');
	pg_assert_same(1, preg_match('/\(\$page_type == \'order form\'\)\) && \(\$access_control_type == \'public\'\) && !pg_shop_off_page_feed\(\$page_type\)\)/', $page), 'the feed address');
}

function test_classic_comments_block_uses_the_shared_watcher_sentence()
{
	$content = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page_content.php');

	pg_assert_contains('pg_comments_watcher_count_text($number_of_watchers, $visitor_is_a_watcher, $output_comment_label_lowercase)', $content, 'the shared sentence');
	pg_assert_same(false, strpos($content, "lang('person')"), 'no word put into the plural sentence');
}

function test_the_word_person_left_the_languages()
{
	foreach (array('de', 'es', 'fr', 'tr') as $language) {
		$words = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/' . $language . '/p.json'), true);

		pg_assert_true(is_array($words) && isset($words['people']), $language . ' is read');
		pg_assert_false(isset($words['person']), $language . ' has no unused key');
	}
}
