<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tax row of a placed order: pg_ov_stamp_tax_row() in
 * includes/fn/widgets.php gives a saved order view tree's tax row the
 * condition the starter's row carries, and the panel's Payment card follows
 * the same rule. An order without tax in a shop that charges none has no row.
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

function _order_tax_row($token, $label, $props = array())
{
	return array('type' => 'semantic', 'props' => $props + array('tag' => 'div'), 'children' => array(
		array('type' => 'content', 'props' => array('text' => $label)),
		array('type' => 'content', 'props' => array('_bindings' => array('text' => $token))),
	));
}

function _order_tax_row_tree($tax_row)
{
	return array('type' => 'semantic', 'props' => array(), 'children' => array(
		_order_tax_row('__order_subtotal', 'Subtotal'),
		$tax_row,
		_order_tax_row('__order_total', 'Total'),
	));
}

// Only the tax row is stamped, on the row itself.
function test_order_tax_row_stamps_only_the_row()
{
	$tree = _order_tax_row_tree(_order_tax_row('__order_tax', 'Tax (VAT)'));
	pg_ov_stamp_tax_row($tree);
	pg_assert_same('shows_tax', $tree['children'][1]['props']['_bindings']['eo_visible_if'], 'the tax row');
	pg_assert_false(isset($tree['props']['_bindings']), 'not the totals');
	pg_assert_false(isset($tree['children'][0]['props']['_bindings']), 'not the subtotal row');
	pg_assert_false(isset($tree['children'][2]['props']['_bindings']), 'not the total row');
	pg_assert_false(isset($tree['children'][1]['children'][1]['props']['_bindings']['eo_visible_if']), 'not the amount inside the row');
}

// The row leaves the page with the flag off and stays with it on.
function test_order_tax_row_is_dropped_by_the_flag()
{
	foreach (array(0 => 2, 1 => 3) as $on => $rows) {
		$tree = _order_tax_row_tree(_order_tax_row('__order_tax', 'Tax (VAT)'));
		pg_ov_stamp_tax_row($tree);
		_eo_apply_visibility_bindings($tree, array('shows_tax' => (bool) $on));
		pg_assert_same($rows, count($tree['children']), 'flag ' . $on);
	}
}

// A row with a condition of its own keeps it, as the design templates' has_tax.
function test_order_tax_row_keeps_a_condition()
{
	$tree = _order_tax_row_tree(_order_tax_row('__order_tax', 'Tax', array('_bindings' => array('eo_visible_if' => 'has_tax'))));
	pg_ov_stamp_tax_row($tree);
	pg_assert_same('has_tax', $tree['children'][1]['props']['_bindings']['eo_visible_if']);
}

// An amount whose label stands elsewhere is left alone: a table's cell, or a
// value beside another figure. Dropping it would shift the cells or leave the
// label over nothing.
function test_order_tax_row_leaves_an_amount_without_its_label()
{
	$tax = array('type' => 'content', 'props' => array('_bindings' => array('text' => '__order_tax')));
	$total = array('type' => 'content', 'props' => array('_bindings' => array('text' => '__order_total')));
	$rows = array(
		'the bare amount' => array($tax, $total),
		'a cell' => array(array('type' => 'semantic', 'props' => array('tag' => 'td'), 'children' => array($tax)), $total),
		'a cell with its label' => array(_order_tax_row('__order_tax', 'Tax', array('tag' => 'td')), $total),
	);
	foreach ($rows as $name => $children) {
		$row = array('type' => 'semantic', 'props' => array('tag' => 'tr'), 'children' => $children);
		$before = $row;
		pg_ov_stamp_tax_row($row);
		pg_assert_same($before, $row, $name);
	}
}

// The gift card's line made from a stamped or flagged tax row follows the gift card.
function test_order_tax_row_gift_card_line_follows_the_gift_card()
{
	$copy = pg_ov_gift_card_row_from(_order_tax_row('__order_tax', 'Tax', array('_bindings' => array('eo_visible_if' => 'shows_tax'))));
	pg_assert_same('has_gift_card_discount', $copy['props']['_bindings']['eo_visible_if']);
}

// The starter's row carries the flag, the renderer sets it by the order and
// stamps saved trees first; the panel's Payment card asks the same rule.
function test_order_tax_row_starter_and_wiring()
{
	$root = dirname(__DIR__) . '/pinegrap/';
	pg_assert_contains("'__order_tax',      '', 'shows_tax')", pg_test_read_source($root . 'assets/js/style_designer.src.js'));
	$source = pg_test_read_source($root . 'includes/fn/widgets.php');
	pg_assert_contains("=> pg_order_view_period_tax_shown(pg_tax_switched_on(), (int)\$order['tax']),", $source);
	pg_assert_true(strpos($source, 'pg_ov_stamp_tax_row($tree_decoded);') < strpos($source, '_eo_apply_visibility_bindings($tree_decoded, $_ov_vis_ctx);'), 'stamped before the conditions');
	pg_assert_contains("pg_order_view_period_tax_shown(pg_tax_switched_on(), (int) \$head_order['tax'])", pg_test_read_source($root . 'view_order.php'));
}
