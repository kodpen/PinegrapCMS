<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the stock note of a product card (pg_sw_stock_note()): every
 * card a release ships (the design templates' own, the layout gallery's
 * starters and the editor's default catalog list) says under its price that
 * the product is sold out or from when a pre-order ships, and says nothing of
 * any other product.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _shop_card_stock_note_check($tree, $where)
{
	$json = json_encode($tree);
	$prices = substr_count($json, '"__price_formatted"');

	pg_assert_same($prices, substr_count($json, '"__out_of_stock_label"'), $where . ': says that it is sold out, once a price');
	pg_assert_same($prices, substr_count($json, '"__preorder_label"'), $where . ': says the pre-order');

	return $prices;
}

function test_shop_card_stock_note_in_every_template()
{
	$cards = 0;

	foreach (pg_design_templates() as $id => $tpl) {
		foreach ((array) ($tpl['widgets'] ?? array()) as $key => $widget) {
			if (is_array($widget['tree'] ?? null) && (($widget['config']['regionType'] ?? '') === 'catalog_listing')) {
				$cards += _shop_card_stock_note_check($widget['tree'], $tpl['id'] . ' ' . $key);
			}
		}
	}

	pg_assert_true($cards > 40, 'the templates have cards (' . $cards . ')');
}

function test_shop_card_stock_note_in_the_starters()
{
	foreach (pg_sw_starters('catalog_listing') as $item) {
		pg_assert_same(1, _shop_card_stock_note_check($item['loop'], $item['key']), $item['key'] . ': one price');
	}

	// The editor's default catalog list, which a template's shop page uses.
	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$start = strpos($js, "case 'catalog_listing': {\n                // Per-product card");
	$case = substr($js, $start, strpos($js, "case 'catalog_item_view'", $start) - $start);
	pg_assert_same(1, substr_count($case, "text: '__out_of_stock_label'"), 'the default list');
	pg_assert_same(1, substr_count($case, "text: '__preorder_label'"));
}

// Drawn: the note of a sold-out product, of a pre-order, of neither.
function test_shop_card_stock_note_drawn()
{
	$html = _render_tree_node(pg_sw_stock_note(), 0, 0);
	$draw = function ($sold_out, $preorder) use ($html) {
		return trim(preg_replace('/\s+/', ' ', strip_tags(pg_sw_hide_empty_fields(strtr($html, array('^^__out_of_stock_label^^' => $sold_out, '^^__preorder_label^^' => $preorder))))));
	};

	pg_assert_same('Tükendi', $draw('Tükendi', ''));
	pg_assert_same('Pre-order, ships from 1 March', $draw('', 'Pre-order, ships from 1 March'));
	pg_assert_same('', trim(pg_sw_hide_empty_fields(strtr($html, array('^^__out_of_stock_label^^' => '', '^^__preorder_label^^' => '')))), 'nothing is left of it');
}

// A template's preview shows its catalog's products, none of them sold out.
function test_shop_card_stock_note_empty_in_a_preview()
{
	$rows = _pg_tpl_preview_products(array('catalog' => array('groups' => array('g' => array('products' => array(array('sku' => 'A', 'title' => 'A')))))), array('product_group_id' => '{{product_group:g}}'));

	pg_assert_same('', $rows[0]['values']['__out_of_stock_label']);
	pg_assert_same('', $rows[0]['values']['__preorder_label']);
}
