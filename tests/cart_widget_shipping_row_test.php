<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Shipping row of the shopping cart widget of pages built with
 * the visual editor: the Total holds the stored shipping cost, and a cart
 * reopened after the shipping step showed a Total higher than its rows. The
 * starter layouts carry the row, a saved layout that names the cost nowhere
 * gets one while it is drawn (pg_cart_add_shipping_row()), and the notice
 * under the totals does not call a cost shown above it unknown.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/layout_convert.php');

function _test_ship_el($tag, $class, $children = array(), $props = array())
{
	return array('type' => 'semantic', 'props' => array('tag' => $tag, 'cssClass' => $class) + $props, 'children' => $children);
}

// A label and the value bound beside it.
function _test_ship_row($tag, $class, $label, $token, $cell = 'span', $props = array())
{
	return _test_ship_el($tag, $class, array(
		_test_ship_el($cell, 'label', array(), array('text' => $label)),
		_test_ship_el($cell, 'value', array(), array('text' => 'Sample', '_bindings' => array('text' => $token))),
	), $props);
}

function _test_ship_root($children)
{
	return array('type' => 'root', 'props' => array(), 'children' => $children);
}

// The tree as the cart draws it for a stored cost: marked, filled, resolved.
// Tags and blank space between the elements are taken out with $plain.
function _test_ship_draw($tree, $cents, $flags = array(), $plain = false)
{
	_pg_sw_mark_visibility($tree);
	pg_cart_add_shipping_row($tree);
	$html = strtr(_render_tree_node($tree, 0, 0), array('^^__cart_subtotal^^' => '100', '^^__cart_tax^^' => '7',
		'^^__cart_discount^^' => '0', '^^__cart_shipping^^' => (string) $cents, '^^__cart_total^^' => '999', '^^__currency_code^^' => 'USD'));
	$html = _pg_sw_resolve_visibility($html, $flags + array('has_shipping_charge' => $cents > 0));
	$html = preg_replace(array('/>\s+</', '/ (?:data-pg-bind="[^"]*"|class="")/'), array('><', ''), trim($html));
	return $plain ? trim(preg_replace('/\s+/', ' ', strip_tags(str_replace('<', ' <', $html)))) : $html;
}

function test_cart_shipping_row_in_the_gallery_starter()
{
	$tree = _test_ship_root(array(_pg_st_cart_summary('card')));
	$charged = _test_ship_draw($tree, 676, array(), true);
	pg_assert_contains('Tax 7 Shipping 676 Total 999', $charged, 'between the tax and the total');
	pg_assert_same(1, substr_count($charged, 'Shipping 676'), 'once');
	pg_assert_contains('Tax 7 Total 999', _test_ship_draw($tree, 0, array(), true), 'no cost, no row');
}

function test_cart_shipping_row_in_the_editor_starter()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$tax   = strpos($source, "'__cart_tax', '')");
	$row   = strpos($source, "'__cart_shipping', '', 'has_shipping_charge')");
	$total = strpos($source, "_bindings: { text: '__cart_total' }", (int) $tax);
	pg_assert_true($tax !== false && $row !== false && $tax < $row && $row < $total, 'between the tax and the total');
	pg_assert_contains("['has_shipping_charge',", $source, 'the flag is offered');
}

function test_cart_shipping_row_copies_the_subtotal_row()
{
	$tree = _test_ship_root(array(_test_ship_el('div', 'card', array(
		_test_ship_row('div', 'd-flex mine', 'Subtotal:', '__cart_subtotal', 'span', array('id' => 'sub')),
		_test_ship_row('div', 'd-flex mine', 'Tax:', '__cart_tax'),
		_test_ship_el('hr', ''),
		_test_ship_row('div', 'd-flex big', 'Total:', '__cart_total'),
	))));
	$before = $tree;
	$html = _test_ship_draw($tree, 676);
	pg_assert_contains('<div class="d-flex mine"><span class="label">Shipping:</span><span class="value">676</span></div><div class="d-flex big">', $html, 'right before the total');
	pg_assert_same(1, substr_count($html, 'id="sub"'), 'the id stays on the subtotal');
	pg_assert_same($before, $tree, 'the saved tree is not changed');
	pg_assert_true(strpos(_test_ship_draw($tree, 0), 'Shipping') === false, 'no cost, no row');
}

function test_cart_shipping_row_leaves_a_layout_that_names_it()
{
	$tree = _test_ship_root(array(
		_test_ship_row('div', 'a', 'Subtotal', '__cart_subtotal'),
		_test_ship_row('div', 'a d-none', 'Delivery', '__cart_shipping'),
		_test_ship_row('div', 'a', 'Total', '__cart_total'),
	));
	$same = $tree;
	pg_cart_add_shipping_row($tree);
	pg_assert_same($same, $tree, 'the token is placed, hidden or not');

	$tree = _test_ship_root(array(_test_ship_row('div', 'a', 'Subtotal', '__cart_subtotal')));
	$same = $tree;
	pg_cart_add_shipping_row($tree);
	pg_assert_same($same, $tree, 'no total, nothing to explain');
}

function test_cart_shipping_row_without_a_subtotal_row()
{
	$tree = _test_ship_root(array(_test_ship_el('div', 'card', array(_test_ship_row('div', 'big', 'Total', '__cart_total')))));
	pg_assert_contains('<div class="card"><div class="d-flex justify-content-between gap-3 mb-1"><span class="text-body-secondary">Shipping</span><span>676</span></div><div class="big">',
		_test_ship_draw($tree, 676), 'the starter\'s row');

	$tree = _test_ship_root(array(_test_ship_el('table', '', array(_test_ship_row('tr', 'big', 'Total', '__cart_total', 'td')))));
	pg_assert_contains('</td></tr><tr class="big">', _test_ship_draw($tree, 676), 'a table gets a table row');

	// A subtotal of another kind does not go into a table.
	$tree = _test_ship_root(array(
		_test_ship_row('div', 'mine', 'Subtotal', '__cart_subtotal'),
		_test_ship_el('table', '', array(_test_ship_row('tr', 'big', 'Total', '__cart_total', 'td'))),
	));
	$html = _test_ship_draw($tree, 676);
	pg_assert_same(1, substr_count($html, 'class="mine"'));
	pg_assert_contains('676</td></tr><tr class="big">', $html);
}

function test_cart_shipping_row_shapes()
{
	// Label and value in one text.
	$tree = _test_ship_root(array(
		_test_ship_el('p', 'x', array(), array('text' => 'Subtotal: ^^__cart_subtotal^^ ^^__currency_code^^')),
		_test_ship_el('p', 'y', array(), array('text' => 'Total: ^^__cart_total^^')),
	));
	pg_assert_contains('<p class="x">Shipping: 676 USD</p><p class="y">', _test_ship_draw($tree, 676));

	// A description list: the label is the element beside the value.
	$pair = function ($label, $token) {
		return array(_test_ship_el('dt', '', array(), array('text' => $label)), _test_ship_el('dd', 'v', array(), array('_bindings' => array('text' => $token))));
	};
	$tree = _test_ship_root(array(_test_ship_el('dl', 'l', array_merge($pair('Subtotal', '__cart_subtotal'), $pair('Total', '__cart_total')))));
	pg_assert_contains('Subtotal 100 Shipping 676 Total 999', _test_ship_draw($tree, 676, array(), true));

	// A bare total beside a button, with a page heading far above.
	$tree = _test_ship_root(array(_test_ship_el('div', 'c', array(
		_test_ship_el('h1', '', array(), array('text' => 'My Cart')),
		_test_ship_el('div', 'bar', array(
			_test_ship_el('p', 'v', array(), array('_bindings' => array('text' => '__cart_total'))),
			_test_ship_el('button', '', array(), array('text' => 'Checkout', '_bindings' => array('action' => 'cart_checkout'))),
		)),
	))));
	pg_assert_contains('My Cart Shipping 676 999 Checkout', _test_ship_draw($tree, 676, array(), true), 'beside the total, not above the page');

	// A total in the page's head and the summary's: one row, in the summary.
	$tree = _test_ship_root(array(
		_test_ship_row('div', 'head', 'Total', '__cart_total'),
		_test_ship_row('div', 'sum', 'Subtotal', '__cart_subtotal'),
		_test_ship_row('div', 'sum', 'Total', '__cart_total'),
	));
	pg_assert_same('Total 999 Subtotal 100 Shipping 676 Total 999', _test_ship_draw($tree, 676, array(), true));
}

// The converted classic cart shows its Total only with a discount.
function test_cart_shipping_row_follows_the_condition_of_the_total()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/data/backups/english_default/layouts/248.php');
	$r = pg_layout_convert('shopping cart', $code, array('state' => pg_layout_convert_state('shopping cart', array())));
	$with = _test_ship_draw($r['tree'], 676, array('has_discount' => true), true);
	pg_assert_contains('Shipping: 676 Total: 999', $with);
	pg_assert_true(strpos(_test_ship_draw($r['tree'], 676, array('has_discount' => false), true), 'Shipping: 676') === false, 'no total, no row');
}

function test_cart_shipping_row_flag_and_notice_wiring()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	pg_assert_contains("'has_shipping_charge' => \$shipping_cents > 0", $source);
	pg_assert_contains('pg_cart_add_shipping_row($tree_decoded);', $source);
	pg_assert_contains('$_pg_cart_names_shipping && $shipping_cents > 0, $_pg_include, $_pg_tax_estimated)', $source);
}

function test_cart_notice_with_a_shipping_cost_shown()
{
	$tax = !defined('ECOMMERCE_TAX') || ECOMMERCE_TAX == true;
	$both = _pg_cart_tax_shipping_notice(true, true, true);
	pg_assert_same($tax ? 'The tax shown is an estimate and the shipping shown is that of the chosen method; both are finalised at checkout.'
		: 'The shipping shown is that of the chosen method; it is finalised at checkout.', $both);
	pg_assert_same($tax ? 'The shipping shown is that of the chosen method; tax and shipping are finalised at checkout.'
		: 'The shipping shown is that of the chosen method; it is finalised at checkout.', _pg_cart_tax_shipping_notice(true, false, true));
	if ($tax) {
		pg_assert_same('The tax shown is an estimate; tax and shipping are finalised at checkout.', _pg_cart_tax_shipping_notice(true, true, false), 'no cost shown: as before');
	}
}
