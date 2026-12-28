<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The classic product page that no Catalog page names as its detail page,
 * and the one whose products carry an attribute the group does not list:
 * both are allowed, so neither reads a key that is not there, and the search
 * box that has no page to search is not drawn.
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

// What $work answers, with every warning it raises turned into a failure.
function classic_no_shop_test_quiet($work)
{
	$said = array();
	set_error_handler(function ($severity, $message) use (&$said) {
		$said[] = $message;
		return true;
	});

	try {
		$answer = $work();
	} finally {
		restore_error_handler();
	}

	pg_assert_same(array(), $said, 'no warning');

	return $answer;
}

// The shipped layout's search box, drawn with the Catalog page $shop.
function classic_no_shop_test_drawn($layout, $shop)
{
	return classic_no_shop_test_quiet(function () use ($layout, $shop) {
		$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $layout);
		pg_assert_same(1, preg_match('~<form <\?=\$search_attributes\?>>.*?</form>~s', $code, $form), $layout . ' has the search form');

		$catalog_page = $shop;
		$search_attributes = $shop['id'] ? 'action="/shop" method="get"' : '';
		ob_start();
		eval('?>' . $form[0]);

		return '<form action="/pinegrap/catalog_detail.php" method="post"><input name="quantity"></form><p>Before</p>' . ob_get_clean() . '<p>After</p><form method="post"><select name="currency_id"></select></form>';
	});
}

function test_classic_product_page_no_shop_page_has_every_key()
{
	$none = array('id' => null, 'name' => null, 'product_group_id' => null);

	foreach (array('no row' => null, 'a failed query' => false, 'an empty row' => array()) as $case => $row) {
		pg_assert_same($none, classic_no_shop_test_quiet(function () use ($row) {
			return pg_catalog_detail_shop_page($row);
		}), $case);
	}

	$row = array('id' => '12', 'name' => 'shop', 'product_group_id' => '37');
	pg_assert_same($row, pg_catalog_detail_shop_page($row), 'a Catalog page stays as it was read');
}

function test_classic_product_page_attribute_the_group_does_not_list()
{
	$listed = array(4 => array('id' => '4', 'default_option_id' => '11', 'sort_order' => '2'));

	$answers = classic_no_shop_test_quiet(function () use ($listed) {
		return array(
			pg_catalog_group_attribute($listed, '4'),
			pg_catalog_group_attribute($listed, '7'),
			pg_catalog_group_attribute(array(), '7'),
		);
	});

	pg_assert_same(array('sort_order' => '2', 'default_option_id' => '11'), $answers[0], 'its place and its default');
	pg_assert_same(array('sort_order' => 9999999, 'default_option_id' => 0), $answers[1], 'last, with nothing picked');
	pg_assert_same($answers[1], $answers[2], 'a group with no list');
}

function test_classic_product_page_search_box_without_a_page_to_search()
{
	$layouts = array('includes/templates/catalog_detail.php', 'data/backups/english_default/layouts/986.php', 'data/backups/english_default/layouts/998.php');

	foreach ($layouts as $layout) {
		$drawn = classic_no_shop_test_drawn($layout, pg_catalog_detail_shop_page(null));
		pg_assert_contains('name="_query"', $drawn, $layout . ': the box nobody reads');
		pg_assert_same(
			'<form action="/pinegrap/catalog_detail.php" method="post"><input name="quantity"></form><p>Before</p><p>After</p><form method="post"><select name="currency_id"></select></form>',
			pg_catalog_detail_without_search($drawn),
			$layout . ': the box alone is gone'
		);

		$named = classic_no_shop_test_drawn($layout, array('id' => '12', 'name' => 'shop', 'product_group_id' => '37'));
		pg_assert_contains('name="12_query"', $named, $layout . ': the box of a named page');
		pg_assert_same($named, pg_catalog_detail_without_search($named), $layout . ': stays');
	}
}

function test_classic_product_page_search_box_of_an_own_layout()
{
	pg_assert_same('ab', pg_catalog_detail_without_search("a<FORM>\n<input name='_query'></FORM >b"), 'single quotes, capitals');
	pg_assert_same('abc', pg_catalog_detail_without_search('a<form><input name="_query"></form>b<form><input type="search" name="_query"></form>c'), 'two boxes');

	foreach (array(
		'no box'                   => '<form><input name="quantity"></form>',
		'a box outside every form' => '<form></form><input name="_query"><form></form>',
		'a form that never closes' => '<form><input name="_query">',
		'words about the field'    => '<form>name _query</form>',
		'a field of its own'       => '<form><input name="my_query"></form>',
		'nothing'                  => '',
	) as $case => $html) {
		pg_assert_same($html, pg_catalog_detail_without_search($html), $case . ' stays');
	}

	$long = '<form><input name="quantity"></form>' . str_repeat('<p>ş</p>', 200000);
	pg_assert_same($long . $long, pg_catalog_detail_without_search($long . '<form>' . '<input name="_query"></form>' . $long), 'a very long page');
}

// The page asks the three functions, and reads neither list by itself.
function test_classic_product_page_asks_for_what_may_be_missing()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_catalog_detail.php');

	pg_assert_same(1, substr_count($code, '$catalog_page = pg_catalog_detail_shop_page(db_item('));
	pg_assert_same(2, substr_count($code, '$group_attribute = pg_catalog_group_attribute($product_group_attributes, $attribute[\'id\']);'), 'both layouts');
	pg_assert_same(0, substr_count($code, '$product_group_attributes['), 'no entry is read unasked');
	pg_assert_same(1, preg_match('/if \(!\$catalog_page\[\'id\'\]\) \{\s+\$content = pg_catalog_detail_without_search\(\$content\);/', $code), 'the search box');
}
