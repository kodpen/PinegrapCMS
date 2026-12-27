<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the cart list (includes/fn/widgets_lists_cart.php): the
 * visitor's cart lines as a list in the cart link (a mini cart) and beside
 * the cart widget's own rows, drawn by the finish pass from the rows the
 * renderers publish.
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

// Lines in the cart widget's item shape: two to recipient 5, one to none.
function _widget_cart_items()
{
	$item = function ($id, $short, $ship_to, $url = '') {
		return array('item_id' => $id, 'name' => 'SKU-' . $id, 'short_description' => $short, 'qty' => 2,
			'unit_price' => '₺5,00', 'line_total' => '₺10,00', 'image' => '', 'url' => $url,
			'remove_url' => '/software/remove_item_from_cart.php?order_item_id=' . $id . '&token=t', 'ship_to_id' => $ship_to);
	};
	return array($item(1, 'Mug & cup', 5, '/p/mug'), $item(2, '', 5), $item(3, 'Tea', 0));
}

function test_widget_lists_cart_sources_and_rows()
{
	$sources = pg_sw_list_cart_sources();
	pg_assert_same(array('cart.items', 'cart.item_gift_cards', 'cart.item_schedule', 'cart.item_forms', 'cart.item_form_fields', 'cart.item_form_field_options', 'cart.offers', 'cart.periods'), array_keys($sources));
	pg_assert_same('__ship_to_key', $sources['cart.items']['key']);
	pg_assert_same(array('cart.items'), array_keys(pg_sw_kind_lists('cart_link')), 'a gift card list is the cart widget\'s');
	pg_assert_same(array('cart.items', 'cart.item_gift_cards', 'cart.item_schedule', 'cart.item_forms', 'cart.item_form_fields', 'cart.item_form_field_options', 'cart.offers', 'cart.periods'), array_keys(pg_sw_kind_lists('shopping_cart')));
	pg_assert_same(array('cart.items', 'checkout.offers', 'checkout.suggestions', 'checkout.gift_cards', 'checkout.recipients'), array_keys(pg_sw_kind_lists('express_order')), 'nor the express order\'s');

	$rows = pg_sw_list_cart_rows(_widget_cart_items());
	$tokens = array();
	foreach ($sources['cart.items']['tokens'] as $pair) $tokens[] = $pair[0];
	foreach ($rows['cart.items'][0] as $row) pg_assert_same($tokens, array_keys($row), 'row keys');
	pg_assert_same(array('1', '2', '3'), array_column($rows['cart.items'][0], '__item_id'));
	pg_assert_same(array('1', '2'), array_column($rows['cart.items'][5], '__item_id'), 'a recipient\'s lines');
	pg_assert_same('SKU-2', $rows['cart.items'][0][1]['__item_image_alt'], 'the alt falls back to the name');
	pg_assert_same('#', $rows['cart.items'][0][1]['__item_url'], 'no detail page: #');
	pg_assert_same(array('cart.items' => array(), 'cart.item_gift_cards' => array(), 'cart.item_schedule' => array(), 'cart.item_forms' => array(), 'cart.item_form_fields' => array(), 'cart.item_form_field_options' => array(),
		'cart.offers' => array(0 => array()), 'cart.periods' => array(0 => array())), pg_sw_list_cart_rows(array()));
}

// The offers and the recurring totals beside the lines, under the whole
// cart: an offer without a message by its code, one without either left
// out, an amount as text.
function test_widget_lists_cart_offer_and_period_rows()
{
	$sources = pg_sw_list_cart_sources();
	pg_assert_same(array('__offer_code', '__offer_text'), array_column($sources['cart.offers']['tokens'], 0));
	pg_assert_same(array('__period_name', '__period_subtotal'), array_column($sources['cart.periods']['tokens'], 0));
	pg_assert_same('__ship_to_key', $sources['cart.offers']['key']);
	pg_assert_same('__ship_to_key', $sources['cart.periods']['key']);

	$rows = pg_sw_list_cart_rows(array(), array(
		array('id' => 3, 'code' => 'TEA', 'description' => 'Tea & cup'),
		array('id' => 4, 'code' => 'SHIP500', 'description' => ''),
		array('id' => 5, 'code' => '', 'description' => ''),
	), array('Monthly' => '&#8378;49,90', 'Yearly' => '$1,200.00 USD'));
	pg_assert_same(array(0 => array(
		array('__offer_code' => 'TEA', '__offer_text' => 'Tea & cup'),
		array('__offer_code' => 'SHIP500', '__offer_text' => 'SHIP500'),
	)), $rows['cart.offers']);
	pg_assert_same(array(0 => array(
		array('__period_name' => lang('Monthly'), '__period_subtotal' => '₺49,90'),
		array('__period_name' => lang('Yearly'), '__period_subtotal' => '$1,200.00 USD'),
	)), $rows['cart.periods']);

	// The order preview's and the express order's lists read the same rows.
	$offers = array(array('id' => 3, 'code' => 'TEA', 'description' => 'Tea & cup'));
	pg_assert_same(pg_sw_list_offer_rows($offers), pg_op_list_rows(array('applied_offers' => $offers))['checkout.offers'][0]);
	pg_assert_same(pg_sw_list_offer_rows($offers), pg_sw_list_checkout_rows(array('offers' => $offers))['checkout.offers'][0]);
}

// A mini cart in the cart link: the lines escaped once, the remove link
// kept whole, no list in an empty cart.
function test_widget_lists_cart_link_end_to_end()
{
	$n = function ($type, $props, $kids = array()) { return array('type' => $type, 'props' => $props, 'children' => $kids); };
	$tree = $n('root', array(), array(
		$n('semantic', array('tag' => 'span', 'cssClass' => 'count', 'text' => '0', '_bindings' => array('text' => '__cart_count'))),
		$n('semantic', array('tag' => 'ul', 'cssClass' => 'mini'), array($n('loop_area', array('source' => 'cart.items'), array(
			$n('semantic', array('tag' => 'li', 'cssClass' => 'line'), array(
				$n('semantic', array('tag' => 'a', 'cssClass' => 'name', 'href' => '#', 'text' => 'x', '_bindings' => array('href' => '__item_url', 'text' => '__item_short_description'))),
				$n('semantic', array('tag' => 'a', 'cssClass' => 'rm', 'href' => '#', 'text' => '×', '_bindings' => array('href' => '__item_remove_url'))),
			)),
		)))),
	));
	$draw = function ($items) use ($tree) {
		$scope = pg_sw_finish_open(array('sid' => 51, 'kind' => 'cart_link', 'email' => false));
		try {
			$html = trim(_render_tree_node($tree, 0, 0));
			pg_sw_list_publish('cart', pg_sw_list_cart_rows($items));
			$html = _pg_member_apply_tokens($html, array('__cart_count' => '3', '__ship_to_key' => '0'));
		} finally {
			pg_sw_finish_close();
		}
		return pg_sw_finish_widget_html($html, $scope);
	};
	$out = $draw(_widget_cart_items());
	pg_assert_same(false, strpos($out, '^^'));
	pg_assert_same(3, substr_count($out, 'class="line"'));
	pg_assert_true(strpos($out, '>Mug &amp; cup</a>') !== false, 'the name escaped once');
	pg_assert_true(strpos($out, 'href="/p/mug"') !== false, 'the product link');
	pg_assert_true(strpos($out, 'href="/software/remove_item_from_cart.php?order_item_id=3&amp;token=t"') !== false, 'the remove link');
	$out = $draw(array());
	pg_assert_same(0, substr_count($out, 'class="line"'), 'an empty cart lists nothing');
}

// A cart in a market keeps its lines in the market's currency: the cart link
// prints its subtotal and its mini cart inside the order's display, as the
// cart widget does, or every amount is converted a second time.
function test_widget_lists_cart_link_prints_in_the_cart_currency()
{
	$src = pg_test_read_source(dirname(__DIR__) . '/pinegrap/includes/fn/widgets_cart_link.php');
	$start = strpos($src, 'function _render_system_widget_cart_link(');
	pg_assert_true($start !== false, 'the cart link renderer');
	$body = substr($src, $start);
	$body = substr($body, 0, strpos($body, "\n}\n"));
	$begin = strpos($body, 'pg_order_display_begin($order_id)');
	pg_assert_true($begin !== false, 'the cart link draws the order in its currency');
	pg_assert_true($begin < strpos($body, "'__cart_subtotal'"), 'before the subtotal is written');
	pg_assert_true($begin < strpos($body, 'pg_sw_list_cart_read('), 'before the mini cart is read');
	pg_assert_contains('pg_order_display_end(', $body, 'and ends the display');
}
