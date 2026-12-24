<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order of the shop's own search
 * (includes/fn/site_search_order.php): a product whose name carries the
 * typed text comes before one that mentions it, in the Catalog widget, its
 * group cards and the classic catalog page.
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

function _shop_search_row($id, $short_description, $more = array())
{
	return $more + array('id' => (string) $id, 'name' => 'SKU-' . $id, 'short_description' => $short_description, 'is_code' => '0', 'is_whole' => '1');
}

// The listing's own order: the headphones and the bottle say "saat" (hour,
// watch) in their description alone, the watches in their name.
function test_shop_search_lists_the_watches_first()
{
	$rows = array(
		_shop_search_row(1, 'Kablosuz Kulaklık'),
		_shop_search_row(2, 'Çelik Termos'),
		_shop_search_row(3, 'Klasik Kol Saati'),
		_shop_search_row(4, 'Akıllı Saat'),
		_shop_search_row(5, 'SAAT Kordonlu Bileklik'),
	);

	pg_assert_same(array(3, 4, 5, 1, 2), pg_shop_search_ids($rows, 'saat'));
	pg_assert_same(array(3, 4, 5, 1, 2), pg_shop_search_ids(new ArrayIterator($rows), 'SAAT'), 'read row by row, any letter case');
	pg_assert_same(array(), pg_shop_search_ids(array(), 'saat'));
}

function test_shop_search_four_steps_and_the_code()
{
	$rows = array(
		_shop_search_row(1, 'Gasket', array('is_whole' => '0')),
		_shop_search_row(2, 'Seal'),
		_shop_search_row(3, 'Cover for a large engine', array('is_whole' => '0')),
		_shop_search_row(4, 'The Large Cover'),
		_shop_search_row(5, 'Large cover, steel'),
		_shop_search_row(6, 'Bolt', array('is_code' => '1')),
		_shop_search_row(7, 'Ring'),
	);

	pg_assert_same(array(6, 4, 5, 3, 2, 7, 1), pg_shop_search_ids($rows, 'large cover'), 'the code, the text in the name, its words in the name, the text elsewhere, its words elsewhere');
}

// The Product ID / SKU is a code, not a name, unless it is all the card shows.
function test_shop_search_reads_the_name_the_buyer_sees()
{
	$rows = array(
		_shop_search_row(1, 'Bottle', array('name' => 'WATCH-1')),
		_shop_search_row(2, '', array('name' => 'Watch box')),
		_shop_search_row(3, 'Wall Watch'),
	);

	pg_assert_same(array(2, 3, 1), pg_shop_search_ids($rows, 'watch'));
}

// A variant set is read by its own name and its variants'.
function test_shop_search_step_of_a_variant_set()
{
	$terms = pg_search_order_terms('blue watch');

	pg_assert_same(1, pg_shop_search_step(array('Sport', 'Sport Blue Watch'), $terms, false, true));
	pg_assert_same(2, pg_shop_search_step(array('Watch', 'Watch, blue'), $terms, false, false));
	pg_assert_same(3, pg_shop_search_step(array('Watch', 'Blue'), $terms, false, true), 'the words of two names are no name');
	pg_assert_same(4, pg_shop_search_step(array('Sport'), $terms, false, false));
	pg_assert_same(0, pg_shop_search_step(array('Sport'), $terms, true, false));
	pg_assert_same(3, pg_shop_search_step(array(), $terms, false, true));
}

function test_shop_search_groups_come_without_the_flags()
{
	$groups = array(
		array('id' => '7', 'name' => 'Bags', 'short_description' => 'Bags'),
		array('id' => '8', 'name' => 'Watches', 'short_description' => 'Watches'),
	);

	pg_assert_same(array(8, 7), pg_shop_search_ids($groups, 'watch'));
	pg_assert_same(array(7, 8), pg_shop_search_ids($groups, '-'), 'a text without a word keeps the order');
}

// Page after page of one order: each product once, none missing.
function test_shop_search_pages_hold_each_product_once()
{
	$rows = array();
	for ($id = 1; $id <= 95; $id++) {
		$rows[] = _shop_search_row($id, ($id % 4) ? 'Lamp ' . $id : 'Watch ' . $id);
	}

	$seen = array();
	for ($page = 0; $page < 10; $page++) {
		$seen = array_merge($seen, array_slice(pg_shop_search_ids($rows, 'watch'), $page * 10, 10));
	}

	pg_assert_same(95, count(array_unique($seen)));
	pg_assert_same(4, $seen[0]);
	pg_assert_same(92, $seen[22]);
	pg_assert_same(1, $seen[23]);
}

// The widget's count, its pages and its cards read one order; a sort the
// buyer picks leaves it out, "Default order" does not.
function test_shop_search_in_the_catalog_widget()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');

	pg_assert_contains("\$_pg_best_first = \$search_active && in_array(\$sort_url_key, array('', 'sort_order'), true);", $source);
	pg_assert_contains('$total_records = count($_pg_best_ids);', $source, 'the ids are the count');
	pg_assert_contains('array_slice($_pg_best_ids, $offset_records + $offset, $page_limit)', $source, 'the page is cut from them');
	pg_assert_contains("pg_product_search_whole_sql(\$search_query, 'products', \$_pg_search_charset, false) . \" AS is_code", $source, 'never asks for a barcode');
	pg_assert_contains('pg_shop_search_ids($_pg_groups_by_id, $search_query)', $source, 'the group cards');
}

function test_shop_search_on_the_classic_catalog_page()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_catalog.php');

	pg_assert_same(2, substr_count($source, 'get_catalog_search_results('), 'the system and the custom layout');
	pg_assert_same(2, substr_count($source, 'pg_shop_search_items(get_catalog_search_results('), 'both list the best match first');
}
