<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the order view's cancel and return request
 * forms (includes/fn/widgets_parts_forms.php, cancel_order.php and the
 * order view's notices).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once __DIR__ . '/widget_default_parts_order_forms_test.php';

// A design that deleted only the quantity box from its cell gets the box
// back in that cell: one cell per column, the words said once.
function test_order_view_forms_hunt_qty_box_back_in_its_cell()
{
	$tree = json_decode(pg_sw_default_parts_apply(json_encode(_pof_node('root', array(), array(
		_pof_node('semantic', array('tag' => 'div', '_bindings' => array('text' => '__return_form'))),
	))), 'order_view'), true);
	$form = &$tree['children'][0]['children'][0]['children'][0];
	$cell = &$form['children'][2]['children'][0]['children'][1]['children'][0]['children'][0]['children'][2];
	pg_assert_same('To return', $cell['props']['customName']);
	array_shift($cell['children']);
	unset($cell, $form);
	$new = _pof_render($tree);
	pg_assert_same(9, substr_count($new, '<td'), 'three lines of three cells');
	pg_assert_same(1, substr_count($new, 'Already in a return'), 'only the cup is in a return');
	pg_assert_same(1, preg_match_all('/name="qty\[301\]"/', $new), 'the quantity box comes back');
	pg_assert_true(preg_match('/<td class="text-end">\s*<input [^>]*name="qty\[301\]"/', $new) === 1, 'in its own cell');
}
