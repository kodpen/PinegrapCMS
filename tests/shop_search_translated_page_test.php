<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Catalog widget's search on a page served in another language
 * (includes/translate/search.php, includes/fn/widgets_catalog.php): the words
 * the page shows find a product, a product group and an attribute option,
 * beside the words and codes of the source; a translation the page does not
 * show finds nothing.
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
require_once(PG_FUNCTIONS_DIR . '/includes/translate/search.php');

function _shop_tr_row($owner_type, $owner_id, $field, $text)
{
	return array('owner_type' => $owner_type, 'owner_id' => (string) $owner_id, 'field' => $field, 'text' => $text);
}

// The ids found for each term of a query.
function _shop_tr_found($query, array $rows)
{
	$terms = pg_tr_search_shop_terms($query);
	$found = array();

	foreach ($rows as $row) {
		foreach (pg_tr_search_shop_row($row, $terms) as $hit) {
			$found[$hit[0]][$hit[1]][] = $hit[2];
		}
	}

	return $found;
}

function test_shop_search_translated_finds_the_word_shown()
{
	$found = _shop_tr_found('schuhe', array(
		_shop_tr_row('product', 7, 'short_description', 'Blaue Schuhe'),
		_shop_tr_row('product', 8, 'full_description#2', 'Passt zu <b>SCHUHE</b>n &amp; Hosen'),
		_shop_tr_row('product', 9, 'short_description', 'Blaue Hose'),
		_shop_tr_row('product_group', 3, 'name', 'Schuhe'),
		_shop_tr_row('attribute', 2, 'option:41', 'Für Schuhe'),
	));

	pg_assert_same(array('products' => array(7, 8), 'groups' => array(3), 'options' => array(41)), $found['schuhe']);
}

// Only the texts the source search reads too: neither the stock message nor
// the title, an attribute's own label, or a group's long texts.
function test_shop_search_translated_reads_the_fields_of_the_source_search()
{
	pg_assert_same(array(), _shop_tr_found('schuhe', array(
		_shop_tr_row('product', 7, 'out_of_stock_message', 'Schuhe kommen im Mai'),
		_shop_tr_row('product', 7, 'title', 'Schuhe'),
		_shop_tr_row('product_group', 3, 'full_description', 'Alle Schuhe'),
		_shop_tr_row('attribute', 2, 'label', 'Schuhe'),
		_shop_tr_row('attribute', 2, 'unit', 'Schuhe'),
	)));
	pg_assert_same(array(), _shop_tr_found('strong', array(_shop_tr_row('product', 7, 'details', '<strong>Blau</strong>'))), 'markup is no word');
}

function test_shop_search_translated_whole_text_and_words()
{
	$found = _shop_tr_found('blaue schuhe', array(
		_shop_tr_row('product', 7, 'short_description', 'Blaue Schuhe'),
		_shop_tr_row('product', 8, 'short_description', 'Schuhe, blaue'),
	));

	pg_assert_same(array(7), $found['blaue schuhe']['products'], 'the whole text');
	pg_assert_same(array(7, 8), $found['blaue']['products'], 'each word');
	pg_assert_same(array('blaue schuhe'), array_keys(_shop_tr_found('"blaue schuhe"', array(_shop_tr_row('product', 7, 'short_description', 'Blaue Schuhe')))), 'a phrase has no words');
}

function test_shop_search_translated_folds_the_turkish_i()
{
	$rows = array(_shop_tr_row('product', 7, 'short_description', 'Işık İpi'));

	foreach (array('IŞIK', 'ışık', 'isik', 'ISIK', 'ipi', 'İPİ', 'ısık ıpı') as $query) {
		pg_assert_true(_shop_tr_found($query, $rows) !== array(), $query);
	}
}

// A text changed since the texts were read shows its new words, so the old
// translation finds nothing.
function test_shop_search_translated_out_of_date()
{
	pg_assert_true(pg_tr_search_source_held("<p>Blue  shoes</p>\n<p>for &amp; summer</p>", 'for & summer'));
	pg_assert_true(pg_tr_search_source_held('<p>Blue <b>shoes</b></p>', 'Blue <b>shoes</b>'));
	pg_assert_true(pg_tr_search_source_held('<p><img alt="Blue shoes"></p>', 'Blue shoes'), 'a text of an attribute');
	pg_assert_false(pg_tr_search_source_held('Sandal', 'Blue shoes'));
	pg_assert_false(pg_tr_search_source_held('', 'Blue shoes'));
}

// In the source language the condition is the one it always was.
function test_shop_search_source_language_condition_unchanged()
{
	pg_assert_same(array(), pg_tr_search_shop('blue shoes'), 'nothing is asked');

	foreach (array('shoes', 'blue shoes', '"blue shoes"', 'AB-1200') as $query) {
		pg_assert_same(
			pg_list_search_filled(pg_product_search_where($query, array('products.name', 'products.keywords'), 'utf8mb4')),
			pg_catalog_product_search_sql($query, array('products.name', 'products.keywords'), 'utf8mb4', array()),
			$query
		);
	}
}

// Beside the source's words and codes, each word in either language.
function test_shop_search_translated_condition()
{
	$found = array(
		'bosch dichtung' => array(),
		'dichtung' => array('products' => array(7, 8), 'options' => array(41)),
	);
	$sql = pg_catalog_product_search_sql('bosch dichtung', array('products.brand'), '', $found);

	pg_assert_same("((products.brand LIKE '%bosch dichtung%') OR (((products.brand LIKE '%dichtung%') OR products.id IN (7,8)"
		. " OR products.id IN (SELECT search_shown.product_id FROM products_attributes_xref AS search_shown WHERE search_shown.option_id IN (41)))"
		. " AND (products.brand LIKE '%bosch%')))", $sql);
	pg_assert_same("((products.brand LIKE '%dichtung%') OR products.id IN (7))",
		pg_catalog_product_search_sql('dichtung', array('products.brand'), '', array('dichtung' => array('products' => array(7)))), 'one word');
	pg_assert_same("((products.brand LIKE '%dichtung%') OR products.id IN (7))",
		pg_catalog_search_term_sql('dichtung', array('products.brand'), '', array('dichtung' => array('products' => array(7)))), 'the whole text');
}

function test_shop_search_translated_in_the_catalog_widget()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');

	pg_assert_contains('$_pg_search_shown = pg_tr_search_shop($search_query);', $source);
	pg_assert_contains('pg_catalog_product_search_sql($search_query, $_pg_search_columns, $_pg_search_charset, $_pg_search_shown)', $source, 'the products');
	pg_assert_contains('pg_catalog_search_term_sql($search_query, $_pg_search_columns, $_pg_search_charset, $_pg_search_shown)', $source, 'the whole text');
	pg_assert_contains("\$_pg_search_shown[pg_list_search_phrase(\$search_query)]['groups']", $source, 'the group cards');
}
