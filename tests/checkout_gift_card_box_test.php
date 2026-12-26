<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the gift card code box of the designed Express Order page
 * (pg_eo_gift_card_box_wanted(), pg_eo_add_gift_card_box(),
 * includes/fn/widgets_express_order.php): a layout without the box gets it
 * while it is drawn, and the starter of the server and of the editor holds
 * the same block.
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

function checkout_gift_card_box_test_el($tag, $children = array(), $bindings = array(), $class = '', $attrs = array())
{
	return array('type' => 'semantic', 'props' => array('tag' => $tag, 'cssClass' => $class, '_bindings' => $bindings, '_attrs' => $attrs), 'children' => $children);
}

function checkout_gift_card_box_test_field($name)
{
	return checkout_gift_card_box_test_el('input', array(), array('eo_field' => $name));
}

// The tree's outline: each node as its field, action, token, section or tag.
function checkout_gift_card_box_test_outline($node)
{
	$b = isset($node['props']['_bindings']) ? $node['props']['_bindings'] : array();
	$tag = isset($node['props']['tag']) ? $node['props']['tag'] : $node['type'];
	$name = $tag;
	foreach (array('eo_field', 'action', 'text', 'section') as $key) {
		if (!empty($b[$key])) $name = $b[$key];
	}
	$kids = array();
	foreach ($node['children'] as $child) $kids[] = checkout_gift_card_box_test_outline($child);

	return $kids ? $name . '(' . implode(' ', $kids) . ')' : $name;
}

// How often the outline of a tree names $word.
function checkout_gift_card_box_test_count($tree, $word)
{
	return preg_match_all('/\b' . $word . '\b/', checkout_gift_card_box_test_outline($tree));
}

// The starter as pages designed before the box hold it.
function checkout_gift_card_box_test_old_starter()
{
	$drop = function ($node) use (&$drop) {
		$kept = array();
		foreach ($node['children'] as $child) {
			if (($child['props']['_bindings']['eo_visible_if'] ?? '') === 'has_gift_card_code') continue;
			$kept[] = $drop($child);
		}
		$node['children'] = $kept;
		return $node;
	};

	return $drop(_eo_default_designer_tree());
}

function test_checkout_gift_card_box_is_wanted_only_when_cards_are_accepted_and_no_box_is_drawn()
{
	$el = 'checkout_gift_card_box_test_el';
	$without = $el('div', array(checkout_gift_card_box_test_field('special_offer_code')));
	$with = $el('div', array($el('div', array(checkout_gift_card_box_test_field('gift_card_code')))));
	$named = $el('div', array($el('input', array(), array(), '', array(array('name' => 'name', 'value' => 'gift_card_code')))));

	pg_assert_true(pg_eo_gift_card_box_wanted($without, true), 'accepted, no control');
	pg_assert_false(pg_eo_gift_card_box_wanted($with, true), 'accepted, the design has the control');
	pg_assert_false(pg_eo_gift_card_box_wanted($named, true), 'accepted, a control named in the layout');
	pg_assert_false(pg_eo_gift_card_box_wanted($without, false), 'not accepted');
	pg_assert_false(pg_eo_gift_card_box_wanted($with, false), 'not accepted, with the control');
	pg_assert_false(pg_eo_gift_card_box_wanted(null, true), 'no tree');
}

function test_checkout_gift_card_box_follows_the_offer_code_block()
{
	$old = checkout_gift_card_box_test_old_starter();
	pg_assert_true(pg_eo_gift_card_box_wanted($old, true), 'an older page has no box');

	$tree = $old;
	pg_eo_add_gift_card_box($tree);
	pg_assert_same(checkout_gift_card_box_test_outline(_eo_default_designer_tree()), checkout_gift_card_box_test_outline($tree), 'where the starter has it');
	pg_assert_same(json_encode(_eo_default_designer_tree()), json_encode($tree), 'the same block');
	pg_assert_same(1, checkout_gift_card_box_test_count($tree, 'gift_card_code'), 'drawn once');
	pg_assert_false(pg_eo_gift_card_box_wanted($tree, true), 'and not again');
}

// The offer code's block is the widest part that holds nothing else to fill
// in: its button is not cut off from it, and a neighbour is left where it is.
function test_checkout_gift_card_box_does_not_split_the_offer_codes_block()
{
	$el = 'checkout_gift_card_box_test_el';
	$apply = $el('button', array(), array('action' => 'eo_submit_update'));
	$tree = $el('div', array(
		$el('section', array(
			$el('div', array($el('p'), $el('div', array(checkout_gift_card_box_test_field('special_offer_code'), $apply)))),
			$el('div', array(checkout_gift_card_box_test_field('po_number'))),
		)),
		$el('button', array(), array('action' => 'eo_submit_purchase')),
	));
	pg_eo_add_gift_card_box($tree);
	$outline = checkout_gift_card_box_test_outline($tree);
	pg_assert_true(strpos($outline, 'div(section(div(p div(special_offer_code eo_submit_update)) div(eo_store_credit label div(gift_card_code eo_submit_update)') === 0, $outline);
	pg_assert_true(strpos($outline, 'div(po_number)) eo_submit_purchase)') !== false, $outline);
}

function test_checkout_gift_card_box_leaves_a_table_whole()
{
	$el = 'checkout_gift_card_box_test_el';
	$tree = $el('div', array($el('table', array($el('tbody', array(
		$el('tr', array($el('td', array(checkout_gift_card_box_test_field('special_offer_code'))))),
		$el('tr', array($el('td', array(checkout_gift_card_box_test_field('po_number'))))),
	))))));
	pg_eo_add_gift_card_box($tree);
	$outline = checkout_gift_card_box_test_outline($tree);
	pg_assert_true(strpos($outline, 'div(table(tbody(tr(td(special_offer_code)) tr(td(po_number)))) div(eo_store_credit label ') === 0, $outline);
}

function test_checkout_gift_card_box_stands_above_the_totals_without_an_offer_code()
{
	$el = 'checkout_gift_card_box_test_el';
	$totals = $el('table', array($el('tbody', array($el('tr', array($el('td', array($el('span', array(), array('text' => '__cart_subtotal')))))))) ));
	$tree = $el('div', array(
		$el('div', array(checkout_gift_card_box_test_field('billing_city'))),
		$el('div', array($el('h2'), $totals, $el('button', array(), array('action' => 'eo_submit_purchase')))),
	));
	pg_eo_add_gift_card_box($tree);
	$outline = checkout_gift_card_box_test_outline($tree);
	pg_assert_true(strpos($outline, 'div(div(billing_city) div(h2 div(eo_store_credit label div(gift_card_code eo_submit_update)') === 0, $outline);
	pg_assert_true(strpos($outline, ' table(tbody(tr(td(__cart_subtotal)))) eo_submit_purchase))') !== false, $outline);

	// The server's totals block counts as the totals.
	$tree = $el('div', array($el('div', array(), array('section' => 'eo_payment')), $el('div', array(), array('section' => 'eo_totals'))));
	pg_eo_add_gift_card_box($tree);
	pg_assert_true(preg_match('/^div\(eo_payment div\(.*gift_card_code.*\) eo_totals\)$/', checkout_gift_card_box_test_outline($tree)) === 1, checkout_gift_card_box_test_outline($tree));

	// A cart table that ends in the totals is left whole, the box under it.
	$cart = $el('table', array($el('tbody', array($el('tr', array($el('td', array(checkout_gift_card_box_test_field('quantity'))))), $el('tr', array($el('td', array(), array('text' => '__cart_total'))))))));
	$tree = $el('div', array($cart, $el('button', array(), array('action' => 'eo_submit_purchase'))));
	pg_eo_add_gift_card_box($tree);
	pg_assert_true(preg_match('/^div\(table\(.*__cart_total\)*\)\) div\(eo_store_credit label .*gift_card_code.* eo_submit_purchase\)$/', checkout_gift_card_box_test_outline($tree)) === 1, checkout_gift_card_box_test_outline($tree));
}

function test_checkout_gift_card_box_without_an_offer_code_and_totals()
{
	$el = 'checkout_gift_card_box_test_el';
	$tree = $el('div', array($el('div', array(checkout_gift_card_box_test_field('billing_city'))), $el('div', array($el('button', array(), array('action' => 'eo_submit_purchase'))))));
	pg_eo_add_gift_card_box($tree);
	pg_assert_true(preg_match('/^div\(div\(billing_city\) div\(.*gift_card_code.*\) div\(eo_submit_purchase\)\)$/', checkout_gift_card_box_test_outline($tree)) === 1, checkout_gift_card_box_test_outline($tree));

	$tree = $el('div', array($el('p')));
	pg_eo_add_gift_card_box($tree);
	pg_assert_same(1, checkout_gift_card_box_test_count($tree, 'gift_card_code'), 'at the end');
}

// The design's own list of the applied cards is not drawn a second time.
function test_checkout_gift_card_box_lists_the_applied_cards_once()
{
	$list = array('type' => 'loop_area', 'props' => array('source' => 'checkout.gift_cards'), 'children' => array());
	$el = 'checkout_gift_card_box_test_el';
	$tree = $el('div', array($el('div', array(checkout_gift_card_box_test_field('special_offer_code')))));
	pg_eo_add_gift_card_box($tree);
	pg_assert_same(1, checkout_gift_card_box_test_count($tree, 'loop_area'), 'the block lists them');

	$tree = $el('div', array($el('div', array(checkout_gift_card_box_test_field('special_offer_code'))), $el('ul', array($list))));
	pg_eo_add_gift_card_box($tree);
	pg_assert_same(1, checkout_gift_card_box_test_count($tree, 'loop_area'), 'the design lists them');
}

// The box posts what express_order.php reads, and has a name.
function test_checkout_gift_card_box_posts_the_code_with_an_update()
{
	$tree = checkout_gift_card_box_test_old_starter();
	pg_eo_add_gift_card_box($tree);
	_eo_apply_field_bindings($tree, null);
	_eo_apply_action_bindings($tree);
	_eo_name_unlabelled_controls($tree);
	$html = (string) _render_tree_node($tree, 0, 0);
	pg_assert_true(preg_match('/<input\b[^>]*name="gift_card_code"[^>]*>/', $html, $input) === 1, 'the box');
	pg_assert_true(strpos($input[0], 'aria-label="' . h(lang('Gift card code')) . '"') !== false, $input[0]);
	pg_assert_true(preg_match('/name="gift_card_code"[^>]*>\s*<button\b[^>]*name="submit_update"/', $html) === 1, 'its button sends an update');
}

function test_checkout_gift_card_box_is_added_to_the_copy_being_drawn()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	$asked = strpos($source, "pg_eo_gift_card_box_wanted(\$tree_decoded_for_eo, \$_eo_vis_ctx['has_gift_card_code'])");
	$pruned = strpos($source, '_eo_apply_visibility_bindings($tree_decoded_for_eo, $_eo_vis_ctx');
	$added = strpos($source, 'pg_eo_add_gift_card_box($tree_decoded_for_eo)');
	pg_assert_true($asked !== false && $added !== false, 'the page asks and adds');
	pg_assert_true($asked < $pruned && $pruned < $added, 'a box the design hides is a box; the place is one that is drawn');
	pg_assert_true($added < strpos($source, '_eo_apply_field_bindings($tree_decoded_for_eo, $_eo_lf, $_eo_ship_rid)'), 'before the fields are named');
}

// The editor's starter, run under Node, holds the block of the server's.
function test_checkout_gift_card_box_is_the_same_in_the_editors_starter()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$from = strpos($source, '    function _buildExpressOrderStarterTree(');
	$to = strpos($source, "\n    function ", $from + 10);
	pg_assert_true($from !== false && $to !== false, 'the editor has the starter');

	$out = array();
	$code = 1;
	if (function_exists('exec')) @exec('node --version 2>&1', $out, $code);
	if ($code !== 0) return;

	$file = tempnam(sys_get_temp_dir(), 'pgeo');
	file_put_contents($file, "function _sdT(s) { return s; }\nfunction _sdMoney(n) { return String(n); }\n"
		. "function createNode(type, props, children) { return { type: type, props: props || {}, children: children || [] }; }\n"
		. "function _sdAddrLabel(s) { return s; }\nfunction _sdTaxWord(s) { return s; }\nfunction _sdTaxOfficeAsked() { return true; }\nfunction _sdTaxNumberBox() { return { width: '11', hint: '11 digits for a person, 10 for a company.', digits: true }; }\nfunction _eoSentenceAround(s) { return String(s).split('{var:1}'); }\n"
		. substr($source, $from, $to - $from)
		. "\nfunction find(n) { if (n.props._bindings && n.props._bindings.eo_visible_if === 'has_gift_card_code') return [n]; var f = []; n.children.forEach(function (c) { f = f.concat(find(c)); }); return f; }\n"
		. "console.log(JSON.stringify(find(_buildExpressOrderStarterTree())));");
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	unlink($file);
	pg_assert_same(0, $code, implode("\n", $out));
	$blocks = json_decode(implode("\n", $out), true);
	pg_assert_same(1, is_array($blocks) ? count($blocks) : 0, 'one block');

	// createNode() orders the props its own way.
	$sort = function ($node) use (&$sort) {
		if (is_array($node) && array_values($node) !== $node) ksort($node);
		return is_array($node) ? array_map($sort, $node) : $node;
	};
	pg_assert_same($sort(pg_eo_gift_card_box(true, true)), $sort($blocks[0]), 'the same block');
}
