<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the name of store credit in an order's totals
 * (includes/fn/credit_in_totals.php): how the gift card discount divides,
 * the lines it becomes, and the gift card line of a designed layout.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/credit_in_totals.php');

function _test_credit_cards($list)
{
	return array_map(function ($card) { return array('credit' => $card[0] === 'credit', 'amount' => $card[1]); }, $list);
}

function test_credit_split_follows_the_order_the_cards_pay()
{
	$cards = _test_credit_cards(array(array('card', 500), array('credit', 6700)));
	pg_assert_same(array('credit' => 1500, 'cards' => 500), pg_credit_discount_split($cards, 2000), 'the card applied first pays first');
	$cards = _test_credit_cards(array(array('credit', 6700), array('card', 500)));
	pg_assert_same(array('credit' => 2000, 'cards' => 0), pg_credit_discount_split($cards, 2000));
	pg_assert_same(array('credit' => 6700, 'cards' => 500), pg_credit_discount_split($cards, 7200));
}

function test_credit_split_accounts_for_the_whole_discount()
{
	pg_assert_same(array('credit' => 0, 'cards' => 900), pg_credit_discount_split(array(), 900), 'a card deleted since');
	pg_assert_same(array('credit' => 900, 'cards' => 0), pg_credit_discount_split(_test_credit_cards(array(array('credit', 700))), 900), 'credit alone');
	pg_assert_same(array('credit' => 700, 'cards' => 200), pg_credit_discount_split(_test_credit_cards(array(array('credit', 700), array('card', 100))), 900));
}

function test_credit_totals_lines_name_each()
{
	$names = function ($cards, $paid) {
		return array_map(function ($line) { return $line['label'] . ' ' . $line['amount']; }, pg_credit_totals_lines(_test_credit_cards($cards), $paid));
	};
	pg_assert_same(array(), $names(array(), 0));
	pg_assert_same(array('Store credit 300'), $names(array(array('credit', 300)), 300));
	pg_assert_same(array('Gift Card 300'), $names(array(array('card', 300)), 300));
	pg_assert_same(array('Store credit 300', 'Gift Cards 250'), $names(array(array('credit', 300), array('card', 200), array('card', 50)), 550));
}

function test_credit_heading_of_the_applied_list()
{
	pg_assert_same('Store credit', pg_credit_applied_heading(_test_credit_cards(array(array('credit', 1), array('credit', 2)))));
	pg_assert_same('Applied Gift Card', pg_credit_applied_heading(_test_credit_cards(array(array('card', 1)))));
	pg_assert_same('Applied Gift Cards', pg_credit_applied_heading(_test_credit_cards(array(array('card', 1), array('credit', 1)))));
}

function _test_credit_el($tag, $props = array(), $children = array())
{
	return array('type' => 'semantic', 'props' => array('tag' => $tag) + $props, 'children' => $children);
}

function _test_credit_row($label, $token, $tag = 'tr')
{
	return _test_credit_el($tag, array(), array(_test_credit_el('th', array('text' => $label)), _test_credit_el('td', array('text' => 'x', '_bindings' => array('text' => $token)))));
}

function _test_credit_text($tree)
{
	return trim(preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', _render_tree_node($tree, 0, 0)))));
}

function test_credit_alone_takes_the_line()
{
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(_test_credit_row('Subtotal', '__cart_subtotal'), _test_credit_row('Gift card:', '__cart_gift_card_discount'), _test_credit_row('Total', '__cart_total')));
	pg_assert_false(pg_credit_name_line($tree, '__cart_gift_card_discount', '__cart_store_credit', true, false));
	pg_assert_same('Subtotal ^^__cart_subtotal^^ Store credit: ^^__cart_gift_card_discount^^ Total ^^__cart_total^^', _test_credit_text($tree));
}

function test_credit_beside_a_gift_card_gets_a_line_of_its_own()
{
	$rows = array(_test_credit_row('Subtotal', '__cart_subtotal'), _test_credit_row('Gift card', '__cart_gift_card_discount'));
	$tree = array('type' => 'root', 'props' => array(), 'children' => $rows);
	pg_assert_true(pg_credit_name_line($tree, '__cart_gift_card_discount', '__cart_store_credit', true, true));
	pg_assert_same('Subtotal ^^__cart_subtotal^^ Store credit ^^__cart_store_credit^^ Gift card ^^__cart_gift_card_discount^^', _test_credit_text($tree));

	pg_assert_same('has_store_credit_line', $tree['children'][1]['props']['_bindings']['eo_visible_if']);

	// A list of terms: the label and the figure are cells beside each other.
	$tree = array('type' => 'root', 'props' => array(), 'children' => array(_test_credit_el('dl', array(), array_merge($rows[0]['children'], $rows[1]['children']))));
	pg_assert_true(pg_credit_name_line($tree, '__cart_gift_card_discount', '__cart_store_credit', true, true));
	pg_assert_same('Subtotal ^^__cart_subtotal^^ Store credit ^^__cart_store_credit^^ Gift card ^^__cart_gift_card_discount^^', _test_credit_text($tree));
}

function test_credit_line_leaves_other_layouts_alone()
{
	$row = _test_credit_row('Gift card', '__cart_gift_card_discount');
	$tree = $before = array('type' => 'root', 'props' => array(), 'children' => array($row));
	pg_assert_false(pg_credit_name_line($tree, '__cart_gift_card_discount', '__cart_store_credit', false, true));
	pg_assert_same($before, $tree, 'a gift card alone keeps its name');

	$tree = $before = array('type' => 'root', 'props' => array(), 'children' => array(_test_credit_el('b', array('text' => 'x', '_bindings' => array('text' => '__cart_gift_card_discount'))), $row));
	pg_assert_false(pg_credit_name_line($tree, '__cart_gift_card_discount', '__cart_store_credit', true, true));
	pg_assert_same($before, $tree, 'a figure without a label keeps the whole amount');

	$tree = $before = array('type' => 'root', 'props' => array(), 'children' => array(_test_credit_row('My credit', '__cart_store_credit'), $row));
	pg_assert_true(pg_credit_name_line($tree, '__cart_gift_card_discount', '__cart_store_credit', true, true));
	pg_assert_same($before, $tree, 'a design with a place for both keeps its own words');
}
